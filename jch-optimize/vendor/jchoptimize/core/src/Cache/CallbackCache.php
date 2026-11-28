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

use _JchOptimizeVendor\V91\Laminas\Cache\Pattern\CallbackCache as LaminasCallbackCache;
use _JchOptimizeVendor\V91\Laminas\Cache\Pattern\PatternOptions;
use _JchOptimizeVendor\V91\Laminas\Cache\Storage\Adapter\AdapterOptions;
use _JchOptimizeVendor\V91\Laminas\Cache\Storage\StorageInterface;
use JchOptimize\Core\CacheObject;

use function array_key_exists;
use function hash;
use function is_array;
use function is_string;
use function str_starts_with;

final class CallbackCache implements CallbackCacheInterface
{
    public const CANONICAL_PREFIX = '__jch_content_';

    private LaminasCallbackCache $cache;

    /**
     * @param StorageInterface<AdapterOptions> $storage
     */
    public function __construct(private StorageInterface $storage, ?PatternOptions $options = null)
    {
        $this->cache = new LaminasCallbackCache($storage, $options ?? new PatternOptions(['cache_output' => false]));
    }

    /**
     * @param array<array-key, mixed> $args Arguments for the callback
     */
    public function call(callable $callback, array $args = []): mixed
    {
        $key = $this->generateKey($callback, $args);
        $success = false;
        $cached = $this->storage->getItem($key, $success);

        if ($success) {
            $resolved = false;
            $result = $this->resolve($cached, $resolved);

            if ($resolved) {
                return $result;
            }
        }

        $result = $callback(...$args);

        if ($result instanceof CacheObject) {
            $this->storage->setItem($key, $this->encodeAsset($result));
        } else {
            $this->storage->setItem($key, [$result]);
        }

        return $result;
    }

    /**
     * @param array<array-key, mixed> $args Arguments for the callback
     * @return non-empty-string
     */
    public function generateKey(callable $callback, array $args = []): string
    {
        return $this->cache->generateKey($callback, $args);
    }

    /**
     * @return StorageInterface<AdapterOptions>
     */
    public function getStorage(): StorageInterface
    {
        return $this->storage;
    }

    public function encodeAsset(CacheObject $object): array
    {
        return ['asset' => $object->toCacheRepresentation(
            fn(string $contents, array $sharedMeta): string => $this->storeCanonicalContent($contents, $sharedMeta)
        )];
    }

    public function decodeAsset(mixed $cached): ?CacheObject
    {
        if (!is_array($cached) || !isset($cached['asset']) || !is_array($cached['asset'])) {
            return null;
        }

        try {
            return CacheObject::fromCacheRepresentation(
                $cached['asset'],
                fn(string $contentId): array => $this->getCanonicalContent($contentId)
            );
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * @param array<string, mixed> $sharedMeta
     * @param non-empty-string|null $key
     * @return non-empty-string
     */
    public function storeCanonicalContent(string $contents, array $sharedMeta = [], ?string $key = null): string
    {
        $canonicalKey = $key ?? self::CANONICAL_PREFIX . hash('sha256', $contents);

        if (!$this->storage->hasItem($canonicalKey)) {
            $this->storage->setItem($canonicalKey, ['content' => $contents] + $sharedMeta);
        }

        return $canonicalKey;
    }

    /**
     * @return array<array-key, mixed>
     * @throws \RuntimeException if the canonical content is missing
     */
    private function getCanonicalContent(string $canonicalKey): array
    {
        if ($canonicalKey === '') {
            throw new \RuntimeException('Canonical cache content is missing');
        }

        $success = false;
        $content = $this->storage->getItem($canonicalKey, $success);

        if (!$success || !is_array($content) || !is_string($content['content'] ?? null)) {
            throw new \RuntimeException('Canonical cache content is missing');
        }

        $this->storage->touchItem($canonicalKey);

        $bundle = $content;
        $bundle['contents'] = $bundle['content'];
        unset($bundle['content']);

        return $bundle;
    }

    private function resolve(mixed $cached, bool &$resolved): mixed
    {
        $asset = $this->decodeAsset($cached);

        if ($asset instanceof CacheObject) {
            $resolved = true;

            return $asset;
        }

        if (is_array($cached) && array_key_exists(0, $cached)) {
            $resolved = true;

            return $cached[0];
        }

        return null;
    }

    public static function isCanonicalKey(string $key): bool
    {
        return str_starts_with($key, self::CANONICAL_PREFIX);
    }

    /**
     * @param array<string, bool> $references
     */
    public static function collectContentReferences(mixed $value, array &$references): void
    {
        if (!is_array($value)) {
            return;
        }

        if (isset($value['asset']) && is_array($value['asset'])) {
            self::collectRepresentationReferences($value['asset'], $references);
        }
    }

    /**
     * @param array<array-key, mixed> $representation
     * @param array<string, bool> $references
     */
    private static function collectRepresentationReferences(array $representation, array &$references): void
    {
        if (isset($representation['contentId']) && is_string($representation['contentId'])) {
            $references[$representation['contentId']] = true;
        }

        if (isset($representation['importedContents']) && is_array($representation['importedContents'])) {
            self::collectRepresentationReferences($representation['importedContents'], $references);
        }
    }
}
