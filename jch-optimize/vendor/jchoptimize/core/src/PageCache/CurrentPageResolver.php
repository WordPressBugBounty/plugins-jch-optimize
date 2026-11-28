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

namespace JchOptimize\Core\PageCache;

use _JchOptimizeVendor\V91\GuzzleHttp\Psr7\Uri;
use _JchOptimizeVendor\V91\GuzzleHttp\Psr7\UriResolver;
use _JchOptimizeVendor\V91\Psr\Http\Message\UriInterface;
use JchOptimize\Core\Preview\PreviewOverlay;
use JchOptimize\Core\Settings\Settings;
use JchOptimize\Core\Settings\SettingsRegistry;
use JchOptimize\Core\SystemUri\SystemUriResolverInterface;
use JchOptimize\Core\Uri\UriNormalizer;

use function array_key_exists;
use function defined;
use function in_array;
use function parse_str;

defined('_JCH_EXEC') or die('Restricted access');

class CurrentPageResolver
{
    /**
     * The query parameter the analysis service adds, with a random value, to each URL it has PageSpeed measure
     * (its PageSpeedInsightsMeasurer::SAMPLE_QUERY, kept in step by hand): PageSpeed answers the same URL asked
     * again with the analysis it already made, so each measurement needs a URL of its own. It is always ignored
     * here, so every sample is served the page's one cache entry, as a visitor is. A page rendered for a request
     * carrying it is never stored (PageCache::store()): its links could carry the parameter, and with it whatever
     * value a stranger chose.
     */
    public const SAMPLE_QUERY = 'jch_sample';

    public function __construct(
        private SettingsRegistry $params,
        private SystemUriResolverInterface $systemUriResolver
    ) {
    }

    public function resolve(): UriInterface
    {
        return $this->withoutIgnoredQueries($this->systemUriResolver->currentUri());
    }

    /**
     * Whether a URL in the page being optimized is the page itself: where the browser takes it, the fragment
     * aside, is the current page, with the parameters resolve() ignores and a preview's token left out of both.
     * So "/" on the home page is the page itself whether the request was for /, for /?utm_source=..., or for an
     * optimization run's preview or measurement of it. An empty URL counts too: it resolves to the page.
     */
    public function isCurrentPage(UriInterface $uri): bool
    {
        if (!in_array($uri->getScheme(), ['', 'http', 'https'], true)) {
            return false;
        }

        $resolved = UriResolver::resolve($this->systemUriResolver->documentBaseUri(), $uri);

        return $this->pageIdentity($resolved) === $this->pageIdentity($this->systemUriResolver->currentUri());
    }

    private function pageIdentity(UriInterface $uri): string
    {
        $uri = Uri::withoutQueryValue($this->withoutIgnoredQueries($uri), PreviewOverlay::QUERY_PARAM);

        return (string)UriNormalizer::systemUriNormalize($uri->withFragment(''));
    }

    private function withoutIgnoredQueries(UriInterface $uri): UriInterface
    {
        $uri = Uri::withoutQueryValue($uri, self::SAMPLE_QUERY);
        /** @var string[] $ignoredQueries */
        $ignoredQueries = $this->params->getArray(Settings::PAGE_CACHE_IGNORE_QUERY_VALUES);

        foreach ($ignoredQueries as $queryValue) {
            $uri = Uri::withoutQueryValue($uri, $queryValue);
        }

        return $uri;
    }

    /** Whether this request is one of the analysis service's measurement samples (self::SAMPLE_QUERY). */
    public function isSample(): bool
    {
        parse_str($this->systemUriResolver->currentUri()->getQuery(), $query);

        return array_key_exists(self::SAMPLE_QUERY, $query);
    }
}
