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

use _JchOptimizeVendor\V91\Laminas\Cache\Storage\Adapter\AdapterOptions;
use _JchOptimizeVendor\V91\Laminas\Cache\Storage\StorageInterface;
use JchOptimize\Core\CacheObject;

interface CallbackCacheInterface
{
    /**
     * @param array<array-key, mixed> $args Arguments for the callback
     */
    public function call(callable $callback, array $args = []): mixed;

    /**
     * @param array<array-key, mixed> $args Arguments for the callback
     * @return non-empty-string
     */
    public function generateKey(callable $callback, array $args = []): string;

    /**
     * @return StorageInterface<AdapterOptions>
     */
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
     * @param non-empty-string|null $key
     * @return non-empty-string
     */
    public function storeCanonicalContent(string $contents, array $sharedMeta = [], ?string $key = null): string;
}
