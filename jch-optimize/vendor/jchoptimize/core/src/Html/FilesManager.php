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
use JchOptimize\Core\FeatureHelpers\ScriptsAfterFirstPaint;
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
use JchOptimize\Core\SystemUri\SystemUriResolverInterface;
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
     * @var array<int, list<FileInfo>> The CSS files to combine, by group
     */
    public array $aCss = [[]];

    /**
     * @var array<int, list<FileInfo>> The JavaScript files to combine, by group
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
     * @var array<int, list<Link|Style>> The CSS elements that are replaced by the combined file, by group
     */
    public array $cssReplacements = [[]];

    /**
     * @var array<int, list<Script>> The scripts that are replaced by the combined file, by group
     */
    public array $jsReplacements = [[]];

    /**
     * @var string|HtmlElementInterface $replacement String to replace the matched link
     */
    protected string|HtmlElementInterface $replacement = '';

    /**
     * @var list<string> The URLs of the files found, to check for duplicates
     */
    protected array $aUrls = [];

    /** @var CssItem[] */
    public array $cssTimeLine = [];

    /** @var JsItem[] */
    public array $jsTimeLine = [];

    /**
     * @var array<int, true> The groups whose combined CSS file is already in the timeline
     */
    private array $emittedCssGroups = [];

    /**
     * @var array<int, true> The groups whose combined JavaScript file is already in the timeline
     */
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
                    || Helper::findExcludes($this->params->getStringList(Settings::OPTIMIZE_FONT_FILES), (string)$uri))
            ) {
                /** @see Fonts::selfHostedGoogleFonts() */
                $localUri = $isGoogleFont ? $this->container->get(Fonts::class)->selfHostedGoogleFonts($uri) : null;

                if ($localUri === null) {
                    /** @see Fonts::pushFileToStylesheetPreloads() */
                    $this->container->get(Fonts::class)->pushFileToStylesheetPreloads($uri, $media);
                    $this->replacement = '';

                    return;
                }

                // The copy saved on the site is combined like the site's own CSS, in place of the original.
                $source = (clone $cssEl)->href($localUri);
            } elseif ($isGoogleFont) {
                // Google serves a different version for different browsers, which creates problems when we cache
                // it, so it's left as it is. Other files listed to be optimized are combined as usual.
                return;
            }
        } elseif (!$cssEl->hasChildren()) {
            return;
        }

        $decision = $this->analyzeCss($source ?? $cssEl, isset($source));
        $source ??= $cssEl;
        $this->applyCssDecision($cssEl, $decision, $source);
    }

    /**
     * @param bool $isSelfHostedCopy A copy of a third-party file JCH Optimize saved in its own folder, which the
     *                               exclusions for files in extension folders don't apply to
     */
    private function analyzeCss(Link|Style $cssEl, bool $isSelfHostedCopy = false): CssDecision
    {
        $decision = new CssDecision();

        if ($cssEl instanceof Link) {
            $uri = $cssEl->getHref();

            // A link whose href isn't a URL is left as it is
            if (!$uri instanceof UriInterface) {
                $decision->isExcluded = true;

                return $decision;
            }

            $decision->isSensitive = $this->isSensitiveExternal($cssEl, $uri);

            //process excludes for css urls
            if (
                (!$isSelfHostedCopy && $this->excludeGenericUrls($uri))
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
        return $this->getElement()->attributeString('media');
    }

    private function excludeGenericUrls(UriInterface $uri): bool
    {
        //Exclude unsupported urls
        if ($uri->getScheme() == 'https' && !extension_loaded('openssl')) {
            return true;
        }

        $resolvedUri = UriResolver::resolve($this->systemUri()->documentBaseUri(), $uri);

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

            // A script whose src isn't a URL is left as it is
            if (!$uri instanceof UriInterface) {
                $decision->isExcluded = true;

                return $decision;
            }

            $decision->isSensitive = $this->isSensitiveExternal($script, $uri);

            // A file loaded after the first paint (Settings::JS_AFTER_FIRST_PAINT) is left out of the bundles in its
            // own place, as if excluded ignoring execution order, so Reduce Unused JavaScript doesn't hold it until an
            // interaction; FeatureHelpers\ScriptsAfterFirstPaint makes it inert and loads it after the paint.
            if (
                $this->edition->isPro()
                && Helper::findExcludes($this->params->getStringList(Settings::JS_AFTER_FIRST_PAINT), (string)$uri)
            ) {
                $decision->isExcluded = true;
                $decision->isIeo = true;

                return $decision;
            }

            // A file loaded asynchronously (Settings::JS_ASYNC) is excluded ignoring execution order and left where it
            // is, so its download still starts early, with async added, so it no longer blocks rendering. One already
            // deferred or async is not render-blocking, and keeps its attributes: async would undo a defer's order.
            if (
                $this->edition->isPro()
                && Helper::findExcludes($this->params->getStringList(Settings::JS_ASYNC), (string)$uri)
            ) {
                if (!$decision->isDeferred) {
                    $script->async();
                    $decision->isDeferred = true;
                }

                $decision->isExcluded = true;
                $decision->isIeo = true;
                $decision->isGate = true;

                return $decision;
            }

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
            $content = implode('', array_map('strval', $script->getChildren()));

            // An in-page script that loads a file listed to load after the first paint (Google Tag Manager's snippet)
            // stays where it is, out of the bundles, as the file would (FeatureHelpers\ScriptsAfterFirstPaint)
            if (
                $this->edition->isPro()
                && ScriptsAfterFirstPaint::inlineLoadsListedFile($content, $this->params->getStringList(Settings::JS_AFTER_FIRST_PAINT))
            ) {
                $decision->isExcluded = true;
                $decision->isIeo = true;

                return $decision;
            }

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
        return str_contains($link->attributeString('onload'), 'media');
    }

    private function hasSensitiveAttributes(HtmlElementInterface $element): bool
    {
        return $element->hasAttribute('integrity')
            || $element->hasAttribute('crossorigin')
            || $element->hasAttribute('referrerpolicy');
    }

    private function isExternal(UriInterface $uri): bool
    {
        $resolvedUri = UriResolver::resolve($this->systemUri()->documentBaseUri(), $uri);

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

    /**
     * @param Link|Style $source The element whose file is combined: $cssEl, or a copy of it that links to a
     *                           copy of its file saved on the site
     */
    private function applyCssDecision(Link|Style $cssEl, CssDecision $decision, Link|Style $source): void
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
            $this->currentSize = $this->fileSizeResolver->resolve($source);
        }

        $this->updateIndex($decision);
        $this->aCss[$this->iIndex_css][] = new FileInfo(clone $source);
        $this->cssReplacements[$this->iIndex_css][] = $cssEl;
        $groupIndex = $this->iIndex_css;

        if (!isset($this->emittedCssGroups[$groupIndex])) {
            $this->cssTimeLine[] = CssItem::processed(
                ordinal: $ordinal,
                groupIndex: $groupIndex,
                isInline: $decision->isInline,
                isMarker: $decision->isMarker,
                media: $media,
                node: !$this->params->isEnabled(Settings::COMBINE_FILES) ? clone $source : null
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

    private function systemUri(): SystemUriResolverInterface
    {
        return $this->getContainer()->get(SystemUriResolverInterface::class);
    }
}
