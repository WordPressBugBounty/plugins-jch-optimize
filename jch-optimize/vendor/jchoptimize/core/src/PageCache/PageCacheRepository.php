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
use _JchOptimizeVendor\V91\Laminas\Cache\Storage\IterableInterface;
use _JchOptimizeVendor\V91\Laminas\Cache\Storage\StorageInterface;
use _JchOptimizeVendor\V91\Laminas\Cache\Storage\TaggableInterface;
use Closure;

use function defined;

defined('_JCH_EXEC') or die('Restricted access');

class PageCacheRepository
{
    private ?Closure $storageResolver = null;

    /**
     * @param callable(string):StorageInterface|null $storageResolver
     */
    public function __construct(
        private StorageInterface $pageCacheStorage,
        private StorageInterface&TaggableInterface&IterableInterface $taggableCache,
        private string $adapter,
        ?callable $storageResolver = null
    ) {
        $this->storageResolver = $storageResolver !== null
            ? Closure::fromCallable($storageResolver)
            : null;
    }

    public function setStorageResolver(callable $storageResolver): void
    {
        $this->storageResolver = Closure::fromCallable($storageResolver);
    }

    /**
     * @param array{body:string, headers:array} $data
     * @param string[] $tags
     * @throws ExceptionInterface
     */
    public function save(string $id, array $data, array $tags): bool
    {
        $this->taggableCache->setItem($id, '<html lang><head><title></title></head><body></body></html>');
        $this->taggableCache->setTags($id, $tags);

        if (empty($this->getTags($id))) {
            return false;
        }

        return $this->pageCacheStorage->setItem($id, $data);
    }

    /**
     * @return array|null
     */
    public function get(string $id)
    {
        /** @var array|null $data */
        $data = $this->pageCacheStorage->getItem($id);

        return $data;
    }

    public function has(string $id): bool
    {
        return $this->pageCacheStorage->hasItem($id);
    }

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
     * @return string[]
     */
    public function getTags(string $id): array
    {
        $tags = $this->taggableCache->getTags($id);

        return is_array($tags) ? $tags : [];
    }

    /**
     * @return iterable<string>
     */
    public function getIterator(): iterable
    {
        return $this->taggableCache->getIterator();
    }

    /**
     * @return array
     */
    public function getMetadata(string $id): array
    {
        /** @var array $metaData */
        $metaData = $this->taggableCache->getMetadata($id);

        if (is_object($metaData) && property_exists($metaData, 'lastModifiedTime')) {
            return ['mtime' => (int)$metaData->lastModifiedTime];
        }

        return is_array($metaData) ? $metaData : [];
    }

    public function getStorage(): StorageInterface
    {
        return $this->pageCacheStorage;
    }

    public function getUrlFromId(string $id): string
    {
        $tags = $this->getTags($id);

        return $tags[1] ?? '';
    }
}
