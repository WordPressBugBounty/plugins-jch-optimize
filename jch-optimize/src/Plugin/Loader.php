<?php

/**
 * JCH Optimize - Performs several front-end optimizations for fast downloads
 *
 * @package   jchoptimize/wordpress-platform
 * @author    Samuel Marshall <samuel@jch-optimize.net>
 * @copyright Copyright (c) 2020 Samuel Marshall / JCH Optimize
 * @license   GNU/GPLv3, or later. See LICENSE file
 *
 * If LICENSE file missing, see <http://www.gnu.org/licenses/>.
 */

namespace JchOptimize\WordPress\Plugin;

use _JchOptimizeVendor\V91\Joomla\DI\ContainerAwareInterface;
use _JchOptimizeVendor\V91\Joomla\DI\ContainerAwareTrait;
use _JchOptimizeVendor\V91\Joomla\Input\Input;
use _JchOptimizeVendor\V91\Laminas\Cache\Storage\StorageInterface;
use _JchOptimizeVendor\V91\Psr\Log\LoggerAwareInterface;
use _JchOptimizeVendor\V91\Psr\Log\LoggerAwareTrait;
use Exception;
use JchOptimize\Core\Activity\ActivityLog;
use JchOptimize\Core\Admin\API\Optimization\Enrollment\DomainChallengeEndpoint;
use JchOptimize\Core\Admin\API\Optimization\Enrollment\DomainChallengeStore;
use JchOptimize\Core\Helper;
use JchOptimize\Core\OptimizationRequestPolicy;
use JchOptimize\Core\Optimize;
use JchOptimize\Core\PageCache\CaptureCacheHtaccessManager;
use JchOptimize\Core\PageCache\PageCache;
use JchOptimize\Core\PageCache\PageCacheInvalidator;
use JchOptimize\Core\PageCache\PageAssets;
use JchOptimize\Core\PageCache\PageCachePolicy;
use JchOptimize\Core\PageCache\UserSessionCookies;
use JchOptimize\Core\Platform\UtilityInterface;
use JchOptimize\Core\Preview\PreviewOverlay;
use JchOptimize\Core\Preview\PreviewRequest;
use JchOptimize\Core\Rum\BeaconEndpoint;
use JchOptimize\Core\Settings\Settings;
use JchOptimize\Core\Settings\SettingsRegistry;
use JchOptimize\Core\SystemUri\SystemUriResolverInterface;
use JchOptimize\WordPress\Container\ContainerFactory;
use JchOptimize\WordPress\Model\ExpiredCache;
use JchOptimize\WordPress\Model\ImageRecordsMigration;
use JchOptimize\WordPress\Model\PageExperience;
use JchOptimize\WordPress\Model\ReCache;
use JchOptimize\WordPress\Model\ScheduledImageOptimization;
use JchOptimize\WordPress\Platform\HookCallbacks;
use Throwable;
use WP_Admin_Bar;

use function add_action;
use function array_key_exists;
use function add_filter;
use function apply_filters;
use function current_user_can;
use function defined;
use function delete_option;
use function do_action;
use function get_current_user_id;
use function get_option;
use function gmdate;
use function http_response_code;
use function is_admin;
use function is_array;
use function is_string;
use function load_plugin_textdomain;
use function max;
use function plugin_basename;
use function register_activation_hook;
use function register_uninstall_hook;
use function sanitize_text_field;
use function time;
use function update_option;
use function wp_is_mobile;
use function wp_unslash;

use const SHORTINIT;
use const WP_USE_THEMES;

class Loader implements LoggerAwareInterface, ContainerAwareInterface
{
    use LoggerAwareTrait;
    use ContainerAwareTrait;

    public function __construct(
        private SettingsRegistry $params,
        private Admin $admin,
        private Installer $installer,
        private PageCache $pageCache,
        private UtilityInterface $utility,
        private ?Updater $updater = null,
    ) {
    }

    /**
     * Function register_uninstall_hook can only be used with a static method
     *
     * @return void
     */
    public static function runUninstallRoutines(): void
    {
        /** @var Installer $installer */
        $installer = ContainerFactory::create()->get(Installer::class);
        $installer->deactivate();
    }

    public function preboot_init(): void
    {
        if (false !== ($settings = get_option('jch_options'))) {
            update_option('jch-optimize_settings', $settings);
            delete_option('jch_options');
        }
    }

    public function init(): void
    {
        $this->servePageExperienceBeacon();
        $this->serveCombinedFile();
        $this->serveDomainChallenge();
        $this->runActivationRoutines();
        // Who may clear the cache without managing the settings, in the admin, the admin bar and the REST API
        Capabilities::register();

        if (is_admin()) {
            if (defined('DOING_AJAX')) { //Ajax functions
                add_action('wp_ajax_filetree', [$this->admin, 'doAjaxFileTree']);
                add_action('wp_ajax_multiselect', [$this->admin, 'doAjaxMultiSelect']);
                add_action('wp_ajax_optimizeimages', [$this->admin, 'doAjaxOptimizeImages']);
                add_action('wp_ajax_configuresettings', [$this->admin, 'doAjaxConfigureSettings']);
                add_action('wp_ajax_getcacheinfo', [$this->admin, 'doAjaxGetCacheInfo']);
                add_action('wp_ajax_onclickicon', [$this->admin, 'doAjaxOnClickIcon']);
                add_action('wp_ajax_jch_configure_js_table_body', [$this->admin, 'doAjaxJchConfigureJsTableBody']);
                add_action('wp_ajax_jch_configure_js_auto_save', [$this->admin, 'doAjaxJchConfigureJsAutoSave']);
                add_action('wp_ajax_jch_cf_verify', [$this->admin, 'doAjaxJchCfVerify']);
                add_action('wp_ajax_jch_page_experience', [$this->admin, 'doAjaxPageExperience']);
                add_action('wp_ajax_jch_logs', [$this->admin, 'doAjaxLogs']);
                add_action('wp_ajax_jch_optimization_run', [$this->admin, 'doAjaxOptimizationRun']);
            } else {
                add_action('admin_menu', [$this->admin, 'addAdminMenu']);
                add_action('admin_menu', [$this->admin, 'addPageCacheMenu']);
                add_action('admin_init', [$this->admin, 'registerOptions']);
                add_filter('plugin_action_links', [$this->admin, 'loadActionLinks'], 10, 2);
                $this->installer->updateSettings();
                // Moving the records of optimized images can take hours on a large site, so WP-Cron does it
                $this->getContainer()->get(ImageRecordsMigration::class)->schedule();
                $this->installer->ensureSchema();
            }
        } else {
            $url_exclude = (array)$this->params->get(Settings::MENUEXCLUDEDURL, []);

            // Optimizing and page caching are switched separately, as on Joomla, where they are two plugins. In
            // Development mode (the Optimize setting off) no page is optimized, a run's previews among them, and
            // the page cache, where it is on, stores and serves the pages as the site makes them; with both off
            // the page isn't touched. Pages left unoptimized for this request only (jchnooptimize, iframes) aren't
            // cached either. The plugin's own pages, endpoints and scheduled tasks go on in either mode.
            $optimizing = $this->params->isEnabled(Settings::OPTIMIZE_ENABLE);

            $caching = $this->params->isEnabled(Settings::CACHE_ENABLE);
            $themedPage = defined('WP_USE_THEMES')
                && WP_USE_THEMES
                && ($optimizing || $caching)
                && version_compare(PHP_VERSION, '7.4.0', '>=')
                && !defined('DOING_AJAX')
                && !defined('DOING_CRON')
                && !defined('APP_REQUEST')
                && !defined('XMLRPC_REQUEST')
                && (!defined('SHORTINIT') || (defined('SHORTINIT') && !SHORTINIT));
            $bypassReason = $themedPage
                ? $this->container->get(OptimizationRequestPolicy::class)->bypassReason()
                : null;
            $reason = match (true) {
                !$themedPage => null,
                $bypassReason !== null => $bypassReason,
                Helper::findExcludes(
                    $url_exclude,
                    $this->container->get(SystemUriResolverInterface::class)->toString()
                ) => 'the URL is excluded (Exclude urls)',
                default => null,
            };

            // Requests that aren't for a themed page (Ajax, cron, REST) aren't logged: they're never optimized
            if ($reason !== null) {
                $this->logNotOptimized($reason, $optimizing, $caching);
            }

            if ($themedPage && $reason === null) {
                //Disable NextGen Resource Manager; incompatible with plugin
                //add_filter( 'run_ngg_resource_manager', '__return_false' );
                add_action('init', [$this, 'initializeCache'], 0);

                ob_start([$this, 'runOptimize']);

                if ($optimizing && JCH_DEBUG && !$this->params->get(Settings::DISABLE_LOGGED_IN_USERS, '1')) {
                    add_action('admin_bar_menu', [$this, 'addMenuToAdminBar'], 101);
                }
            }
        }

        // Users log in and out on wp-login.php too, where the page cache isn't loaded
        add_action('wp_logout', [$this, 'onLogout']);
        // The page cache triggers these, and other plugins can too
        add_action('jch_optimize_user_post_form', [$this, 'onUserPostForm']);
        add_action('jch_optimize_user_post_form_delete_cookie', [$this, 'onUserPostFormDeleteCookie']);

        add_action('plugins_loaded', [$this, 'loadPluginTextDomain']);
        //Function register_uninstall_hook can only be used with a static class method
        register_uninstall_hook(JCH_PLUGIN_FILE, [__CLASS__, 'runUninstallRoutines']);

        // The settings page saves only its own fields, which replace the option; keep the run panel's settings
        add_filter('pre_update_option_jch-optimize_settings', [self::class, 'keepSiteOwnedSettings'], 10, 2);
        // Tools > Site Health looks for a page cache by response headers it knows: JCH Optimize's is X-Cached-By
        add_filter('site_status_page_cache_supported_cache_headers', [self::class, 'addPageCacheHeader']);

        /** @see ImageRecordsMigration::run() */
        add_action(
            ImageRecordsMigration::CRON_HOOK,
            fn() => $this->getContainer()->get(ImageRecordsMigration::class)->run()
        );

        /** @see ExpiredCache::run() */
        add_action(ExpiredCache::CRON_HOOK, fn() => $this->getContainer()->get(ExpiredCache::class)->run());
        // Saving the settings reschedules it at the Delete expired cache frequency
        add_action(
            'update_option_jch-optimize_settings',
            fn() => $this->getContainer()->get(ExpiredCache::class)->reSchedule(
                $this->getContainer()->getNewInstance(SettingsRegistry::class)
            )
        );

        // The admin bar's menu, with the Mode Switcher, in both editions as Joomla's module is
        $this->getContainer()->get(ModeSwitcherMenu::class)->register();

        if ((new \JchOptimize\WordPress\Service\Edition())->isPro()) {
            $this->loadProUpdater();
            // Content changes are saved from the admin, the REST API, XML-RPC, WP-Cron and WP-CLI
            $this->getContainer()->get(CachePurge::class)->register();
            // Other systems delete cached pages through the REST API
            $this->getContainer()->get(RestApi::class)->register();
            // Only the capture cache, which the web server serves, needs to know the user logged in
            add_action('wp_login', [$this, 'onLogin']);

            if ($this->params->get(Settings::CACHE_PLATFORM, '0')) {
                add_filter('jch_optimize_get_page_cache_id', [$this, 'getPageCacheHash'], 10, 2);
            }

            $reCacheModel = $this->getContainer()->get(ReCache::class);
            /** @see ReCache::reCache() */
            add_action(ReCache::RECACHE_CRON_HOOK, [$reCacheModel, 'reCache']);
            /** @see ScheduledImageOptimization::run() */
            add_action(
                ScheduledImageOptimization::CRON_HOOK,
                [$this->getContainer()->get(ScheduledImageOptimization::class), 'run']
            );
            /** @see PageExperience::run() */
            add_action(
                PageExperience::CRON_HOOK,
                fn() => $this->getContainer()->get(PageExperience::class)->run()
            );
            add_action('update_option_jch-optimize_settings', [$this, 'respondToOptionUpdates']);
        }
    }

    /**
     * The settings page posts only its own fields to options.php, and WordPress saves them as the whole option. The
     * run panel's enrollment and keys (Settings::siteOwned()) aren't among them, so a save that leaves them out keeps
     * the site's own. One that sets them, as the run panel does, saves what it sets.
     */
    public static function keepSiteOwnedSettings(mixed $value, mixed $oldValue): mixed
    {
        if (!is_array($value) || !is_array($oldValue)) {
            return $value;
        }

        foreach (Settings::siteOwned() as $setting) {
            if (!array_key_exists($setting->value, $value) && array_key_exists($setting->value, $oldValue)) {
                $value[$setting->value] = $oldValue[$setting->value];
            }
        }

        return $value;
    }

    /**
     * Page experience beacons are answered here, as soon as the plugin loads, and the request ends,
     * so a beacon never loads the theme or the rest of WordPress's request handling.
     */
    private function servePageExperienceBeacon(): void
    {
        if (
            is_admin()
            || !$this->getContainer()->has(PageExperience::class)
            || !BeaconEndpoint::isBeaconRequest($this->getContainer()->get(Input::class))
        ) {
            return;
        }

        $this->getContainer()->get(PageExperience::class)->serveBeacon();

        exit;
    }

    /**
     * The combined files delivered with PHP are answered here, as soon as the plugin loads, and the request ends, so
     * it never loads the theme or the plugins after this one. A file stays available after switching back to static
     * files, since cached pages may still link to it.
     */
    private function serveCombinedFile(): void
    {
        if (
            !is_admin()
            && CombinedFileEndpoint::serve(
                is_string($_SERVER['REQUEST_URI'] ?? null) ? $_SERVER['REQUEST_URI'] : '',
                $_GET,
                $this->params->isEnabled(Settings::GZIP)
            )
        ) {
            exit;
        }
    }

    /**
     * The analysis service verifies an enrollment by asking the site for the challenge it issued; only while an
     * enrollment is in flight is there one to answer, otherwise the page loads as usual. Cache plugins must not store
     * the answer, or they would replay an old challenge. Pro only: the free package leaves the endpoint out, though the
     * autoloader's class map still lists it, so class_exists() alone tried to include the missing file on every request.
     */
    private function serveDomainChallenge(): void
    {
        if (
            is_admin()
            || !(new \JchOptimize\WordPress\Service\Edition())->isPro()
            || !class_exists(DomainChallengeEndpoint::class)
            || !DomainChallengeEndpoint::isChallengeRequest($this->getContainer()->get(Input::class))
        ) {
            return;
        }

        if (!defined('DONOTCACHEPAGE')) {
            define('DONOTCACHEPAGE', true);
        }

        $endpoint = new DomainChallengeEndpoint(
            new DomainChallengeStore($this->getContainer()->get(StorageInterface::class))
        );

        if ($endpoint->serve()) {
            exit;
        }
    }

    /**
     * Pages skipped here are neither optimized nor cached, so each is logged for what's switched on. In Development
     * mode no page is optimized, and nothing is logged for that.
     *
     * @param array<string, mixed> $context
     */
    private function logNotOptimized(string $reason, bool $optimizing, bool $caching, array $context = []): void
    {
        try {
            $url = (string)$this->container->get(SystemUriResolverInterface::class)->currentUri();

            if ($optimizing) {
                $this->logger?->debug(
                    OptimizationRequestPolicy::NOT_OPTIMIZED_MESSAGE,
                    ['url' => $url, 'reason' => $reason] + $context
                );
            }

            if ($caching) {
                $this->logger?->debug(
                    PageCachePolicy::NOT_CACHED_MESSAGE,
                    ['url' => $url, 'reason' => "the page isn't optimized for this request: $reason"] + $context
                );
            }
        } catch (Throwable) {
        }
    }

    public function onLogin(): void
    {
        $this->getContainer()->get(UserSessionCookies::class)->loggedIn();
    }

    public function onLogout(): void
    {
        $this->getContainer()->get(UserSessionCookies::class)->loggedOut();
    }

    /**
     * Triggered by the page cache when a visitor posts a form, so their pages are kept out of it for a while
     */
    public function onUserPostForm(): void
    {
        $this->getContainer()->get(UserSessionCookies::class)->userPostedForm();
    }

    /**
     * Triggered by the page cache when Exclude form users is disabled, and by other plugins when what the visitor
     * posted no longer shows on their pages, such as an emptied cart, so they're served from the page cache again
     */
    public function onUserPostFormDeleteCookie(): void
    {
        $this->getContainer()->get(UserSessionCookies::class)->deleteUserPostedFormCookie();
    }

    public function runActivationRoutines(): void
    {
        //Handles activation routines
        register_activation_hook(JCH_PLUGIN_FILE, [$this->installer, 'activate']);

        // An update replaced the plugin folder
        if (!file_exists(JCH_PLUGIN_DIR . 'dir.php')) {
            $this->installer->writeDirFile();
            $this->installer->cleanCacheAfterUpdate();
            $this->installer->schedulePostUpdateTasks();
        }

        if (is_admin()) {
            add_action('admin_init', [$this->installer, 'runPostUpdateTasks']);
        }
    }

    public function respondToOptionUpdates($old): void
    {
        // Either value can be a non-array when the option was missing or emptied.
        $old = is_array($old) ? $old : [];
        $new = get_option('jch-optimize_settings');
        $new = is_array($new) ? $new : [];
        $container = $this->getContainer();

        if ((new \JchOptimize\WordPress\Service\Edition())->isPro()) {
            if ($this->params->get(Settings::RECACHE_FREQUENCY) != '0') {
                /** @see ReCache::reSchedule() */
                $container->get(ReCache::class)->reSchedule();
            }

            // Schedule, reschedule or stop scheduled image optimization from the saved frequency.
            $container->get(ScheduledImageOptimization::class)->reSchedule(
                $container->getNewInstance(SettingsRegistry::class)
            );
            $container->get(PageExperience::class)->reSchedule($container->getNewInstance(SettingsRegistry::class));

            // The Page Experience page relates changes in speed to settings changes.
            $container->get(ActivityLog::class)->recordSettingsSaved($old, $new, get_current_user_id() ?: null);

            $pageCacheSettings = [
                Settings::CACHE_ENABLE,
                Settings::CACHE_PLATFORM,
                Settings::CAPTURE_CACHE_ENABLE,
                Settings::PAGE_CACHE_BROWSER_CACHING,
                Settings::PAGE_CACHE_LIFETIME
            ];

            $updateHtaccess = false;

            foreach ($pageCacheSettings as $pageCacheSetting) {
                // Imported or reset settings can leave a setting out, so it takes its default
                $newValue = $new[$pageCacheSetting->value] ?? null;

                if (($old[$pageCacheSetting->value] ?? null) != $newValue) {
                    if ($newValue === null) {
                        $this->params->remove($pageCacheSetting);
                    } else {
                        $this->params->set($pageCacheSetting, $newValue);
                    }

                    $updateHtaccess = true;
                }
            }

            if ($updateHtaccess) {
                $container->get(CaptureCacheHtaccessManager::class)->update();
            }

            $this->deleteCachedPagesWhenSettingsChangePages($old, $new);
        }
    }

    /**
     * With Capture Cache on, the web server serves a page cached before the save until it is deleted, so a save that
     * changes what the pages hold (core's Settings::changePages()) deletes them.
     *
     * @param array<string, mixed> $old
     * @param array<string, mixed> $new
     */
    public function deleteCachedPagesWhenSettingsChangePages(array $old, array $new): void
    {
        if (!Settings::changePages($old, $new)) {
            return;
        }

        try {
            $this->getContainer()->get(PageCacheInvalidator::class)->deleteAllItems();
        } catch (Throwable $e) {
            // The settings are saved; the expired cache job deletes the old pages later
            $this->logger?->warning('Saving settings: couldn\'t delete the cached pages: {error}', [
                'error' => $e->getMessage(),
                'exception' => $e,
            ]);
        }
    }

    protected function loadProUpdater(): void
    {
        $this->updater->load();
    }

    /**
     * Runs on the init action, where an exception isn't caught and would end the request with a 500: the page is
     * served uncached instead.
     */
    public function initializeCache(): void
    {
        try {
            $this->pageCache->initialize();
            $this->pageCache->outputPageCache();
        } catch (Exception $e) {
            $this->logger?->warning('Page cache is off for this request: it couldn\'t start: {error}', [
                'url' => (string)$this->container->get(SystemUriResolverInterface::class)->currentUri(),
                'error' => $e->getMessage(),
                'exception' => $e,
            ]);
        }
    }

    public function runOptimize(string $html): string
    {
        if (!Helper::validateHtml($html)) {
            $this->logNotOptimized(
                'the response isn\'t an HTML page',
                $this->params->isEnabled(Settings::OPTIMIZE_ENABLE),
                false
            );

            return $html;
        }

        try {
            $this->pageCache->initialize();
            $pageCachePolicy = $this->container->get(PageCachePolicy::class);

            $disableBrowserCaching = $pageCachePolicy->shouldDisableBrowserCaching();

            if ($disableBrowserCaching) {
                $this->setNoCacheHeaders();
            }

            $disableOptimizing = apply_filters('jch_optimize_no_optimize', false);
            $disableLoggedInUsers = (bool)$this->params->get(Settings::DISABLE_LOGGED_IN_USERS, '1');

            //Need to call Utility::isGuest after init has been called
            if ($disableOptimizing) {
                // The filter's result doesn't say which callback returned true, so they're all named
                $this->logNotOptimized(
                    'another plugin switched it off with jch_optimize_no_optimize',
                    $this->params->isEnabled(Settings::OPTIMIZE_ENABLE),
                    $pageCachePolicy->getCachingEnabled(),
                    ['callbacks' => HookCallbacks::names('jch_optimize_no_optimize')]
                );

                return $html;
            }

            // The page cache logs logged-in users itself
            if ($disableLoggedInUsers && !$this->utility->isGuest()) {
                $this->logNotOptimized(
                    'the user is logged in (Disable logged-in users)',
                    $this->params->isEnabled(Settings::OPTIMIZE_ENABLE),
                    false
                );

                return $html;
            }

            if (!$disableBrowserCaching && $pageCachePolicy->getCachingEnabled()) {
                if ($this->params->isEnabled(Settings::PAGE_CACHE_BROWSER_CACHING)) {
                    $this->setBrowserCachingHeaders();
                } else {
                    $this->setNoCacheHeaders();
                }
            }

            // In Development mode the page cache stores the page as the site made it
            $optimizedHtml = $this->params->isEnabled(Settings::OPTIMIZE_ENABLE) ? $this->optimize($html) : $html;

            //required for compatibility with Hide My WP Ghost
            /** @see https://wordpress.org/support/topic/compatibility-with-hide-my-wp-ghost/ */
            /** @var string $optimizedHtml */
            $optimizedHtml = apply_filters('jch_optimize_save_content', $optimizedHtml);
            do_action('jch_optimize_send_headers');

            $httpStatus = (int)http_response_code();

            if ($httpStatus === 200) {
                $this->pageCache->store($optimizedHtml);
            }

            $this->storeLinks($httpStatus);
        } catch (Exception $e) {
            $this->logger->error('Optimizing the page failed, so it was served unoptimized: {error}', [
                'url' => (string)$this->container->get(SystemUriResolverInterface::class)->currentUri(),
                'error' => $e->getMessage(),
                'exception' => $e,
            ]);
            $this->container->get(OptimizationRequestPolicy::class)->markFailed();

            $optimizedHtml = $html;
        }

        return $optimizedHtml;
    }

    /**
     * A page the page cache doesn't store lists the cache items it uses when Cloudflare is to be purged with them
     * (core's PageLinksPolicy). A failure leaves the page as it is.
     */
    private function storeLinks(int $httpStatus): void
    {
        try {
            $this->pageCache->storeLinks($httpStatus);
        } catch (Exception $e) {
            $this->logger?->warning('Couldn\'t list the cache items a page uses: {error}', [
                'error' => $e->getMessage(),
                'exception' => $e,
            ]);
        }
    }

    private function optimize(string $html): string
    {
        gc_collect_cycles();
        $container = ContainerFactory::create();

        // Optimize runs in a container of its own, so a preview's overlay, installed on the plugin's container
        // by jch-optimize.php, must be installed here too: without it a preview is optimized with the site's
        // own settings and without the fold marker.
        if (PreviewOverlay::isActive($this->container)) {
            PreviewOverlay::install(
                $container,
                sanitize_text_field(wp_unslash(PreviewRequest::token() ?? (string)($_GET[PreviewOverlay::QUERY_PARAM] ?? '')))
            );
        }

        $optimizedHtml = $container->get(Optimize::class)->process($html);

        // The page cache lists the cache items the page uses, which the optimization's container collected
        $this->container->get(PageAssets::class)->addAll($container->get(PageAssets::class)->ids());

        // Optimize runs in its own container, so pass a failure on to the page cache's policy.
        if ($container->get(OptimizationRequestPolicy::class)->isBypassed()) {
            $this->container->get(OptimizationRequestPolicy::class)->markFailed();
        }

        return $optimizedHtml;
    }

    private function setBrowserCachingHeaders(): void
    {
        $lifetime = max(0, (int)$this->params->get(Settings::PAGE_CACHE_LIFETIME, '900'));
        header('Cache-Control: public, max-age=' . $lifetime, true);
        header('Expires: ' . gmdate('D, d M Y H:i:s', time() + $lifetime) . ' GMT', true);
    }

    private function setNoCacheHeaders(): void
    {
        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0', true);
        header('Pragma: no-cache', true);
        header('Expires: 0', true);
    }

    public function loadPluginTextDomain(): void
    {
        load_plugin_textdomain('jch-optimize', false, dirname(plugin_basename(JCH_PLUGIN_FILE)) . '/languages');
    }

    /**
     * The header JCH Optimize's page cache sends with a cached page, for Site Health's page cache test, which otherwise
     * reported "Page cache is not detected" for a page served from it by PHP
     *
     * @param array<string, ?callable> $headers
     * @return array<string, ?callable>
     */
    public static function addPageCacheHeader(array $headers): array
    {
        $headers['x-cached-by'] = static fn(mixed $value): bool => is_string($value) && str_starts_with($value, 'JCH Optimize');

        return $headers;
    }

    public function getPageCacheHash(array $parts): array
    {
        if (wp_is_mobile()) {
            $parts[] = '_MOBILE_';
        }

        return $parts;
    }

    public function addMenuToAdminBar(WP_Admin_Bar $admin_bar): void
    {
        if (!current_user_can('manage_options')) {
            return;
        }

        $nodes = $admin_bar->get_nodes();

        if (!isset($nodes['jch-optimize-parent'])) {
            $aArgs = [
                'id'    => 'jch-optimize-parent',
                'title' => __('JCH Optimize', 'jch-optimize')
            ];

            $admin_bar->add_node($aArgs);
        }

        $aArgs = [
            'parent' => 'jch-optimize-parent',
            'id'     => 'jch-optimize-profiler',
            'title'  => __('Profiler', 'jch-optimize'),
        ];

        $admin_bar->add_node($aArgs);
    }
}
