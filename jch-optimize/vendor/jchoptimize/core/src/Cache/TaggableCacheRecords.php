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

use _JchOptimizeVendor\V91\Laminas\Cache\Exception\ExceptionInterface;
use _JchOptimizeVendor\V91\Laminas\Cache\Storage\Adapter\AdapterOptions;
use _JchOptimizeVendor\V91\Laminas\Cache\Storage\ClearByNamespaceInterface;
use _JchOptimizeVendor\V91\Laminas\Cache\Storage\FlushableInterface;
use _JchOptimizeVendor\V91\Laminas\Cache\Storage\IterableInterface;
use _JchOptimizeVendor\V91\Laminas\Cache\Storage\MetadataCapableInterface;
use _JchOptimizeVendor\V91\Laminas\Cache\Storage\StorageInterface;
use _JchOptimizeVendor\V91\Laminas\Cache\Storage\TaggableInterface;
use _JchOptimizeVendor\V91\Psr\Log\LoggerAwareInterface;
use _JchOptimizeVendor\V91\Psr\Log\LoggerAwareTrait;
use Closure;
use JchOptimize\Core\Exception\RuntimeException;
use JchOptimize\Core\PageCache\PageCacheRepository;
use JchOptimize\Core\PageCache\PageListCriteria;
use JchOptimize\Core\PageCache\PageRecord;
use JchOptimize\Core\TypeCast;
use Throwable;

use function array_flip;
use function array_slice;
use function array_values;
use function count;
use function defined;
use function in_array;
use function is_string;
use function sort;
use function usort;

defined('_JCH_EXEC') or die('Restricted access');

/**
 * The cache records in the taggable cache, which is on the filesystem, for sites whose database isn't MySQL.
 *
 * Each item has an entry of its own, whose age is the item's. Each page has an entry whose tags are
 * [kind, url, device, adapter, captured ('1' or '0'), ...item ids] (ITEM_IDS_OFFSET). Finding anything but a page by
 * its id reads every entry.
 */
final class TaggableCacheRecords implements CacheRecordsInterface, LoggerAwareInterface
{
    use LoggerAwareTrait;

    /**
     * Where the ids of the items a page uses start in its tags
     */
    public const ITEM_IDS_OFFSET = 5;

    private const PAGE_PLACEHOLDER = '<html lang><head><title></title></head><body></body></html>';

    /**
     * @param StorageInterface<AdapterOptions>&TaggableInterface&IterableInterface<array-key, string> $taggableCache
     */
    public function __construct(private StorageInterface&TaggableInterface&IterableInterface $taggableCache)
    {
    }

    public function addItems(array $itemIds): void
    {
        foreach ($itemIds as $itemId) {
            if ($itemId === '') {
                continue;
            }

            try {
                // The entry is written once: its age is the item's (ExpiredCacheCleaner)
                $this->taggableCache->addItem($itemId, 'tag');
            } catch (Throwable $e) {
                $this->logger?->debug('Couldn\'t record the cache item {item}: {error}', [
                    'item' => $itemId,
                    'error' => $e->getMessage(),
                ]);
            }
        }
    }

    public function removeItem(string $itemId): bool
    {
        return $this->remove($itemId);
    }

    public function itemIds(): iterable
    {
        foreach ($this->ids() as $id) {
            if (!$this->isPageEntry($this->tags($id))) {
                yield $id;
            }
        }
    }

    public function savePage(PageRecord $page, array $itemIds): bool
    {
        if ($page->id === '') {
            return false;
        }

        try {
            $this->taggableCache->setItem($page->id, self::PAGE_PLACEHOLDER);
            $this->taggableCache->setTags($page->id, $this->pageTags($page, $itemIds));

            return $this->tags($page->id) !== [];
        } catch (Throwable $e) {
            $this->logger?->warning('Couldn\'t record the cached page {url}: {error}', [
                'url' => $page->url,
                'error' => $e->getMessage(),
            ]);

            return false;
        }
    }

    public function saveLinks(PageRecord $page, array $itemIds): void
    {
        if ($page->id === '') {
            return;
        }

        $tags = $this->pageTags($page, $itemIds);
        $existing = $this->tags($page->id);

        if (($existing[0] ?? null) === PageCacheRepository::PAGE_CACHE_TAG || $existing === $tags) {
            return;
        }

        try {
            $this->taggableCache->setItem($page->id, PageCacheRepository::PAGE_LINKS_TAG);
            $this->taggableCache->setTags($page->id, $tags);
        } catch (Throwable $e) {
            $this->logger?->debug('Couldn\'t list the cache items of {url}: {error}', [
                'url' => $page->url,
                'error' => $e->getMessage(),
            ]);
        }
    }

    public function getPage(string $id): ?PageRecord
    {
        if ($id === '') {
            return null;
        }

        return $this->toPage($id, $this->tags($id));
    }

    public function removePage(string $id): bool
    {
        return $this->remove($id);
    }

    public function pageItemIds(string $pageId): array
    {
        $tags = $this->tags($pageId);

        if (!$this->isPageEntry($tags)) {
            return [];
        }

        $ids = array_values(array_slice($tags, self::ITEM_IDS_OFFSET));
        sort($ids);

        return $ids;
    }

    public function setCaptured(string $id, bool $captured, int $size = 0): void
    {
        if ($id === '') {
            return;
        }

        $tags = $this->tags($id);

        if (!$this->isPageEntry($tags) || ($tags[4] ?? '0') === ($captured ? '1' : '0')) {
            return;
        }

        $tags[4] = $captured ? '1' : '0';

        try {
            $this->taggableCache->setTags($id, $tags);
        } catch (Throwable) {
        }
    }

    /**
     * The entries keep no sizes: the page cache's files are counted instead
     */
    public function cachedPagesSize(): ?CacheSize
    {
        return null;
    }

    public function cachedPages(): iterable
    {
        foreach ($this->ids() as $id) {
            $page = $this->toPage($id, $this->tags($id));

            if ($page?->isCachedPage()) {
                yield $page;
            }
        }
    }

    public function cachedPagesAt(array $urls): array
    {
        $urls = array_flip($urls);
        $pages = [];

        foreach ($this->cachedPages() as $page) {
            if (isset($urls[$page->url])) {
                $pages[] = $page;
            }
        }

        return $pages;
    }

    public function findCachedPages(PageListCriteria $criteria, int $offset, int $limit): array
    {
        $pages = $this->matching($criteria);
        usort($pages, $criteria->compare(...));

        return array_values(array_slice($pages, $offset, $limit > 0 ? $limit : null));
    }

    public function countCachedPages(PageListCriteria $criteria): int
    {
        return count($this->matching($criteria));
    }

    public function findExpired(int $itemsBefore, int $pagesBefore, Closure $timeIsUp): ExpiredRecords
    {
        $expiredPages = [];
        $expiredItems = [];
        /** @var array<string, list<PageRecord>> $pagesByItem */
        $pagesByItem = [];

        foreach ($this->ids() as $id) {
            if ($timeIsUp()) {
                return new ExpiredRecords($expiredPages, $expiredItems, [], false);
            }

            $mtime = $this->mtime($id);

            if ($mtime === 0) {
                continue;
            }

            $tags = $this->tags($id);

            if ($this->isPageEntry($tags)) {
                $page = $this->toPage($id, $tags, $mtime);

                if ($page === null) {
                    continue;
                }

                // Listed with its items too: when it can't be deleted, its items are kept
                if ($page->isCachedPage() && $mtime < $pagesBefore) {
                    $expiredPages[] = $page;
                }

                foreach (array_slice($tags, self::ITEM_IDS_OFFSET) as $itemId) {
                    $pagesByItem[$itemId][] = $page;
                }

                continue;
            }

            // Every other entry is an item
            if ($mtime < $itemsBefore) {
                $expiredItems[] = $id;
            }
        }

        $pagesOfExpiredItems = [];

        foreach ($expiredItems as $itemId) {
            $pagesOfExpiredItems[$itemId] = $pagesByItem[$itemId] ?? [];
        }

        return new ExpiredRecords($expiredPages, $expiredItems, $pagesOfExpiredItems);
    }

    public function clear(): bool
    {
        try {
            $namespace = $this->taggableCache->getOptions()->getNamespace();

            if ($this->taggableCache instanceof ClearByNamespaceInterface && $namespace !== '') {
                return $this->taggableCache->clearByNamespace($namespace);
            }

            if ($this->taggableCache instanceof FlushableInterface) {
                return $this->taggableCache->flush();
            }
        } catch (Throwable $e) {
            $this->logger?->warning('Couldn\'t delete the cache records: {error}', ['error' => $e->getMessage()]);
        }

        return false;
    }

    /**
     * @return list<PageRecord>
     */
    private function matching(PageListCriteria $criteria): array
    {
        $pages = [];

        foreach ($this->cachedPages() as $page) {
            if (!$page->isPreview() && $criteria->matches($page)) {
                $pages[] = $page;
            }
        }

        return $pages;
    }

    /**
     * @param list<string> $itemIds
     * @return list<string>
     */
    private function pageTags(PageRecord $page, array $itemIds): array
    {
        return [$page->kind, $page->url, $page->device, $page->adapter, $page->captured ? '1' : '0', ...$itemIds];
    }

    /**
     * @param list<string> $tags
     */
    private function isPageEntry(array $tags): bool
    {
        return in_array(
            $tags[0] ?? '',
            [PageCacheRepository::PAGE_CACHE_TAG, PageCacheRepository::PAGE_LINKS_TAG],
            true
        );
    }

    /**
     * @param list<string> $tags
     */
    private function toPage(string $id, array $tags, ?int $mtime = null): ?PageRecord
    {
        if (!$this->isPageEntry($tags) || count($tags) < self::ITEM_IDS_OFFSET) {
            return null;
        }

        return new PageRecord(
            $id,
            $tags[0],
            $tags[1],
            $tags[2],
            $tags[3],
            $mtime ?? $this->mtime($id),
            $tags[4] === '1'
        );
    }

    /**
     * @return iterable<non-empty-string>
     */
    private function ids(): iterable
    {
        try {
            foreach ($this->taggableCache->getIterator() as $id) {
                if (is_string($id) && $id !== '') {
                    yield $id;
                }
            }
        } catch (ExceptionInterface $e) {
            throw new RuntimeException('Couldn\'t read the cache records: ' . $e->getMessage(), 0, $e);
        }
    }

    /**
     * @return list<string>
     */
    private function tags(string $id): array
    {
        if ($id === '') {
            return [];
        }

        try {
            return TypeCast::toStringList($this->taggableCache->getTags($id));
        } catch (Throwable) {
            // A file removed or unreadable mid-read fails Laminas' assert() when zend.assertions is on
            return [];
        }
    }

    private function mtime(string $id): int
    {
        if ($id === '') {
            return 0;
        }

        try {
            $metaData = $this->taggableCache instanceof MetadataCapableInterface
                ? $this->taggableCache->getMetadata($id)
                : null;
        } catch (Throwable) {
            return 0;
        }

        return isset($metaData->lastModifiedTime) ? TypeCast::toInt($metaData->lastModifiedTime) : 0;
    }

    private function remove(string $id): bool
    {
        if ($id === '') {
            return false;
        }

        try {
            $this->taggableCache->removeItem($id);

            return !$this->taggableCache->hasItem($id);
        } catch (Throwable) {
            return false;
        }
    }
}
