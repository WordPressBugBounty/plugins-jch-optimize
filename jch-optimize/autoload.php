<?php

/**
 * JCH Optimize - Performs several front-end optimizations for fast downloads
 *
 * @package   jchoptimize/wordpress-platform
 * @author    Samuel Marshall <samuel@jch-optimize.net>
 * @copyright Copyright (c) 2020 Samuel Marshall / JCH Optimize
 * @license   GNU/GPLv3, or later. See LICENSE file
 *
 * If LICENSE file missing, see <http://www.gnu.org/licenses/>.
 */

use JchOptimize\WordPress\Container\ContainerFactory;

if (! defined('_JCH_EXEC')) {
    define('_JCH_EXEC', 1);
}

// Expose the build data that Service\Version reads. Only built packages have the file.
if (is_file(__DIR__ . '/build-meta.php') && is_array($buildMeta = require __DIR__ . '/build-meta.php')) {
    foreach ($buildMeta as $key => $value) {
        if (is_string($key) && is_string($value)) {
            $_ENV[$key] = $value;
        }
    }
}

require_once __DIR__ . '/vendor/autoload.php';

$scoperAutoload = file_get_contents(__DIR__ . '/vendor/scoper-autoload.php');

if ($scoperAutoload === false
    || !preg_match(
        "/humbug_phpscoper_expose_class\\('([^']+)', '([^']+)'\\)/",
        $scoperAutoload,
        $matches
    )
    || !str_ends_with($matches[2], $matches[1])
) {
    throw new \RuntimeException('Unable to determine the scoped vendor prefix.');
}

$vendorPrefix = rtrim(substr($matches[2], 0, -strlen($matches[1])), '\\');

require_once __DIR__ . '/vendor/scoper-autoload.php';

define($vendorPrefix . '\\JPATH_ROOT', rtrim(ABSPATH, '/\\'));

if (!class_exists('\JchOptimize\Container\ContainerFactory', false)) {
    class_alias(ContainerFactory::class, '\\JchOptimize\\Container\\ContainerFactory');
}
