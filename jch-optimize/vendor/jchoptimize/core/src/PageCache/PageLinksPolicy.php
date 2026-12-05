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

namespace JchOptimize\Core\PageCache;

use _JchOptimizeVendor\V91\Laminas\Cache\Exception\ExceptionInterface;
use JchOptimize\Core\Cloudflare\CloudflareManager;

use function defined;

defined('_JCH_EXEC') or die('Restricted access');

/**
 * When a page's entry in the taggable cache lists the cache items it uses, which is only when something reads it.
 *
 * The expired cache cleaner reads the lists to delete, with an expired item, the copies of the pages that link to it:
 * - A page the page cache stores always lists them (PageCache::store()): the stored page, and its static file, go
 *   with the items.
 * - A page it doesn't store is listed only for Cloudflare, which is purged by URL, and only when the page cache would
 *   have stored it if it were on (PageCache::storeLinks()). Other page caches, such as LiteSpeed's, are purged whole
 *   when items are deleted, so they need no list.
 * Nothing else is written for a page, however many pages are built.
 */
class PageLinksPolicy
{
    public function __construct(
        private PageCachePolicy $pageCachePolicy,
        private ?CloudflareManager $cloudflare = null
    ) {
    }

    /**
     * @throws ExceptionInterface
     */
    public function shouldListUncachedPage(int $httpStatus): bool
    {
        return $httpStatus === 200
            && $this->cloudflare?->isIntegrated() === true
            && !$this->pageCachePolicy->getCachingEnabled()
            && $this->pageCachePolicy->wouldCacheIfEnabled();
    }
}
