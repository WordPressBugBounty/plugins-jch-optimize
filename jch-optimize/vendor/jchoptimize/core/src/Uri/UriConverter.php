<?php

/**
 * JCH Optimize - Performs several front-end optimizations for fast downloads
 *
 * @package   jchoptimize/core
 * @author    Samuel Marshall <samuel@jch-optimize.net>
 * @copyright Copyright (c) 2023 Samuel Marshall / JCH Optimize
 * @license   GNU/GPLv3, or later. See LICENSE file
 *
 *  If LICENSE file missing, see <http://www.gnu.org/licenses/>.
 */

namespace JchOptimize\Core\Uri;

use _JchOptimizeVendor\V91\GuzzleHttp\Psr7\Uri;
use _JchOptimizeVendor\V91\GuzzleHttp\Psr7\UriResolver;
use _JchOptimizeVendor\V91\Psr\Http\Message\UriInterface;
use JchOptimize\Core\Cdn\Cdn;
use JchOptimize\Core\Helper;
use JchOptimize\Core\Platform\PathsInterface;
use JchOptimize\Core\SystemUri\SystemUriResolverInterface;

use function in_array;
use function preg_split;
use function rawurldecode;
use function str_replace;

final class UriConverter
{
    public static function uriToFilePath(
        UriInterface $uri,
        PathsInterface $paths,
        SystemUriResolverInterface $systemUri
    ): string {
        $resolvedUri = UriResolver::resolve($systemUri->documentBaseUri(), $uri);
        $normalizedUri = UriNormalizer::systemUriNormalize($resolvedUri);
        $root = Helper::appendTrailingSlash($paths->rootPath());

        $basePath = Helper::removeTrailingSlash($systemUri->homePagePathReference());
        $uriPath = $normalizedUri->getPath();

        if ($basePath !== '' && str_starts_with($uriPath, $basePath)) {
            $uriPath = substr($uriPath, strlen($basePath));
        }

        $decodedPath = rawurldecode($uriPath);

        // Dot segments were removed before decoding, so an encoded slash (..%2F) can still climb out of the root.
        if (self::escapesRoot($decodedPath)) {
            return '';
        }

        $path = $root . Helper::removeLeadingSlash($decodedPath);

        //convert all directory to unix style
        return strtr($path, '\\', '/');
    }

    private static function escapesRoot(string $path): bool
    {
        if (str_contains($path, "\0")) {
            return true;
        }

        return in_array('..', preg_split('#[/\\\\]#', $path) ?: [], true);
    }

    public static function absToNetworkPathReference(UriInterface $uri): UriInterface
    {
        if (!Uri::isAbsolute($uri)) {
            return $uri;
        }

        if ($uri->getUserInfo() != '') {
            return $uri;
        }

        return $uri->withScheme('')->withHost('')->withPort(null);
    }

    public static function filePathToUri(
        string|UriInterface $url,
        PathsInterface $pathsUtils,
        ?Cdn $cdn = null
    ): UriInterface {
        $uri = Utils::uriFor($url);
        $rootUri = Utils::uriFor(Helper::appendTrailingSlash($pathsUtils->rootPath()));
        $relPath = str_replace((string)$rootUri, '', (string)$uri);

        $uri = UriResolver::resolve(
            Utils::uriFor(Helper::appendTrailingSlash($pathsUtils->homeBaseFullPath())),
            Utils::uriFor($relPath)
        );

        if ($cdn) {
            return $cdn->loadCdnResource($uri);
        }

        return $uri;
    }
}
