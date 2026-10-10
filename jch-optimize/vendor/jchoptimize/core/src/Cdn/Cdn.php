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

use _JchOptimizeVendor\V91\GuzzleHttp\Psr7\UriResolver;
use _JchOptimizeVendor\V91\Joomla\DI\Container;
use _JchOptimizeVendor\V91\Joomla\DI\ContainerAwareInterface;
use _JchOptimizeVendor\V91\Joomla\DI\ContainerAwareTrait;
use _JchOptimizeVendor\V91\Psr\Http\Message\UriInterface;
use Exception;
use JchOptimize\Core\FeatureHelpers\CdnDomains;
use JchOptimize\Core\Helper;
use JchOptimize\Core\Settings\Settings;
use JchOptimize\Core\Settings\SettingsRegistry;
use JchOptimize\Core\SystemUri\SystemUri;
use JchOptimize\Core\Uri\Origin;
use JchOptimize\Core\Uri\UriComparator;
use JchOptimize\Core\Uri\UriConverter;
use JchOptimize\Core\Build\EditionInterface;

use function array_merge;
use function array_unique;
use function trim;

defined('_JCH_EXEC') or die('Restricted access');

class Cdn implements ContainerAwareInterface
{
    use ContainerAwareTrait;

    private ?CdnScheme $scheme = null;

    /** @var CdnDomain[] */
    private array $cdnDomains = [];

    /** @var array<string, UriInterface> */
    private array $pathMap = [];

    private int $roundRobinIndex = 0;

    public function __construct(
        private SettingsRegistry $params,
        Container $container,
        private EditionInterface $edition
    )
    {
        $this->setContainer($container);
        $this->initialize();
    }

    public function enabled(): bool
    {
        return $this->params->isEnabled(Settings::COOKIELESSDOMAIN_ENABLE);
    }

    public function getScheme(): CdnScheme
    {
        if ($this->scheme !== null) {
            return $this->scheme;
        }

        return $this->scheme = CdnScheme::tryFrom(
            $this->params->getString(Settings::CDN_SCHEME)
        ) ?? CdnScheme::Relative;
    }

    public function loadCdnResource(UriInterface $uri, ?UriInterface $original = null): UriInterface
    {
        $original ??= $uri;
        $uri = UriResolver::resolve(SystemUri::documentBaseUri(), $uri);

        if (!$this->enabled() || empty($this->cdnDomains)) {
            return $original;
        }

        // Already on CDN?
        if ($this->isOnCdn($uri)) {
            return $original;
        }

        if (UriComparator::isCrossOrigin($uri)) {
            return $original;
        }

        $path = $uri->getPath();

        if (!$this->matchesCdnFileType($path)) {
            return $original;
        }

        // Memoize selected CDN per path
        return $this->pathMap[$path] ??= $this->selectDomain($uri);
    }

    private function initialize(): void
    {
        $staticFiles = $this->params->getArray(Settings::STATICFILES);
        $customExt = $this->params->getArray(Settings::CUSTOMCDNEXTENSIONS);

        $extensions = array_unique(array_merge($staticFiles, $customExt));

        $domain1 = trim($this->params->getString(Settings::COOKIELESSDOMAIN));

        if ($domain1 !== '') {
            $this->cdnDomains[] = new CdnDomain($domain1, $extensions, $this->getScheme());
        }

        if ($this->edition->isPro()) {
            $this->getContainer()
                ->get(CdnDomains::class)
                ->setCdn($this)
                ->addCdnDomains($this->cdnDomains);
        }
    }

    private function selectDomain(UriInterface $uri): UriInterface
    {
        if (empty($this->cdnDomains)) {
            return $uri;
        }

        $eligible = array_values(
            array_filter(
                $this->cdnDomains,
                fn(CdnDomain $domain) => $domain->matches($uri->getPath())
            )
        );

        if (empty($eligible)) {
            return $uri;
        }

        $count = count($eligible);
        // Round-robin selection
        $domain = $eligible[$this->roundRobinIndex % $count];
        $this->roundRobinIndex++;

        $cdnBase = $domain->getUri();

        $newPath = Helper::appendTrailingSlash($cdnBase->getPath())
            . Helper::removeLeadingSlash($uri->getPath());

        $uri = $uri->withPath($newPath);

        return UriResolver::resolve(
            $cdnBase,
            UriConverter::absToNetworkPathReference($uri)
        );
    }

    public function isOnCdn(UriInterface $uri): bool
    {
        try {
            $origin = Origin::fromUri($uri);

            foreach ($this->cdnDomains as $domain) {
                if ($origin->equals($domain->getOrigin())) {
                    return true;
                }
            }
        } catch (Exception $e) {
        }

        return false;
    }

    public static function getStaticFiles(): array
    {
        return [
            'css',
            'js',
            'jpe?g',
            'gif',
            'png',
            'ico',
            'bmp',
            'pdf',
            'webp',
            'svg'
        ];
    }

    private function matchesCdnFileType(string $path): bool
    {
        foreach ($this->cdnDomains as $domain) {
            if ($domain->matches($path)) {
                return true;
            }
        }

        return false;
    }

    public function getCdnDomains(): array
    {
        return $this->cdnDomains;
    }

    public function getCdnFileTypes(): array
    {
        $extensions = [];

        foreach ($this->cdnDomains as $cdnDomain) {
            $extensions = array_merge($extensions, $cdnDomain->getExtensions());
        }

        return array_unique($extensions);
    }
}
