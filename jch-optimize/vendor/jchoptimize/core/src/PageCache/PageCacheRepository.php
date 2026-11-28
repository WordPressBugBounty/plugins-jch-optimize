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
use _JchOptimizeVendor\V91\Laminas\Cache\Storage\IterableInterface;
use _JchOptimizeVendor\V91\Laminas\Cache\Storage\MetadataCapableInterface;
use _JchOptimizeVendor\V91\Laminas\Cache\Storage\StorageInterface;
use _JchOptimizeVendor\V91\Laminas\Cache\Storage\TaggableInterface;
use Closure;
use JchOptimize\Core\TypeCast;

use function defined;
use function is_string;

defined('_JCH_EXEC') or die('Restricted access');

class PageCacheRepository
{
    /**
     * @var (Closure(string): StorageInterface<AdapterOptions>)|null
     */
    private ?Closure $storageResolver = null;

    /**
     * @param StorageInterface<AdapterOptions> $pageCacheStorage
     * @param StorageInterface<AdapterOptions>&TaggableInterface&IterableInterface<array-key, string> $taggableCache
     * @param (callable(string): StorageInterface<AdapterOptions>)|null $storageResolver
     */
    public function __construct(
        private StorageInterface $pageCacheStorage,
        private StorageInterface&TaggableInterface&IterableInterface $taggableCache,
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
     * @param non-empty-string $id
     * @param list<string> $tags
     * @throws ExceptionInterface
     */
    public function save(string $id, CachedPage $page, array $tags): bool
    {
        $this->taggableCache->setItem($id, '<html lang><head><title></title></head><body></body></html>');
        $this->taggableCache->setTags($id, $tags);

        if (empty($this->getTags($id))) {
            return false;
        }

        return $this->pageCacheStorage->setItem($id, $page->toArray());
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
     * @param non-empty-string $id
     */
    public function delete(string $id): bool
    {
        $result = 1;
        $tags = $this->getTags($id);

        if (!empty($tags) && isset($tags[3]) && $tags[3] != $this->adapter && $this->storageResolver !== null) {
            $storage = ($this->storageResolver)($tags[3]);
            $storage->removeItem($id);
            $result &= (int)!$storage->hasItem($id);
        } else {
            $this->pageCacheStorage->removeItem($id);
            $result &= (int)!$this->pageCacheStorage->hasItem($id);
        }

        if ($result) {
            $this->taggableCache->removeItem($id);
        }

        return (bool)$result;
    }

    /**
     * @param non-empty-string $id
     *
     * @return list<string>
     */
    public function getTags(string $id): array
    {
        $tags = $this->taggableCache->getTags($id);

        return TypeCast::toStringList($tags);
    }

    /**
     * The ids of the items in the taggable cache
     *
     * @return iterable<non-empty-string>
     */
    public function getIterator(): iterable
    {
        foreach ($this->taggableCache->getIterator() as $id) {
            if (is_string($id) && $id !== '') {
                yield $id;
            }
        }
    }

    /**
     * @param non-empty-string $id
     *
     * @return array{mtime?: int}
     */
    public function getMetadata(string $id): array
    {
        $metaData = $this->taggableCache instanceof MetadataCapableInterface
            ? $this->taggableCache->getMetadata($id)
            : null;

        if (isset($metaData->lastModifiedTime)) {
            return ['mtime' => TypeCast::toInt($metaData->lastModifiedTime)];
        }

        return [];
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
        if ($id === '') {
            return '';
        }

        $tags = $this->getTags($id);

        return $tags[1] ?? '';
    }
}
