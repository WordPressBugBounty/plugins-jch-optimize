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

namespace JchOptimize\Core;

use _JchOptimizeVendor\V91\Joomla\Input\Input;
use _JchOptimizeVendor\V91\Laminas\Cache\Exception\ExceptionInterface;
use _JchOptimizeVendor\V91\Laminas\Cache\Storage\StorageInterface;
use _JchOptimizeVendor\V91\Psr\Container\ContainerInterface;
use DateInterval;
use DateTime;
use DateTimeZone;
use JchOptimize\Container\ContainerFactory;
use JchOptimize\Core\Cache\CallbackCacheInterface;

use function apache_request_headers;
use function defined;
use function explode;
use function extension_loaded;
use function function_exists;
use function gzencode;
use function header;
use function http_response_code;
use function in_array;
use function ini_get;
use function is_array;
use function is_null;
use function is_string;
use function preg_match;
use function strtolower;
use function strtotime;
use function trim;

defined('_JCH_EXEC') or die('Restricted access');

class Output
{
    /**
     * The contents of a combined file in the cache
     *
     * @return string|null Null when it isn't in the cache
     */
    public static function getCombinedFileContents(string $id): ?string
    {
        return self::loadCacheObject($id)?->getContents();
    }

    /**
     * The media type each combined file type is served with
     */
    public const CONTENT_TYPES = [
        'css' => 'text/css',
        'js' => 'text/javascript',
    ];

    /**
     * A combined file in the cache
     *
     * @return CacheObject|null Null when it isn't in the cache
     */
    public static function getCombinedFileObject(string $id): ?CacheObject
    {
        return self::loadCacheObject($id);
    }

    /**
     * Whether the browser's copy of a combined file is current, from its If-Modified-Since and If-None-Match headers
     */
    public static function isNotModified(CacheObject $cacheObj, string $ifModifiedSince, string $ifNoneMatch): bool
    {
        if ($ifNoneMatch !== '') {
            return trim($ifNoneMatch) === $cacheObj->getEtag();
        }

        if ($ifModifiedSince === '') {
            return false;
        }

        $modifiedSince = strtotime($ifModifiedSince);

        return $modifiedSince !== false && $modifiedSince === $cacheObj->getFilemtime();
    }

    /**
     * The headers that let browsers and shared caches keep a combined file for a year, and stop browsers reading it
     * as any other type than the one it is served as
     *
     * @return array<string, string> Header name => value
     */
    public static function cacheHeaders(CacheObject $cacheObj): array
    {
        $dates = self::RFC1123DateAdd($cacheObj->getFilemtime(), '1 year');

        return [
            'Last-Modified' => $dates['filemtime'] . ' GMT',
            'Expires' => $dates['expiry'] . ' GMT',
            'Cache-Control' => 'public, max-age=31536000, immutable',
            'ETag' => $cacheObj->getEtag(),
            'X-Content-Type-Options' => 'nosniff',
        ];
    }

    /**
     * Sends a combined file in the cache to the browser, for a platform whose request handling leaves the response to
     * it (WordPress). Joomla's asset view builds the response with Joomla's application instead.
     *
     * @param string $id The combined file's cache id
     * @param string $type css or js
     * @param bool $gzip Whether to compress it with gzip, when the browser accepts it and PHP doesn't already
     */
    public static function sendCombinedFile(string $id, string $type, bool $gzip): void
    {
        $input = new Input();
        $cacheObj = isset(self::CONTENT_TYPES[$type]) ? self::loadCacheObject($id) : null;

        // Anything but CSS or JavaScript would be served as text/html, so a combined file could be opened as a page
        if ($cacheObj === null) {
            http_response_code(404);
            header('Content-Type: text/plain');
            header('X-Content-Type-Options: nosniff');
            header('Cache-Control: no-store');

            echo 'File not found';

            return;
        }

        $modifiedSince = '';
        $noneMatch = '';

        if (function_exists('apache_request_headers')) {
            $headers = apache_request_headers();

            if (isset($headers['If-Modified-Since']) && is_string($headers['If-Modified-Since'])) {
                $modifiedSince = $headers['If-Modified-Since'];
            }

            if (isset($headers['If-None-Match']) && is_string($headers['If-None-Match'])) {
                $noneMatch = $headers['If-None-Match'];
            }
        }

        if ($modifiedSince === '') {
            $modifiedSince = $input->server->getString('HTTP_IF_MODIFIED_SINCE', '');
        }

        if ($noneMatch === '') {
            $noneMatch = $input->server->getString('HTTP_IF_NONE_MATCH', '');
        }

        $cacheHeaders = self::cacheHeaders($cacheObj);

        if (self::isNotModified($cacheObj, $modifiedSince, $noneMatch)) {
            http_response_code(304);

            foreach ($cacheHeaders as $name => $value) {
                header($name . ': ' . $value);
            }

            return;
        }

        header('Content-Type: ' . self::CONTENT_TYPES[$type]);

        foreach ($cacheHeaders as $name => $value) {
            header($name . ': ' . $value);
        }

        header('Vary: Accept-Encoding');

        $file = $cacheObj->getContents();
        $encoding = $gzip ? self::gzipEncoding($input->server->getString('HTTP_ACCEPT_ENCODING', '')) : null;

        if ($encoding !== null) {
            $compressed = gzencode($file, 4, $encoding === 'deflate' ? FORCE_DEFLATE : FORCE_GZIP);

            if ($compressed !== false) {
                header('Content-Encoding: ' . $encoding);
                $file = $compressed;
            }
        }

        echo $file;
    }

    /**
     * The encoding to compress a response with, from the browser's Accept-Encoding header
     *
     * @return string|null Null when the browser accepts none we support, or PHP compresses the output itself
     */
    public static function gzipEncoding(string $acceptEncoding): ?string
    {
        if (
            !extension_loaded('zlib')
            || ini_get('zlib.output_compression')
            || ini_get('output_handler') === 'ob_gzhandler'
        ) {
            return null;
        }

        foreach (explode(',', strtolower($acceptEncoding)) as $part) {
            $params = explode(';', $part);
            $encoding = trim($params[0]);
            $refused = isset($params[1]) && preg_match('/^\s*q\s*=\s*0(\.0*)?\s*$/', $params[1]) === 1;

            if (!$refused && in_array($encoding, ['gzip', 'x-gzip', 'deflate'], true)) {
                return $encoding;
            }
        }

        return null;
    }

    /**
     * Decode a raw storage value fetched directly (bypassing CallbackCache::call())
     * back into its CacheObject, supporting both the current content-addressed
     * `asset` shape and the plain `[$cacheObject]` shape older cache entries may
     * still be stored as until they naturally expire.
     */
    private static function resolveCacheObject(ContainerInterface $container, mixed $cached): ?CacheObject
    {
        $callbackCache = $container->get(CallbackCacheInterface::class);
        $decoded = $callbackCache->decodeAsset($cached);

        if ($decoded instanceof CacheObject) {
            return $decoded;
        }

        if (is_array($cached) && ($cached[0] ?? null) instanceof CacheObject) {
            return $cached[0];
        }

        return null;
    }

    /**
     * @param string $period A relative date such as '1 year'
     *
     * @return array{filemtime: string, expiry: string}
     */
    public static function RFC1123DateAdd(int $fileMTime, string $period): array
    {
        // The dates are sent as GMT, so they must not be in the server's timezone
        $date = new DateTime('now', new DateTimeZone('UTC'));
        $date->setTimestamp($fileMTime);

        $filemtime = $date->format('D, d M Y H:i:s');

        $interval = DateInterval::createFromDateString($period);

        if ($interval !== false) {
            $date->add($interval);
        }

        return [
            'filemtime' => $filemtime,
            'expiry' => $date->format('D, d M Y H:i:s'),
        ];
    }

    private static function loadCacheObject(string $id): ?CacheObject
    {
        if ($id === '') {
            return null;
        }

        $container = ContainerFactory::getInstance();
        $cache = $container->get(StorageInterface::class);

        try {
            //Temporarily set lifetime to 0 and fetch cache
            $lifetime = $cache->getOptions()->getTtl();
            $cache->getOptions()->setTtl(0);

            $resultsObj = $cache->getItem($id);

            $cache->getOptions()->setTtl($lifetime);
        } catch (ExceptionInterface) {
            $resultsObj = null;
        }

        return is_null($resultsObj) ? null : self::resolveCacheObject($container, $resultsObj);
    }
}
