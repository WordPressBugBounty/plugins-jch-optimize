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

namespace JchOptimize\Core\Cache;

use Closure;
use JchOptimize\Core\Exception\RuntimeException;
use JchOptimize\Core\PageCache\PageListCriteria;
use JchOptimize\Core\PageCache\PageRecord;

use function defined;

defined('_JCH_EXEC') or die('Restricted access');

/**
 * The records of the cache: the cache items and when each was first used, the pages, and which items each page uses.
 *
 * The expired cache cleaner deletes, with an expired item, the pages that use it; a content change deletes the pages
 * at its URLs; the Page Cache list pages through the pages. On MySQL they are tables (DatabaseCacheRecords), so each
 * of those is a query. Other databases keep them in the taggable cache (TaggableCacheRecords), which every one of
 * those reads whole: on a site with thousands of cached pages that took longer than a request is allowed.
 *
 * The records are the only place a page's items are kept, so a page whose record isn't written is never stored
 * (savePage()), or it couldn't be deleted with its items or its URL.
 */
interface CacheRecordsInterface
{
    /**
     * Records the items not recorded yet, with the time now: an item expires the cache's lifetime after it was first
     * used. A failure is logged, and the item is recorded the next time it's used.
     *
     * @param list<string> $itemIds
     */
    public function addItems(array $itemIds): void;

    public function removeItem(string $itemId): bool;

    /**
     * Every item recorded
     *
     * @return iterable<non-empty-string>
     * @throws RuntimeException
     */
    public function itemIds(): iterable;

    /**
     * Records a page the page cache stores, with the items it uses, replacing any record under its id
     *
     * @param list<string> $itemIds
     * @return bool False when it couldn't be recorded, so the page mustn't be stored
     */
    public function savePage(PageRecord $page, array $itemIds): bool;

    /**
     * Lists the items a page the page cache doesn't store uses (PageCache\PageLinksPolicy). A page the page cache
     * stored is left as it is: it lists the items already. Nothing is written when the record is the same, so building
     * the page again writes nothing.
     *
     * @param list<string> $itemIds
     */
    public function saveLinks(PageRecord $page, array $itemIds): void;

    /**
     * @throws RuntimeException
     */
    public function getPage(string $id): ?PageRecord;

    public function removePage(string $id): bool;

    /**
     * The items a page uses
     *
     * @return list<string> Sorted
     * @throws RuntimeException
     */
    public function pageItemIds(string $pageId): array;

    /**
     * @param int $size What the page's static files take, in bytes, when it is captured
     */
    public function setCaptured(string $id, bool $captured, int $size = 0): void;

    /**
     * What the cached pages take, in the page cache and as static files, from the sizes recorded with them: the
     * dashboard's cache size reads them here instead of reading every file. Null when the records don't keep sizes
     * (TaggableCacheRecords), and the files are counted instead.
     *
     * @throws RuntimeException
     */
    public function cachedPagesSize(): ?CacheSize;

    /**
     * Every page the page cache stores
     *
     * @return iterable<PageRecord>
     * @throws RuntimeException
     */
    public function cachedPages(): iterable;

    /**
     * The pages the page cache stores at these URLs, on any device
     *
     * @param list<string> $urls
     * @return list<PageRecord>
     * @throws RuntimeException
     */
    public function cachedPagesAt(array $urls): array;

    /**
     * A page of the Page Cache list
     *
     * @return list<PageRecord>
     * @throws RuntimeException
     */
    public function findCachedPages(PageListCriteria $criteria, int $offset, int $limit): array;

    /**
     * @return int<0, max>
     * @throws RuntimeException
     */
    public function countCachedPages(PageListCriteria $criteria): int;

    /**
     * The cached pages stored before $pagesBefore, the items first used before $itemsBefore, and the pages that use
     * those items
     *
     * @param Closure(): bool $timeIsUp Asked while records are read one by one; when it says yes, what was found so
     *                                  far is returned, marked incomplete
     * @throws RuntimeException
     */
    public function findExpired(int $itemsBefore, int $pagesBefore, Closure $timeIsUp): ExpiredRecords;

    /**
     * Deletes every record, when the whole cache is cleaned
     */
    public function clear(): bool;
}
