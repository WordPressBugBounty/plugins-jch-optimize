<?php

/**
 * JCH Optimize - Performs several front-end optimizations for fast downloads
 *
 * @package   jchoptimize/wordpress-platform
 * @author    Samuel Marshall <samuel@jch-optimize.net>
 * @copyright Copyright (c) 2022 Samuel Marshall / JCH Optimize
 * @license   GNU/GPLv3, or later. See LICENSE file
 *
 * If LICENSE file missing, see <http://www.gnu.org/licenses/>.
 */

namespace JchOptimize\WordPress\Platform;


use JchOptimize\Core\PageCache\CachedPage;
use JchOptimize\Core\Settings\Settings;
use JchOptimize\Core\Platform\CacheInterface;
use JchOptimize\Core\Settings\SettingsRegistry;

use function get_current_blog_id;
use function header;
use function is_multisite;

class Cache implements CacheInterface
{
    public function cleanThirdPartyPageCache(): void
    {
        // Not currently used on this platform.
    }

    public function prepareDataFromCache(?CachedPage $data): ?CachedPage
    {
        return $data;
    }

    #[NoReturn]
    public function outputData(CachedPage $data): void
    {
        foreach ($data->headers as $header) {
            header($header->toLine());
        }

        // As the capture cache's .htaccess says it (CaptureCacheHtaccessManager): Site Health detects the page cache by it
        header('X-Cached-By: JCH Optimize v' . (new \JchOptimize\WordPress\Service\Version())->getRelease());

        echo $data->body;

        exit();
    }

    /**
     * @param   SettingsRegistry  $params
     *
     * @return string
     */
    public static function getCacheStorage(SettingsRegistry $params): string
    {
        /** @var string */
        return $params->get(Settings::CACHE_STORAGE_ADAPTER, 'filesystem');
    }


    public function isPageCacheEnabled(SettingsRegistry $params, bool $nativeCache = false): bool
    {
        return (bool)$params->get(Settings::CACHE_ENABLE, '0');
    }

    public function isCaptureCacheIncompatible(): bool
    {
        return is_multisite();
    }

    /**
     * @return non-empty-string
     */
    public function getPageCacheNamespace(): string
    {
        return 'jchoptimizepagecache' . $this->getCurrentSiteId();
    }

    /**
     * @return non-empty-string
     */
    public function getGlobalCacheNamespace(): string
    {
        return 'jchoptimizecache' . $this->getCurrentSiteId();
    }

    /**
     * @return non-empty-string
     */
    public function getTaggableCacheNamespace(): string
    {
        return 'jchoptimizetags' . $this->getCurrentSiteId();
    }

    private function getCurrentSiteId(): string
    {
        if (is_multisite()) {
            return (string) get_current_blog_id();
        }

        return '';
    }
}
