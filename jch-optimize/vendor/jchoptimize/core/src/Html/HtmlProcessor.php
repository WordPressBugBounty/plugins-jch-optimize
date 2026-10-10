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

namespace JchOptimize\Core\Html;

use _JchOptimizeVendor\V91\GuzzleHttp\Psr7\UriResolver;
use _JchOptimizeVendor\V91\Joomla\DI\ContainerAwareInterface;
use _JchOptimizeVendor\V91\Joomla\DI\ContainerAwareTrait;
use _JchOptimizeVendor\V91\Psr\Http\Message\UriInterface;
use _JchOptimizeVendor\V91\Psr\Log\LoggerAwareInterface;
use _JchOptimizeVendor\V91\Psr\Log\LoggerAwareTrait;
use JchOptimize\Core\Cdn\Cdn as CdnCore;
use JchOptimize\Core\Css\Components\CssUrl;
use JchOptimize\Core\Css\Parser as CssParser;
use JchOptimize\Core\Exception\InvalidArgumentException;
use JchOptimize\Core\Exception\PregErrorException;
use JchOptimize\Core\FeatureHelpers\LazyLoadExtended;
use JchOptimize\Core\Helper;
use JchOptimize\Core\Html\Callbacks\Cdn as CdnCallback;
use JchOptimize\Core\Html\Callbacks\CombineJsCss;
use JchOptimize\Core\Html\Callbacks\JavaScriptConfigureHelper;
use JchOptimize\Core\Html\Callbacks\LazyLoad;
use JchOptimize\Core\Html\Elements\Img;
use JchOptimize\Core\Html\Elements\Source;
use JchOptimize\Core\Optimize;
use JchOptimize\Core\Platform\PathsInterface;
use JchOptimize\Core\Platform\ProfilerInterface;
use JchOptimize\Core\Build\EditionInterface;
use JchOptimize\Core\Settings\Settings;
use JchOptimize\Core\Settings\SettingsRegistry;
use JchOptimize\Core\SystemUri\SystemUri;
use JchOptimize\Core\Uri\Utils;

use function defined;
use function implode;
use function ltrim;
use function preg_match;
use function preg_quote;
use function preg_replace;
use function preg_replace_callback;
use function str_contains;
use function str_replace;
use function str_starts_with;
use function strlen;
use function substr;

use const JCH_DEBUG;
use const PREG_SET_ORDER;

defined('_JCH_EXEC') or die('Restricted access');

/**
 * Class Processor
 *
 * @package JchOptimize\Core\Html
 *
 * This class interacts with the Parser passing over HTML elements, criteria and callbacks to parse for in the HTML
 * and maintains the processed HTML
 */
class HtmlProcessor implements LoggerAwareInterface, ContainerAwareInterface
{
    use ContainerAwareTrait;
    use LoggerAwareTrait;

    public bool $isAmpPage = false;

    /**
     * @var array $images Array of IMG elements requiring width/height attribute
     */
    public array $images = [];

    /**
     * @var string         Used to determine the end of useful string after parsing
     */
    private string $regexMarker = 'JCHREGEXMARKER';

    /**
     * @var string         HTML being processed
     */
    private string $html = '';

    public function __construct(
        private SettingsRegistry $params,
        private ProfilerInterface $jProfiler,
        private EditionInterface $edition
    )
    {
    }

    /**
     * Returns the HTML being processed
     */
    public function getHtml(): string
    {
        return $this->html;
    }

    public function setHtml(string $html): void
    {
        $this->html = $html;
        //If amp page then combine CSS and JavaScript is disabled and any feature dependent of
        // processing generated combined files, and also lazy load images.
        $this->isAmpPage = (bool)preg_match('#<html [^>]*?(?:&\#26A1;|\bamp\b)#i', $html);
        SystemUri::setDocumentBaseUri($this->findDocumentBaseUri());
    }

    public function processCombineJsCss(): void
    {
        if (
            $this->params->get(Settings::COMBINE_FILES_ENABLE)
            || $this->params->isEnabled(Settings::HTTP2_PUSH_ENABLE)
            || $this->params->getArray(Settings::REMOVE_CSS)
            || $this->params->getArray(Settings::REMOVE_JS)
        ) {
            try {
                $oParser = new Parser();
                $oParser->addExcludes(['noscript', 'template', 'script']);
                $this->setUpJsCssCriteria($oParser);

                /** @var CombineJsCss $combineJsCss */
                $combineJsCss = $this->container->get(CombineJsCss::class);
                $combineJsCss->setSection('head');
                $sProcessedHeadHtml = $oParser->processMatchesWithCallback($this->getHeadHtml(), $combineJsCss);
                $this->setHeadHtml($sProcessedHeadHtml);

                if ($this->params->isEnabled(Settings::BOTTOM_JS)) {
                    $combineJsCss->setSection('body');
                    $sProcessedBodyHtml = $oParser->processMatchesWithCallback($this->getBodyHtml(), $combineJsCss);
                    $this->setBodyHtml($sProcessedBodyHtml);
                }
            } catch (PregErrorException $oException) {
                $this->logger?->error('CombineJsCss failed ' . $oException->getMessage());
            }

            !JCH_DEBUG ?: $this->jProfiler->stop('CombineJsCss', true);
        }
    }

    protected function setUpJsCssCriteria(Parser $oParser): void
    {
        $oJsFilesElement = new ElementObject();
        $oJsFilesElement->setNamesArray(['script']);
        $oJsFilesElement->addNegAttrCriteriaRegex(
            'type!=(?:(?:text|application)/javascript|module)'
        );
        $oParser->addElementObject($oJsFilesElement);

        $oCssFileElement = new ElementObject();
        $oCssFileElement->voidElementOrStartTagOnly = true;
        $oCssFileElement->setNamesArray(['link']);
        $oCssFileElement->addNegAttrCriteriaRegex(
            'itemprop||disabled||type!=text/css||rel!=stylesheet'
        );
        $oParser->addElementObject($oCssFileElement);

        $oStyleElement = new ElementObject();
        $oStyleElement->setNamesArray(['style']);
        $oStyleElement->addNegAttrCriteriaRegex('scope||amp||type!=(?:text/(?:css|stylesheet))');
        $oParser->addElementObject($oStyleElement);
    }

    /**
     * @throws PregErrorException
     */
    public function getHeadHtml(): string
    {
        $regex = Parser::htmlHeadElementToken();
        preg_match("#{$regex}#iJ", $this->html, $matches);

        Parser::throwExceptionOnPregError();

        return $matches[0] . $this->regexMarker;
    }

    /**
     * @throws PregErrorException
     */
    public function setHeadHtml(string $html): void
    {
        $html = $this->cleanRegexMarker($html);
        $regex = Parser::htmlHeadElementToken();

        $this->html = preg_replace(
            "#{$regex}#iJ",
            Helper::cleanReplacement($html),
            $this->html,
            1
        );

        Parser::throwExceptionOnPregError();
    }

    protected function cleanRegexMarker(string $html): string
    {
        $cleanedHtml = preg_replace('#' . preg_quote($this->regexMarker, '#') . '.*+\z#s', '', $html);

        if ($cleanedHtml === null) {
            return $html;
        }

        return $cleanedHtml;
    }

    /**
     * @throws PregErrorException
     */
    public function getBodyHtml(): string
    {
        $regex = Parser::htmlBodyElementToken();
        preg_match("#{$regex}#siJ", $this->html, $aMatches);

        Parser::throwExceptionOnPregError();

        return $aMatches[0] . $this->regexMarker;
    }

    /**
     * @throws PregErrorException
     */
    public function setBodyHtml(string $html): void
    {
        $html = $this->cleanRegexMarker($html);
        $this->html = preg_replace(
            '#' . Parser::htmlBodyElementToken() . '#siJ',
            Helper::cleanReplacement($html),
            $this->html,
            1
        );

        Parser::throwExceptionOnPregError();
    }

    public function processImagesForApi(): array
    {
        try {
            $oParser = new Parser();
            $oParser->addExcludes(['script', 'noscript', 'style']);

            $oImgElement = new ElementObject();
            $oImgElement->voidElementOrStartTagOnly = true;
            $oImgElement->setNamesArray(['img', 'source']);
            $oImgElement->addPosAttrCriteriaRegex('src(?:set)?');
            $oParser->addElementObject($oImgElement);
            unset($oImgElement);

            $oBgElement = new ElementObject();
            $oBgElement->voidElementOrStartTagOnly = true;
            $oBgElement->addPosAttrCriteriaRegex('style*=' . CssParser::cssUrlToken());
            $oParser->addElementObject($oBgElement);
            unset($oBgElement);

            $matches = $oParser->findMatches($this->getBodyHtml(), PREG_SET_ORDER);
            $images = [];

            foreach ($matches as $match) {
                $element = HtmlElementBuilder::load($match[0]);

                if ($element instanceof Img) {
                    $src = $element->getSrc();

                    if ($src instanceof UriInterface) {
                        $images[] = (string)$src;
                    }

                    $srcset = $element->attributeValue('srcset');

                    if ($srcset !== false) {
                        $srcsetImages = Helper::extractUrlsFromSrcset($srcset);

                        foreach ($srcsetImages as $srcsetImage) {
                            $images[] = (string)$srcsetImage;
                        }
                    }
                } elseif ($element instanceof Source) {
                    $srcset = $element->attributeValue('srcset');

                    if ($srcset !== false) {
                        $srcsetImages = Helper::extractUrlsFromSrcset($srcset);
                        foreach ($srcsetImages as $srcsetImage) {
                            $images[] = (string)$srcsetImage;
                        }
                    }
                } else {
                    $style = $element->getStyle();

                    if ($style !== false) {
                        if (preg_match('#' . CssParser::cssUrlToken() . '#i', $style, $matches)) {
                            try {
                                $cssUrl = CssUrl::load($matches[0]);
                                $images[] = (string)$cssUrl->getUri();
                            } catch (InvalidArgumentException) {
                                continue;
                            }
                        }
                    }
                }
            }

            return $images;
        } catch (PregErrorException $oException) {
            $this->logger?->error('ProcessApiImages failed ' . $oException->getMessage());
        }

        return [];
    }

    /**
     * @throws PregErrorException
     */
    public function processLazyLoad(): void
    {
        $lazyLoadFlag = $this->params->isEnabled(Settings::LAZYLOAD_ENABLE) && !$this->isAmpPage;

        if (
            $lazyLoadFlag
            || $this->params->isEnabled(Settings::HTTP2_PUSH_ENABLE)
            || $this->params->isEnabled(Settings::LOAD_AVIF_WEBP_IMAGES)
            || $this->params->isEnabled(Settings::LOAD_RESPONSIVE_IMAGES)
            || $this->params->isEnabled(Settings::LCP_IMAGES_ENABLE)
            || (
                JCH_DEBUG
                && ($this->params->isEnabled(Settings::ELEMENTS_ABOVE_FOLD_MARKER)
                    || $this->params->isEnabled(Settings::CRITICAL_CSS_CONFIGURE_HELPER))
            )
        ) {
            !JCH_DEBUG ?: $this->jProfiler->start('LazyLoadImages');

            $bodyHtml = $this->getBodyHtml();
            $showAboveFoldMarker = JCH_DEBUG
                && ($this->params->isEnabled(Settings::ELEMENTS_ABOVE_FOLD_MARKER)
                    || $this->params->isEnabled(Settings::CRITICAL_CSS_CONFIGURE_HELPER));
            $adjustAboveFoldMarkerCount = JCH_DEBUG
                && $this->params->isEnabled(Settings::ELEMENTS_ABOVE_FOLD_MARKER);

            $aboveFoldOffset = $adjustAboveFoldMarkerCount && str_starts_with(ltrim($bodyHtml), '<body') ? 1 : 0;
            $aboveFoldBody = $this->getAboveFoldHtml($bodyHtml, $aboveFoldOffset);
            $aboveFoldBodyLen = strlen($aboveFoldBody);
            $belowFoldBody = substr($bodyHtml, $aboveFoldBodyLen);

            $headHtml = $this->getHeadHtml();

            try {
                $http2Args = [
                    'section' => 'above_fold',
                    'lazyload' => $lazyLoadFlag,
                    'parent' => ''
                ];

                $aboveFoldParser = new Parser();
                //language=RegExp
                $this->setupLazyLoadCriteria($aboveFoldParser, 'above_fold', $lazyLoadFlag);
                /** @var LazyLoad $http2Callback */
                $http2Callback = $this->getContainer()->get(LazyLoad::class);
                $http2Callback->setLazyLoadArgs($http2Args);
                $processedHeadHtml = $aboveFoldParser->processMatchesWithCallback($headHtml, $http2Callback);
                $this->setHeadHtml($processedHeadHtml);
                $processedAboveFoldBody = $aboveFoldParser->processMatchesWithCallback($aboveFoldBody, $http2Callback);

                $belowFoldParser = new Parser();
                $lazyLoadArgs = [
                    'section' => 'below_fold',
                    'lazyload' => $lazyLoadFlag,
                    'parent' => '',
                ];

                $this->setupLazyLoadCriteria($belowFoldParser, 'below_fold', $lazyLoadFlag);
                /** @var LazyLoad $lazyLoadCallback */
                $lazyLoadCallback = $this->getContainer()->get(LazyLoad::class);
                $lazyLoadCallback->setLazyLoadArgs($lazyLoadArgs);
                $processedBelowFoldHtml = $belowFoldParser->processMatchesWithCallback(
                    $belowFoldBody,
                    $lazyLoadCallback
                );

                $marker = '';

                if ($showAboveFoldMarker) {
                    $marker = <<<HTML
<span id="jchoptimize-elements-marker" style="position: relative;"></span>
HTML;
                }

                $this->setBodyHtml(
                    $this->cleanRegexMarker($processedAboveFoldBody) . $marker . $processedBelowFoldHtml
                );
            } catch (PregErrorException $oException) {
                $this->logger?->error('Lazy-load failed: ' . $oException->getMessage());
            }

            !JCH_DEBUG ?: $this->jProfiler->stop('LazyLoadImages', true);
        }
    }

    protected function setupLazyLoadCriteria(Parser $oParser, string $bDeferred, bool $lazyLoad): void
    {
        $oParser->addExcludes(['script', 'noscript', 'textarea']);

        $oImgElement = new ElementObject();
        $oImgElement->voidElementOrStartTagOnly = true;
        $oImgElement->setNamesArray(['img']);
        $oImgElement->addNegAttrCriteriaRegex('(?:data|original)-src');
        $oParser->addElementObject($oImgElement);
        unset($oImgElement);

        $oInputElement = new ElementObject();
        $oInputElement->voidElementOrStartTagOnly = true;
        $oInputElement->setNamesArray(['input']);
        $oInputElement->addPosAttrCriteriaRegex('type==image');
        $oParser->addElementObject($oInputElement);
        unset($oInputElement);

        $oPictureElement = new ElementObject();
        $oPictureElement->setNamesArray(['picture']);
        $oParser->addElementObject($oPictureElement);
        unset($oPictureElement);

        if ($this->edition->isPro()) {
            /** @see LazyLoadExtended::setupLazyLoadExtended() */
            $this->getContainer()->get(LazyLoadExtended::class)->setupLazyLoadExtended($oParser, $bDeferred, $lazyLoad);
        }
    }

    public function processImageAttributes(): void
    {
        if (
            $this->params->isEnabled(Settings::IMG_ATTRIBUTES_ENABLE)
            /*|| ($this->params->get(Settings::LAZYLOAD_ENABLE, '0')
                && $this->params->get(Settings::LAZYLOAD_AUTOSIZE, '0')) */
            || $this->edition->isPro() && $this->params->isEnabled(Settings::LOAD_RESPONSIVE_IMAGES)
            || $this->edition->isPro() && $this->params->isEnabled(Settings::LCP_IMAGES_ENABLE)
        ) {
            !JCH_DEBUG ?: $this->jProfiler->start('ProcessImageAttributes');

            $oParser = new Parser();

            $oImgElement = new ElementObject();
            $oImgElement->setNamesArray(['img']);
            $oImgElement->voidElementOrStartTagOnly = true;
            $oImgElement->addNegAttrCriteriaRegex([
                ['pos' => 'width==[0-9]+'],
                ['pos' => 'height==[0-9]+']
            ]);
            //$oImgElement->addNegAttrCriteriaRegex('srcset');
            $oParser->addElementObject($oImgElement);

            try {
                $this->images = $oParser->findMatches($this->getBodyHtml());
            } catch (PregErrorException $oException) {
                $this->logger?->error('Image Attributes matches failed: ' . $oException->getMessage());
            }

            !JCH_DEBUG ?: $this->jProfiler->stop('ProcessImageAttributes', true);
        }
    }

    /**
     * Returns the <base href> of the HTML resolved against the current page, or null if it doesn't set one
     */
    private function findDocumentBaseUri(): ?UriInterface
    {
        if ($this->html === '') {
            return null;
        }

        $oBaseParser = new Parser();
        $oBaseElement = new ElementObject();
        $oBaseElement->setNamesArray(['base']);
        $oBaseElement->voidElementOrStartTagOnly = true;
        $oBaseElement->addPosAttrCriteriaRegex('href');
        $oBaseParser->addElementObject($oBaseElement);

        try {
            $aMatches = $oBaseParser->findMatches($this->getHeadHtml());
            $href = empty($aMatches[0]) ? '' : HtmlElementBuilder::load($aMatches[0][0])->attributeValue('href');
        } catch (PregErrorException) {
            $href = '';
        }

        if ((string)$href === '') {
            return null;
        }

        return UriResolver::resolve(SystemUri::currentUri(), Utils::uriFor($href));
    }

    public function processCdn(): void
    {
        if (
            !$this->params->isEnabled(Settings::COOKIELESSDOMAIN_ENABLE)
            || (
                $this->params->isEmpty(Settings::COOKIELESSDOMAIN)
                && $this->params->isEmpty(Settings::COOKIELESSDOMAIN_2)
                && $this->params->isEmpty(Settings::COOKIELESSDOMAIN_3)
            )
        ) {
            return;
        }

        !JCH_DEBUG ?: $this->jProfiler->start('ProcessCDN');

        /** @var CdnCore $cdnCore */
        $cdnCore = $this->getContainer()->get(CdnCore::class);

        $staticFiles = $cdnCore->getCdnFileTypes();
        $sf = implode('|', $staticFiles);
        $oUri = SystemUri::currentUri();
        $port = $oUri->getPort();

        if (empty($port)) {
            $port = ':80';
        }

        $host = '(?:www\.)?' . preg_quote(preg_replace('#^www\.#i', '', $oUri->getHost()), '#') . '(?:' . $port . ')?';
        $baseUri = SystemUri::documentBaseUri();

        //This part should match the scheme and host of a local file
        //language=RegExp
        $localhost = '(?:\s*+(?:(?>https?:)?//' . $host . ')?)(?!http|//)';
        //language=RegExp
        $valueMatch = '(?!data:image)'
            . '(?=' . $localhost . ')'
            . '(?=((?<=")(?>\.?[^.>"?]*+)*?\.(?>' . $sf . ')(?:[?\#][^>"]*+)?(?=")'
            . '|(?<=\')(?>\.?[^.>\'?]*+)*?\.(?>' . $sf . ')(?:[?\#][^>\']*+)?(?=\')'
            . '|(?<=\()(?>\.?[^.>)?]*+)*?\.(?>' . $sf . ')(?:[?\#][^>)]*+)?(?=\))'
            . '|(?<=^|[=\s,])(?>\.?[^.>\s?]*+)*?\.(?>' . $sf . ')(?:[?\#][^>\s]*+)?(?=[\s>]|$)))';

        try {
            //Process cdn for elements with href or src attributes
            $oSrcHrefParser = new Parser();
            $oSrcHrefParser->addExcludes(['script']);
            $this->setUpCdnSrcHrefCriteria($oSrcHrefParser);

            /** @var CdnCallback $cdnCallback */
            $cdnCallback = $this->getContainer()->get(CdnCallback::class);
            $cdnCallback->setBaseUri($baseUri);
            $cdnCallback->setLocalhost($host);
            $cdnCallback->setSearchRegex($valueMatch);
            $sCdnHtml = $oSrcHrefParser->processMatchesWithCallback($this->getFullHtml(), $cdnCallback);
            unset($oSrcHrefParser);

            $this->setFullHtml($sCdnHtml);

            //Process cdn for CSS urls in style attributes or <style/> elements
            $oUrlParser = new Parser();
            $oUrlParser->addExcludes(['script']);
            $this->setUpCdnUrlCriteria($oUrlParser);
            $cdnCallback->setContext('cssurl');
            $sCdnUrlHtml = $oUrlParser->processMatchesWithCallback($this->getFullHtml(), $cdnCallback);
            unset($oUrlParser);

            $this->setFullHtml($sCdnUrlHtml);

            //Process cdn for elements with srcset attributes
            $oSrcsetParser = new Parser();
            $oSrcsetParser->addExcludes(['script', 'style']);

            $oSrcsetElement = new ElementObject();
            $oSrcsetElement->voidElementOrStartTagOnly = true;
            $oSrcsetElement->setNamesArray(['img', 'source']);
            $oSrcsetElement->addPosAttrCriteriaRegex('(?:data-)?srcset');

            $oSrcsetParser->addElementObject($oSrcsetElement);
            $cdnCallback->setContext('srcset');
            $sCdnSrcsetHtml = $oSrcsetParser->processMatchesWithCallback($this->getBodyHtml(), $cdnCallback);
            unset($oSrcsetParser);
            unset($oSrcsetElement);

            $this->setBodyHtml($sCdnSrcsetHtml);
        } catch (PregErrorException $oException) {
            $this->logger?->error('Cdn failed :' . $oException->getMessage());
        }

        !JCH_DEBUG ?: $this->jProfiler->stop('ProcessCDN', true);
    }

    protected function setUpCdnSrcHrefCriteria(Parser $oParser): void
    {
        $oSrcElement = new ElementObject();
        $oSrcElement->voidElementOrStartTagOnly = true;
        $oSrcElement->setNamesArray(['img', 'script', 'source', 'input']);
        $oSrcElement->addPosAttrCriteriaRegex('(?:data-)?src');
        $oParser->addElementObject($oSrcElement);
        unset($oSrcElement);

        $oHrefElement = new ElementObject();
        $oHrefElement->voidElementOrStartTagOnly = true;
        $oHrefElement->setNamesArray(['a', 'link', 'image']);
        $oHrefElement->addPosAttrCriteriaRegex('(?:xlink:)?href');
        $oParser->addElementObject($oHrefElement);
        unset($oHrefElement);

        $oVideoElement = new ElementObject();
        $oVideoElement->voidElementOrStartTagOnly = true;
        $oVideoElement->setNamesArray(['video']);
        $oVideoElement->addPosAttrCriteriaRegex('(?:src|poster)');
        $oParser->addElementObject($oVideoElement);
        unset($oVideoElement);

        $oMediaElement = new ElementObject();
        $oMediaElement->voidElementOrStartTagOnly = true;
        $oMediaElement->setNamesArray(['meta']);
        $oMediaElement->addPosAttrCriteriaRegex('content');
        $oParser->addElementObject($oMediaElement);
        unset($oMediaElement);

        $jsonElement = new ElementObject();
        $jsonElement->voidElementOrStartTagOnly = false;
        $jsonElement->setNamesArray(['script']);
        $jsonElement->addPosAttrCriteriaRegex('type==application/ld\+json');
        $oParser->addElementObject($jsonElement);
        unset($jsonElement);
    }

    public function getFullHtml(): string
    {
        return $this->html . $this->regexMarker;
    }

    public function setFullHtml(string $sHtml): void
    {
        $this->html = $this->cleanRegexMarker($sHtml);
    }

    protected function setUpCdnUrlCriteria(Parser $oParser): void
    {
        $oElements = new ElementObject();
        $oElements->voidElementOrStartTagOnly = true;
        $oElements->addPosAttrCriteriaRegex('style*=' . CssParser::cssUrlToken());
        $oParser->addElementObject($oElements);
        unset($oElements);

        $oStyleElement = new ElementObject();
        $oStyleElement->setNamesArray(['style']);
        $oStyleElement->addPosContentCriteriaRegex(CssParser::cssUrlToken());
        $oParser->addElementObject($oStyleElement);
        unset($oStyleElement);
    }

    public function processModulesForPreload(): array
    {
        try {
            $parser = new Parser();
            $parser->addExcludes(['noscript']);

            $element = new ElementObject();
            $element->setNamesArray(['script']);
            $element->addPosAttrCriteriaRegex('type==module');
            $element->addPosAttrCriteriaRegex('src');

            $parser->addElementObject($element);

            return $parser->findMatches($this->getFullHtml(), PREG_SET_ORDER);
        } catch (PregErrorException $e) {
            $this->logger?->error('ProcessModulesForPreload failed ' . $e->getMessage());
        }

        return [];
    }

    public function processDataFromCacheScriptToken(string $token): void
    {
        try {
            $parser = new Parser();
            $element = new ElementObject();
            $element->setNamesArray(['script']);
            $element->addPosAttrCriteriaRegex('type==application/(?:ld\+)?json');
            $element->addPosAttrCriteriaRegex('class~=joomla-script-options');
            $parser->addElementObject($element);

            $headHtml = $this->getHeadHtml();

            $matches = $parser->findMatches($headHtml);

            if (!empty($matches[0])) {
                $tokenized = preg_replace('#"csrf.token":"\K[^"]++#', $token, $matches[0]);
                $newHeadHtml = str_replace($matches[0], $tokenized, $headHtml);
                $this->setHeadHtml($newHeadHtml);
            }
        } catch (PregErrorException $e) {
            $this->logger?->error('ProcessDataFromCache failed ' . $e->getMessage());
        }
    }

    public function processAutoLcp(): void
    {
        try {
            $parser = new Parser();
            $element = new ElementObject();
            $element->setNamesArray(['link']);
            $element->voidElementOrStartTagOnly = true;
            $element->addPosAttrCriteriaRegex('class==jchoptimize-auto-lcp');
            $parser->addElementObject($element);

            $headHtml = $this->getHeadHtml();
            $cleanedHtml = $parser->removeMatches($headHtml);
            $this->setHeadHtml($cleanedHtml);
        } catch (PregErrorException $e) {
            $this->logger?->error('ProcessAutoLcp failed ' . $e->getMessage());
        }
    }

    public function removeScriptsFromHtml(string $html): string
    {
        try {
            $parser = new Parser();
            $element = new ElementObject();
            $element->setNamesArray(['script', 'style']);
            $parser->addElementObject($element);

            return $parser->removeMatches($html);
        } catch (PregErrorException $e) {
            $this->logger?->error('RemoveScriptsFromHtml failed ' . $e->getMessage());

            return $html;
        }
    }

    public function processJavaScriptForConfigureHelper(): array
    {
        Optimize::setPcreLimits();
        $dynamicScripts = [];

        try {
            $parser = new Parser();
            $scriptElement = new ElementObject();
            $scriptElement->setNamesArray(['script']);
            $scriptElement->addNegAttrCriteriaRegex(
                "nomodule||type!=(?:module|(?:text|application)/javascript)"
            );
            $parser->addElementObject($scriptElement);
            $configureHelperCallback = $this->getContainer()->get(JavaScriptConfigureHelper::class);
            if ($configureHelperCallback instanceof JavaScriptConfigureHelper) {
                $configureHelperCallback->setSection('head');
                $parser->processMatchesWithCallback($this->getHeadHtml(), $configureHelperCallback);
                $configureHelperCallback->setSection('body');
                $parser->processMatchesWithCallback($this->getBodyHtml(), $configureHelperCallback);
                $dynamicScripts = $configureHelperCallback->getScripts();
            }
        } catch (PregErrorException $e) {
            $this->logger?->error('ProcessJavaScriptForConfigureHelper failed ' . $e->getMessage());
        }

        return $dynamicScripts;
    }

    public function getAboveFoldHtml(string $html, int $offset = 0): string
    {
        $aboveFoldHtml = '';
        $ex = Parser::htmlElementsToken(['script'])
            . '|' . Parser::htmlElementsToken(['style'])
            . '|' . Parser::htmlCommentToken();
        $regex = "#(?>{$ex}|</|[^<]++)*+(?:(?:<[0-9a-z!]++[^>]*+>[^<]*+(?><[^0-9a-z!][^<]*+)*+)|$)#six";
        preg_replace_callback(
            $regex,
            /** @var string[] $m */
            function (array $m) use (&$aboveFoldHtml): string {
                $aboveFoldHtml .= $m[0];

                return $m[0];
            },
            $html,
            $this->getElementAboveFoldCount() + $offset
        );

        return $aboveFoldHtml;
    }

    public function getElementAboveFoldCount(): int
    {
        $currentUrl = (string)SystemUri::currentUri();
        $default = $this->params->getInt(Settings::ELEMENTS_ABOVE_FOLD);
        /** @var PathsInterface $paths */
        $paths = $this->getContainer()->get(PathsInterface::class);

        if (SystemUri::homePageAbsolute($paths) == $currentUrl) {
            //Use default here for backwards compatibility
            return (int)$this->params->get(Settings::ELEMENTS_ABOVE_FOLD_HOME, $default);
        }

        $candidates = $this->params->getArray(Settings::ELEMENTS_ABOVE_FOLD_PER_PAGE);

        foreach ($candidates as $candidate) {
            if (str_contains($currentUrl, $candidate['url'])) {
                return (int)$candidate['elements'];
            }
        }

        return $default;
    }
}
