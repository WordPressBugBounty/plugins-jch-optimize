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

use _JchOptimizeVendor\V91\Joomla\DI\ContainerAwareInterface;
use _JchOptimizeVendor\V91\Joomla\DI\ContainerAwareTrait;
use _JchOptimizeVendor\V91\Joomla\Filesystem\File;
use _JchOptimizeVendor\V91\Laminas\Cache\Storage\FlushableInterface;
use _JchOptimizeVendor\V91\Laminas\Cache\Storage\Adapter\AdapterOptions;
use _JchOptimizeVendor\V91\Laminas\Cache\Storage\StorageInterface;
use _JchOptimizeVendor\V91\Laminas\EventManager\EventManager;
use _JchOptimizeVendor\V91\Laminas\EventManager\EventManagerAwareInterface;
use _JchOptimizeVendor\V91\Laminas\EventManager\EventManagerAwareTrait;
use _JchOptimizeVendor\V91\Laminas\EventManager\EventManagerInterface;
use _JchOptimizeVendor\V91\Laminas\EventManager\SharedEventManagerInterface;
use _JchOptimizeVendor\V91\Psr\Http\Message\UriInterface;
use JchOptimize\Core\CacheObject;
use JchOptimize\Core\Cdn\Cdn;
use JchOptimize\Core\Debug\JchProfilerInterface;
use JchOptimize\Core\Exception;
use JchOptimize\Core\Exception\PregErrorException;
use JchOptimize\Core\FeatureHelpers\DynamicJs;
use JchOptimize\Core\FileInfo;
use JchOptimize\Core\Helper;
use JchOptimize\Core\Html\CssLayout\CssPlacementPlan;
use JchOptimize\Core\Html\Elements\Link;
use JchOptimize\Core\Html\Elements\Script;
use JchOptimize\Core\Html\Elements\Style;
use JchOptimize\Core\Html\JsLayout\JsPlacementPlan;
use JchOptimize\Core\Platform\PathsInterface;
use JchOptimize\Core\Build\EditionInterface;
use JchOptimize\Core\Platform\ProfilerInterface;
use JchOptimize\Core\Settings\Settings;
use JchOptimize\Core\Settings\HtaccessMode;
use JchOptimize\Core\Settings\SettingsSchema;
use JchOptimize\Core\Settings\SettingsRegistry;
use JchOptimize\Core\Uri\Utils;
use JchOptimize\Core\TypeCast;

use function array_map;
use function array_shift;
use function defined;
use function file_exists;
use function hash;
use function preg_match;
use function preg_replace;
use function str_replace;
use function strip_tags;

use const JCH_DEBUG;
use const PHP_EOL;

defined('_JCH_EXEC') or die('Restricted access');

class HtmlManager implements ContainerAwareInterface, EventManagerAwareInterface
{
    use ContainerAwareTrait;
    use EventManagerAwareTrait;

    /**
     * @var EventManagerInterface|null
     */
    protected $events = null;

    /**
     * @param StorageInterface<AdapterOptions> $cache
     */
    public function __construct(
        private SettingsRegistry $params,
        private HtmlProcessor $processor,
        private FilesManager $filesManager,
        private Cdn $cdn,
        private StorageInterface $cache,
        SharedEventManagerInterface $sharedEventManager,
        private ProfilerInterface $jProfiler,
        private PathsInterface $paths,
        private EditionInterface $edition
    ) {
        $this->setEventManager(new EventManager($sharedEventManager));
    }

    /**
     * @throws PregErrorException
     */
    public function prependChildToHead(string $child): void
    {
        $this->getContainer()->get(JchProfilerInterface::class)->profile(
            'prependChildToHead',
            function () use ($child) {
                $regex = Parser::htmlTitleOrCriticalMetaToken();
                $headHtml = $this->processor->getHeadHtml();
                $child = "\n\t" . Helper::cleanReplacement($child) . "\n";

                $newHeadHtml = preg_replace(
                    "#$regex#si",
                    '\0' . $child,
                    $headHtml,
                    1,
                    $count
                );

                if ($newHeadHtml === null || $count === 0 || str_contains($newHeadHtml, 'JCHREGEXMARKER' . $child)) {
                    $newHeadHtml = preg_replace(
                        '#' . Parser::htmlClosingHeadTagToken() . '#i',
                        Helper::cleanReplacement($child) . '\0',
                        $headHtml,
                        1
                    );
                }

                $this->processor->setHeadHtml($newHeadHtml ?? $headHtml);
            }
        );
    }

    public function getCriticalCssHtml(string $criticalCss, string $id): string
    {
        return HtmlElementBuilder::style()
            ->class('jchoptimize-critical-css')
            ->data('id', $id)
            ->addChild(PHP_EOL . $criticalCss . PHP_EOL)
            ->render();
    }

    /**
     * @throws PregErrorException
     */
    public function appendChildToHead(string $sChild): void
    {
        $regex = Parser::htmlClosingHeadTagToken();
        $headHtml = $this->processor->getHeadHtml();

        $newHeadHtml = preg_replace(
            "#{$regex}#i",
            Helper::cleanReplacement($sChild) . PHP_EOL . "\t" . '\0',
            $headHtml,
            1
        );

        $this->processor->setHeadHtml($newHeadHtml ?? $headHtml);
    }

    public function appendChildToHTML(string $child, string $section): void
    {
        $regex = match ($section) {
            'head' => Parser::htmlClosingHeadTagToken(),
            'body' => Parser::htmlClosingBodyTagToken(),
            default => throw new Exception\InvalidArgumentException("Can't append to the HTML section '{$section}'"),
        };
        $html = $this->processor->getFullHtml();

        $searchArea = preg_replace(
            "#{$regex}#si",
            "\t" . Helper::cleanReplacement($child) . PHP_EOL . '\0',
            $html,
            1
        );
        $this->processor->setFullHtml($searchArea ?? $html);
    }

    /**
     * @param list<string> $aCachedImgAttributes The img elements of HtmlProcessor::$images, with their sizes
     *
     * @throws PregErrorException
     */
    public function setImgAttributes(array $aCachedImgAttributes): void
    {
        $sHtml = $this->processor->getBodyHtml();
        $images = $this->processor->images[0] ?? [];
        $this->processor->setBodyHtml(str_replace($images, $aCachedImgAttributes, $sHtml));
    }

    public function buildUrl(string $id, string $type, CacheObject $cacheObj): UriInterface
    {
        if ($this->params->getEnum(SettingsSchema::htaccessMode()) !== HtaccessMode::StaticFiles) {
            // The platform serves the file itself, with its own URL settings
            return $this->cdn->loadCdnResource(Utils::uriFor($this->paths->combinedFileUrl($id, $type)));
        }

        $id = $this->getStaticArtifactId($cacheObj);

        //Get cache Url, this will be embedded in the HTML
        $uri = Utils::uriFor($this->paths->cachePath());
        $uri = $uri->withPath($uri->getPath() . '/' . $type . '/' . $id . '.' . $type);

        $this->createStaticFiles($id, $type, $cacheObj);

        return $this->cdn->loadCdnResource($uri);
    }

    protected function createStaticFiles(string $id, string $type, CacheObject $cacheObj): void
    {
        //Get cache filesystem path to create file
        $uri = Utils::uriFor($this->paths->cachePath(false));
        $uri = $uri->withPath($uri->getPath() . '/' . $type . '/' . $id . '.' . $type);
        //File path of combined file
        $combinedFile = (string)$uri;

        if (!file_exists($combinedFile)) {
            $content = $cacheObj->getContents();

            if ($content === '') {
                throw new Exception\RuntimeException('Error retrieving combined contents');
            }

            //Create file and any directory
            if (!File::write($combinedFile, $content)) {
                if ($this->cache instanceof FlushableInterface) {
                    $this->cache->flush();
                }

                throw new Exception\RuntimeException('Error creating static file');
            }
        }
    }

    private function getStaticArtifactId(CacheObject $cacheObj): string
    {
        return hash('sha256', $cacheObj->getContents());
    }

    public function getNewJsLink(string $url, bool $isDefer = false, bool $isASync = false): Script
    {
        $script = HtmlElementBuilder::script()->src($url);

        if ($isDefer) {
            $script->defer();
        }

        if ($isASync) {
            $script->async();
        }

        return $script;
    }

    public function preloadStyleSheet(Link|Style $element, string $fetchPriority = 'auto'): void
    {
        if ($element instanceof Link) {
            $attr = [
                'rel' => 'preload',
                'as' => 'style',
                'onload' => 'this.rel=\'stylesheet\'',
            ];
        } else {
            $media = $element->getMedia() ?: 'all';
            $attr = [
                'onload' => "this.media='{$media}'",
                'media' => 'print'
            ];
        }

        if ($fetchPriority != 'auto') {
            $attr['fetchpriority'] = $fetchPriority;
        }

        $element->attributes($attr);
    }

    /**
     * Renders a CSS element, followed by a <noscript> copy that applies it when it's applied by an onload handler,
     * for browsers without JavaScript.
     */
    public function renderCssElement(HtmlElementInterface $element): string
    {
        $onload = $element->attributeString('onload');

        if (
            $element instanceof Link
            && $element->attributeValue('rel') === 'preload'
            && $onload !== ''
            && ($href = $element->getHref()) !== false
        ) {
            $fallback = HtmlElementBuilder::link()->rel('stylesheet')->href($href);

            if (($media = (string)$element->getMedia()) !== '') {
                $fallback->media($media);
            }
        } elseif ($element instanceof Style && preg_match("#^this\.media='([^']*+)'$#", $onload, $matches)) {
            $fallback = (clone $element)->remove('onload')->media($matches[1]);
        } else {
            return $element->render();
        }

        return $element->render() . '<noscript>' . $fallback->render() . '</noscript>';
    }

    public function removeAutoLcp(): void
    {
        $this->processor->processAutoLcp();
    }

    public function getDynamicCriticalCssHtml(string $css, string $id): string
    {
        return HtmlElementBuilder::style()
            ->class('jchoptimize-dynamic-critical-css')
            ->data('id', $id)
            ->addChild(PHP_EOL . $css . PHP_EOL)
            ->render();
    }

    /**
     * @param CssPlacementPlan $plan
     * @param (Link|Style)[] $combinedByGroup
     * @param CacheObject[] $cacheObjectByGroup ,
     * @param Link[] $dynamicCriticalCssByGroup ,
     * @param CacheObject[] $sensitiveCacheObjByOrds
     * @param Link[] $sensitiveDynamicCriticalCssByOrds ,
     * @param Link|null $belowFoldFontsEl
     * @param Link|null $reducedBundleEl
     *
     * @return void
     */
    public function applyCssPlan(
        CssPlacementPlan $plan,
        array $combinedByGroup,
        array $cacheObjectByGroup,
        array $dynamicCriticalCssByGroup,
        array $sensitiveCacheObjByOrds,
        array $sensitiveDynamicCriticalCssByOrds,
        ?Link $belowFoldFontsEl,
        ?Link $reducedBundleEl
    ): void {
        $html = $this->processor->getFullHtml();
        $headInsertions = '';
        $bodyInsertions = '';

        // 1) Remove all CSS except marker.
        //Remove excluded css
        $excluded = [];
        $marker = null;
        foreach ($plan->headBlocking as $placement) {
            if (!$placement->isProcessed) {
                if (!$placement->isMarker) {
                    $excluded[] = (string)$placement->item->node;
                } else {
                    $marker = $placement->item->node;
                }
            }
        }

        if (!empty($excluded)) {
            $html = str_replace($excluded, '', $html);
        }

        //Remove processed CSS
        foreach ($this->filesManager->cssReplacements as $groupIndex => $replacements) {
            if ($marker === null) {
                foreach ($plan->headBlocking as $placement) {
                    if ($placement->groupIndex === $groupIndex && $placement->isProcessed && $placement->isMarker) {
                        $marker = array_shift($replacements);
                        break;
                    }
                }
            }

            if (!empty($replacements)) {
                $html = str_replace(array_map('strval', $replacements), '', $html);
            }
        }

        // 2) Handle headBlocking (processed + excluded) CSS in <head>,
        //    preserving execution order.
        if (!empty($plan->headBlocking) && $marker !== null) {
            $insertion = '';

            foreach ($plan->headBlocking as $placement) {
                if ($placement->isProcessed) {
                    $cssEl = $combinedByGroup[$placement->groupIndex] ?? null;
                    if ($cssEl) {
                        $insertion .= "\t" . $this->renderCssElement($cssEl) . PHP_EOL;
                    }
                } else {
                    $insertion .= "\t" . (string)$placement->item->node . PHP_EOL;
                }
            }

            $html = str_replace((string)$marker, $insertion, $html);
        }

        // 3) Inline critical CSS into <head>.
        if (!empty($plan->headInlineCriticalAndExcluded)) {
            foreach ($plan->headInlineCriticalAndExcluded as $placement) {
                if ($placement->isSensitive) {
                    $sCacheObj = $sensitiveCacheObjByOrds[$placement->item->ordinal] ?? null;
                    if ($sCacheObj !== null && ($sCss = $sCacheObj->getCriticalCss()) !== '') {
                        $headInsertions .= "\t" . $this->getCriticalCssHtml(
                            $sCss,
                            $sCacheObj->getCriticalCssId()
                        ) . PHP_EOL;
                    }
                    continue;
                }

                if ($placement->isProcessed) {
                    $cacheObj = $cacheObjectByGroup[$placement->groupIndex] ?? null;
                    if ($cacheObj !== null && ($css = $cacheObj->getCriticalCss()) !== '') {
                        $headInsertions .= "\t" . $this->getCriticalCssHtml(
                            $css,
                            $cacheObj->getCriticalCssId()
                        ) . PHP_EOL;
                    }
                } else {
                    //Excluded item
                    $headInsertions .= "\t" . (string)$placement->item->node . PHP_EOL;
                }
            }
        }

        // 4) Dynamic critical CSS in <body>, above async CSS.
        if (!empty($plan->asyncDynamicCritical)) {
            foreach ($plan->asyncDynamicCritical as $placement) {
                if ($placement->isSensitive) {
                    $cssEl = $sensitiveDynamicCriticalCssByOrds[$placement->item->ordinal] ?? null;
                    if ($cssEl) {
                        $bodyInsertions .= "\t" . $this->renderCssElement($cssEl) . PHP_EOL;
                    }
                    continue;
                }

                $cssEl = $dynamicCriticalCssByGroup[$placement->groupIndex] ?? null;
                if ($cssEl) {
                    $bodyInsertions .= "\t" . $this->renderCssElement($cssEl) . PHP_EOL;
                }
            }
        }

        // 5) Async CSS in <body> (full processed CSS per-group).
        if (!empty($plan->bodyAsync)) {
            foreach ($plan->bodyAsync as $placement) {
                if ($placement->isSensitive) {
                    $el = $placement->item->node;

                    if ($el === null) {
                        continue;
                    }

                    $this->preloadStyleSheet($el, 'low');
                    $bodyInsertions .= "\t" . $this->renderCssElement($el) . PHP_EOL;

                    continue;
                }

                if ($placement->isProcessed) {
                    $cssEl = $combinedByGroup[$placement->groupIndex] ?? null;
                    if ($cssEl) {
                        $bodyInsertions .= "\t" . $this->renderCssElement($cssEl) . PHP_EOL;
                    }
                }
            }
        }

        // 6) Extra async CSS blocks: below-the-fold fonts and reduced-unused bundle.
        if ($plan->appendBelowFoldFonts && $belowFoldFontsEl) {
            $bodyInsertions .= "\t" . $this->renderCssElement($belowFoldFontsEl) . PHP_EOL;
        }

        if ($plan->appendReducedUnusedBundle && $reducedBundleEl) {
            $bodyInsertions .= "\t" . $this->renderCssElement($reducedBundleEl) . PHP_EOL;
        }

        if (!empty($plan->bodySensitiveDynamic)) {
            foreach ($plan->bodySensitiveDynamic as $placement) {
                if ($placement->item->node === null) {
                    continue;
                }

                $el = $placement->item->node->type('jchoptimize-text/css');
                $bodyInsertions .= "\t" . $this->renderCssElement($el) . PHP_EOL;
            }
        }

        $headRx = Parser::htmlClosingHeadTagToken();
        $html = preg_replace(
            "#{$headRx}#si",
            Helper::cleanReplacement($headInsertions) . '\0',
            $html,
            1
        ) ?? $html;

        $bodyRx = Parser::htmlClosingBodyTagToken();
        $html = preg_replace(
            "#{$bodyRx}#si",
            Helper::cleanReplacement($bodyInsertions) . '\0',
            $html,
            1
        ) ?? $html;

        $this->processor->setFullHtml($html);
    }

    /**
     * @param array<int, Script> $combinedByGroup The script of each group's combined file
     * @param string $section head or body
     */
    public function applyJsPlan(JsPlacementPlan $plan, array $combinedByGroup, string $section): void
    {
        $html = $this->processor->getFullHtml();

        // 1. Remove all processed JS that we're going to reinsert.
        foreach ($combinedByGroup as $groupIndex => $_) {
            $replacements = $this->filesManager->jsReplacements[$groupIndex] ?? [];
            if ($replacements) {
                $html = str_replace(array_map('strval', $replacements), '', $html);
            }
        }

        // 2. Remove excluded PEO scripts that are going to move (i.e. appear in plan).
        $movableExcluded = [];
        foreach ($plan->beforeGate as $gateOrdinal => $items) {
            foreach ($items as $placement) {
                if (!$placement->isProcessed) {
                    $movableExcluded[(string)$placement->item->node] = true;
                }
            }
        }
        foreach ($plan->bottom as $placement) {
            if (!$placement->isProcessed) {
                $movableExcluded[(string)$placement->item->node] = true;
            }
        }

        if ($movableExcluded) {
            $html = str_replace(array_keys($movableExcluded), '', $html);
        }

        // 3. Insert items before each gate.
        // Gates are JsItem; we have their node HTML to find them in the string.
        foreach ($plan->gates as $gate) {
            $gateHtml = (string)$gate->node;
            $before = $plan->beforeGate[$gate->ordinal] ?? [];

            if (!$before) {
                continue;
            }

            $insertion = '';
            foreach ($before as $placement) {
                if ($placement->isProcessed) {
                    $script = $combinedByGroup[$placement->groupIndex] ?? null;
                    if ($script) {
                        $insertion .= "\t" . $script->render() . PHP_EOL;
                    }
                } else {
                    $insertion .= "\t" . (string)$placement->item->node . PHP_EOL;
                }
            }

            $html = str_replace($gateHtml, $insertion . $gateHtml, $html);
        }

        // 4. Insert bottom-of-section items.
        if (!empty($plan->bottom)) {
            $insertion = '';
            $dynamicJs = null;
            if ($this->edition->isPro()) {
                $dynamicJs = $this->getContainer()->get(DynamicJs::class);
            }
            foreach ($plan->bottom as $placement) {
                if (
                    $this->edition->isPro()
                    && $this->params->isEnabled(Settings::REDUCE_UNUSED_JS_ENABLE)
                    && $section === 'body'
                    && ($placement->isDeferable || $placement->isDeferred)
                    && !$placement->isExcluded
                    && $dynamicJs instanceof DynamicJs
                ) {
                    $script = $dynamicJs->prepareJsDynamicUrl($placement, $combinedByGroup);
                    if ($script) {
                        $insertion .= "\t" . (string)$script . PHP_EOL;
                    }
                } elseif (
                    $this->params->isEnabled(Settings::DEFER_JS)
                    && $section === 'body'
                    && $placement->isDeferable && !$placement->isExcluded
                ) {
                    if ($placement->isProcessed) {
                        $script = $combinedByGroup[$placement->groupIndex] ?? null;
                    } else {
                        $script = $placement->item->node;
                    }

                    if ($script) {
                        // Add defer/async if defer_js & bottom_js logic apply
                        $this->deferScript($script);
                        $insertion .= "\t" . $script->render() . PHP_EOL;
                    }
                } elseif ($placement->isProcessed) {
                    $script = $combinedByGroup[$placement->groupIndex] ?? null;
                    if ($script) {
                        $insertion .= "\t" . $script->render() . PHP_EOL;
                    }
                } else {
                    $insertion .= "\t" . (string)$placement->item->node . PHP_EOL;
                }
            }

            $bottomTagRx = $section === 'body' ? Parser::htmlClosingBodyTagToken() : Parser::htmlClosingHeadTagToken();
            $html = preg_replace(
                "#{$bottomTagRx}#si",
                Helper::cleanReplacement($insertion) . '\0',
                $html,
                1
            ) ?? $html;
        }

        $this->processor->setFullHtml($html);
    }

    protected function cleanScript(string $script): string
    {
        if (!Helper::isXhtml($this->processor->getHtml())) {
            $script = str_replace(
                array(
                    '<script type="text/javascript"><![CDATA[',
                    '<script><![CDATA[',
                    ']]></script>'
                ),
                array('<script type="text/javascript">', '<script>', '</script>'),
                $script
            );
        }

        return $script;
    }

    public function getNewCssLink(string $url): Link
    {
        return HtmlElementBuilder::link()->rel('stylesheet')->href($url);
    }

    public function getModulePreloadLink(string $url): string
    {
        return HtmlElementBuilder::link()
            ->rel('modulepreload')
            ->href($url)
            ->fetchpriority('low')
            ->render();
    }

    public function preProcessHtml(): void
    {
        !JCH_DEBUG ?: $this->jProfiler->start('PreProcessHtml');

        $this->getEventManager()->trigger(__FUNCTION__, $this);

        !JCH_DEBUG ?: $this->jProfiler->stop('PreProcessHtml', true);
    }

    public function postProcessHtml(): void
    {
        !JCH_DEBUG ?: $this->jProfiler->start('PostProcessHtml');

        $this->getContainer()->get(JchProfilerInterface::class)->profile(
            'PostProcessHtml',
            fn() => $this->getEventManager()->trigger('postProcessHtml', $this)
        );

        !JCH_DEBUG ?: $this->jProfiler->stop('PostProcessHtml', true);
    }

    /**
     * @throws PregErrorException
     */
    public function addCustomCss(): void
    {
        $css = '';

        $customCssEnable = $this->params->isEnabled(Settings::CUSTOM_CSS_ENABLE);
        $customCss = $this->sanitizeInlineCss($this->params->get(Settings::CUSTOM_CSS));
        $mobileCss = $this->sanitizeInlineCss($this->params->get(Settings::MOBILE_CSS));
        $desktopCss = $this->sanitizeInlineCss($this->params->get(Settings::DESKTOP_CSS));

        if ($customCssEnable && !empty($customCss)) {
            $css .= <<<CSS

{$customCss}

CSS;
        }

        if ($customCssEnable && !empty($mobileCss)) {
            $css .= <<<CSS

@media (max-width: 767.98px) {
    {$mobileCss}
}

CSS;
        }

        if ($customCssEnable && !empty($desktopCss)) {
            $css .= <<<CSS

@media (min-width: 768px) {
    {$desktopCss}
}

CSS;
        }

        if ($css !== '') {
            $style = HtmlElementBuilder::style()
                ->id('jchoptimize-custom-css')
                ->addChild($css)
                ->render();

            $this->appendChildToHead($style);
        }
    }

    private function sanitizeInlineCss(mixed $css): string
    {
        return strip_tags(TypeCast::toString($css));
    }

    private function deferScript(Script $element): void
    {
        if ($element->hasAttribute('src')) {
            $element->defer();
        } else {
            $element->type('module');
            $element->remove('defer');
            $element->remove('async');
        }
    }

    /**
     * @template T of Link|Script
     *
     * @param T $element The HTML element to add the data-file attribute to.
     * @param FileInfo[] $fileInfos Array of file information.
     *
     * @return T Returns the same type as the $element input (Link or Script).
     * @noinspection PhpDocSignatureInspection
     */
    public function addDataFileToElement(Link|Script $element, array $fileInfos): Link|Script
    {
        if (
            $this->params->isEnabled(Settings::DEBUG)
            && !$this->params->isEnabled(Settings::COMBINE_FILES)
            || (
                $this->edition->isPro()
                &&
                $this->params->isEnabled(Settings::COMBINE_FILES)
                && $this->params->isEnabled(Settings::SMART_COMBINE)
            )
        ) {
            $fileNames = [];

            foreach ($fileInfos as $fileInfo) {
                if ($fileInfo->hasUri()) {
                    $name = Utils::filename($fileInfo->getUri());
                } elseif ($fileInfo->getType() == 'js') {
                    $name = 'script';
                } else {
                    $name = 'style';
                }

                $fileNames[] = $name;
            }

            $element->data('file', implode(',', $fileNames));
        }

        return $element;
    }
}
