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

use _JchOptimizeVendor\V91\Laminas\Cache\Exception\ExceptionInterface;
use JchOptimize\Core\Preview\PreviewOverlay;
use JchOptimize\Core\Uri\Utils;

use function array_slice;
use function count;
use function defined;
use function explode;
use function is_string;
use function parse_str;
use function parse_url;
use function str_contains;
use function str_starts_with;
use function time;
use function usort;

use const PHP_URL_QUERY;

defined('_JCH_EXEC') or die('Restricted access');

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
     * @return list<PageCacheItem>
     * @throws ExceptionInterface
     */
    public function getItems(?CaptureCacheStore $captureCacheStore = null): array
    {
        $items = [];

        foreach ($this->repository->getIterator() as $cacheItem) {
            $tags = $this->repository->getTags($cacheItem);
            $metaData = $this->repository->getMetadata($cacheItem);

            if (count($tags) < 4 || $tags[0] != 'pagecache') {
                continue;
            }

            $url = $tags[1];

            if (self::isPreview($url)) {
                continue;
            }

            $mtime = $metaData['mtime'] ?? 0;

            if (!empty($this->filters['filter_time-1']) && time() < $mtime + (int)$this->filters['filter_time-1']) {
                continue;
            }

            if (!empty($this->filters['filter_time-2']) && time() >= $mtime + (int)$this->filters['filter_time-2']) {
                continue;
            }

            if (!empty($this->filters['filter_search']) && !str_contains($url, $this->filters['filter_search'])) {
                continue;
            }

            if (!empty($this->filters['filter_device']) && $tags[2] != $this->filters['filter_device']) {
                continue;
            }

            if (!empty($this->filters['filter_adapter']) && $tags[3] != $this->filters['filter_adapter']) {
                continue;
            }

            $items[] = new PageCacheItem($cacheItem, $tags[1], $tags[2], $tags[3], 'no', $mtime);
        }

        $this->sortItems($items, $this->lists['list_fullordering']);

        if (!empty($this->lists['list_limit'])) {
            $items = array_slice($items, 0, (int)$this->lists['list_limit']);
        }

        if ($captureCacheStore === null) {
            return $items;
        }

        $filteredItems = [];
        foreach ($items as $item) {
            $item = $item->withHttpRequest($captureCacheStore->has(
                Utils::uriFor($item->url),
                $item->device === 'Mobile'
            ) ? 'yes' : 'no');

            if (
                !empty($this->filters['filter_http-request'])
                && $item->httpRequest != $this->filters['filter_http-request']
            ) {
                continue;
            }

            $filteredItems[] = $item;
        }

        if (str_starts_with($this->lists['list_fullordering'], 'http-request')) {
            $this->sortItems($filteredItems, $this->lists['list_fullordering']);
        }

        return $filteredItems;
    }

    /**
     * An optimization run caches its previews (PreviewOverlay::QUERY_PARAM) like any page, so it measures them as
     * visitors would get them. They are the run's, not the site's pages, so the list leaves them out; they expire
     * with the cache, and deleting all the cache deletes them too.
     */
    private static function isPreview(string $url): bool
    {
        $query = parse_url($url, PHP_URL_QUERY);

        if (!is_string($query) || $query === '') {
            return false;
        }

        parse_str($query, $params);

        return isset($params[PreviewOverlay::QUERY_PARAM]);
    }

    /**
     * @param list<PageCacheItem> $items
     */
    private function sortItems(array &$items, string $fullOrdering): void
    {
        [$orderBy, $dir] = explode(' ', $fullOrdering) + [1 => 'ASC'];

        usort($items, function (PageCacheItem $a, PageCacheItem $b) use ($orderBy, $dir): int {
            if ($dir == 'ASC') {
                return $a->orderingValue($orderBy) <=> $b->orderingValue($orderBy);
            }

            return $b->orderingValue($orderBy) <=> $a->orderingValue($orderBy);
        });
    }
}
