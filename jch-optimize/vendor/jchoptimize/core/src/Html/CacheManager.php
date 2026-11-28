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
use _JchOptimizeVendor\V91\Laminas\Cache\Exception\ExceptionInterface as LaminasCacheExceptionInterface;
use _JchOptimizeVendor\V91\Laminas\Cache\Storage\Adapter\AdapterOptions;
use _JchOptimizeVendor\V91\Laminas\Cache\Storage\IterableInterface;
use _JchOptimizeVendor\V91\Laminas\Cache\Storage\StorageInterface;
use _JchOptimizeVendor\V91\Laminas\Cache\Storage\TaggableInterface;
use _JchOptimizeVendor\V91\Psr\Http\Message\UriInterface;
use _JchOptimizeVendor\V91\Psr\Log\LoggerAwareInterface;
use _JchOptimizeVendor\V91\Psr\Log\LoggerAwareTrait;
use Exception;
use JchOptimize\Core\Cache\CallbackCache;
use JchOptimize\Core\Cache\CallbackCacheInterface;
use JchOptimize\Core\CacheObject;
use JchOptimize\Core\Combiner;
use JchOptimize\Core\Css\Callbacks\Dependencies\CriticalCssDependencies;
use JchOptimize\Core\Css\CssProcessor;
use JchOptimize\Core\Exception\ExceptionInterface;
use JchOptimize\Core\Exception\PregErrorException;
use JchOptimize\Core\Exception\RuntimeException;
use JchOptimize\Core\FeatureHelpers\Fonts;
use JchOptimize\Core\FeatureHelpers\ScriptsAfterFirstPaint;
use JchOptimize\Core\FeatureHelpers\LazyLoadExtended;
use JchOptimize\Core\FeatureHelpers\LCPImages;
use JchOptimize\Core\FileInfo;
use JchOptimize\Core\Fonts\FallbackFonts;
use JchOptimize\Core\Html\CssLayout\CssLayoutPlanner;
use JchOptimize\Core\Html\Elements\Link;
use JchOptimize\Core\Html\Elements\Script;
use JchOptimize\Core\Html\JsLayout\JsLayoutPlanner;
use JchOptimize\Core\Html\OptimizeCssDelivery\OptimizeCssDeliveryCacheKeyPayload;
use JchOptimize\Core\ImageAttributes;
use JchOptimize\Core\PageCache\CurrentPageResolver;
use JchOptimize\Core\Platform\ProfilerInterface;
use JchOptimize\Core\Build\EditionInterface;
use JchOptimize\Core\SerializableTrait;
use JchOptimize\Core\Settings\Settings;
use JchOptimize\Core\Settings\SettingsRegistry;
use JchOptimize\Core\SystemUri\SystemUriResolverInterface;
use JchOptimize\Core\TypeCast;

use function array_key_last;
use function array_keys;
use function array_merge;
use function defined;
use function hash;
use function in_array;
use function is_array;
use function json_encode;
use function str_starts_with;

defined('_JCH_EXEC') or die('Restricted access');

class CacheManager implements LoggerAwareInterface, ContainerAwareInterface
{
    use ContainerAwareTrait;
    use LoggerAwareTrait;
    use SerializableTrait;

    public function __construct(
        private SettingsRegistry $params,
        private HtmlManager $htmlManager,
        private Combiner $combiner,
        private FilesManager $filesManager,
        private CallbackCacheInterface $callbackCache,
        /** @var StorageInterface<AdapterOptions>&TaggableInterface&IterableInterface<array-key, string> */
        private StorageInterface&TaggableInterface&IterableInterface $taggableCache,
        private HtmlProcessor $processor,
        private ImageAttributes $imageAttributes,
        private ProfilerInterface $jProfiler,
        private CssLayoutPlanner $cssLayoutPlanner,
        private JsLayoutPlanner $jsLayoutPlanner,
        private EditionInterface $edition
    ) {
    }

    /**
     * @throws LaminasCacheExceptionInterface
     * @throws PregErrorException
     */
    public function handleCombineJsCss(): void
    {
        //If amp page we don't generate combined files
        if ($this->processor->isAmpPage) {
            return;
        }

        //Indexed multidimensional array of files to be combined
        $aCssLinksArray = $this->filesManager->aCss;
        $aJsLinksArray = $this->filesManager->aJs;

        $section = $this->params->isEnabled(Settings::BOTTOM_JS) ? 'body' : 'head';

        if ($this->params->isEnabled(Settings::COMBINE_FILES_ENABLE)) {
            $bCombineCss = $this->params->isEnabled(Settings::CSS);
            $bCombineJs = $this->params->isEnabled(Settings::JAVASCRIPT);

            if ($bCombineCss && !empty($aCssLinksArray[0])) {
                $this->handleCss($aCssLinksArray);
            }

            if ($bCombineJs) {
                $this->handleJs($aJsLinksArray, $section);
            }
        }

        if ($this->edition->isPro()) {
            /** @see ScriptsAfterFirstPaint::process() */
            $this->getContainer()->get(ScriptsAfterFirstPaint::class)->process($this->processor, $this->htmlManager);
        }
    }

    /**
     * @throws LaminasCacheExceptionInterface
     * @throws PregErrorException
     */
    /**
     * @param array<int, list<FileInfo>> $aCssLinksArray The files of each group to combine
     *
     * @throws LaminasCacheExceptionInterface
     * @throws PregErrorException
     */
    private function handleCss(array $aCssLinksArray): void
    {
        $cssCacheIds = [];
        $cssFileInfos = [];
        $combinedByGroup = [];
        $cacheObjByGroup = [];
        $dynamicCriticalCssByGroup = [];
        $sensitiveDynamicCriticalCssByOrds = [];
        $sensitiveCacheObjByOrds = [];
        $belowFoldFontsEl = null;
        $reducedBundleEl = null;

        $optimizeDelivery = $this->params->isEnabled(Settings::OPTIMIZE_CSS_DELIVERY_ENABLE);
        $reduceUnusedCss = $this->params->isEnabled(Settings::REDUCE_UNUSED_CSS);

        $cssTimeLine = $this->filesManager->cssTimeLine;
        $layoutPlanner = $this->cssLayoutPlanner->plan($cssTimeLine, $optimizeDelivery, $reduceUnusedCss);

        if ($optimizeDelivery) {
            foreach ($cssTimeLine as $item) {
                if ($item->isSensitive && $item->node !== null) {
                    $fileInfo = new FileInfo(clone $item->node);
                    $cacheObj = $this->getCombinedFiles([$fileInfo], $id, 'css', false, $hit);
                    $this->updateOptimizeCssDelivery($cacheObj, $item->node, $hit, false);
                    if ($cacheObj->getDynamicCriticalCss() !== '') {
                        $sensitiveDynamicCriticalCssByOrds[$item->ordinal] = $this->getDynamicCriticalCssEl($cacheObj);
                    }
                    $sensitiveCacheObjByOrds[$item->ordinal] = $cacheObj;
                }
            }
        }

        foreach ($aCssLinksArray as $cssLinksKey => $cssInfosArray) {
            $isLastKey = array_key_last($aCssLinksArray) == $cssLinksKey;
            $this->combiner->setIsLastKey($isLastKey);

            $cssCacheObj = $this->getCombinedFiles($cssInfosArray, $cssCacheId, 'css', $isLastKey, $hit);
            $element = $this->getCssElementFromCacheId($cssCacheId, $cssInfosArray, $cssCacheObj);
            $combinedByGroup[$cssLinksKey] = $element;
            $cacheObjByGroup[$cssLinksKey] = $cssCacheObj;

            //If Optimize CSS Delivery feature not enabled then we'll need to insert the link to
            //the combined css file in the HTML
            if ($optimizeDelivery) {
                $this->updateOptimizeCssDelivery($cssCacheObj, $element, $hit, $isLastKey);
                if ($cssCacheObj->getDynamicCriticalCss() !== '') {
                    $dynamicCriticalCssByGroup[$cssLinksKey] = $this->getDynamicCriticalCssEl($cssCacheObj);
                }
                $this->htmlManager->preloadStyleSheet($element);
                if ($this->edition->isPro() && $reduceUnusedCss) {
                    $cssCacheIds[] = $cssCacheId;
                }

                if ($isLastKey && $cssCacheObj->getBelowFoldFontsKeyFrame() !== '') {
                if ($this->edition->isPro() && $reduceUnusedCss) {
                        $cssFileInfos[] = $this->getBelowFoldFontsFileInfo($cssCacheObj);
                    } else {
                        // Build special below-the-fold fonts <link> element,
                        // but do NOT inject it yet; pass it to applyCssPlan.
                        $belowFoldFontsEl = $this->getBelowFoldFontsKeyFrame($cssCacheObj);
                    }
                }
            }

            if ($this->edition->isPro()) {
                $this->handleCssFeatureHelpers($cssCacheObj);
            }

        }

        if ($this->edition->isPro()) {
            /** @see Fonts::addDeferredFontFaces() */
            $this->getContainer()->get(Fonts::class)->addDeferredFontFaces($this->htmlManager);
        }

        // Reduced unused CSS bundle: build the appended file and the <link> element.
        if ($reduceUnusedCss && (!empty($cssCacheIds) || !empty($cssFileInfos))) {
            $appendedCacheObj = $this->getAppendedFiles($cssCacheIds, $cssFileInfos, $appendedCssId, 'css');

            $reducedBundleEl = $this->htmlManager
                ->getNewCssLink($this->htmlManager->buildUrl($appendedCssId, 'css', $appendedCacheObj))
                ->type('jchoptimize-text/css');
        }

        $this->htmlManager->applyCssPlan(
            $layoutPlanner,
            $combinedByGroup,
            $cacheObjByGroup,
            $dynamicCriticalCssByGroup,
            $sensitiveCacheObjByOrds,
            $sensitiveDynamicCriticalCssByOrds,
            $belowFoldFontsEl,
            $reducedBundleEl
        );

        !JCH_DEBUG ?: $this->jProfiler->stop('HandleCombineCss', true);
    }

    /**
     * @param array<int, list<FileInfo>> $aJsLinksArray The files of each group to combine
     */
    private function handleJs(array $aJsLinksArray, string $section): void
    {
        $layoutPlan = $this->jsLayoutPlanner->plan($this->filesManager->jsTimeLine);
        $combinedByGroup = [];

        foreach ($aJsLinksArray as $aJsLinksKey => $jsInfosArray) {
            if (!empty($jsInfosArray)) {
                //Optimize and cache javascript files
                $jsCacheObj = $this->getCombinedFiles($jsInfosArray, $sJsCacheId, 'js');
                $combinedByGroup[$aJsLinksKey] = $this->getJsElementFromCacheId(
                    $sJsCacheId,
                    $jsInfosArray,
                    $jsCacheObj
                );
            }
        }

        $this->htmlManager->applyJsPlan($layoutPlan, $combinedByGroup, $section);

        !JCH_DEBUG ?: $this->jProfiler->stop('HandleCombineJs', true);
    }

    /**
     * @param list<FileInfo> $fileInfosArray
     * @param-out non-empty-string $id The cache id of the combined file
     * @param-out bool $hit Whether the combined file was already cached
     *
     * @throws RuntimeException
     */
    public function getCombinedFiles(
        array $fileInfosArray,
        ?string &$id,
        string $type,
        bool $isLastKey = false,
        ?bool &$hit = null
    ): CacheObject {
        $aArgs = [$fileInfosArray, $isLastKey];

        if ($type == 'css') {
            $aArgs[] = $this->getFontFallbacksSignature();
        }

        /**
         * @see Combiner::getCssContents()
         * @see Combiner::getJsContents()
         */
        $aFunction = $type == 'css' ? [$this->combiner, 'getCssContents'] : [$this->combiner, 'getJsContents'];

        return $this->loadCacheObject($aFunction, $aArgs, $id, $hit);
    }

    /**
     * @param array<int, mixed> $args
     * @param-out non-empty-string $id
     * @param-out bool $hit
     *
     * @throws RuntimeException
     */
    private function loadCacheObject(callable $function, array $args, ?string &$id, ?bool &$hit = null): CacheObject
    {
        $result = $this->loadCache($function, $args, $id, $hit);

        if (!$result instanceof CacheObject) {
            throw new RuntimeException('The cache returned something other than a cache object');
        }

        return $result;
    }

    /**
     * Create and cache aggregated file if it doesn't exist and also tag the cache with the current page url
     *
     * @param array<int, mixed> $args
     * @param-out non-empty-string $id
     * @param-out bool $hit
     *
     * @throws RuntimeException
     */
    private function loadCache(callable $function, array $args, ?string &$id, ?bool &$hit = null): mixed
    {
        $id = $this->callbackCache->generateKey($function, $args);
        $hit = false;

        try {
            $storage = $this->callbackCache->getStorage();
            $hit = $storage->hasItem($id);
            $results = $this->callbackCache->call($function, $args);
            $this->tagStorage($id);

            //The wrapper entry may point at a shared, content-addressed canonical row;
            //tag that row too so it stays reachable via the same tag-based expiry as
            //everything else, instead of being invisible to garbage collection.
            $references = [];
            CallbackCache::collectContentReferences($storage->getItem($id), $references);

            foreach (array_keys($references) as $canonicalKey) {
                if ($canonicalKey === '') {
                    continue;
                }

                $this->tagStorage($canonicalKey);
            }

            if ($hit) {
                $storage->touchItem($id);
            }

            return $results;
        } catch (Exception | LaminasCacheExceptionInterface $e) {
            throw new RuntimeException('Error creating cache files: ' . $e->getMessage());
        }
    }

    protected function getHtmlKey(): string
    {
        /** @var CriticalCssDependencies $deps */
        $deps = $this->getContainer()->get(CriticalCssDependencies::class);

        return $deps->getHtmlKey();
    }

    protected function getOptimizeCssDeliveryCacheKeyPayload(
        CacheObject $cssCacheObj,
        bool $isLastKey
    ): OptimizeCssDeliveryCacheKeyPayload {
        /** @var CriticalCssDependencies $deps */
        $deps = $this->getContainer()->get(CriticalCssDependencies::class);

        return new OptimizeCssDeliveryCacheKeyPayload(
            $isLastKey ? 'extract-and-post-process' : 'extract',
            $this->hashString($cssCacheObj->getContents()),
            $this->hashString($cssCacheObj->getImports()),
            $this->hashString($cssCacheObj->getPotentialCriticalCssAtRules()),
            //Only what the stylesheet's selectors can tell apart, so pages built from one template share it
            $deps->getDomSignature($cssCacheObj->getContents()),
            $this->getCriticalCssSettingsSignature(),
            $this->getAssetRewriteEnvironmentSignature(),
            $isLastKey ? [
                'criticalCssAggregate' => $this->hashString($deps->getCriticalCssAggregate()),
                'dynamicCriticalCssAggregate' => $this->hashString($deps->getDynamicCriticalCssAggregate()),
                'potentialCriticalCssAtRules' => $this->hashString($deps->getPotentialCriticalCssAtRules()),
            ] : []
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function getCriticalCssSettingsSignature(): array
    {
        $settings = [
            Settings::OPTIMIZE_CSS_DELIVERY_ENABLE,
            Settings::REDUCE_UNUSED_CSS,
            Settings::DYNAMIC_SELECTORS,
            Settings::DYNAMIC_CSS_SELECTORS,
            Settings::LCP_IMAGES_ENABLE,
            Settings::LCP_IMAGES,
            Settings::LCP_IMAGES_MOBILE,
            Settings::LCP_IMAGES_DESKTOP,
            Settings::LOAD_AVIF_WEBP_IMAGES,
            Settings::LOAD_WEBP_IMAGES,
            Settings::LOAD_AVIF_IMAGES,
            Settings::CDN_SCHEME,
            Settings::CUSTOMCDNEXTENSIONS,
        ];

        $signature = [];

        foreach ($settings as $setting) {
            $signature[$setting->value] = $this->params->get($setting);
        }

        return $signature;
    }

    /**
     * @return array<string, string>
     */
    private function getAssetRewriteEnvironmentSignature(): array
    {
        $currentUri = $this->getContainer()->get(SystemUriResolverInterface::class)->currentUri();

        return [
            'scheme' => $currentUri->getScheme(),
            'authority' => $currentUri->getAuthority(),
        ];
    }

    private function hashString(string $value): string
    {
        return hash('sha256', $value);
    }

    /**
     * @param list<string> $ids
     * @param list<FileInfo> $fileInfos
     * @param-out non-empty-string $id
     */
    public function getAppendedFiles(array $ids, array $fileInfos, ?string &$id, string $type = 'js'): CacheObject
    {
        $args = [$ids, $fileInfos, $type];
        $function = [$this->combiner, 'appendFiles'];

        return $this->loadCacheObject($function, $args, $id);
    }

    /**
     * @throws PregErrorException
     */
    public function handleImgAttributes(): void
    {
        if (!empty($this->processor->images)) {
            !JCH_DEBUG ?: $this->jProfiler->start('AddImgAttributes');

            try {
                $aImgAttributes = $this->loadCache([
                    $this,
                    'getCachedImgAttributes'
                ], [$this->processor->images], $id);
            } catch (ExceptionInterface $e) {
                $this->logger?->warning('Couldn\'t cache the image dimensions for {url}: {error}', [
                    'url' => (string)$this->getContainer()->get(SystemUriResolverInterface::class)->currentUri(),
                    'error' => $e->getMessage(),
                    'exception' => $e,
                ]);

                return;
            }

            if (is_array($aImgAttributes) && !empty($aImgAttributes)) {
                $this->htmlManager->setImgAttributes(TypeCast::toStringList($aImgAttributes));
            }

            !JCH_DEBUG ?: $this->jProfiler->stop('AddImgAttributes', true);
        }
    }

    /**
     * @param array<array-key, array<array-key, string>> $images
     *
     * @return list<string>
     */
    public function getCachedImgAttributes(array $images): array
    {
        return $this->imageAttributes->getImageAttributes($images);
    }

    /**
     * @param list<FileInfo> $fileInfos
     */
    private function getCssElementFromCacheId(string $cacheId, array $fileInfos, CacheObject $cacheObj): Link
    {
        $link = $this->htmlManager->getNewCssLink((string)$this->htmlManager->buildUrl($cacheId, 'css', $cacheObj));
        $this->copyAttributesOfUncombinedFile($link, $fileInfos);

        return $this->htmlManager->addDataFileToElement($link, $fileInfos);
    }

    /**
     * @param list<FileInfo> $fileInfos
     */
    private function getJsElementFromCacheId(string $cacheId, array $fileInfos, CacheObject $cacheObj): Script
    {
        $script = $this->htmlManager->getNewJsLink((string)$this->htmlManager->buildUrl($cacheId, 'js', $cacheObj));
        $this->copyAttributesOfUncombinedFile($script, $fileInfos);

        return $this->htmlManager->addDataFileToElement($script, $fileInfos);
    }

    /**
     * When files aren't combined, the element of the single file keeps the original's id, class, nonce and data
     * attributes
     *
     * @param list<FileInfo> $fileInfos
     */
    private function copyAttributesOfUncombinedFile(HtmlElementInterface $node, array $fileInfos): void
    {
        if (!$this->params->isEnabled(Settings::COMBINE_FILES) && isset($fileInfos[0])) {
            $el = $fileInfos[0]->getElement();

            if ($el instanceof HtmlElementInterface) {
                foreach ($el->getAttributes() as $attr) {
                    $name = $attr->getName();
                    $value = $attr->getValue();

                    if (
                        in_array($name, ['id', 'class', 'nonce'])
                        || str_starts_with($name, 'data-')
                    ) {
                        $node->attribute($name, $value);
                    }
                }
            }
        }
    }

    private function handleCssFeatureHelpers(CacheObject $cssCacheObj): void
    {
        /** @see Fonts::handleCssCacheObject() */
        $this->getContainer()->get(Fonts::class)->handleCssCacheObject($cssCacheObj);
        /** @var LazyLoadExtended $lazyLoadExtended */
        $lazyLoadExtended = $this->getContainer()->get(LazyLoadExtended::class);
        $lazyLoadExtended->addCssBgImagesSelectors($cssCacheObj->getBgSelectors());

        foreach ($cssCacheObj->getLcpImages() as $lcpImage) {
            $lcpImages = $this->getContainer()->get(LCPImages::class);
            /** @see LCPImages::processCssLcpImage() */
            $lcpImages->processCssLcpImage($lcpImage);
        }
    }

    public function cacheContent(FileInfo $fileInfo, bool $isLastKey): CacheObject
    {
        $function = [$this->combiner, 'cacheContent'];
        $args = [$fileInfo, $isLastKey];

        if ($fileInfo->getType() == 'css') {
            $args[] = $this->getFontFallbacksSignature();
        }

        return $this->loadCacheObject($function, $args, $id);
    }

    /**
     * Goes into the cache keys of CSS, so CSS processed before a fallback font was added is processed again with
     * it. The callbacks don't take it as an argument.
     */
    private function getFontFallbacksSignature(): string
    {
        if (
            !$this->edition->isPro()
            || !$this->params->isEnabled(Settings::OPTIMIZE_FONTS_ENABLE)
            || !$this->params->isEnabled(Settings::FONT_FALLBACKS)
        ) {
            return '';
        }

        /** @see FallbackFonts::signature() */
        return $this->getContainer()->get(FallbackFonts::class)->signature();
    }

    /**
     * @param non-empty-string $id
     */
    public function tagStorage(string $id, ?UriInterface $currentUrl = null): void
    {
        //If item not already set for tagging, set it
        $this->taggableCache->addItem($id, 'tag');
        if ($currentUrl === null) {
            $currentUrl = $this->getContainer()->get(CurrentPageResolver::class)->resolve();
        }

        //Always attempt to store tags, item could be set on another page
        $this->setStorageTags($id, (string)$currentUrl);
    }

    /**
     * @param non-empty-string $id
     */
    private function setStorageTags(string $id, string $tag): void
    {
        $tags = $this->taggableCache->getTags($id);

        //If current tag not yet included, add it.
        if (is_array($tags) && !in_array($tag, $tags)) {
            $this->taggableCache->setTags($id, array_merge($tags, [$tag]));
        } elseif (empty($tags)) {
            $this->taggableCache->setTags($id, [$tag]);
        }
    }

    /**
     * @throws PregErrorException
     * @throws LaminasCacheExceptionInterface
     */
    private function updateOptimizeCssDelivery(
        CacheObject $cssCacheObj,
        HtmlElementInterface $element,
        bool $cssPreviouslyCached,
        bool $isLastKey
    ): void {
        /** @var CssProcessor $cssProcessor */
        $cssProcessor = $this->getContainer()->get(CssProcessor::class);
        $cssProcessor->setCacheObj($cssCacheObj);
        $cssProcessor->setIsLastKey($isLastKey);
        $keyPayload = $this->getOptimizeCssDeliveryCacheKeyPayload($cssCacheObj, $isLastKey);

        $function = [$this, 'updateCriticalCss'];
        $args = [$element, $cssProcessor, $keyPayload];
        $inputCssId = $keyPayload->toCacheId();
        $cssCacheObj->setCriticalCssId($inputCssId);

        if ($cssPreviouslyCached) {
            $criticalCssObj = $this->loadCriticalCssCache($inputCssId, $function, $args, $criticalCssAlreadyExisted);

            if ($criticalCssAlreadyExisted) {
                $this->getContainer()->get(CriticalCssDependencies::class)
                    ->addToCriticalCssAggregate($criticalCssObj->getCriticalCss())
                    ->addToDynamicCriticalCssAggregate($criticalCssObj->getDynamicCriticalCss())
                    ->addToPotentialCriticalCssAtRules($criticalCssObj->getPotentialCriticalCssAtRules());
            }

            $cssCacheObj->setCriticalCss($criticalCssObj->getImports() . $criticalCssObj->getCriticalCss());
            $cssCacheObj->setDynamicCriticalCss($criticalCssObj->getDynamicCriticalCss());
            $cssCacheObj->setCriticalCssId($criticalCssObj->getCriticalCssId());
        } else {
            $criticalCssAlreadyExisted = false;
        }

        if ($isLastKey) {
            $cssProcessor->postProcessCriticalCss();
        }

        if (!$criticalCssAlreadyExisted) {
            $this->storeCriticalCssOutput($inputCssId, $cssCacheObj);
        }
    }

    public function updateCriticalCss(
        HtmlElementInterface $element,
        CssProcessor $cssProcessor,
        OptimizeCssDeliveryCacheKeyPayload $keyPayload
    ): CacheObject {
        $cssProcessor->setCssInfos(new FileInfo($element));
        $this->getContainer()->get(CriticalCssDependencies::class)
            ->addToPotentialCriticalCssAtRules($cssProcessor->getCacheObj()->getPotentialCriticalCssAtRules());
        $cssProcessor->optimizeCssDelivery();

        return $cssProcessor->getCacheObj();
    }

    /**
     * @param non-empty-string $id
     * @param array<int, mixed> $args
     * @param-out bool $hit
     *
     * @throws RuntimeException
     */
    private function loadCriticalCssCache(
        string $id,
        callable $function,
        array $args,
        ?bool &$hit = null
    ): CacheObject {
        try {
            $storage = $this->callbackCache->getStorage();
            $hit = $storage->hasItem($id);

            if ($hit) {
                $cached = $storage->getItem($id);
                $cacheObj = $this->callbackCache->decodeAsset($cached);

                if ($cacheObj instanceof CacheObject) {
                    $storage->touchItem($id);
                    $this->tagStorage($id);

                    return $cacheObj;
                }

                $hit = false;
            }

            $cacheObj = $function(...$args);
        } catch (Exception | LaminasCacheExceptionInterface $e) {
            throw new RuntimeException('Error creating critical CSS cache: ' . $e->getMessage());
        }

        if (!$cacheObj instanceof CacheObject) {
            throw new RuntimeException('Creating the critical CSS returned something other than a cache object');
        }

        return $cacheObj;
    }

    /**
     * @param non-empty-string $inputId
     *
     * @throws RuntimeException
     */
    private function storeCriticalCssOutput(string $inputId, CacheObject $cacheObj): void
    {
        try {
            $contentId = $this->getCriticalCssOutputId($cacheObj);
            $cacheObj->setCriticalCssId($contentId);
            $storage = $this->callbackCache->getStorage();
            $root = true;

            $representation = $cacheObj->toCacheRepresentation(
                function (string $contents, array $sharedMeta) use (&$root, $contentId): string {
                    $key = $root ? $contentId : null;
                    $root = false;

                    return $this->callbackCache->storeCanonicalContent($contents, $sharedMeta, $key);
                }
            );

            $storage->setItem($inputId, ['asset' => $representation]);

            $references = [];
            CallbackCache::collectContentReferences(['asset' => $representation], $references);

            foreach (array_keys($references) as $canonicalKey) {
                if ($canonicalKey === '') {
                    continue;
                }

                $this->tagStorage($canonicalKey);
            }

            $this->tagStorage($inputId);
        } catch (Exception | LaminasCacheExceptionInterface $e) {
            throw new RuntimeException('Error storing critical CSS cache: ' . $e->getMessage());
        }
    }

    /**
     * @return non-empty-string
     */
    private function getCriticalCssOutputId(CacheObject $cacheObj): string
    {
        $payload = [
            'version' => 1,
            'imports' => $cacheObj->getImports(),
            'criticalCss' => $cacheObj->getCriticalCss(),
            'dynamicCriticalCss' => $cacheObj->getDynamicCriticalCss(),
            'potentialCriticalCssAtRules' => $cacheObj->getPotentialCriticalCssAtRules(),
            'belowFoldFontsKeyFrame' => $cacheObj->getBelowFoldFontsKeyFrame(),
            'fontPreloads' => $cacheObj->getFontPreloads(),
        ];

        return 'ocd_content_' . hash('sha256', json_encode($payload, JSON_UNESCAPED_SLASHES) ?: '');
    }

    private function getBelowFoldFontsKeyFrame(CacheObject $cssCacheObj): Link
    {
        $fileInfo = $this->getBelowFoldFontsFileInfo($cssCacheObj);
        $cacheObj = $this->getCombinedFiles([$fileInfo], $id, 'css');
        $url = $this->htmlManager->buildUrl($id, 'css', $cacheObj);
        $link = $this->htmlManager->getNewCssLink($url);
        $this->htmlManager->preloadStyleSheet($link);

        return $link;
    }

    private function getBelowFoldFontsFileInfo(CacheObject $cssCacheObj): FileInfo
    {
        $style = HtmlElementBuilder::style()
            ->addChild($cssCacheObj->getBelowFoldFontsKeyFrame());
        $fileInfo = new FileInfo($style);
        $fileInfo->setAlreadyProcessed(true);

        return $fileInfo;
    }

    private function getDynamicCriticalCssEl(CacheObject $cssCacheObj): Link
    {
        $style = HtmlElementBuilder::style()
            ->addChild($cssCacheObj->getDynamicCriticalCss());
        $fileInfo = new FileInfo($style);
        $fileInfo->setAlreadyProcessed(true);

        $cacheObj = $this->getCombinedFiles([$fileInfo], $id, 'css');
        $url = $this->htmlManager->buildUrl($id, 'css', $cacheObj);
        $link = $this->htmlManager->getNewCssLink($url);
        $this->htmlManager->preloadStyleSheet($link);

        return $link;
    }
}
