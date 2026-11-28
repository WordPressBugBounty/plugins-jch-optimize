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

namespace JchOptimize\WordPress\Plugin;

use JchOptimize\Core\Output;

use function add_query_arg;
use function defined;
use function get_option;
use function header_remove;
use function headers_sent;
use function home_url;
use function is_string;
use function parse_url;
use function preg_match;
use function str_starts_with;
use function strlen;
use function substr;

use const PHP_URL_PATH;

/**
 * Serves the combined files when they are delivered with PHP, as soon as the plugin loads, so the request never loads
 * the theme or the plugins after this one. WordPress's front controller sends the path to index.php, so the URL needs
 * no rewrite rules of its own; it follows the permalink settings:
 *
 * - pretty permalinks: /jch-optimize/asset/<id>.css
 * - permalinks through index.php (PATHINFO): /index.php/jch-optimize/asset/<id>.css
 * - plain permalinks, where the server may not send unknown paths to WordPress: /?jch_asset=<id>&jch_type=css
 */
class CombinedFileEndpoint
{
    public const PATH = 'jch-optimize/asset/';

    public const ID_VAR = 'jch_asset';

    public const TYPE_VAR = 'jch_type';

    private const ID_PATTERN = '[A-Za-z0-9_-]+';

    private const TYPE_PATTERN = 'css|js';

    public static function url(string $id, string $type): string
    {
        $structure = get_option('permalink_structure');
        $structure = is_string($structure) ? $structure : '';

        if ($structure === '') {
            return add_query_arg([self::ID_VAR => $id, self::TYPE_VAR => $type], home_url('/'));
        }

        $index = preg_match('#^/*index\.php#', $structure) === 1 ? 'index.php/' : '';

        return home_url('/' . $index . self::PATH . $id . '.' . $type);
    }

    /**
     * The id and type of the combined file the request asks for, if it asks for one
     *
     * @param array<array-key, mixed> $query The request's query ($_GET)
     *
     * @return array{string, string}|null
     */
    public static function match(string $requestUri, array $query): ?array
    {
        $id = $query[self::ID_VAR] ?? null;
        $type = $query[self::TYPE_VAR] ?? null;

        if (is_string($id) && is_string($type)) {
            return self::valid($id, $type) ? [$id, $type] : null;
        }

        $path = parse_url($requestUri, PHP_URL_PATH);
        $homePath = parse_url(home_url('/'), PHP_URL_PATH);
        $homePath = is_string($homePath) && $homePath !== '' ? $homePath : '/';

        if (!is_string($path) || !str_starts_with($path, $homePath)) {
            return null;
        }

        $pattern = '#^(?:index\.php/)?' . self::PATH . '(' . self::ID_PATTERN . ')\.(' . self::TYPE_PATTERN . ')$#';

        if (preg_match($pattern, substr($path, strlen($homePath)), $matches) !== 1) {
            return null;
        }

        return [$matches[1], $matches[2]];
    }

    /**
     * Sends the combined file, and returns whether the request asked for one
     *
     * @param array<array-key, mixed> $query
     * @param bool $gzip The GZip JavaScript and CSS setting
     */
    public static function serve(string $requestUri, array $query, bool $gzip): bool
    {
        $file = self::match($requestUri, $query);

        if ($file === null) {
            return false;
        }

        // Page cache plugins would store it without the headers that let browsers and CDNs keep it
        if (!defined('DONOTCACHEPAGE')) {
            define('DONOTCACHEPAGE', true);
        }

        // A cookie stops shared caches such as CDNs keeping the file
        if (!headers_sent()) {
            header_remove('Set-Cookie');
        }

        Output::sendCombinedFile($file[0], $file[1], $gzip);

        return true;
    }

    private static function valid(string $id, string $type): bool
    {
        return preg_match('#^(?:' . self::ID_PATTERN . ')$#', $id) === 1
            && preg_match('#^(?:' . self::TYPE_PATTERN . ')$#', $type) === 1;
    }
}
