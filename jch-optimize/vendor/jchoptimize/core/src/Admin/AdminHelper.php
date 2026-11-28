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

namespace JchOptimize\Core\Admin;

use _JchOptimizeVendor\V91\GuzzleHttp\Client;
use _JchOptimizeVendor\V91\GuzzleHttp\Exception\GuzzleException;
use _JchOptimizeVendor\V91\GuzzleHttp\Psr7\Uri;
use _JchOptimizeVendor\V91\GuzzleHttp\Psr7\Utils as GuzzleUtils;
use _JchOptimizeVendor\V91\GuzzleHttp\RequestOptions;
use _JchOptimizeVendor\V91\Joomla\Filesystem\Folder;
use _JchOptimizeVendor\V91\Composer\CaBundle\CaBundle;
use _JchOptimizeVendor\V91\Psr\Log\LoggerAwareInterface;
use _JchOptimizeVendor\V91\Psr\Http\Message\StreamInterface;
use _JchOptimizeVendor\V91\Psr\Log\LoggerAwareTrait;
use Exception;
use JchOptimize\Core\Admin\API\ApiEndpoints;
use JchOptimize\Core\Helper;
use JchOptimize\Core\Helper as CoreHelper;
use JchOptimize\Core\Platform\PathsInterface;
use JchOptimize\Core\SystemUri\SystemUriResolverInterface;
use JchOptimize\Core\Uri\UriConverter;
use JchOptimize\Core\Uri\Utils;

use function array_search;
use function defined;
use function dirname;
use function file_exists;
use function file_put_contents;
use function in_array;
use function is_dir;
use function ltrim;
use function parse_url;
use function pathinfo;
use function pow;
use function preg_quote;
use function preg_replace;
use function rawurldecode;
use function str_replace;
use function strtolower;
use function substr;

use const DIRECTORY_SEPARATOR;
use const PHP_URL_HOST;
use const PHP_URL_PORT;
use const PHP_URL_SCHEME;

defined('_JCH_EXEC') or die('Restricted access');

class AdminHelper implements LoggerAwareInterface
{
    use LoggerAwareTrait;

    /** The largest image that is copied or downloaded. */
    private const IMAGE_MAX_BYTES = 32 * 1024 * 1024;

    /** How much of an image is read at a time. */
    private const IMAGE_READ_BYTES = 1024 * 1024;

    public static string $optimizeImagesFileExtRegex = '\.(?:gif|jpe?g|png|webp)$';

    public function __construct(private PathsInterface $pathsUtils)
    {
    }

    /**
     * The image a backup was made from, for a backup named the way early versions named them: after the image's URL
     * path relative to the site's base path. Sites can still have such backups, and restoring them needs it.
     */
    public function expandFileNameLegacy(string $sFile, SystemUriResolverInterface $systemUri): string
    {
        $sSanitizedFile = str_replace('//', '/', $sFile);
        $aPathParts = pathinfo($sSanitizedFile);

        $sRelFile = str_replace([
            '_',
            '//'
        ], ['/', '_'], $aPathParts['basename']);

        return preg_replace(
            '#^' . preg_quote(ltrim($systemUri->currentBasePath(), DIRECTORY_SEPARATOR)) . '#',
            $this->pathsUtils->rootPath() . DIRECTORY_SEPARATOR,
            $sRelFile
        ) ?? $sRelFile;
    }

    public function expandFileName(string $file): string
    {
        $sanitizedFile = str_replace('//', '/', $file);
        $aPathParts = pathinfo($sanitizedFile);

        $expandedBasename = str_replace(['_', '//'], [DIRECTORY_SEPARATOR, '_'], $aPathParts['basename']);

        return $this->pathsUtils->rootPath() . DIRECTORY_SEPARATOR . ltrim($expandedBasename, DIRECTORY_SEPARATOR);
    }

    /**
     * The image a backup was made from. contractFileName() names a backup after the image's URL path, which starts
     * with the site's base path when the site is in a subfolder, so that part is not a folder under the site root.
     */
    public function expandBackupFileName(string $file): string
    {
        $expanded = $this->expandFileName($file);
        $root = $this->pathsUtils->rootPath() . DIRECTORY_SEPARATOR;
        $basePath = trim($this->pathsUtils->homeBasePath(), '/');

        if ($basePath !== '' && str_starts_with($expanded, $root . $basePath . '/')) {
            return $root . substr($expanded, strlen($root . $basePath . '/'));
        }

        return $expanded;
    }

    /** Resolve local paths without allowing traversal, stream wrappers or symlink escapes. */
    public function resolveLocalPath(string $path, bool $allowMissing = false): string
    {
        if ($path === '' || preg_match('~[\\\\\x00-\x1f\x7f]~', $path)
            || str_contains($path, '://') || preg_match('~(?:^|/)\.\.?(?:/|$)~', $path)) {
            throw new \InvalidArgumentException('Invalid image path');
        }
        $root = realpath($this->pathsUtils->rootPath());
        if ($root === false) {
            throw new \InvalidArgumentException('Invalid site root');
        }
        $root = rtrim($root, DIRECTORY_SEPARATOR);
        if ($path !== $root && !str_starts_with($path, $root . DIRECTORY_SEPARATOR)) {
            throw new \InvalidArgumentException('Image path is outside the site root');
        }
        $ancestor = $path;
        $suffix = '';
        while (!file_exists($ancestor)) {
            if (!$allowMissing || is_link($ancestor)) {
                throw new \InvalidArgumentException('Image path does not exist');
            }
            $suffix = '/' . basename($ancestor) . $suffix;
            $ancestor = dirname($ancestor);
        }
        $real = realpath($ancestor);
        if ($real === false || ($real !== $root && !str_starts_with($real, $root . DIRECTORY_SEPARATOR))) {
            throw new \InvalidArgumentException('Image path is outside the site root');
        }

        return $real . $suffix;
    }

    public function resolveImagePath(string $path, bool $allowMissing = false): string
    {
        $path = $this->resolveLocalPath($path, $allowMissing);
        if (!in_array(strtolower(pathinfo($path, PATHINFO_EXTENSION)), ['jpg', 'jpeg', 'png', 'gif', 'webp', 'avif'], true)
            || (!$allowMissing && !is_file($path))) {
            throw new \InvalidArgumentException('Invalid image file');
        }

        return $path;
    }

    /** Remote results may only come from the optimization service's public storage. */
    public function isOptimizationUrl(string $url): bool
    {
        try {
            $uri = new Uri($url);
            $path = rawurldecode($uri->getPath());
            $host = $this->optimizationHost();
            return $host !== null
                && $uri->getScheme() === 'https'
                && $uri->getHost() === $host
                && ($uri->getPort() === null || $uri->getPort() === 443)
                && $uri->getUserInfo() === '' && $uri->getQuery() === '' && $uri->getFragment() === ''
                && str_starts_with($path, '/storage/')
                && !preg_match('~[\\\\\x00-\x20\x7f%]|(?:^|/)\.\.?(?:/|$)~', $path)
                && in_array(strtolower(pathinfo($path, PATHINFO_EXTENSION)), ['jpg', 'jpeg', 'png', 'gif', 'webp', 'avif'], true);
        } catch (\InvalidArgumentException) {
            return false;
        }
    }

    /**
     * The API service's host, where optimized images are downloaded from (ApiEndpoints). Null unless
     * the service is reached over https on the default port, the only way a download is made.
     */
    private function optimizationHost(): ?string
    {
        $base = ApiEndpoints::apiBaseUrl();
        $port = parse_url($base, PHP_URL_PORT);

        if (parse_url($base, PHP_URL_SCHEME) !== 'https' || ($port !== null && $port !== 443)) {
            return null;
        }

        $host = strtolower((string) parse_url($base, PHP_URL_HOST));

        return $host !== '' ? $host : null;
    }

    public function copyRemoteImage(string $url, string $dest): bool
    {
        return $this->isOptimizationUrl($url) && $this->copyImage($url, $dest);
    }

    /**
     * The image's bytes, or null when it is larger than an image may be. Read a piece at a time: asking the stream
     * for the whole limit at once makes PHP set aside that much memory for every image, however small, which ended a
     * run's image step on a site with a 128 MB limit (2026-11-13: "Allowed memory size exhausted, tried to allocate
     * 33558528 bytes", each time after the images had been paid for).
     */
    private static function readImage(StreamInterface $stream): ?string
    {
        $contents = '';

        while (!$stream->eof()) {
            $piece = $stream->read(self::IMAGE_READ_BYTES);

            if ($piece === '') {
                break;
            }

            $contents .= $piece;

            if (strlen($contents) > self::IMAGE_MAX_BYTES) {
                return null;
            }
        }

        return $contents;
    }

    public function copyImage(string $src, string $dest): bool
    {
        $temporary = null;
        try {
            $dest = $this->resolveImagePath($dest, true);
            if ($this->isOptimizationUrl($src)) {
                if (!extension_loaded('curl')) {
                    return false;
                }
                // Pin a validated public address: redirects and a second DNS resolution are forbidden.
                $host = (string) $this->optimizationHost();
                $addresses = gethostbynamel($host);
                if (!$addresses) {
                    return false;
                }
                foreach ($addresses as $address) {
                    if (!filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
                        return false;
                    }
                }
                $client = new Client([
                    'handler' => new \_JchOptimizeVendor\V91\GuzzleHttp\Handler\CurlHandler(),
                    RequestOptions::VERIFY => CaBundle::getBundledCaBundlePath(),
                    RequestOptions::ALLOW_REDIRECTS => false,
                    RequestOptions::CONNECT_TIMEOUT => 10,
                    RequestOptions::TIMEOUT => 60,
                    RequestOptions::PROXY => '',
                    RequestOptions::PROGRESS => static function ($total, $downloaded): void {
                        if ($total > self::IMAGE_MAX_BYTES || $downloaded > self::IMAGE_MAX_BYTES) {
                            throw new \RuntimeException('Image download exceeds size limit');
                        }
                    },
                    'curl' => [CURLOPT_RESOLVE => [$host . ':443:' . $addresses[0]]],
                ]);
                $response = $client->get($src);
                if ($response->getStatusCode() !== 200) {
                    return false;
                }
                $srcStream = $response->getBody();
            } else {
                $src = $this->resolveImagePath($src);
                $srcStream = GuzzleUtils::streamFor(GuzzleUtils::tryFopen($src, 'rb'));
            }

            $contents = self::readImage($srcStream);
            if ($contents === null || @getimagesizefromstring($contents) === false) {
                return false;
            }
            if (!is_dir(dirname($dest))) {
                Folder::create(dirname($dest));
            }
            // Recheck the final parent after creation and replace atomically, never truncate the original.
            $dest = $this->resolveImagePath($dest, true);
            $temporary = tempnam(dirname($dest), '.jch-image-');
            if ($temporary === false || file_put_contents($temporary, $contents) !== strlen($contents)) {
                return false;
            }
            chmod($temporary, file_exists($dest) ? (fileperms($dest) & 0777) : 0644);

            return rename($temporary, $dest);
        } catch (Exception | GuzzleException $e) {
            $this->logger?->warning('Couldn\'t copy the image {src} to {dest}: {error}', [
                'src' => $src,
                'dest' => $dest,
                'error' => $e->getMessage(),
                'exception' => $e,
            ]);

            return false;
        } finally {
            if (is_string($temporary) && file_exists($temporary)) {
                unlink($temporary);
            }
        }
    }

    public function contractFileName(string $filePath): string
    {
        $path = (string)UriConverter::filePathToUri($filePath, $this->pathsUtils)
            ->withScheme('')
            ->withHost('')
            ->withPort(null);

        return str_replace(
            ['_', '/'],
            ['__', '_'],
            $this->normalizePath(Helper::removeLeadingSlash($path))
        );
    }

    public function createClientFileName(string $filePath): string
    {
        return str_replace('.', '__', $this->contractFileName($filePath));
    }

    public function stringToBytes(string $value): int
    {
        $sUnit = strtolower(substr($value, -1, 1));

        $exponent = array_search($sUnit, [1 => 'k', 'm', 'g'], true);

        return (int)((int)$value * pow(1024, $exponent === false ? 0 : $exponent));
    }

    public function maskFileName(string $file): string
    {
        return '[ROOT]/' . CoreHelper::removeLeadingSlash($this->subtractPath($file, $this->pathsUtils->rootPath()));
    }

    public static function proOnlyField(): string
    {
        return <<<HTML
<fieldset style="padding: 5px 5px 0 0; color:darkred"><em>Only available in Pro Version!</em></fieldset>
HTML;
    }


    public function subtractPath(string $minuend, string $subtrahend): string
    {
        $minuendNormalized = $this->normalizePath($minuend);
        $subtrahendNormalized = $this->normalizePath($subtrahend);

        if (str_starts_with($minuendNormalized, $subtrahendNormalized)) {
            return substr($minuend, strlen($subtrahend));
        }

        return $minuend;
    }

    public function normalizePath(string $path): string
    {
        return rawurldecode((string)Utils::uriFor($path));
    }
}
