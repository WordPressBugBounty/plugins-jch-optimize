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
use JchOptimize\Core\Uri\Utils;

use function array_slice;
use function defined;
use function explode;
use function str_contains;
use function str_starts_with;
use function time;
use function usort;

defined('_JCH_EXEC') or die('Restricted access');

class PageCacheItemQuery
{
    private array $filters = [];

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
     * @return list<array{id:string, url:string, device:string, adapter:string, http-request:string, mtime:int}>
     * @throws ExceptionInterface
     */
    public function getItems(?CaptureCacheStore $captureCacheStore = null): array
    {
        $items = [];

        foreach ($this->repository->getIterator() as $cacheItem) {
            $tags = $this->repository->getTags($cacheItem);
            $metaData = $this->repository->getMetadata($cacheItem);

            if (empty($tags) || $tags[0] != 'pagecache') {
                continue;
            }

            $url = $tags[1];
            $mtime = (int)$metaData['mtime'];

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

            $items[] = [
                'id' => $cacheItem,
                'url' => $tags[1],
                'device' => $tags[2],
                'adapter' => $tags[3],
                'http-request' => 'no',
                'mtime' => $mtime
            ];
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
            $item['http-request'] = $captureCacheStore->has(
                Utils::uriFor($item['url']),
                $item['device'] === 'Mobile'
            ) ? 'yes' : 'no';

            if (
                !empty($this->filters['filter_http-request'])
                && $item['http-request'] != $this->filters['filter_http-request']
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
     * @param list<array{id:string, url:string, device:string, adapter:string, http-request:string, mtime:int}> $items
     */
    private function sortItems(array &$items, string $fullOrdering): void
    {
        [$orderBy, $dir] = explode(' ', $fullOrdering);

        usort($items, function ($a, $b) use ($orderBy, $dir) {
            if ($dir == 'ASC') {
                return $a[$orderBy] <=> $b[$orderBy];
            }

            return $b[$orderBy] <=> $a[$orderBy];
        });
    }
}
