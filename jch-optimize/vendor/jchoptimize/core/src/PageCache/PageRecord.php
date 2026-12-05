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

use JchOptimize\Core\Preview\PreviewOverlay;

use function defined;
use function is_string;
use function parse_str;
use function parse_url;

use const PHP_URL_QUERY;

defined('_JCH_EXEC') or die('Restricted access');

/**
 * What the cache records keep about a page (Cache\CacheRecordsInterface): a page the page cache stores
 * (PageCacheRepository::PAGE_CACHE_TAG), or one it doesn't store, listed only so the expired cache cleaner can purge it
 * at Cloudflare with its items (PageCacheRepository::PAGE_LINKS_TAG).
 */
final class PageRecord
{
    /**
     * @param string $kind PageCacheRepository::PAGE_CACHE_TAG or PAGE_LINKS_TAG
     * @param string $device 'Desktop' or 'Mobile'
     * @param string $adapter The short name of the storage the page is in, such as 'Filesystem'
     * @param int $mtime When the page was stored
     * @param bool $captured Whether the capture cache holds it too
     * @param int $size What the page takes in the page cache, in bytes
     * @param int $capturedSize What its static files take, in bytes, when it is captured
     */
    public function __construct(
        public readonly string $id,
        public readonly string $kind,
        public readonly string $url,
        public readonly string $device,
        public readonly string $adapter,
        public readonly int $mtime = 0,
        public readonly bool $captured = false,
        public readonly int $size = 0,
        public readonly int $capturedSize = 0
    ) {
    }

    public function isCachedPage(): bool
    {
        return $this->kind === PageCacheRepository::PAGE_CACHE_TAG;
    }

    public function isMobile(): bool
    {
        return $this->device === 'Mobile';
    }

    /**
     * An optimization run caches its previews (PreviewOverlay::QUERY_PARAM) like any page, so it measures them as
     * visitors would get them. They are the run's, not the site's pages, so the Page Cache list leaves them out; they
     * expire with the cache, and deleting all the cache deletes them too.
     */
    public function isPreview(): bool
    {
        $query = parse_url($this->url, PHP_URL_QUERY);

        if (!is_string($query) || $query === '') {
            return false;
        }

        parse_str($query, $params);

        return isset($params[PreviewOverlay::QUERY_PARAM]);
    }

    public function withCaptured(bool $captured, int $capturedSize = 0): self
    {
        return new self(
            $this->id,
            $this->kind,
            $this->url,
            $this->device,
            $this->adapter,
            $this->mtime,
            $captured,
            $this->size,
            $captured ? $capturedSize : 0
        );
    }

    public function withSize(int $size): self
    {
        return new self(
            $this->id,
            $this->kind,
            $this->url,
            $this->device,
            $this->adapter,
            $this->mtime,
            $this->captured,
            $size,
            $this->capturedSize
        );
    }

    /**
     * The row of the Page Cache list
     */
    public function toItem(): PageCacheItem
    {
        return new PageCacheItem(
            $this->id,
            $this->url,
            $this->device,
            $this->adapter,
            $this->captured ? 'yes' : 'no',
            $this->mtime
        );
    }
}
