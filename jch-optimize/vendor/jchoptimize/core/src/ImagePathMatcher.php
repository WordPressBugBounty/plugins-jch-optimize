<?php

/**
 * JCH Optimize - Performs several front-end optimizations for fast downloads
 *
 * @package   jchoptimize/core
 * @author    Samuel Marshall <samuel@jch-optimize.net>
 * @copyright Copyright (c) 2026 Samuel Marshall / JCH Optimize
 * @license   GNU/GPLv3, or later. See LICENSE file
 */

namespace JchOptimize\Core;

use _JchOptimizeVendor\V91\Psr\Http\Message\UriInterface;
use JchOptimize\Core\Admin\AdminHelper;
use JchOptimize\Core\Platform\PathsInterface;
use JchOptimize\Core\SystemUri\SystemUriResolverInterface;
use JchOptimize\Core\Uri\UriConverter;
use JchOptimize\Core\Uri\Utils;
use Throwable;

use function array_unique;
use function basename;
use function count;
use function end;
use function explode;
use function html_entity_decode;
use function is_string;
use function ltrim;
use function parse_url;
use function preg_match;
use function preg_replace;
use function rawurldecode;
use function str_contains;
use function str_ends_with;
use function str_replace;
use function strlen;
use function strtolower;
use function strpos;
use function substr;
use function trim;

use const PHP_URL_PATH;

class ImagePathMatcher
{
    public function __construct(
        private AdminHelper $adminHelper,
        private PathsInterface $paths,
        private SystemUriResolverInterface $systemUri
    ) {
    }

    /**
     * Whether a configured value selects one of the candidates. Paths are compared in lowercase and without their
     * extension, so that a configured "hero.jpg" also selects the WebP or AVIF copy the page loads instead, and the
     * copies generated from it.
     *
     * A value that names a file (it ends in an extension) must end the candidate's path: "photo.jpg" selects
     * "uploads/photo.webp" but not "uploads/photo-300x200.jpg", a smaller size of the image that a site made, which
     * would otherwise take the priority meant for the image when it comes first on the page. A value without an
     * extension is a part of the path, and selects every image that has it anywhere in its path.
     *
     * @param string[] $configuredValues
     * @param array<UriInterface|string> $candidates
     */
    public function matches(array $configuredValues, array $candidates): bool
    {
        foreach ($configuredValues as $configuredValue) {
            if (!is_string($configuredValue)) {
                continue;
            }

            $namesFile = $this->namesFile($configuredValue);

            foreach ($this->getConfiguredAliases($configuredValue) as $needle) {
                $needle = ltrim($needle, '/');
                if ($needle === '') {
                    continue;
                }

                foreach ($candidates as $candidate) {
                    foreach ($this->getCandidateAliases($candidate) as $haystack) {
                        $haystack = ltrim($haystack, '/');

                        if ($namesFile ? str_ends_with($haystack, $needle) : str_contains($haystack, $needle)) {
                            return true;
                        }
                    }
                }
            }
        }

        return false;
    }

    /**
     * @return string[]
     */
    private function getConfiguredAliases(string $value): array
    {
        $path = $this->normalizePath($value);
        $aliases = [$path];

        if (($responsive = $this->getGeneratedPathParts($path, true)) !== null) {
            [$qualifier, $expanded, $contracted] = $responsive;
            $aliases[] = $qualifier . $expanded;
            $aliases[] = $qualifier . $contracted;
        } elseif (($nextGen = $this->getGeneratedPathParts($path, false)) !== null) {
            [, $expanded, $contracted] = $nextGen;
            $aliases[] = $expanded;
            $aliases[] = $contracted;
        } else {
            $aliases[] = $this->contractPath($value);
        }

        return array_unique($aliases);
    }

    /**
     * @return string[]
     */
    private function getCandidateAliases(UriInterface|string $value): array
    {
        $path = $this->normalizePath((string)$value);
        $aliases = [$path];

        if (($responsive = $this->getGeneratedPathParts($path, true)) !== null) {
            [$qualifier, $expanded, $contracted] = $responsive;
            $aliases[] = $expanded;
            $aliases[] = $contracted;
            $aliases[] = $qualifier . $expanded;
            $aliases[] = $qualifier . $contracted;
        } elseif (($nextGen = $this->getGeneratedPathParts($path, false)) !== null) {
            [, $expanded, $contracted] = $nextGen;
            $aliases[] = $expanded;
            $aliases[] = $contracted;
        } else {
            $aliases[] = $this->contractPath((string)$value);
        }

        return array_unique($aliases);
    }

    /**
     * @return array{string, string, string}|null
     */
    private function getGeneratedPathParts(string $path, bool $responsive): ?array
    {
        $basePath = $this->normalizePath(
            $responsive
                ? $this->paths->responsiveImagePath(true)
                : $this->paths->nextGenImagesPath(true)
        );
        $position = strpos($path, $basePath);

        if ($position === false) {
            return null;
        }

        $relativePath = trim(substr($path, $position + strlen($basePath)), '/');
        $segments = explode('/', $relativePath);
        $contracted = '/' . end($segments);
        $qualifier = '';

        if ($responsive && count($segments) > 1) {
            $qualifier = '/' . $segments[0];
        }

        try {
            $expandedPath = $this->adminHelper->expandFileName(basename($path));
            $expandedUri = UriConverter::filePathToUri($expandedPath, $this->paths);
            $expanded = $this->normalizePath((string)$expandedUri);
        } catch (Throwable) {
            $expanded = $contracted;
        }

        return [$qualifier, $expanded, $contracted];
    }

    private function contractPath(string $value): string
    {
        try {
            $uri = Utils::uriFor($value);
            $filePath = UriConverter::uriToFilePath($uri, $this->paths, $this->systemUri);

            return $this->normalizePath($this->adminHelper->contractFileName($filePath));
        } catch (Throwable) {
            return '';
        }
    }

    /**
     * Whether a configured value names a file, by ending in an extension, and is not just a part of a path.
     */
    private function namesFile(string $value): bool
    {
        return preg_match('#[^./]\.[a-z][a-z0-9]{1,4}$#i', $this->decodedPath($value)) === 1;
    }

    private function normalizePath(string $value): string
    {
        $path = strtolower($this->decodedPath($value));
        $path = preg_replace('#\.[^./]+$#', '', $path) ?? $path;
        $path = preg_replace('#/++#', '/', $path) ?? $path;

        return '/' . trim($path, '/');
    }

    private function decodedPath(string $value): string
    {
        $value = rawurldecode(html_entity_decode(trim($value)));
        $value = str_replace('\\', '/', $value);
        $path = parse_url($value, PHP_URL_PATH);

        return is_string($path) ? $path : $value;
    }
}
