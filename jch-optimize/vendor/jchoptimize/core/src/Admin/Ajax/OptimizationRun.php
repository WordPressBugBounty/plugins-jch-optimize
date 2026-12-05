<?php

/**
 * JCH Optimize - Performs several front-end optimizations for fast downloads
 *
 * @package   jchoptimize/core
 * @author    Samuel Marshall <samuel@jch-optimize.net>
 * @copyright Copyright (c) 2026 Samuel Marshall / JCH Optimize
 * @license   GNU/GPLv3, or later. See LICENSE file
 *
 *  If LICENSE file missing, see <http://www.gnu.org/licenses/>.
 */

namespace JchOptimize\Core\Admin\Ajax;

use _JchOptimizeVendor\V91\GuzzleHttp\ClientInterface;
use _JchOptimizeVendor\V91\GuzzleHttp\Psr7\Utils;
use _JchOptimizeVendor\V91\Joomla\DI\Container;
use _JchOptimizeVendor\V91\Laminas\Cache\Storage\StorageInterface;
use InvalidArgumentException;
use JchOptimize\Core\Admin\API\Optimization\AiProvider;
use JchOptimize\Core\Admin\API\Optimization\ApiResponse;
use JchOptimize\Core\Admin\API\Optimization\Enrollment\DomainChallengeStore;
use JchOptimize\Core\Admin\API\Optimization\Enrollment\OptimizationEnrollmentClient;
use JchOptimize\Core\Admin\API\Optimization\Enrollment\OptimizationSiteEnroller;
use JchOptimize\Core\Admin\API\Optimization\Run\AiKeyCheck;
use JchOptimize\Core\Admin\API\Optimization\Run\ImageBatchReport;
use JchOptimize\Core\Admin\API\Optimization\Run\OptimizationApiClient;
use JchOptimize\Core\Admin\API\Optimization\Run\OptimizationRunApplier;
use JchOptimize\Core\Admin\API\Optimization\Run\OptimizationRunSteps;
use JchOptimize\Core\Admin\API\Optimization\Run\RunHistory;
use JchOptimize\Core\Admin\Documentation;
use JchOptimize\Core\Admin\API\Optimization\Run\SignedRequestSigner;
use JchOptimize\Core\Admin\API\OptimizeImages\ImageCounts;
use JchOptimize\Core\Admin\API\OptimizeImages\RateLimitNotice;
use JchOptimize\Core\Admin\API\OptimizeImages\ScheduledImageOptimizer;
use JchOptimize\Core\Admin\API\RecordingMessageEvent;
use JchOptimize\Core\Admin\Json;
use JchOptimize\Core\Admin\OptimizedImages\ImageProfile;
use JchOptimize\Core\Admin\OptimizedImages\OptimizedImages;
use JchOptimize\Core\Build\EditionInterface;
use JchOptimize\Core\Database\Schema;
use JchOptimize\Core\Log\LogChannel;
use JchOptimize\Core\Log\LogManager;
use JchOptimize\Core\PageCache\CaptureCacheHtaccessManager;
use JchOptimize\Core\PageCache\CaptureCacheStore;
use JchOptimize\Core\PageCache\PageCacheInvalidator;
use JchOptimize\Core\Platform\CacheInterface;
use JchOptimize\Core\Platform\ConversionPagesInterface;
use JchOptimize\Core\Platform\DatabaseInterface;
use JchOptimize\Core\Platform\DebugModeInterface;
use JchOptimize\Core\Platform\DownloadIdInterface;
use JchOptimize\Core\Platform\ImageApiParamsInterface;
use JchOptimize\Core\Platform\ModeSwitcherInterface;
use JchOptimize\Core\Platform\PageCacheSwitchInterface;
use JchOptimize\Core\Platform\PathsInterface;
use JchOptimize\Core\Platform\PluginInterface;
use JchOptimize\Core\Preview\PreviewOverlayStore;
use JchOptimize\Core\Settings\LegacySettingValues;
use JchOptimize\Core\Settings\Settings;
use JchOptimize\Core\Settings\SettingsRegistry;
use JchOptimize\Core\SystemUri\SystemUriResolverInterface;
use JchOptimize\Core\TypeCast;
use JchOptimize\Core\Uri\UriConverter;
use RuntimeException;
use Throwable;

use function array_diff;
use function array_filter;
use function array_key_exists;
use function array_values;
use function count;
use function in_array;
use function is_array;
use function is_file;
use function is_string;
use function max;
use function preg_match;
use function set_time_limit;
use function strtolower;
use function strtotime;
use function time;
use function trim;

defined('_JCH_EXEC') or die('Restricted access');

/**
 * The admin-tab-driven step endpoint the run design calls for (see the
 * analysis service's AGENTS.md, "The plugin's loop is driven from the
 * admin's browser tab"): the tab repeatedly asks for one `step` and acts on
 * the `next_action` the response carries. Every step here does at most one
 * network round trip to the analysis service and, where relevant, one local
 * settings action - never both an apply and a rollback, never two remote
 * calls - so a step can be retried safely and the tab never has to hold a
 * long-lived connection open.
 *
 * `apply_preview`, `persist`, `rollback` and `set_development` all re-fetch the run from the
 * analysis service first rather than trusting whatever the tab last saw, so
 * the tab only ever needs to pass a run id and a step name - never settings
 * values, a preview token, or the BYOK key, none of which this endpoint
 * accepts as input in the first place.
 *
 * Known simplification, not a full implementation of AGENTS.md's safe-apply
 * step 8 ("re-read and verify persisted settings"): `persist()` reports back
 * the in-memory registry it just told `PluginInterface::saveSettings()` to
 * write, not a fresh read from the platform's own storage - a real
 * persistence bug in `saveSettings()` would not be caught here.
 *
 * Four more steps set up a site before a run can start, and are answered
 * entirely from local state or a different (Download ID) auth scheme, never
 * touching the run routes above: `status` (a local read only - is this site
 * enrolled, is an AI provider configured), `enroll` (registers the site's
 * per-site secret with the analysis service - see `OptimizationSiteEnroller`),
 * `disconnect` (forgets that enrollment, locally only),
 * and `configure` (saves the site's own AI provider name and BYOK API key,
 * which never leave this site except as a per-request field on `plan`).
 */
class OptimizationRun extends Ajax
{
    /** Steps that change something on the site or the service, logged at info when they succeed. */
    private const LOGGED_STEPS = [
        'enroll',
        'disconnect',
        'configure',
        'start',
        'apply_preview',
        'optimize_images',
        'persist',
        'rollback',
        'set_development',
        'cancel',
        'delete_run',
    ];

    /** How long one optimize_images step may run batches before reporting back, in seconds. */
    private const IMAGE_STEP_SECONDS = 60;

    /** The settings a run may give its image step (the analysis service's ImageStep). */
    private const IMAGE_SETTINGS = [
        Settings::LOSSY,
        Settings::QUALITY,
        Settings::NEXT_GEN_IMAGES,
        Settings::GEN_AVIF_IMAGES,
        Settings::GEN_RESPONSIVE_IMAGES,
        Settings::RESPONSIVE_IMAGE_WIDTHS,
        Settings::CROPGRAVITY,
    ];

    protected function __construct(?Container $container = null)
    {
        parent::__construct($container);

        if ($this->getContainer()->has(LogManager::class)) {
            $this->logger = $this->getContainer()->get(LogManager::class)->logger(LogChannel::OPTIMIZATION_RUN);
        }
    }

    public function run(): Json
    {
        $step = $this->input->getCmd('step');
        $runId = $this->input->getString('run_id');

        try {
            $result = match ($step) {
                'status' => $this->status(),
                'enroll' => $this->enroll(),
                'disconnect' => $this->disconnect(),
                'configure' => $this->configure(),
                'start' => $this->start(),
                'show' => $this->steps()->show($runId),
                'latest' => $this->steps()->latest(),
                'expectations' => $this->steps()->expectations(),
                'events' => $this->steps()->events($runId, $this->input->getInt('after', 0)),
                'plan' => $this->plan($runId),
                'apply_preview' => $this->applyPreview($runId),
                'optimize_images' => $this->optimizeImages($runId),
                'persist' => $this->persist($runId),
                'rollback' => $this->rollback($runId),
                'set_development' => $this->setDevelopment($runId),
                'cancel' => $this->steps()->cancel($runId),
                'resume' => $this->resume($runId),
                'summarize' => $this->summarize($runId),
                'history' => $this->history(),
                'delete_run' => $this->deleteRun($runId),
                default => throw new InvalidArgumentException("Unknown optimization run step \"{$step}\"."),
            };
        } catch (Throwable $e) {
            $this->logger?->error('Optimization run step {step} failed: {error}', [
                'step' => $step,
                'runId' => $runId,
                'error' => $e->getMessage(),
                'exception' => $e,
            ]);

            return new Json($e);
        }

        if (in_array($result->value('run', 'state'), ['completed', 'needs_review', 'needs_owner_action', 'cancelled'], true)) {
            $this->endPageCacheForPreviews();
            $this->endCapturedPreviews();
        }

        // A finished run's report, and its summary once written, go into the site's run history. The site's latest run,
        // asked for each time the panel opens, is filed only while its summary is still to be written: once it is
        // written (or failed) the run is in the history already, unless the owner has since deleted it.
        $run = $result->value('run');
        $summarized = in_array($result->value('run', 'summary', 'state'), ['written', 'failed'], true);

        if (is_array($run) && is_array($run['report'] ?? null) && !($step === 'latest' && $summarized)) {
            $this->runHistory()?->save($run);
        }

        if ($result->status >= 400) {
            $this->logger?->warning('Optimization run step {step} was refused with HTTP {status}', [
                'step' => $step,
                'runId' => $runId,
                'status' => $result->status,
                'error' => $result->value('error'),
                'message' => $result->value('message'),
            ]);
        } elseif (in_array($step, self::LOGGED_STEPS, true)) {
            $this->logger?->info('Optimization run step {step} done', [
                'step' => $step,
                'runId' => $runId !== '' ? $runId : $result->value('run', 'run_id'),
                'status' => $result->status,
            ]);
        }

        return new Json($result->toJson());
    }

    /** A local-only read: no network call, safe to poll on every admin page load. */
    private function status(): ApiResponse
    {
        return new ApiResponse(200, [
            'success' => true,
            // Not with an enrollment made with another service (a test build's), whose site id this one doesn't know
            'enrolled' => OptimizationSiteEnroller::isEnrolled($this->params),
            'ai_configured' => $this->params->getString(Settings::OPTIMIZATION_AI_PROVIDER) !== ''
                && $this->params->getString(Settings::OPTIMIZATION_AI_API_KEY) !== '',
            // The provider's *name* only, so the change form can pre-fill it. The key is never
            // sent back to the browser, in any form (not even a masked hint): it is a BYOK
            // credential, read once per request and echoed nowhere - see the analysis service's
            // AGENTS.md.
            'ai_provider' => $this->params->getString(Settings::OPTIMIZATION_AI_PROVIDER),
            // The choices for the provider list; adding a provider is a core update
            'ai_providers' => AiProvider::options(),
            // A run can't start while any is on: the panel lists their labels as a requirement
            'debug_output' => (object)$this->debugOutput(),
            // Nor in Development mode, where the site's pages, its previews among them, aren't optimized
            'development_mode' => !$this->isProduction(),
            // Whether the site measures on its own PageSpeed key (never the key itself), and how to get one
            'pagespeed_configured' => $this->params->getString(Settings::OPTIMIZATION_PAGESPEED_API_KEY) !== '',
            'docs' => ['pagespeed_key' => Documentation::url(Documentation::PAGESPEED_KEY)],
        ]);
    }

    /** @return array<string, string> The CMS's debug modes that show output to visitors, code => label (DebugModeInterface) */
    private function debugOutput(): array
    {
        $container = $this->getContainer();

        return $container->has(DebugModeInterface::class)
            ? $container->get(DebugModeInterface::class)->visitorDebugOutput()
            : [];
    }

    private function enroll(): ApiResponse
    {
        $downloadId = $this->getContainer()->get(DownloadIdInterface::class)->getCredentials();
        $siteUrl = $this->getContainer()->get(PathsInterface::class)->liveSite();

        return $this->enroller()->enroll($this->params, $downloadId['dlid'], $downloadId['secret'], $siteUrl);
    }

    /**
     * Forgets the site's enrollment, so it can be enrolled again from the start: with the service it talks to now,
     * or after the site moved. A local change only (see OptimizationSiteEnroller::disconnect()).
     */
    private function disconnect(): ApiResponse
    {
        $this->enroller()->disconnect($this->params);

        return new ApiResponse(200, ['success' => true]);
    }

    private function enroller(): OptimizationSiteEnroller
    {
        return new OptimizationSiteEnroller(
            new OptimizationEnrollmentClient($this->getContainer()->get(ClientInterface::class)),
            $this->getContainer()->get(PluginInterface::class),
            new DomainChallengeStore($this->getContainer()->get(StorageInterface::class)),
        );
    }

    private function configure(): ApiResponse
    {
        $provider = trim($this->input->getString('ai_provider'));
        $apiKey = trim($this->input->getString('ai_api_key'));
        // The site's own PageSpeed Insights key: left empty, the saved one (if any) is kept. Optional here; the service
        // requires one in production (its `expectations` step says `pagespeed_key_required`), and the panel asks for it
        $pagespeedKey = trim($this->input->getString('pagespeed_api_key'));
        $removePagespeedKey = $this->input->getBool('remove_pagespeed_key', false);

        if ($provider === '' || $apiKey === '') {
            throw new InvalidArgumentException('Both an AI provider and an AI API key are required.');
        }

        if (AiProvider::tryFrom($provider) === null) {
            throw new InvalidArgumentException('Choose one of the AI providers offered.');
        }

        // The service's own check (its PageSpeedKeys::FORMAT), so a mistyped key is found at the form
        if ($pagespeedKey !== '' && preg_match('/^[A-Za-z0-9_\-]{20,128}$/', $pagespeedKey) !== 1) {
            throw new InvalidArgumentException('The PageSpeed Insights key doesn\'t look like a Google API key. Copy it again from the Google Cloud console.');
        }

        // Asked before saving, so a key the provider refuses is found while the admin is still at the form, and isn't
        // saved over one that worked. A check that couldn't be made doesn't stop the save: the run checks again.
        $check = OptimizationSiteEnroller::isEnrolled($this->params)
            ? AiKeyCheck::ask($this->steps(), $provider, $apiKey, false)
            : null;

        if ($check !== null && $check->refused()) {
            return $check->refusal();
        }

        $updated = new SettingsRegistry($this->params->toArray());
        $updated->set(Settings::OPTIMIZATION_AI_PROVIDER, $provider);
        $updated->set(Settings::OPTIMIZATION_AI_API_KEY, $apiKey);

        if ($pagespeedKey !== '' || $removePagespeedKey) {
            $updated->set(Settings::OPTIMIZATION_PAGESPEED_API_KEY, $removePagespeedKey ? '' : $pagespeedKey);
        }
        $this->getContainer()->get(PluginInterface::class)->saveSettings($updated);

        return new ApiResponse(200, [
            'success' => true,
            'key_check' => $check !== null ? $check->result : AiKeyCheck::NOT_CHECKED,
        ]);
    }

    /**
     * Resumes a paused run. A run paused on its PageSpeed key (next action `fix_pagespeed_key`) may be resumed with a
     * key of the site's own, saved first, as the AI provider form saves it: the resume and every step after it then
     * send it, so the run measures on it from where it stopped.
     */
    private function resume(string $runId): ApiResponse
    {
        $pagespeedKey = trim($this->input->getString('pagespeed_api_key'));

        if ($pagespeedKey !== '') {
            // The service's own check (its PageSpeedKeys::FORMAT), as in configure()
            if (preg_match('/^[A-Za-z0-9_\-]{20,128}$/', $pagespeedKey) !== 1) {
                throw new InvalidArgumentException('The PageSpeed Insights key doesn\'t look like a Google API key. Copy it again from the Google Cloud console.');
            }

            $updated = new SettingsRegistry($this->params->toArray());
            $updated->set(Settings::OPTIMIZATION_PAGESPEED_API_KEY, $pagespeedKey);
            $this->getContainer()->get(PluginInterface::class)->saveSettings($updated);
            $this->params->set(Settings::OPTIMIZATION_PAGESPEED_API_KEY, $pagespeedKey);
        }

        return $this->steps()->resume($runId, $this->reportedValues($this->params));
    }

    private function start(): ApiResponse
    {
        $debugOutput = $this->debugOutput();

        // Debug output changes the page on every load, so nothing a run measured could be trusted
        if ($debugOutput !== []) {
            return new ApiResponse(422, [
                'success' => false,
                'code' => 422,
                'error' => 'site_debug_enabled',
                'message' => 'Turn off the site\'s debug mode before starting a run.',
                'details' => ['debug_output' => (object)$debugOutput],
            ]);
        }

        // A run's previews are the site's pages optimized with the settings it tries, and nothing is optimized in
        // Development mode. The owner switches the mode: it puts the saved settings in front of visitors.
        if (!$this->isProduction()) {
            return new ApiResponse(422, [
                'success' => false,
                'code' => 422,
                'error' => 'site_in_development_mode',
                'message' => 'Switch JCH Optimize to Production mode before starting a run.',
            ]);
        }

        // The key and its account's credit, before the run spends minutes measuring: the AI is first needed after
        // the baseline. One token on the site's key; a check that couldn't be made doesn't stop the run.
        $provider = $this->params->getString(Settings::OPTIMIZATION_AI_PROVIDER);
        $apiKey = $this->params->getString(Settings::OPTIMIZATION_AI_API_KEY);

        if ($provider !== '' && $apiKey !== '') {
            $check = AiKeyCheck::ask($this->steps(), $provider, $apiKey, true);

            if ($check->refused()) {
                return $check->refusal();
            }
        }

        $baselineUrl = $this->input->getString('baseline_url');
        $hasJourneyCoverage = $this->input->getBool('has_journey_coverage', false);
        $result = $this->steps()->start(
            $baselineUrl,
            $this->reportedValues($this->params),
            $hasJourneyCoverage,
            $this->conversionPages(),
            $this->input->getBool('keep_settings', false),
            // Carrying on from a run that ended below the target without the Advanced Features (the panel's
            // "Continue with Advanced Features"): that run's id, which the service checks.
            $this->input->getString('continue_run', '')
        );

        // A site can only have one active run at a time (see the analysis service's AGENTS.md,
        // "one active run per site is enforced by a unique nullable `active_site_id`"). The
        // conflict body carries the existing run's id for exactly this reason, so resume it here
        // rather than leaving the admin stuck on a 409 they have no way to act on from the panel.
        $existingRunId = $result->value('run_id');

        if ($result->status === 409 && is_string($existingRunId) && $existingRunId !== '') {
            $shown = $this->steps()->show($existingRunId);

            if ($shown->status === 200) {
                return new ApiResponse($shown->status, ['resumed' => true] + $shown->body);
            }
        }

        return $result;
    }

    private function plan(string $runId): ApiResponse
    {
        $provider = $this->params->getString(Settings::OPTIMIZATION_AI_PROVIDER);
        $apiKey = $this->params->getString(Settings::OPTIMIZATION_AI_API_KEY);

        if ($provider === '' || $apiKey === '') {
            throw new RuntimeException('No AI provider is configured for optimization runs.');
        }

        // A typical hosting default (php.ini max_execution_time, commonly 30s) would kill this
        // script well before the analysis service's own documented worst case (~250s: its
        // provider's connect/request timeout, retried once - see that service's AGENTS.md) - not
        // something this plugin controls, so it must not depend on it. set_time_limit() is a
        // per-script override PHP allows regardless of that ini default in the environments this
        // targets; OptimizationApiClient's own request timeout is the real, tighter bound.
        set_time_limit(300);

        return $this->steps()->plan($runId, $provider, $apiKey, $this->reportedValues($this->params));
    }

    /**
     * Asks the service for a finished run's summary on the site's own key: the key travels only on the request that
     * needs it, as on plan(). Written in the admin's language when the panel sends one.
     */
    private function summarize(string $runId): ApiResponse
    {
        $provider = $this->params->getString(Settings::OPTIMIZATION_AI_PROVIDER);
        $apiKey = $this->params->getString(Settings::OPTIMIZATION_AI_API_KEY);

        if ($provider === '' || $apiKey === '') {
            throw new RuntimeException('No AI provider is configured for optimization runs.');
        }

        // One AI call, shorter than a plan's, but past a typical 30s max_execution_time
        set_time_limit(180);

        $language = strtolower(trim($this->input->getString('language')));

        return $this->steps()->summary(
            $runId,
            $provider,
            $apiKey,
            preg_match('/^[a-z]{2,3}(-[a-z0-9]{2,8}){0,2}$/', $language) === 1 ? $language : null
        );
    }

    /** The site's past runs, newest first: a local read, no call to the service. */
    private function history(): ApiResponse
    {
        return new ApiResponse(200, [
            'success' => true,
            'runs' => $this->runHistory()?->latest() ?? [],
        ]);
    }

    /** Deletes a past run from the site's history: a local change, no call to the service. */
    private function deleteRun(string $runId): ApiResponse
    {
        $history = $this->runHistory();

        if ($history === null) {
            return new ApiResponse(503, ['success' => false, 'error' => 'history_unavailable', 'message' => 'The run history is unavailable.']);
        }

        if (!$history->delete($runId)) {
            return new ApiResponse(404, ['success' => false, 'error' => 'run_not_found', 'message' => 'That run is not in the history.']);
        }

        return new ApiResponse(200, ['success' => true]);
    }

    private function runHistory(): ?RunHistory
    {
        $container = $this->getContainer();

        if (!$container->has(DatabaseInterface::class)) {
            return null;
        }

        try {
            $db = $container->get(DatabaseInterface::class);

            if (!$db->isMySql()) {
                return null;
            }

            // Creates the table if an update skipped it, as the Page Experience page does for its own
            (new Schema($db))->install();

            return new RunHistory($db);
        } catch (Throwable $e) {
            $this->logger?->warning('The run history is unavailable: {error}', ['error' => $e->getMessage()]);

            return null;
        }
    }

    private function applyPreview(string $runId): ApiResponse
    {
        $preview = $this->currentRun($runId)->array('run', 'preview');
        $token = $preview['token'] ?? null;

        if (is_string($token) && is_array($preview['settings'] ?? null)) {
            $this->runPageCacheForPreviews($preview);
            $this->capturePreviews($preview);

            $expiresAt = $preview['expires_at'] ?? null;
            $ttl = max(1, is_string($expiresAt) && $expiresAt !== '' ? (int)strtotime($expiresAt) - time() : 0);
            $this->overlayStore()->store($token, self::settingsOf($preview['settings']), $ttl);

            // Every preview carries the site's original settings (written out, so it still shows the original
            // site after the run's settings are persisted), which every change is measured against, and from
            // the second on the run's reference (the original page under the run's starting settings); both
            // keep their own, longer expiry so the service can measure and observe them at any point of the run.
            foreach (is_array($preview['additional'] ?? null) ? $preview['additional'] : [] as $additional) {
                if (is_array($additional) && is_string($additional['token'] ?? null)) {
                    $until = $additional['expires_at'] ?? null;
                    $this->overlayStore()->store(
                        $additional['token'],
                        self::settingsOf($additional['settings'] ?? []),
                        is_string($until) && $until !== '' ? max(1, (int)strtotime($until) - time()) : $ttl
                    );
                }
            }
        }

        return $this->steps()->previewReady($runId);
    }

    /**
     * The run's image step: the images found on the run's page are optimized through the plugin's own Optimize Images
     * flow (by URL, crawling that page only), with the run's image settings, a batch at a time for up to
     * IMAGE_STEP_SECONDS, and what happened is reported back. The settings are this request's only: the run applies
     * them with the rest of its settings at the end.
     */
    private function optimizeImages(string $runId): ApiResponse
    {
        $job = $this->currentRun($runId)->array('run', 'optimize_images');

        return $this->steps()->imagesOptimized($runId, $this->runImageBatches($job));
    }

    /**
     * @param array<array-key, mixed> $job The service's optimize_images: page_url, job_id, cursor, first_run, settings
     */
    private function runImageBatches(array $job): ImageBatchReport
    {
        $counts = new ImageCounts();
        $cursor = is_string($job['cursor'] ?? null) ? $job['cursor'] : null;
        $container = $this->getContainer();
        $pageUrl = TypeCast::toString($job['page_url'] ?? '');
        $lcp = ($job['mode'] ?? 'page') === 'lcp';

        if (!$container->has(ImageApiParamsInterface::class) || (!$lcp && $pageUrl === '')) {
            return new ImageBatchReport(false, $cursor, $counts, error: 'This site can\'t optimize images in a run.');
        }

        set_time_limit(300);
        $firstRun = (bool)($job['first_run'] ?? false);
        $batch = [];

        if ($lcp) {
            // The LCP image, optimized again with the run's settings: images checked one by one are always sent, and
            // from their originals when they are kept.
            $files = $this->imageFiles(TypeCast::toStringList($job['files'] ?? []));
        } else {
            // Crawl only the run's page; the images up to date with the run's settings are skipped, and the others
            // optimized (from their originals when they are kept), so every copy the run's settings ask for is made.
            $this->params->set(Settings::API_BASE_URL, $pageUrl);
            $this->params->set(Settings::API_CRAWL_LIMIT, '1');
            $this->params->set(Settings::IGNORE_OPTIMIZED, '1');
        }

        $settings = is_array($job['settings'] ?? null) ? $job['settings'] : [];

        foreach (self::IMAGE_SETTINGS as $setting) {
            if (array_key_exists($setting->value, $settings)) {
                $this->params->set($setting, $settings[$setting->value]);
            }
        }

        if ($lcp) {
            // The service asks for the LCP image to be skipped when it is already up to date with the run's settings
            // (step 2 optimized it, or an earlier run did): sending it again only makes the same copies, and the
            // service then measures the page again for nothing. Fine tuning's crops leave it out: they always send.
            if (!empty($job['skip_up_to_date']) && $files !== []) {
                $optimizedImages = $container->get(OptimizedImages::class);
                $upToDate = array_values(array_filter(
                    $files,
                    fn(string $file): bool => $optimizedImages->isUpToDate($file, ImageProfile::fromSettings($this->params, $file))
                ));
                $counts->add(new ImageCounts(alreadyOptimized: count($upToDate), found: count($upToDate)));
                $files = array_values(array_diff($files, $upToDate));
            }

            if ($files === []) {
                return new ImageBatchReport(true, $cursor, $counts);
            }

            $batch['filepack'] = array_map(static fn(string $file): object => (object)['path' => $file], $files);
        }

        $apiParams = $container->get(ImageApiParamsInterface::class)->get($this->params);
        $deadline = microtime(true) + self::IMAGE_STEP_SECONDS;
        $finished = false;
        $retryAfter = null;
        $mode = $lcp ? ScheduledImageOptimizer::MODE_FOLDERS : ScheduledImageOptimizer::MODE_URLS;

        do {
            $events = new RecordingMessageEvent();
            OptimizeImage::forScheduledRun($events, $mode, $container)->optimize((object)($batch + [
                'params' => $apiParams,
                'jobId' => TypeCast::toString($job['job_id'] ?? ''),
                'cursor' => $cursor,
                'firstRun' => $firstRun,
            ]));
            $firstRun = false;

            $counts->add(new ImageCounts(
                optimized: $events->count('fileOptimized'),
                failed: $events->count('optimizationFailed') + $events->count('requestRejected'),
                alreadyOptimized: $events->count('alreadyOptimized'),
                found: $events->count('found')
            ));

            if ($events->apiError() !== null) {
                return new ImageBatchReport(false, $cursor, $counts, error: $events->apiError());
            }

            $meta = $events->batchMeta();

            // A batch that didn't report back is tried again on the next step.
            if ($meta === null) {
                break;
            }

            $cursor = is_string($meta['cursor'] ?? null) ? $meta['cursor'] : null;
            $notice = RateLimitNotice::fromArray($meta['rateLimit'] ?? null);

            if ($notice !== null) {
                $retryAfter = $notice->retryAfter;
                break;
            }

            if (!empty($meta['finished'])) {
                $finished = true;
                break;
            }
        } while (microtime(true) < $deadline);

        return new ImageBatchReport($finished, $cursor, $counts, $retryAfter);
    }

    /**
     * The files of the given image URLs
     *
     * @param list<string> $urls
     * @return list<string> Absolute paths
     */
    private function imageFiles(array $urls): array
    {
        $container = $this->getContainer();
        $files = [];

        foreach ($urls as $url) {
            try {
                $path = UriConverter::uriToFilePath(
                    Utils::uriFor($url),
                    $container->get(PathsInterface::class),
                    $container->get(SystemUriResolverInterface::class)
                );
            } catch (Throwable) {
                continue;
            }

            if (is_file($path)) {
                $files[] = $path;
            }
        }

        return $files;
    }

    private function persist(string $runId): ApiResponse
    {
        $changes = self::settingsOf($this->currentRun($runId)->value('run', 'apply', 'settings'));

        $reported = $this->params;

        if ($changes !== []) {
            $reported = $this->applyRunSettings($changes);
        }

        return $this->steps()->applied($runId, $this->reportedValues($reported));
    }

    private function rollback(string $runId): ApiResponse
    {
        $originals = self::settingsOf($this->currentRun($runId)->value('run', 'restore', 'settings'));

        if ($originals !== []) {
            $this->applyRunSettings($originals);
        }

        return $this->steps()->rolledBack($runId);
    }

    /**
     * The run's settings didn't hold up on the live site: they stay saved, and the site goes into Development mode,
     * so visitors get its pages without optimization until the settings have been reviewed. Only when the service
     * asks for it, as it stands now.
     */
    private function setDevelopment(string $runId): ApiResponse
    {
        if ($this->currentRun($runId)->value('run', 'next_action') === 'set_development') {
            $container = $this->getContainer();

            if ($container->has(ModeSwitcherInterface::class)) {
                $container->get(ModeSwitcherInterface::class)->setDevelopment();
            } else {
                // Where the setting is the switch and nothing else goes with it
                $this->applyRunSettings([Settings::OPTIMIZE_ENABLE->value => '0']);
                $this->params->set(Settings::OPTIMIZE_ENABLE, '0');
            }
        }

        return $this->steps()->developmentSet($runId);
    }

    /** Whether pages are optimized for visitors: the platform's Mode Switcher, or the setting where it is the switch. */
    private function isProduction(): bool
    {
        $container = $this->getContainer();

        return $container->has(ModeSwitcherInterface::class)
            ? $container->get(ModeSwitcherInterface::class)->isProduction()
            : $this->params->isEnabled(Settings::OPTIMIZE_ENABLE);
    }

    /**
     * Persists a run's settings, switches the page cache where that is not just a setting, and
     * clears the page cache (including capture cache and any Cloudflare cache) so the live site
     * the analysis service verifies next is rendered with the new settings, not served stale.
     *
     * @param array<string, mixed> $changes
     */
    private function applyRunSettings(array $changes): SettingsRegistry
    {
        // A page cache switched on for previews only is the run's to finish with: in the same save, it becomes the
        // site's page cache if the run turns caching on, and is switched off otherwise (it was off before the run).
        $previewsOnly = $this->params->isEnabled(Settings::PAGE_CACHE_PREVIEWS_ONLY);

        if ($previewsOnly) {
            $changes[Settings::PAGE_CACHE_PREVIEWS_ONLY->value] = '0';
        }

        $applied = $this->applier()->apply($this->params, $changes);
        $container = $this->getContainer();

        if ($previewsOnly) {
            $this->params->set(Settings::PAGE_CACHE_PREVIEWS_ONLY, '0');
        }

        if ($container->has(PageCacheSwitchInterface::class)) {
            if (array_key_exists(Settings::CACHE_ENABLE->value, $changes)) {
                $container->get(PageCacheSwitchInterface::class)
                    ->setPageCacheEnabled((bool)$changes[Settings::CACHE_ENABLE->value]);
            } elseif ($previewsOnly) {
                $container->get(PageCacheSwitchInterface::class)->setPageCacheEnabled(false);
            }
        }

        // Capture cache is served by .htaccess rules, which are written from the live registry:
        // bring the page-cache settings just persisted into it, then rewrite the rules (WordPress
        // also does this from its option-update hook; doing it twice is harmless).
        $pageCacheKeys = [Settings::CACHE_ENABLE, Settings::CAPTURE_CACHE_ENABLE];
        $pageCacheChanged = false;

        foreach ($pageCacheKeys as $key) {
            if (array_key_exists($key->value, $changes)) {
                $this->params->set($key, $changes[$key->value]);
                $pageCacheChanged = true;
            }
        }

        if ($pageCacheChanged && $container->get(EditionInterface::class)->isPro()) {
            $container->get(CaptureCacheHtaccessManager::class)->update();
        }

        if ($container->has(PageCacheInvalidator::class)) {
            try {
                $container->get(PageCacheInvalidator::class)->deleteAllItems();
            } catch (Throwable $e) {
                // A failed purge must not undo a persisted apply; verification will catch stale output.
                $this->logger?->warning('Optimization run: couldn\'t purge the page cache after applying settings: {error}', [
                    'error' => $e->getMessage(),
                    'exception' => $e,
                ]);
            }
        }

        return $applied;
    }

    /**
     * The site's conversion pages the platform knows of, for the run to leave out of optimization. Optional: the
     * service crawls the site too, so a platform that can't tell, or fails to, only loses the head start.
     *
     * @return list<string>
     */
    private function conversionPages(): array
    {
        $container = $this->getContainer();

        if (!$container->has(ConversionPagesInterface::class)) {
            return [];
        }

        try {
            return $container->get(ConversionPagesInterface::class)->urls();
        } catch (Throwable $e) {
            $this->logger?->warning('Optimization run: couldn\'t list the site\'s conversion pages: {error}', [
                'error' => $e->getMessage(),
                'exception' => $e,
            ]);

            return [];
        }
    }

    /**
     * A preview whose settings turn page caching on needs the page cache running. Where that takes more than a
     * setting (on Joomla, enabling its plugin), it is switched on for previews only, the flag saved first, so that
     * visitors get nothing new until the run applies caching (see PageCachePolicy). On WordPress the preview's own
     * setting is the switch.
     *
     * @param array<array-key, mixed> $preview
     */
    private function runPageCacheForPreviews(array $preview): void
    {
        $container = $this->getContainer();
        $overlays = [self::settingsOf($preview['settings'] ?? [])];

        foreach (is_array($preview['additional'] ?? null) ? $preview['additional'] : [] as $additional) {
            $overlays[] = self::settingsOf(is_array($additional) ? ($additional['settings'] ?? []) : []);
        }

        $wanted = false;

        foreach ($overlays as $overlay) {
            $wanted = $wanted || TypeCast::toString($overlay[Settings::CACHE_ENABLE->value] ?? '0') === '1';
        }

        if (
            !$wanted
            || !$container->has(PageCacheSwitchInterface::class)
            || $container->get(CacheInterface::class)->isPageCacheEnabled($this->params)
        ) {
            return;
        }

        $this->applier()->apply($this->params, [Settings::PAGE_CACHE_PREVIEWS_ONLY->value => '1']);
        $this->params->set(Settings::PAGE_CACHE_PREVIEWS_ONLY, '1');
        $container->get(PageCacheSwitchInterface::class)->setPageCacheEnabled(true);
    }

    /**
     * A preview whose settings turn capture cache on is captured, as the live page will be (the analysis service's
     * docs/decisions/runs.md, "A preview is served as the live page is, from the capture cache"): the capture cache's
     * rules are written for it, whatever visitors have (CaptureCacheHtaccessManager::update(); .htaccess is written
     * only when that changes it).
     *
     * @param array<array-key, mixed> $preview
     */
    private function capturePreviews(array $preview): void
    {
        if (TypeCast::toString(self::settingsOf($preview['settings'] ?? [])[Settings::CAPTURE_CACHE_ENABLE->value] ?? '0') !== '1') {
            return;
        }

        try {
            $container = $this->getContainer();

            if ($container->get(EditionInterface::class)->isPro()) {
                $container->get(CaptureCacheHtaccessManager::class)->update(forPreviews: true);
            }
        } catch (Throwable $e) {
            // The preview is then served by PHP, as before.
            $this->logger?->warning('Optimization run: couldn\'t write the capture cache rules for its previews: {error}', [
                'error' => $e->getMessage(),
                'exception' => $e,
            ]);
        }
    }

    /**
     * A run that ended deletes its previews' captured files, and leaves the capture cache's rules as visitors'
     * settings say (CaptureCacheHtaccessManager::update()).
     */
    private function endCapturedPreviews(): void
    {
        try {
            $container = $this->getContainer();

            if ($container->get(EditionInterface::class)->isPro()) {
                $container->get(CaptureCacheStore::class)->deletePreviews();
                $container->get(CaptureCacheHtaccessManager::class)->update();
            }
        } catch (Throwable $e) {
            $this->logger?->warning('Optimization run: couldn\'t clear its captured previews: {error}', [
                'error' => $e->getMessage(),
                'exception' => $e,
            ]);
        }
    }

    /** A run that ended without applying its settings leaves the page cache as it found it: off. */
    private function endPageCacheForPreviews(): void
    {
        if (!$this->params->isEnabled(Settings::PAGE_CACHE_PREVIEWS_ONLY)) {
            return;
        }

        try {
            $container = $this->getContainer();

            if ($container->has(PageCacheSwitchInterface::class)) {
                $container->get(PageCacheSwitchInterface::class)->setPageCacheEnabled(false);
            }

            $this->applier()->apply($this->params, [Settings::PAGE_CACHE_PREVIEWS_ONLY->value => '0']);
            $this->params->set(Settings::PAGE_CACHE_PREVIEWS_ONLY, '0');
        } catch (Throwable $e) {
            // Visitors are still not served while the flag is set, so the site is as it was; the next ended run
            // tries again.
            $this->logger?->warning('Optimization run: couldn\'t switch off its previews\' page cache: {error}', [
                'error' => $e->getMessage(),
                'exception' => $e,
            ]);
        }
    }

    /**
     * The settings reported to the analysis service. Whether page caching is on comes from the
     * platform, since on Joomla it is a plugin being enabled rather than the setting's value; a page
     * cache running for a run's previews only is off, as far as visitors are concerned.
     *
     * @return array<string, mixed>
     */
    private function reportedValues(SettingsRegistry $params): array
    {
        $container = $this->getContainer();
        $cache = $container->get(CacheInterface::class);
        $values = [];

        foreach ($params->toArray() as $key => $value) {
            if (is_string($key)) {
                $values[$key] = $value;
            }
        }

        // The service plans with current values, so a site not yet updated is reported as if it were.
        /** @var array<string, mixed> $values The keys stay the settings' keys */
        $values = LegacySettingValues::upgrade($values);

        $values[Settings::CACHE_ENABLE->value] = $cache->isPageCacheEnabled($params)
            && !$params->isEnabled(Settings::PAGE_CACHE_PREVIEWS_ONLY) ? '1' : '0';

        // Capture cache is only reported where it can work (Pro, and a platform or server it is
        // compatible with); the service only switches on what it was told is off.
        if ($container->get(EditionInterface::class)->isPro() && !$cache->isCaptureCacheIncompatible()) {
            $values[Settings::CAPTURE_CACHE_ENABLE->value] = $params->isEnabled(Settings::CAPTURE_CACHE_ENABLE) ? '1' : '0';
        } else {
            unset($values[Settings::CAPTURE_CACHE_ENABLE->value]);
        }

        return $values;
    }

    /**
     * The run as the service shows it, its details under run
     */
    private function currentRun(string $runId): ApiResponse
    {
        return $this->steps()->show($runId);
    }

    /**
     * Settings by their stored key, as the service sends them
     *
     * @return array<string, mixed>
     */
    private static function settingsOf(mixed $settings): array
    {
        $result = [];

        foreach (is_array($settings) ? $settings : [] as $key => $value) {
            $result[(string)$key] = $value;
        }

        return $result;
    }

    private function steps(): OptimizationRunSteps
    {
        $siteId = $this->params->getString(Settings::OPTIMIZATION_SITE_ID);
        $secret = $this->params->getString(Settings::OPTIMIZATION_SITE_SECRET);

        if (!OptimizationSiteEnroller::isEnrolled($this->params)) {
            throw new RuntimeException('This site is not enrolled for AI-assisted optimization runs yet.');
        }

        $client = new OptimizationApiClient($this->getContainer()->get(ClientInterface::class), new SignedRequestSigner($siteId, $secret));

        return new OptimizationRunSteps($client, $this->params->getString(Settings::OPTIMIZATION_PAGESPEED_API_KEY));
    }

    private function applier(): OptimizationRunApplier
    {
        return new OptimizationRunApplier($this->getContainer()->get(PluginInterface::class));
    }

    private function overlayStore(): PreviewOverlayStore
    {
        return new PreviewOverlayStore($this->getContainer()->get(StorageInterface::class));
    }
}
