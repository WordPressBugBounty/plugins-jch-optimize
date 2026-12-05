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
use _JchOptimizeVendor\V91\Laminas\Cache\Storage\Adapter\AdapterOptions;
use _JchOptimizeVendor\V91\Laminas\Cache\Storage\StorageInterface;
use Closure;
use JchOptimize\Core\Cache\CacheRecordsInterface;
use JchOptimize\Core\Exception\RuntimeException;

use function defined;
use function serialize;
use function strlen;

defined('_JCH_EXEC') or die('Restricted access');

/**
 * The pages the page cache stores, in its storage, and their records (CacheRecordsInterface): the URL, device and
 * adapter of each, and the cache items it uses.
 */
class PageCacheRepository
{
    /**
     * The kind of a page the page cache stores
     */
    public const PAGE_CACHE_TAG = 'pagecache';

    /**
     * The kind of a page it doesn't store, listed only for the expired cache cleaner (PageLinksPolicy)
     */
    public const PAGE_LINKS_TAG = 'pagelinks';

    /**
     * @var (Closure(string): StorageInterface<AdapterOptions>)|null
     */
    private ?Closure $storageResolver = null;

    /**
     * @param StorageInterface<AdapterOptions> $pageCacheStorage
     * @param (callable(string): StorageInterface<AdapterOptions>)|null $storageResolver
     */
    public function __construct(
        private StorageInterface $pageCacheStorage,
        private CacheRecordsInterface $records,
        private string $adapter,
        ?callable $storageResolver = null
    ) {
        $this->storageResolver = $storageResolver !== null ? $storageResolver(...) : null;
    }

    public function getAdapterName(): string
    {
        return $this->adapter;
    }

    /**
     * @param callable(string): StorageInterface<AdapterOptions> $storageResolver
     */
    public function setStorageResolver(callable $storageResolver): void
    {
        $this->storageResolver = $storageResolver(...);
    }

    /**
     * Stores the page once it is recorded with the items it uses: a page without a record couldn't be deleted with
     * them, or by its URL
     *
     * @param list<string> $itemIds
     * @throws ExceptionInterface
     */
    public function save(PageRecord $record, CachedPage $page, array $itemIds): bool
    {
        $data = $page->toArray();
        // The storage serializes the page: its length is what the page takes there, for the dashboard's cache size
        $record = $record->withSize(strlen(serialize($data)));

        if ($record->id === '' || !$this->records->savePage($record, $itemIds)) {
            return false;
        }

        return $this->pageCacheStorage->setItem($record->id, $data);
    }

    /**
     * Lists the cache items a page the page cache doesn't store uses, under the id the page cache would store it with
     * (CacheRecordsInterface::saveLinks())
     *
     * @param list<string> $itemIds
     */
    public function saveLinks(PageRecord $record, array $itemIds): void
    {
        $this->records->saveLinks($record, $itemIds);
    }

    /**
     * @param non-empty-string $id
     */
    public function get(string $id): ?CachedPage
    {
        return CachedPage::fromArray($this->pageCacheStorage->getItem($id));
    }

    /**
     * @param non-empty-string $id
     */
    public function has(string $id): bool
    {
        return $this->pageCacheStorage->hasItem($id);
    }

    /**
     * Deletes the page from its storage, which may be another adapter than the current one, and then its record
     *
     * @param non-empty-string $id
     */
    public function delete(string $id): bool
    {
        try {
            $record = $this->records->getPage($id);
        } catch (RuntimeException) {
            return false;
        }

        $storage = $this->pageCacheStorage;

        if ($record !== null && $record->adapter !== $this->adapter && $this->storageResolver !== null) {
            $storage = ($this->storageResolver)($record->adapter);
        }

        $storage->removeItem($id);

        if ($storage->hasItem($id)) {
            return false;
        }

        return $this->records->removePage($id);
    }

    /**
     * @throws RuntimeException When the records can't be read
     */
    public function getPage(string $id): ?PageRecord
    {
        return $this->records->getPage($id);
    }

    /**
     * Every page the page cache stores
     *
     * @return iterable<PageRecord>
     * @throws RuntimeException When the records can't be read
     */
    public function cachedPages(): iterable
    {
        return $this->records->cachedPages();
    }

    /**
     * @param int $size What the page's static files take, in bytes, when it is captured
     */
    public function markCaptured(string $id, bool $captured, int $size = 0): void
    {
        $this->records->setCaptured($id, $captured, $size);
    }

    public function getRecords(): CacheRecordsInterface
    {
        return $this->records;
    }

    /**
     * @return StorageInterface<AdapterOptions>
     */
    public function getStorage(): StorageInterface
    {
        return $this->pageCacheStorage;
    }

    public function getUrlFromId(string $id): string
    {
        try {
            return $this->records->getPage($id)->url ?? '';
        } catch (RuntimeException) {
            return '';
        }
    }
}
