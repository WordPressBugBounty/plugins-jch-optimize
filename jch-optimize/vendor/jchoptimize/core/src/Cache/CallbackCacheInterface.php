<?php

namespace JchOptimize\Core\Cache;

use _JchOptimizeVendor\V91\Laminas\Cache\Storage\StorageInterface;
use JchOptimize\Core\CacheObject;

interface CallbackCacheInterface
{
    public function call(callable $callback, array $args = []): mixed;

    public function generateKey(callable $callback, array $args = []): string;

    public function getStorage(): StorageInterface;

    /**
     * Encode a CacheObject as the shared `asset` wrapper shape, content-addressing
     * its byte-derived payload under a canonical key.
     *
     * @return array<string, mixed>
     */
    public function encodeAsset(CacheObject $object): array;

    /**
     * Decode a previously cached value back into a CacheObject if it carries the
     * `asset` wrapper shape and its canonical content is still available.
     */
    public function decodeAsset(mixed $cached): ?CacheObject;

    /**
     * Store a byte-derived payload once under a content-addressed key (or the
     * supplied explicit key) and return that key.
     *
     * @param array<string, mixed> $sharedMeta
     */
    public function storeCanonicalContent(string $contents, array $sharedMeta = [], ?string $key = null): string;
}
