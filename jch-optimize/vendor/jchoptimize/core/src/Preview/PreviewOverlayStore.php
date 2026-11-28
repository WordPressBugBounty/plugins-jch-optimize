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

namespace JchOptimize\Core\Preview;

use _JchOptimizeVendor\V91\Laminas\Cache\Storage\Adapter\AdapterOptions;
use _JchOptimizeVendor\V91\Laminas\Cache\Storage\StorageInterface;

use function hash;
use function is_array;
use function is_int;
use function is_string;
use function time;

defined('_JCH_EXEC') or die('Restricted access');

/**
 * Holds the settings overlay a preview token unlocks, so an experimental
 * settings batch can be tried by one token-carrying request without ever
 * touching the site's persisted settings. Backed by whatever cache adapter
 * the site already has configured (`StorageInterface::class` from the
 * container) - a token is a capability in itself, so reusing the shared
 * cache instance is fine, but its own item-level TTL is driven by unrelated
 * cache-lifetime settings (see `Service\Provider\LaminasCache`) and cannot be
 * trusted for this: expiry is therefore tracked in the stored payload and
 * checked here, independent of the adapter's own behaviour. Keys are
 * prefixed and the token is hashed rather than stored as the key verbatim,
 * so this namespace can never collide with ordinary page/asset cache items.
 *
 * Sharing the cache means cleaning the cache would delete every preview, and the cache is cleaned for reasons that
 * have nothing to do with a run: Recache, which every settings save schedules on WordPress, the Clean Cache button,
 * the Mode Switcher, and the save that applies a run's own settings. A run on harmuny (1afd807f, 2026-11-12) ended
 * as page_unstable because a Recache queued by a mode switch cleaned the cache between the baseline's two loads. So
 * the store keeps an index of its keys, and `CacheMaintainer::cleanCache()` takes the live previews out before it
 * clears the storage and puts them back after (`live()`, `restore()`).
 */
final class PreviewOverlayStore
{
    private const KEY_PREFIX = 'jch_preview_overlay_';

    /** The keys stored, each with when it expires: no adapter is asked to list its keys. */
    private const INDEX_KEY = 'jch_preview_overlay_index';

    /**
     * @param StorageInterface<AdapterOptions> $cache
     */
    public function __construct(private readonly StorageInterface $cache)
    {
    }

    /**
     * @param array<string, mixed> $settings Keyed exactly as SettingsRegistry::toArray() would produce.
     */
    public function store(string $token, array $settings, int $ttlSeconds): void
    {
        $key = $this->key($token);
        $expiresAt = time() + $ttlSeconds;

        $this->cache->setItem($key, [
            'expires_at' => $expiresAt,
            'settings'   => $settings,
        ]);
        $this->cache->setItem(self::INDEX_KEY, [$key => $expiresAt] + $this->index());
    }

    /**
     * @return array<array-key, mixed>|null Null when the token is unknown or its overlay has expired.
     */
    public function retrieve(string $token): ?array
    {
        $key = $this->key($token);
        $success = false;
        $payload = $this->cache->getItem($key, $success);

        if (!$success || !is_array($payload) || !isset($payload['expires_at'], $payload['settings'])) {
            return null;
        }

        if ($payload['expires_at'] < time()) {
            $this->cache->removeItem($key);

            return null;
        }

        return is_array($payload['settings']) ? $payload['settings'] : null;
    }

    public function forget(string $token): void
    {
        $key = $this->key($token);
        $this->cache->removeItem($key);

        $index = $this->index();

        if (isset($index[$key])) {
            unset($index[$key]);
            $this->cache->setItem(self::INDEX_KEY, $index);
        }
    }

    /**
     * Every preview stored that hasn't expired, as it is stored, for `restore()`.
     *
     * @return array<non-empty-string, array{expires_at: int, settings: array<array-key, mixed>}> By its key in the cache
     */
    public function live(): array
    {
        $live = [];

        foreach ($this->index() as $key => $expiresAt) {
            $success = false;
            $payload = $this->cache->getItem($key, $success);

            if (
                $success
                && is_array($payload)
                && isset($payload['expires_at'], $payload['settings'])
                && is_int($payload['expires_at'])
                && is_array($payload['settings'])
            ) {
                $live[$key] = ['expires_at' => $payload['expires_at'], 'settings' => $payload['settings']];
            }
        }

        return $live;
    }

    /**
     * Puts back the previews `live()` returned, after the cache was cleaned.
     *
     * @param array<non-empty-string, array{expires_at: int, settings: array<array-key, mixed>}> $live
     */
    public function restore(array $live): void
    {
        if ($live === []) {
            return;
        }

        $index = [];

        foreach ($live as $key => $payload) {
            $this->cache->setItem($key, $payload);
            $index[$key] = $payload['expires_at'];
        }

        // What was stored while the cache was being cleaned is kept too
        $this->cache->setItem(self::INDEX_KEY, $index + $this->index());
    }

    /**
     * @return array<non-empty-string, int> The keys stored that haven't expired, each with when it does
     */
    private function index(): array
    {
        $success = false;
        $index = $this->cache->getItem(self::INDEX_KEY, $success);

        if (!$success || !is_array($index)) {
            return [];
        }

        $now = time();
        $live = [];

        foreach ($index as $key => $expiresAt) {
            if (is_string($key) && $key !== '' && is_int($expiresAt) && $expiresAt >= $now) {
                $live[$key] = $expiresAt;
            }
        }

        return $live;
    }

    /**
     * @return non-empty-string
     */
    private function key(string $token): string
    {
        return self::KEY_PREFIX.hash('sha256', $token);
    }
}
