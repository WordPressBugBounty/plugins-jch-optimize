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

namespace JchOptimize\Core\Platform;

use JchOptimize\Core\PageCache\CachedPage;
use JchOptimize\Core\Settings\SettingsRegistry;

use function defined;

defined('_JCH_EXEC') or die('Restricted access');

interface CacheInterface
{
    public function cleanThirdPartyPageCache(): void;

    /**
     * Updates a page from the page cache for the current request, such as its form tokens
     */
    public function prepareDataFromCache(?CachedPage $data): ?CachedPage;

    public function outputData(CachedPage $data): void;

    public function isPageCacheEnabled(SettingsRegistry $params, bool $nativeCache = false): bool;

    /**
     * @return non-empty-string
     */
    public function getPageCacheNamespace(): string;

    /**
     * @return non-empty-string
     */
    public function getGlobalCacheNamespace(): string;

    /**
     * @return non-empty-string
     */
    public function getTaggableCacheNamespace(): string;

    public function isCaptureCacheIncompatible(): bool;
}
