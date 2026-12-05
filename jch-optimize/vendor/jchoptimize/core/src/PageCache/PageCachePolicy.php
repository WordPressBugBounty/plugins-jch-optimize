<?php

/**
 * JCH Optimize - Performs several front-end optimizations for fast downloads
 *
 * @package   jchoptimize/core
 * @author    Samuel Marshall <samuel@jch-optimize.net>
 * @copyright Copyright (c) 2022 Samuel Marshall / JCH Optimize
 * @license   GNU/GPLv3, or later. See LICENSE file
 *
 *  If LICENSE file missing, see <http://www.gnu.org/licenses/>.
 */

namespace JchOptimize\Core\PageCache;

use _JchOptimizeVendor\V91\Joomla\Input\Input;
use _JchOptimizeVendor\V91\Laminas\Cache\Exception\ExceptionInterface;
use _JchOptimizeVendor\V91\Laminas\Cache\Storage\Adapter\AdapterOptions;
use _JchOptimizeVendor\V91\Laminas\Cache\Storage\StorageInterface;
use _JchOptimizeVendor\V91\Psr\Log\LoggerAwareInterface;
use _JchOptimizeVendor\V91\Psr\Log\LoggerAwareTrait;
use JchOptimize\Core\Helper;
use JchOptimize\Core\Cache\ExpiredCacheCleaner;
use JchOptimize\Core\OptimizationRequestPolicy;
use JchOptimize\Core\Platform\CacheInterface;
use JchOptimize\Core\Platform\HooksInterface;
use JchOptimize\Core\Platform\PathsInterface;
use JchOptimize\Core\Platform\UtilityInterface;
use JchOptimize\Core\Preview\PreviewOverlay;
use JchOptimize\Core\Preview\PreviewRequest;
use JchOptimize\Core\Settings\Settings;
use JchOptimize\Core\Settings\SettingsRegistry;
use JchOptimize\Core\Uri\Utils;

use function array_merge;
use function defined;
use function strtolower;

defined('_JCH_EXEC') or die('Restricted access');

class PageCachePolicy implements LoggerAwareInterface
{
    use LoggerAwareTrait;

    /**
     * Logged at debug, with the page's url and the reason, whenever a page isn't served from or stored in the page
     * cache, so the Logs page explains it. Platforms log their own reasons with it too.
     */
    public const NOT_CACHED_MESSAGE = '{url} isn\'t served from or stored in the page cache: {reason}';

    private bool $enabled = true;

    private bool $isCachingSet = false;

    // Caching is set more than once a request, so each reason is logged once
    private ?string $loggedReason = null;

    /**
     * @param StorageInterface<AdapterOptions> $pageCacheStorage
     */
    public function __construct(
        private SettingsRegistry $params,
        private Input $input,
        private StorageInterface $pageCacheStorage,
        private CacheInterface $cacheUtils,
        private HooksInterface $hooks,
        private UtilityInterface $utility,
        private CurrentPageResolver $currentPageResolver,
        private PathsInterface $paths,
        private OptimizationRequestPolicy $optimizationRequestPolicy,
        // Whether this request carries a valid preview token, its overlay installed (PreviewOverlay::isActive())
        private bool $previewActive = false
    ) {
    }

    /**
     * @throws ExceptionInterface
     */
    public function getCachingEnabled(): bool
    {
        if (!$this->isCachingSet) {
            $this->setCaching();
        }

        // Optimization can fail, or the user can log in, after caching was set, while the page renders.
        return $this->enabled
            && $this->utility->isGuest()
            && !$this->optimizationRequestPolicy->isBypassed()
            && !ExpiredCacheCleaner::isRunning($this->pageCacheStorage)
            && !$this->renderedWhileAssetsWereDeleted();
    }

    /**
     * A page that started rendering before expired assets were deleted may link to them, even
     * when it's stored after the run ended
     *
     * @throws ExceptionInterface
     */
    private function renderedWhileAssetsWereDeleted(): bool
    {
        $started = $this->input->server->getFloat('REQUEST_TIME_FLOAT')
            ?: (float)$this->input->server->getInt('REQUEST_TIME');

        return $started > 0 && ExpiredCacheCleaner::deletedAssetsSince($this->pageCacheStorage, $started);
    }

    public function shouldDisableBrowserCaching(): bool
    {
        return !$this->utility->isGuest()
            || $this->input->server->get('REQUEST_METHOD') === 'POST'
            || $this->input->cookie->get(UserSessionCookies::USER_ACTIVITY) === 'user_posted_form';
    }

    public function setCaching(): void
    {
        if (!$this->hooks->onPageCacheSetCaching()) {
            $this->disable('another extension switched it off');

            return;
        }

        if ($this->input->server->get('REQUEST_METHOD') == 'POST') {
            $this->disable('the request is a POST');

            return;
        }

        if ($this->input->cookie->get(UserSessionCookies::USER_ACTIVITY) == 'user_posted_form') {
            $this->disable('the visitor submitted a form (Exclude form users)');

            return;
        }

        $bypassReason = $this->optimizationRequestPolicy->bypassReason();

        if ($bypassReason !== null) {
            $this->disable("the page isn't optimized for this request: $bypassReason");

            return;
        }

        // An AI-assisted optimization run's preview is cached on its own, so a run measures pages the way visitors
        // get them: the cache key holds the URL, preview token included, and the effective settings, so no visitor
        // is ever served a preview. Its own settings decide (the run sends CACHE_ENABLE with every preview),
        // whatever switches the page cache on for visitors. Only a preview this site issued counts: with any other
        // value of the parameter nothing is cached, so arbitrary parameters can't fill the cache.
        // The token as the request came, when PreviewRequest hid it from the site.
        if ((PreviewRequest::token() ?? $this->input->getString(PreviewOverlay::QUERY_PARAM, '')) !== '') {
            if (!$this->previewActive) {
                $this->disable('the preview token isn\'t one this site issued');

                return;
            }

            $this->enabled = $this->params->isEnabled(Settings::CACHE_ENABLE)
                && $this->utility->isGuest()
                && $this->isConfiguredHost()
                && !$this->isExcluded()
                && $this->input->server->get('REQUEST_METHOD') === 'GET';
            $this->isCachingSet = true;

            return;
        }

        // Switched on only for a run's previews: visitors aren't served or stored.
        if ($this->params->isEnabled(Settings::PAGE_CACHE_PREVIEWS_ONLY)) {
            $this->disable();

            return;
        }

        // Not logged: with the page cache off, there's nothing to explain on every request
        if (
            !$this->params->get(Settings::PAGE_CACHE_SELECT, 'jchpagecache')
            || !$this->cacheUtils->isPageCacheEnabled($this->params)
        ) {
            $this->disable();

            return;
        }

        $reason = match (true) {
            !$this->utility->isGuest() => 'the user is logged in',
            !$this->isConfiguredHost() => 'the request isn\'t for the host of the site\'s URL',
            $this->isExcluded() => 'the URL is excluded',
            $this->input->server->get('REQUEST_METHOD') !== 'GET' => 'the request method isn\'t GET',
            default => null,
        };

        if ($reason !== null) {
            $this->disable($reason);

            return;
        }

        $this->enabled = true;
        $this->isCachingSet = true;
    }

    /**
     * Whether the page cache would store this page if it were on: the same conditions as setCaching(), less the
     * switches that turn it on (a preview is never stored for visitors, so it isn't counted). Nothing is logged:
     * PageLinksPolicy asks on pages the page cache doesn't store, where there is nothing to explain.
     */
    public function wouldCacheIfEnabled(): bool
    {
        return $this->hooks->onPageCacheSetCaching()
            && $this->input->server->get('REQUEST_METHOD') === 'GET'
            && $this->input->cookie->get(UserSessionCookies::USER_ACTIVITY) != 'user_posted_form'
            && !$this->optimizationRequestPolicy->isBypassed()
            && $this->input->getString(PreviewOverlay::QUERY_PARAM, '') === ''
            && $this->utility->isGuest()
            && $this->isConfiguredHost()
            && !$this->isExcluded();
    }

    /**
     * Requests for any other host would each get their own cache entries. Without a configured URL, the host
     * detected from the request is trusted.
     */
    private function isConfiguredHost(): bool
    {
        $configuredHost = strtolower(Utils::uriFor($this->paths->liveSite())->getHost());

        if ($configuredHost === '') {
            return true;
        }

        return strtolower($this->currentPageResolver->resolve()->getHost()) === $configuredHost;
    }

    /**
     * @param string $reason Why the page isn't served from or stored in the page cache, logged with
     *                       self::NOT_CACHED_MESSAGE
     */
    public function disable(string $reason = ''): void
    {
        $this->enabled = false;
        $this->isCachingSet = true;

        if ($reason !== '' && $reason !== $this->loggedReason) {
            $this->loggedReason = $reason;
            $this->logger?->debug(self::NOT_CACHED_MESSAGE, [
                'url' => (string)$this->currentPageResolver->resolve(),
                'reason' => $reason,
            ]);
        }
    }

    public function isEnabled(): bool
    {
        return $this->enabled;
    }

    /**
     * The platforms' listeners of these hooks set and delete the cookie through UserSessionCookies, so other
     * extensions can trigger the same hooks
     */
    public function handleFormActivity(): void
    {
        if ($this->input->server->get('REQUEST_METHOD') == 'POST') {
            if ($this->params->isEnabled(Settings::PAGE_CACHE_EXCLUDE_FORM_USERS) && !empty($_POST)) {
                $this->hooks->onUserPostForm();
            }

            return;
        }

        if (
            !$this->params->isEnabled(Settings::PAGE_CACHE_EXCLUDE_FORM_USERS)
            && $this->input->cookie->get(UserSessionCookies::USER_ACTIVITY) == 'user_posted_form'
        ) {
            $this->hooks->onUserPostFormDeleteCookie();
        }
    }

    private function isExcluded(): bool
    {
        $cacheExclude = array_merge(['/.'], $this->params->getStringList(Settings::CACHE_EXCLUDE));

        return Helper::findExcludes($cacheExclude, (string)$this->currentPageResolver->resolve());
    }
}
