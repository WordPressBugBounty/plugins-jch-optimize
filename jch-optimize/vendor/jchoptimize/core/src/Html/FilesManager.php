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

use _JchOptimizeVendor\V91\GuzzleHttp\Psr7\Uri;
use _JchOptimizeVendor\V91\GuzzleHttp\Psr7\UriResolver;
use _JchOptimizeVendor\V91\Joomla\DI\ContainerAwareInterface;
use _JchOptimizeVendor\V91\Joomla\DI\ContainerAwareTrait;
use _JchOptimizeVendor\V91\Psr\Http\Message\UriInterface;
use CodeAlfa\Minify\Css;
use CodeAlfa\Minify\Js;
use JchOptimize\Core\Exception\PropertyNotFoundException;
use JchOptimize\Core\FeatureHelpers\Fonts;
use JchOptimize\Core\FileInfo;
use JchOptimize\Core\Helper;
use JchOptimize\Core\Html\CssLayout\CssDecision;
use JchOptimize\Core\Html\CssLayout\CssItem;
use JchOptimize\Core\Html\Elements\Link;
use JchOptimize\Core\Html\Elements\Script;
use JchOptimize\Core\Html\Elements\Style;
use JchOptimize\Core\Html\Excludes\SectionExcludes;
use JchOptimize\Core\Html\JsLayout\JsItem;
use JchOptimize\Core\Html\JsLayout\ScriptDecision;
use JchOptimize\Core\Platform\ExcludesInterface;
use JchOptimize\Core\Build\EditionInterface;
use JchOptimize\Core\Settings\Settings;
use JchOptimize\Core\Settings\SettingsRegistry;
use JchOptimize\Core\SystemUri\SystemUri;
use JchOptimize\Core\Uri\OriginClassifier;

use function defined;
use function extension_loaded;
use function get_class;
use function in_array;
use function preg_match;
use function str_contains;


defined('_JCH_EXEC') or die('Restricted access');

/**
 * Handles the exclusion and replacement of files in the HTML based on set parameters, This class is called each
 * time a match is encountered in the HTML
 */
class FilesManager implements ContainerAwareInterface
{
    use ContainerAwareTrait;

    /**
     * @var array $aCss Multidimensional array of css files to combine
     */
    public array $aCss = [[]];

    /**
     * @var array $aJs Multidimensional array of js files to combine
     */
    public array $aJs = [[]];

    /**
     * @var int $iIndex_js Current index of js files to be combined
     */
    public int $iIndex_js = 0;

    /**
     * @var int $iIndex_css Current index of css files to be combined
     */
    public int $iIndex_css = 0;

    protected ?HtmlElementInterface $element = null;

    public ?SectionExcludes $sectionExcludes = null;

    /**
     * @var array $cssReplacements Array of CSS matches to be removed
     */
    public array $cssReplacements = [[]];

    /**
     * @var array $jsReplacements Array of JavaScript matched to be removed
     */
    public array $jsReplacements = [[]];

    /**
     * @var string|HtmlElementInterface $replacement String to replace the matched link
     */
    protected string|HtmlElementInterface $replacement = '';

    /**
     * @var array  Array to hold files to check for duplicates
     */
    protected array $aUrls = [];

    /** @var CssItem[] */
    public array $cssTimeLine = [];

    /** @var JsItem[] */
    public array $jsTimeLine = [];

    private array $emittedCssGroups = [];

    private array $emittedJsGroups = [];

    private int $currentJsBundleSize = 0;

    private int $currentCssBundleSize = 0;

    private ?int $currentSize = 0;

    /**
     * Private constructor, need to implement a singleton of this class
     */
    public function __construct(
        private SettingsRegistry $params,
        private ExcludesInterface $platformExcludes,
        private OriginClassifier $classifier,
        private FileSizeResolverInterface $fileSizeResolver,
        private EditionInterface $edition
    ) {
    }

    public function setExcludes(SectionExcludes $sectionExcludes): void
    {
        $this->sectionExcludes = $sectionExcludes;
    }

    /**
     * @param HtmlElementInterface $element
     *
     * @return string
     */
    public function processFiles(HtmlElementInterface $element): string
    {
        $this->element = $element;
        //By default, we'll return the match and save info later and what is to be removed
        $this->replacement = $element;

        if ($this->isDataUri($element)) {
            return (string)$element;
        }

        if ($element instanceof Script) {
            $this->processScript($element);
        } elseif ($element instanceof Style || $element instanceof Link) {
            $this->processCss($element);
        }

        return (string)$this->replacement;
    }

    protected function getElement(): HtmlElementInterface
    {
        if ($this->element instanceof HtmlElementInterface) {
            return $this->element;
        }

        throw new PropertyNotFoundException('HTMLElement not set in ' . get_class($this));
    }

    private function isDataUri(HtmlElementInterface $element): bool
    {
        //Exclude invalid urls
        if (
            $element instanceof Script
            && ($uri = $element->getSrc()) instanceof UriInterface
            && $uri->getScheme() == 'data'
        ) {
            return true;
        } elseif (
            $element instanceof Link
            && ($uri = $element->getHref()) instanceof UriInterface
            && $uri->getScheme() == 'data'
        ) {
            return true;
        }

        return false;
    }

    private function processCss(Link|Style $cssEl): void
    {
        if ($cssEl instanceof Link) {
            $uri = $cssEl->getHref();
            if (!$uri instanceof UriInterface) {
                return;
            }

            //Get media value if attribute set
            $media = $this->getMediaAttribute();

            if ($media == 'none' || $this->mediaValueWillChangeOnLoad($cssEl)) {
                return;
            }

            $isGoogleFont = $uri->getHost() == 'fonts.googleapis.com';

            //process google font files or other CSS files added to be optimized
            if (
                $this->edition->isPro()
                && $this->params->isEnabled(Settings::OPTIMIZE_FONTS_ENABLE)
                && ($isGoogleFont
                    || Helper::findExcludes($this->params->getArray(Settings::OPTIMIZE_FONT_FILES), (string)$uri))
            ) {
                /** @see Fonts::pushFileToStylesheetPreloads() */
                $this->container->get(Fonts::class)->pushFileToStylesheetPreloads($uri, $media);
                $this->replacement = '';

                return;
            }

            // Google serves a different version for different browsers, which creates problems when we cache it,
            // so it's left as it is. Other files listed to be optimized are combined as usual.
            if ($isGoogleFont) {
                return;
            }
        } elseif (!$cssEl->hasChildren()) {
            return;
        }

        $decision = $this->analyzeCss($cssEl);
        $this->applyCssDecision($cssEl, $decision);
    }

    private function analyzeCss(Link|Style $cssEl): CssDecision
    {
        $decision = new CssDecision();

        if ($cssEl instanceof Link) {
            $uri = $cssEl->getHref();

            $decision->isSensitive = $this->isSensitiveExternal($cssEl, $uri);

            //process excludes for css urls
            if (
                $this->excludeGenericUrls($uri)
                || (
                    $this->sectionExcludes !== null
                    && Helper::findExcludes($this->sectionExcludes->peo->cssUrls, (string)$uri)
                )
            ) {
                $decision->isExcluded = true;

                return $decision;
            }
        } else {
            $decision->isInline = true;
            $content = $cssEl->getChildren()[0];
            $contentOpt = Css::optimize($content);
            if (
                $this->sectionExcludes !== null
                && Helper::findExcludes($this->sectionExcludes->peo->cssScriptPatterns, $contentOpt, 'css')
                || !$this->params->isEnabled(Settings::INLINE_STYLE)
                || $this->params->isEnabled(Settings::EXCLUDE_ALL_STYLES)
            ) {
                $decision->isExcluded = true;

                return $decision;
            }
        }

        $decision->isProcessed = true;

        return $decision;
    }


    private function getMediaAttribute(): string
    {
        return (string)($this->getElement()->attributeValue('media') ?: '');
    }

    private function excludeGenericUrls(UriInterface $uri): bool
    {
        //Exclude unsupported urls
        if ($uri->getScheme() == 'https' && !extension_loaded('openssl')) {
            return true;
        }

        $resolvedUri = UriResolver::resolve(SystemUri::documentBaseUri(), $uri);

        //Exclude files from external extensions if parameter not set (PEO)
        if (!$this->params->isEnabled(Settings::INCLUDE_ALL_EXTENSIONS)) {
            if (
                $this->classifier->isInternal($resolvedUri)
                && preg_match('#' . $this->platformExcludes->extensions() . '#i', (string)$uri)
            ) {
                return true;
            }
        }

        //Exclude all external and dynamic files
        if (!$this->params->isEnabled(Settings::PHP_AND_EXTERNAL)) {
            if (
                !$this->classifier->isInternal($resolvedUri)
                || !Helper::isStaticFile($uri->getPath())
            ) {
                return true;
            }
        }

        return false;
    }

    /**
     * Checks if a file appears more than once on the page so that it's not duplicated in the combined files
     *
     * @param UriInterface $uri Url of file
     *
     * @return bool        True if already included
     * @since
     */
    public function isDuplicated(UriInterface $uri): bool
    {
        $url = Uri::composeComponents('', $uri->getAuthority(), $uri->getPath(), $uri->getQuery(), '');
        $return = in_array($url, $this->aUrls);

        if (!$return) {
            $this->aUrls[] = $url;
        }

        return $return;
    }

    private function updateIndex(ScriptDecision|CssDecision $decision): void
    {
        $combineFiles = $this->params->isEnabled(Settings::COMBINE_FILES);
        $smartCombine = $this->params->isEnabled(Settings::SMART_COMBINE);

        $element = $this->getElement();
        $lastItem = null;
        $index = null;
        $bundleSize = null;

        if ($element instanceof Script && !empty($this->aJs[$this->iIndex_js] ?? [])) {
            $lastItem = end($this->jsTimeLine);
            $index =& $this->iIndex_js;
            $bundleSize =& $this->currentJsBundleSize;
        } elseif (
            ($element instanceof Link || $element instanceof Style)
            && !empty($this->aCss[$this->iIndex_css] ?? [])
        ) {
            $lastItem = end($this->cssTimeLine);
            $index =& $this->iIndex_css;
            $bundleSize =& $this->currentCssBundleSize;
        }

        if ($index === null || $bundleSize === null) {
            return;
        }

        $shouldStartNewBundle = !$combineFiles || $this->hasGroupBoundary($lastItem, $decision);

        if ($this->edition->isPro() && $smartCombine) {
            /** @var SmartCombinePlanner $smartCombinePlanner */
            $smartCombinePlanner = $this->container->get(SmartCombinePlanner::class);
            $shouldStartNewBundle = $smartCombinePlanner->shouldStartNewBundle(
                hasExistingItems: true,
                combineFiles: $combineFiles,
                smartCombine: true,
                hasGroupBoundary: $this->hasGroupBoundary($lastItem, $decision),
                currentBundleSize: $bundleSize,
                nextFileSize: $this->currentSize
            );
        }

        if ($shouldStartNewBundle) {
            $index++;
            $bundleSize = 0;
        }
    }

    private function hasGroupBoundary(mixed $lastItem, ScriptDecision|CssDecision $decision): bool
    {
        if ($lastItem instanceof JsItem && $decision instanceof ScriptDecision) {
            return $lastItem->isGroupBoundary($decision);
        }

        if ($lastItem instanceof CssItem) {
            return $lastItem->isGroupBoundary();
        }

        return false;
    }

    private function processScript(Script $script): void
    {
        if ($script->hasAttribute('src')) {
            $uri = $script->getSrc();

            if (!$uri instanceof UriInterface) {
                return;
            }

            if ($this->isDuplicated($uri)) {
                $this->replacement = '';

                return;
            }
        }

        $decision = $this->analyzeScript($script);
        $this->applyScriptDecision($script, $decision);
    }

    private function analyzeScript(Script $script): ScriptDecision
    {
        $decision = new ScriptDecision();
        $decision->isDeferred = Helper::isScriptDeferred($script);

        if ($script->hasAttribute('src')) {
            $uri = $script->getSrc();
            $decision->isSensitive = $this->isSensitiveExternal($script, $uri);

            if ($this->sectionExcludes !== null) {
                $url = (string)$uri;
                // Process PEO / IEO excludes for JS URLs (including dontmove)
                foreach ($this->sectionExcludes->peo->jsUrlRules as $rule) {
                    if ($rule->url !== null && Helper::findExcludes([$rule->url], $url)) {
                        $decision->isExcluded = true;
                        $decision->isGate = $rule->dontMove;
                        $decision->isIeo = $rule->ignoreExecutionOrder;

                        return $decision;
                    }
                }

                foreach ($this->sectionExcludes->criticalJs->urls as $criticalJs) {
                    //Don't return; may also be processed
                    if (Helper::findExcludes([$criticalJs], $url)) {
                        $decision->isCritical = true;
                    }
                }
            }

            if ($this->excludeGenericUrls($uri)) {
                $decision->isExcluded = true;

                return $decision;
            }
        } else {
            $content = implode('', $script->getChildren());

            if ($this->sectionExcludes !== null) {
                $content = Js::optimize($content);

                foreach ($this->sectionExcludes->peo->jsScriptRules as $rule) {
                    if ($rule->script !== null && Helper::findExcludes([$rule->script], $content)) {
                        //If 'dontmove', don't add to excludes
                        $decision->isExcluded = true;
                        $decision->isGate = $rule->dontMove;
                        $decision->isIeo = $rule->ignoreExecutionOrder;

                        return $decision;
                    }
                }

                foreach ($this->sectionExcludes->criticalJs->scripts as $criticalScript) {
                    //Don't return; may also be processed
                    if (Helper::findExcludes([$criticalScript], $content)) {
                        $decision->isCritical = true;
                    }
                }
            }

            //Exclude all scripts if options set
            if (
                !$this->params->isEnabled(Settings::INLINE_SCRIPTS)
                || $this->params->isEnabled(Settings::EXCLUDE_ALL_SCRIPTS)
            ) {
                $decision->isExcluded = true;

                return $decision;
            }
        }

        $decision->isProcessed = !$decision->isDeferred;

        return $decision;
    }

    private function mediaValueWillChangeOnLoad(Link $link): bool
    {
        return str_contains((string)($link->attributeValue('onload') ?: ''), 'media');
    }

    private function hasSensitiveAttributes(HtmlElementInterface $element): bool
    {
        return $element->hasAttribute('integrity')
            || $element->hasAttribute('crossorigin')
            || $element->hasAttribute('referrerpolicy');
    }

    private function isExternal(UriInterface $uri): bool
    {
        $resolvedUri = UriResolver::resolve(SystemUri::documentBaseUri(), $uri);

        return !$this->classifier->isInternal($resolvedUri);
    }

    private function isSensitiveExternal(HtmlElementInterface $element, UriInterface $uri): bool
    {
        return $this->hasSensitiveAttributes($element) && $this->isExternal($uri);
    }

    private function applyScriptDecision(Script $script, ScriptDecision $decision): void
    {
        $ordinal = count($this->jsTimeLine);

        if ($decision->isExcluded) {
            $this->jsTimeLine[] = JsItem::excluded(
                ordinal: $ordinal,
                isGate: $decision->isGate,
                isIeo: $decision->isIeo,
                isDeferred: $decision->isDeferred,
                isSensitive: $decision->isSensitive,
                node: clone $script
            );

            return;
        }

        if ($decision->isSensitive) {
            $this->jsTimeLine[] = JsItem::sensitive(
                ordinal: $ordinal,
                isExcluded: $decision->isExcluded,
                isGate: $decision->isGate,
                isIeo: $decision->isIeo,
                isDeferred: $decision->isDeferred,
                isCritical: $decision->isCritical,
                node: clone $script
            );

            return;
        }

        if ($decision->isDeferred) {
            $this->jsTimeLine[] = JsItem::deferred(
                ordinal: $ordinal,
                isCritical: $decision->isCritical,
                node: clone $script
            );

            return;
        }

        if (
            $this->edition->isPro()
            && $this->params->isEnabled(Settings::COMBINE_FILES)
            && $this->params->isEnabled(Settings::SMART_COMBINE)
        ) {
            $this->currentSize = $this->fileSizeResolver->resolve($script);
        }

        $this->updateIndex($decision);
        $groupIndex = $this->iIndex_js;
        $this->aJs[$this->iIndex_js][] = new FileInfo(clone $script);
        $this->jsReplacements[$this->iIndex_js][] = $script;

        if (!isset($this->emittedJsGroups[$groupIndex])) {
            $this->jsTimeLine[] = JsItem::processed(
                ordinal: $ordinal,
                groupIndex: $groupIndex,
                isCritical: $decision->isCritical,
                node: !$this->params->isEnabled(Settings::COMBINE_FILES) ? clone $script : null
            );

            $this->emittedJsGroups[$groupIndex] = true;
        }

        if (
            $this->edition->isPro()
            && $this->params->isEnabled(Settings::COMBINE_FILES)
            && $this->params->isEnabled(Settings::SMART_COMBINE)
            && $this->currentSize !== null
        ) {
            $this->currentJsBundleSize += $this->currentSize;
        }
    }

    private function applyCssDecision(Link|Style $cssEl, CssDecision $decision): void
    {
        $ordinal = count($this->cssTimeLine);
        $decision->isMarker = $ordinal === 0;
        $media = $cssEl->getMedia() ?: null;

        if ($decision->isExcluded) {
            $this->cssTimeLine[] = CssItem::excluded(
                ordinal: $ordinal,
                isInline: $decision->isInline,
                isMarker: $decision->isMarker,
                isSensitive: $decision->isSensitive,
                media: $media,
                node: clone $cssEl
            );

            return;
        }

        if ($decision->isSensitive) {
            $this->cssTimeLine[] = CssItem::sensitive(
                ordinal: $ordinal,
                isInline: $decision->isInline,
                isMarker: $decision->isMarker,
                media: $media,
                node: clone $cssEl
            );

            return;
        }

        if (
            $this->edition->isPro()
            && $this->params->isEnabled(Settings::COMBINE_FILES)
            && $this->params->isEnabled(Settings::SMART_COMBINE)
        ) {
            $this->currentSize = $this->fileSizeResolver->resolve($cssEl);
        }

        $this->updateIndex($decision);
        $this->aCss[$this->iIndex_css][] = new FileInfo(clone $cssEl);
        $this->cssReplacements[$this->iIndex_css][] = $cssEl;
        $groupIndex = $this->iIndex_css;

        if (!isset($this->emittedCssGroups[$groupIndex])) {
            $this->cssTimeLine[] = CssItem::processed(
                ordinal: $ordinal,
                groupIndex: $groupIndex,
                isInline: $decision->isInline,
                isMarker: $decision->isMarker,
                media: $media,
                node: !$this->params->isEnabled(Settings::COMBINE_FILES) ? clone $cssEl : null
            );

            $this->emittedCssGroups[$groupIndex] = true;
        }

        if (
            $this->edition->isPro()
            && $this->params->isEnabled(Settings::COMBINE_FILES)
            && $this->params->isEnabled(Settings::SMART_COMBINE)
            && $this->currentSize !== null
        ) {
            $this->currentCssBundleSize += $this->currentSize;
        }
    }
}
