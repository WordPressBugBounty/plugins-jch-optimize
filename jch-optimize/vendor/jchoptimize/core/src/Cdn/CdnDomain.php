<?php

/**
 * JCH Optimize - Performs several front-end optimizations for fast downloads
 *
 * @package   jchoptimize/core
 * @author    Samuel Marshall <samuel@jch-optimize.net>
 * @copyright Copyright (c) 2024 Samuel Marshall / JCH Optimize
 * @license   GNU/GPLv3, or later. See LICENSE file
 *
 *  If LICENSE file missing, see <http://www.gnu.org/licenses/>.
 */

namespace JchOptimize\Core\Cdn;

use _JchOptimizeVendor\V91\Psr\Http\Message\UriInterface;
use JchOptimize\Core\SystemUri\SystemUriResolverInterface;
use JchOptimize\Core\Uri\Origin;
use JchOptimize\Core\Uri\Utils;

use function implode;

final class CdnDomain
{
    private readonly UriInterface $baseUri;

    private readonly Origin $origin;

    private readonly string $extensionPattern;

    /**
     * @param list<string> $extensions Patterns of the file extensions this domain serves
     */
    public function __construct(
        string|UriInterface $url,
        private readonly array $extensions,
        CdnScheme $scheme,
        SystemUriResolverInterface $systemUri
    ) {
        $this->baseUri = $this->prepareDomain($url, $scheme);
        $this->origin = Origin::fromUri($this->baseUri, $systemUri);

        $this->extensionPattern = $this->compileExtensionPattern($extensions);
    }

    private function prepareDomain(string|UriInterface $url, CdnScheme $scheme): UriInterface
    {
        if (is_string($url)) {
            // Strip any scheme and force network-path
            $url = '//' . preg_replace('#^(?:[^:/]++://)#', '', trim($url));
        }

        return Utils::uriFor($url)->withScheme($scheme->uriScheme());
    }

    /**
     * @param list<string> $extensions
     */
    private function compileExtensionPattern(array $extensions): string
    {
        $extensions = array_unique(array_filter($extensions));

        return '#\.(' . implode('|', $extensions) . ')$#i';
    }

    public function getUri(): UriInterface
    {
        return $this->baseUri;
    }

    public function getOrigin(): Origin
    {
        return $this->origin;
    }

    public function matches(string $path): bool
    {
        return (bool)preg_match($this->extensionPattern, $path);
    }

    /**
     * @return list<string>
     */
    public function getExtensions(): array
    {
        return $this->extensions;
    }
}
