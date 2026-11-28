<?php

/**
 * JCH Optimize - Performs several front-end optimizations for fast downloads
 *
 * @package   jchoptimize/wordpress-platform
 * @author    Samuel Marshall <samuel@jch-optimize.net>
 * @copyright Copyright (c) 2026 Samuel Marshall / JCH Optimize
 * @license   GNU/GPLv3, or later. See LICENSE file
 *
 * If LICENSE file missing, see <http://www.gnu.org/licenses/>.
 */

namespace JchOptimize\WordPress\Model;

use function array_keys;
use function array_merge;
use function array_unique;
use function array_values;
use function defined;
use function get_option;
use function get_site_option;
use function in_array;
use function is_array;
use function is_file;
use function is_multisite;

/**
 * Other page caches active on the site: a page caching plugin, or a page cache drop-in (advanced-cache.php, which
 * WordPress loads before any plugin when WP_CACHE is on and which JCH Optimize doesn't use). Two page caches serve
 * each other's pages, so a page optimized by JCH Optimize can be cached before it is, or served stale after its
 * settings change. The dashboard says so (NotificationIcons).
 */
class OtherPageCaches
{
    /** Page caching plugins, by their main file, with the names they are known by */
    public const PLUGINS = [
        'wp-rocket/wp-rocket.php'                             => 'WP Rocket',
        'w3-total-cache/w3-total-cache.php'                   => 'W3 Total Cache',
        'wp-super-cache/wp-cache.php'                         => 'WP Super Cache',
        'litespeed-cache/litespeed-cache.php'                 => 'LiteSpeed Cache',
        'wp-fastest-cache/wpFastestCache.php'                 => 'WP Fastest Cache',
        'cache-enabler/cache-enabler.php'                     => 'Cache Enabler',
        'comet-cache/comet-cache.php'                         => 'Comet Cache',
        'hummingbird-performance/wp-hummingbird.php'          => 'Hummingbird',
        'sg-cachepress/sg-cachepress.php'                     => 'Speed Optimizer (SiteGround)',
        'breeze/breeze.php'                                   => 'Breeze',
        'swift-performance-lite/performance.php'              => 'Swift Performance Lite',
        'swift-performance/performance.php'                   => 'Swift Performance',
        'wp-optimize/wp-optimize.php'                         => 'WP-Optimize',
        'nitropack/main.php'                                  => 'NitroPack',
        'flying-press/flying-press.php'                       => 'FlyingPress',
        'powered-cache/powered-cache.php'                     => 'Powered Cache',
        'cache-control/cache-control.php'                     => 'Cache Control',
        'simple-cache/simple-cache.php'                       => 'Simple Cache',
        'wp-cloudflare-page-cache/wp-cloudflare-super-page-cache.php' => 'Super Page Cache',
    ];

    /**
     * @param ?\Closure(): list<string> $activePlugins The active plugins' main files; WordPress's by default
     * @param ?\Closure(): bool $dropIn Whether a page cache drop-in is loaded; WordPress's by default
     */
    public function __construct(private ?\Closure $activePlugins = null, private ?\Closure $dropIn = null)
    {
    }

    /**
     * @return list<string> The names of the other page caches, empty when there are none
     */
    public function names(): array
    {
        $active = $this->activePlugins !== null ? ($this->activePlugins)() : self::wordpressActivePlugins();
        $names = [];

        foreach (self::PLUGINS as $file => $name) {
            if (in_array($file, $active, true)) {
                $names[] = $name;
            }
        }

        $dropIn = $this->dropIn !== null ? ($this->dropIn)() : self::wordpressDropIn();

        // A plugin's own drop-in is that plugin, already named
        if ($dropIn && $names === []) {
            $names[] = 'advanced-cache.php';
        }

        return $names;
    }

    /** @return list<string> */
    private static function wordpressActivePlugins(): array
    {
        $active = get_option('active_plugins', []);
        $active = is_array($active) ? array_values($active) : [];

        if (is_multisite()) {
            $network = get_site_option('active_sitewide_plugins', []);
            $active = array_merge($active, is_array($network) ? array_keys($network) : []);
        }

        return array_values(array_unique($active));
    }

    private static function wordpressDropIn(): bool
    {
        return defined('WP_CACHE') && WP_CACHE && defined('WP_CONTENT_DIR') && is_file(WP_CONTENT_DIR . '/advanced-cache.php');
    }
}
