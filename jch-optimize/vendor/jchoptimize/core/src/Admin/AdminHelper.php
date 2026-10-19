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
use _JchOptimizeVendor\V91\Joomla\Filesystem\Exception\FilesystemException;
use _JchOptimizeVendor\V91\Joomla\Filesystem\File;
use _JchOptimizeVendor\V91\Joomla\Filesystem\Folder;
use _JchOptimizeVendor\V91\Composer\CaBundle\CaBundle;
use Exception;
use JchOptimize\Core\Helper;
use JchOptimize\Core\Helper as CoreHelper;
use JchOptimize\Core\Platform\PathsInterface;
use JchOptimize\Core\SystemUri\SystemUri;
use JchOptimize\Core\Uri\UriConverter;
use JchOptimize\Core\Uri\Utils;

use function array_search;
use function defined;
use function dirname;
use function file;
use function file_exists;
use function file_put_contents;
use function in_array;
use function is_dir;
use function ltrim;
use function pathinfo;
use function pow;
use function preg_quote;
use function preg_replace;
use function rawurldecode;
use function str_replace;
use function strtolower;
use function substr;

use const DIRECTORY_SEPARATOR;
use const PHP_EOL;

defined('_JCH_EXEC') or die('Restricted access');

class AdminHelper
{
    private ?array $optimizedFiles = null;

    public static string $optimizeImagesFileExtRegex = '\.(?:gif|jpe?g|png|webp)$';

    public function __construct(private PathsInterface $pathsUtils)
    {
    }

    /**
     * @deprecated
     */
    public function expandFileNameLegacy(string $sFile): string
    {
        $sSanitizedFile = str_replace('//', '/', $sFile);
        $aPathParts = pathinfo($sSanitizedFile);

        $sRelFile = str_replace([
            '_',
            '//'
        ], ['/', '_'], $aPathParts['basename']);

        return preg_replace(
            '#^' . preg_quote(ltrim(SystemUri::currentBasePath(), DIRECTORY_SEPARATOR)) . '#',
            $this->pathsUtils->rootPath() . DIRECTORY_SEPARATOR,
            $sRelFile
        );
    }

    public function expandFileName(string $file): string
    {
        $sanitizedFile = str_replace('//', '/', $file);
        $aPathParts = pathinfo($sanitizedFile);

        $expandedBasename = str_replace(['_', '//'], [DIRECTORY_SEPARATOR, '_'], $aPathParts['basename']);

        return $this->pathsUtils->rootPath() . DIRECTORY_SEPARATOR . ltrim($expandedBasename, DIRECTORY_SEPARATOR);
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
            return $uri->getScheme() === 'https'
                && $uri->getHost() === 'api3.jch-optimize.net'
                && ($uri->getPort() === null || $uri->getPort() === 443)
                && $uri->getUserInfo() === '' && $uri->getQuery() === '' && $uri->getFragment() === ''
                && str_starts_with($path, '/storage/')
                && !preg_match('~[\\\\\x00-\x20\x7f%]|(?:^|/)\.\.?(?:/|$)~', $path)
                && in_array(strtolower(pathinfo($path, PATHINFO_EXTENSION)), ['jpg', 'jpeg', 'png', 'gif', 'webp', 'avif'], true);
        } catch (\InvalidArgumentException) {
            return false;
        }
    }

    public function copyRemoteImage(string $url, string $dest): bool
    {
        return $this->isOptimizationUrl($url) && $this->copyImage($url, $dest);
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
                $host = 'api3.jch-optimize.net';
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
                        if ($total > 32 * 1024 * 1024 || $downloaded > 32 * 1024 * 1024) {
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

            $contents = GuzzleUtils::copyToString($srcStream, 32 * 1024 * 1024 + 1);
            if (strlen($contents) > 32 * 1024 * 1024 || @getimagesizefromstring($contents) === false) {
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
            return false;
        } finally {
            if (is_string($temporary) && file_exists($temporary)) {
                unlink($temporary);
            }
        }
    }

    /**
     * @deprecated
     */
    public function contractFileNameLegacy(string $filePath): string
    {
        $difference = $this->subtractPath($filePath, CoreHelper::appendTrailingSlash($this->pathsUtils->rootPath()));

        return str_replace(
            ['_', '/'],
            ['__', '_'],
            $this->normalizePath($difference)
        );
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

        return (int)((int)$value * pow(1024, array_search($sUnit, [1 => 'k', 'm', 'g'])));
    }

    public function markOptimized(string $file): void
    {
        $metafile = $this->getMetaFile();
        $metafileDir = dirname($metafile);

        try {
            if (
                !file_exists($metafileDir . '/index.html')
                || !file_exists($metafileDir . '/.htaccess')
            ) {
                $html = <<<HTML
<html><head><title></title></head><body></body></html>
HTML;
                File::write($metafileDir . '/index.html', $html);
                $htaccess = <<<APACHECONFIG
order deny,allow
deny from all

<IfModule mod_autoindex.c>
	Options -Indexes
</IfModule>
APACHECONFIG;
                File::write($metafileDir . '/.htaccess', $htaccess);
            }
        } catch (FilesystemException $e) {
        }

        // The list holds expanded paths, so compare the file before it's masked
        if (is_dir($metafileDir) && !$this->isAlreadyOptimized($file)) {
            File::write($metafile, $this->maskFileName($this->normalizePath($file)) . PHP_EOL, false, true);
            $this->optimizedFiles = null;
        }
    }

    public function maskFileName($file): string
    {
        return '[ROOT]/' . CoreHelper::removeLeadingSlash($this->subtractPath($file, $this->pathsUtils->rootPath()));
    }

    public function getMetaFile(): string
    {
        return $this->pathsUtils->rootPath() . DIRECTORY_SEPARATOR . '.jch' . DIRECTORY_SEPARATOR . 'jch-api2.txt';
    }

    public function getOptimizedFiles(): array
    {
        if ($this->optimizedFiles === null) {
            $this->optimizedFiles = $this->getCurrentOptimizedFiles();
        }

        return $this->optimizedFiles;
    }

    public function filterOptimizedFiles(array $images): array
    {
        $normalizedImages = array_map(function ($image) {
            return $this->normalizePath($image);
        }, $images);

        return array_diff($normalizedImages, $this->getOptimizedFiles());
    }

    public function isAlreadyOptimized(string $image): bool
    {
        return in_array($this->normalizePath($image), $this->getOptimizedFiles());
    }

    /**
     * @return string[]
     */
    protected function getCurrentOptimizedFiles(): array
    {
        $metafile = $this->getMetaFile();

        if (!file_exists($metafile)) {
            return [];
        }

        $optimizeds = file($metafile, FILE_IGNORE_NEW_LINES);

        if ($optimizeds === false) {
            $optimizeds = [];
        } else {
            $optimizeds = array_map(function (string $value) {
                return str_replace('[ROOT]', $this->pathsUtils->rootPath(), $value);
            }, $optimizeds);
        }

        return $optimizeds;
    }

    public function unmarkOptimized(string $file): void
    {
        $metafile = $this->getMetaFile();

        if (!@file_exists($metafile)) {
            return;
        }

        $aOptimizedFile = $this->getCurrentOptimizedFiles();

        if (($key = array_search($file, $aOptimizedFile)) !== false) {
            unset($aOptimizedFile[$key]);
        }

        $sContents = implode(PHP_EOL, $aOptimizedFile) . PHP_EOL;

        file_put_contents($metafile, $sContents);
        $this->optimizedFiles = null;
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
