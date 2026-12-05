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

use JchOptimize\Core\Exception\RuntimeException;
use JchOptimize\Core\Uri\Utils;

use function array_map;
use function defined;
use function time;

defined('_JCH_EXEC') or die('Restricted access');

/**
 * The Page Cache list: a page of it, and how many pages it has, from the cache records
 * (Cache\CacheRecordsInterface::findCachedPages()), which only read the rows shown where they are in the database.
 */
class PageCacheItemQuery
{
    /**
     * @var array<string, string> Values keyed by filter_ and the field
     */
    private array $filters = [];

    /**
     * @var array<string, string> List options: list_fullordering, such as 'mtime ASC', and list_limit
     */
    private array $lists = ['list_fullordering' => 'mtime ASC'];

    public function __construct(private PageCacheRepository $repository)
    {
    }

    public function setFilter(string $key, string $filter): void
    {
        $this->filters[$key] = $filter;
    }

    public function setList(string $key, string $list): void
    {
        $this->lists[$key] = $list;
    }

    /**
     * How many pages the list has with its filters
     *
     * @return int<0, max>
     * @throws RuntimeException When the records can't be read
     */
    public function count(?CaptureCacheStore $captureCacheStore = null): int
    {
        return $this->repository->getRecords()->countCachedPages($this->criteria($captureCacheStore));
    }

    /**
     * A page of the list. Whether the capture cache holds each page shown is checked, and its record corrected when
     * it's wrong, such as after the capture cache's folder was deleted.
     *
     * @param int $limit 0 for all
     * @return list<PageCacheItem>
     * @throws RuntimeException When the records can't be read
     */
    public function getPage(int $offset, int $limit, ?CaptureCacheStore $captureCacheStore = null): array
    {
        $pages = $this->repository->getRecords()->findCachedPages(
            $this->criteria($captureCacheStore),
            $offset,
            $limit
        );

        if ($captureCacheStore !== null) {
            foreach ($pages as $i => $page) {
                $uri = Utils::uriFor($page->url);
                $captured = $captureCacheStore->has($uri, $page->isMobile());

                if ($captured !== $page->captured) {
                    $size = $captured ? $captureCacheStore->size($uri, $page->isMobile()) : 0;
                    $this->repository->markCaptured($page->id, $captured, $size);
                    $pages[$i] = $page->withCaptured($captured, $size);
                }
            }
        }

        return array_map(static fn(PageRecord $page): PageCacheItem => $page->toItem(), $pages);
    }

    /**
     * The first page of the list, of list_limit rows, or all of them
     *
     * @return list<PageCacheItem>
     * @throws RuntimeException When the records can't be read
     */
    public function getItems(?CaptureCacheStore $captureCacheStore = null): array
    {
        return $this->getPage(0, (int)($this->lists['list_limit'] ?? 0), $captureCacheStore);
    }

    private function criteria(?CaptureCacheStore $captureCacheStore): PageListCriteria
    {
        return PageListCriteria::fromFilters(
            $this->filters,
            $this->lists['list_fullordering'],
            $captureCacheStore !== null,
            time()
        );
    }
}
