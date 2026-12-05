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

use JchOptimize\Core\PageCache\CurrentPageResolver;

use function array_filter;
use function array_flip;
use function array_intersect_key;
use function array_key_exists;
use function array_values;
use function explode;
use function implode;
use function in_array;
use function is_string;
use function urldecode;

defined('_JCH_EXEC') or die('Restricted access');

/**
 * Hides the optimization run's own query parameters from the site: the preview token (PreviewOverlay::QUERY_PARAM),
 * a measurement sample's (CurrentPageResolver::SAMPLE_QUERY) and the fresh render's (FRESH_QUERY). Some sites answer
 * a URL with any query string with another page (seenearme.com's home page shows a lighter page for `/?anything`), so
 * every preview the run checked and measured was another page than visitors get. Taken out of `$_GET`, `$_REQUEST`,
 * `QUERY_STRING` and `REQUEST_URI` before the site routes the request, the site builds the page visitors get.
 *
 * JCH Optimize itself still reads the request as it came: the token from token(), and the original `REQUEST_URI` and
 * `QUERY_STRING` from server(), which SystemUriResolver uses. So the page cache keeps a preview under its own URL, a
 * measurement sample is still recognised, and no visitor is ever served a preview. A cache of the site's own (Joomla's
 * Page Cache, a WordPress caching plugin) could store the page under the URL without them, so a platform that hides
 * them also tells the CMS not to cache the page (hidden() is not empty).
 *
 * Called once, as early in the request as the platform can (Joomla: a system plugin of its own, first at the highest
 * priority; WordPress: the plugin's main file). Hiding an arbitrary value is harmless: whether a token is one this site
 * issued is still decided by PreviewOverlay::install().
 */
final class PreviewRequest
{
    /** The analysis service's cache-busting parameter for a fresh render (RunEvaluator::freshRender()). */
    public const FRESH_QUERY = 'jch_fresh';

    /** @var array<string, string>|null The request's REQUEST_URI and QUERY_STRING before they were changed */
    private static ?array $original = null;

    private static ?string $token = null;

    /** @var list<string> */
    private static array $hidden = [];

    /**
     * @return list<string> The parameters hidden: none when the request has none of them
     */
    public static function hide(): array
    {
        if (self::$original !== null) {
            return self::$hidden;
        }

        $names = [PreviewOverlay::QUERY_PARAM, CurrentPageResolver::SAMPLE_QUERY, self::FRESH_QUERY];
        $present = array_values(array_filter($names, static fn(string $name): bool => array_key_exists($name, $_GET)));
        self::$original = array_intersect_key(
            array_filter($_SERVER, 'is_string'),
            array_flip(['REQUEST_URI', 'QUERY_STRING'])
        );

        if ($present === []) {
            return [];
        }

        $token = $_GET[PreviewOverlay::QUERY_PARAM] ?? null;
        self::$token = is_string($token) && $token !== '' ? $token : null;
        self::$hidden = $present;

        foreach ($present as $name) {
            unset($_GET[$name], $_REQUEST[$name]);
        }

        if (is_string($_SERVER['QUERY_STRING'] ?? null)) {
            $_SERVER['QUERY_STRING'] = self::without($_SERVER['QUERY_STRING'], $present);
        }

        if (is_string($_SERVER['REQUEST_URI'] ?? null)) {
            $parts = explode('?', $_SERVER['REQUEST_URI'], 2);
            $query = isset($parts[1]) ? self::without($parts[1], $present) : '';
            $_SERVER['REQUEST_URI'] = $parts[0] . ($query !== '' ? '?' . $query : '');
        }

        return $present;
    }

    /** @return list<string> The parameters hide() took out of the request */
    public static function hidden(): array
    {
        return self::$hidden;
    }

    /** The preview token the request came with, once hide() took it out of the request; null otherwise. */
    public static function token(): ?string
    {
        return self::$token;
    }

    /** The request's REQUEST_URI or QUERY_STRING as it came, once hide() changed it; null when it didn't. */
    public static function server(string $key): ?string
    {
        return self::$hidden === [] ? null : (self::$original[$key] ?? null);
    }

    /** For tests: forgets what hide() did. */
    public static function reset(): void
    {
        self::$original = null;
        self::$token = null;
        self::$hidden = [];
    }

    /**
     * The query string without the given parameters, each other part kept as it was written.
     *
     * @param list<string> $names
     */
    private static function without(string $query, array $names): string
    {
        $parts = $query === '' ? [] : explode('&', $query);

        return implode('&', array_values(array_filter(
            $parts,
            static fn(string $part): bool => !in_array(urldecode(explode('=', $part, 2)[0]), $names, true)
        )));
    }
}
