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

namespace JchOptimize\Core\Preloads;

use JchOptimize\Core\Build\EditionInterface;
use _JchOptimizeVendor\V91\GuzzleHttp\Psr7\Uri;
use _JchOptimizeVendor\V91\Psr\Http\Message\UriInterface;
use _JchOptimizeVendor\V91\Psr\Log\LoggerAwareInterface;
use _JchOptimizeVendor\V91\Psr\Log\LoggerAwareTrait;
use JchOptimize\Core\Exception\PregErrorException;
use JchOptimize\Core\Helper;
use JchOptimize\Core\Html\ElementObject;
use JchOptimize\Core\Html\Elements\Link;
use JchOptimize\Core\Html\HtmlElementBuilder;
use JchOptimize\Core\Html\HtmlProcessor;
use JchOptimize\Core\Html\Parser;
use JchOptimize\Core\Settings\Settings;
use JchOptimize\Core\Settings\SettingsRegistry;
use JchOptimize\Core\SystemUri\SystemUriResolverInterface;
use JchOptimize\Core\Uri\Utils;

use function array_column;
use function str_replace;

use const PREG_SET_ORDER;

class Preconnector implements LoggerAwareInterface
{
    use LoggerAwareTrait;

    private PreconnectsCollection $preconnects;

    private PreconnectsCollection $prefetches;

    private bool $enable;

    private bool $googleFontsOptimized = false;

    public function __construct(
        private SettingsRegistry $params,
        private HtmlProcessor $htmlProcessor,
        private EditionInterface $edition,
        private SystemUriResolverInterface $systemUri
    ) {
        $this->preconnects = new PreconnectsCollection();
        $this->prefetches = new PreconnectsCollection();

        $this->enable = $this->params->isEnabled(Settings::PRECONNECT_DOMAINS_ENABLE);
    }

    public function isEnabled(): bool
    {
        return $this->enable;
    }

    public function setGoogleFontsOptimized(bool $googleFontsOptimized = true): void
    {
        $this->googleFontsOptimized = $googleFontsOptimized;
    }

    public function collectPreconnects(): void
    {
        //If google fonts were optimized then add the fonts domain to preconnects if necessary
        if ($this->googleFontsOptimized) {
            $this->preconnects->offsetSet(
                new Preconnect(Utils::uriFor('https://fonts.gstatic.com'), 'anonymous')
            );
        }

        if ($this->enable) {
            if ($this->edition->isPro()) {
                $preconnectDomains = Helper::getArray($this->params->getArray(Settings::PRECONNECT_DOMAINS));
                $this->pushDomainsToPreconnects($preconnectDomains);
            }

            $prefetchDomains = Helper::getArray($this->params->getArray(Settings::DNS_PREFETCH_DOMAINS));
            $this->pushDomainsToPrefetches($prefetchDomains);
        }

        if ($this->preconnects->count() > 0) {
            $this->checkPreconnects();
        }
    }

    public function renderDnsPrefetches(): string
    {
        $output = '';

        foreach ($this->prefetches as $prefetch) {
            $output .= $prefetch->render() . "\n";
        }

        return $output;
    }

    public function renderPreconnects(): string
    {
        $output = '';

        foreach ($this->preconnects as $preconnect) {
            $output .= $preconnect->render() . "\n";
        }

        return $output;
    }

    /**
     * @param array<array-key, mixed> $domains Each an array with url and crossorigin, or, from older settings, a URL
     */
    public function pushDomainsToPreconnects(array $domains): void
    {
        foreach ($domains as $domain) {
            //For backwards compatibility
            if (!is_array($domain)) {
                $domain = ['url' => $domain];
            }

            if (!isset($domain['url']) || !is_string($domain['url'])) {
                continue;
            }

            $uri = Utils::uriFor($domain['url']);

            if (Uri::isAbsolute($uri) || Uri::isNetworkPathReference($uri)) {
                $crossorigin = isset($domain['crossorigin']) && is_string($domain['crossorigin'])
                    ? $domain['crossorigin']
                    : null;

                //For backwards compatibility
                if (isset($domain['anonymous'])) {
                    $crossorigin = 'anonymous';
                } elseif (isset($domain['use-credentials'])) {
                    $crossorigin = 'use-credentials';
                }

                $this->preconnects->offsetSet(new Preconnect($uri, $crossorigin));
            }
        }
    }

    /**
     * @param array<array-key, mixed> $domains
     */
    public function pushDomainsToPrefetches(array $domains): void
    {
        foreach ($domains as $domain) {
            if (!is_string($domain)) {
                continue;
            }

            $uri = Utils::uriFor($domain);

            if (Uri::isAbsolute($uri) || Uri::isNetworkPathReference($uri)) {
                $this->prefetches->offsetSet(new DnsPrefetch($uri));
            }
        }
    }

    /**
     * This removes all current preconnects, saving the domains and adding them to the preconnects array to ensure
     * they are loaded properly, and there are no duplication.
     *
     * @return void
     */
    public function checkPreconnects(): void
    {
        try {
            $oGFParser = new Parser();
            $oGFElement = new ElementObject();
            $oGFElement->setNamesArray(['link']);
            $oGFElement->addPosAttrCriteriaRegex('rel==preconnect');
            $oGFElement->addPosAttrCriteriaRegex('href');
            $oGFElement->voidElementOrStartTagOnly = true;
            $oGFParser->addElementObject($oGFElement);

            $headHtml = $this->htmlProcessor->getHeadHtml();
            $aMatches = $oGFParser->findMatches($headHtml, PREG_SET_ORDER);

            if (!empty($aMatches[0])) {
                $existingPreconnects = array_column($aMatches, 0);
                $cleanedHeadHtml = str_replace($existingPreconnects, '', $headHtml);
                $this->htmlProcessor->setHeadHtml($cleanedHeadHtml);

                foreach ($existingPreconnects as $preconnect) {
                    /** @var Link $linkObj */
                    $linkObj = HtmlElementBuilder::load($preconnect);
                    $href = $linkObj->getHref();

                    if ($href instanceof UriInterface) {
                        $this->preconnects->offsetSet(
                            new Preconnect(
                                $href,
                                $linkObj->getCrossorigin() === false ? null : $linkObj->getCrossorigin()
                            )
                        );
                    }
                }
            }
        } catch (PregErrorException $e) {
            $this->logger?->error('Failed searching for Gfont preconnect on {url}: {error}', [
                'url' => $this->systemUri->toString(),
                'error' => $e->getMessage(),
                'exception' => $e,
            ]);
        }
    }
}
