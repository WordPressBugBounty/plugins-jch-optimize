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

namespace JchOptimize\Core\Css;

use _JchOptimizeVendor\V91\Joomla\DI\ContainerAwareInterface;
use _JchOptimizeVendor\V91\Joomla\DI\ContainerAwareTrait;
use _JchOptimizeVendor\V91\Psr\Log\LoggerAwareInterface;
use _JchOptimizeVendor\V91\Psr\Log\LoggerAwareTrait;
use JchOptimize\Core\Build\EditionInterface;
use JchOptimize\Core\CacheObject;
use JchOptimize\Core\Css\Callbacks\CorrectUrls;
use JchOptimize\Core\Css\Callbacks\ExtractCriticalCss;
use JchOptimize\Core\Css\Callbacks\FormatCss;
use JchOptimize\Core\Css\Callbacks\HandleAtRules;
use JchOptimize\Core\Css\Callbacks\PostProcessCriticalCss;
use JchOptimize\Core\Css\Components\CssRule;
use JchOptimize\Core\Css\Components\NestingAtRule;
use JchOptimize\Core\Css\Sprite\Generator;
use JchOptimize\Core\Debug\JchProfilerInterface;
use JchOptimize\Core\Exception;
use JchOptimize\Core\Exception\PregErrorException;
use JchOptimize\Core\FileInfo;
use JchOptimize\Core\Fonts\FallbackFonts;
use JchOptimize\Core\SerializableTrait;
use JchOptimize\Core\Settings\Settings;
use JchOptimize\Core\Settings\SettingsRegistry;
use JchOptimize\Core\SystemUri\SystemUriResolverInterface;

use function class_exists;
use function defined;
use function str_replace;

defined('_JCH_EXEC') or die('Restricted access');

class CssProcessor implements LoggerAwareInterface, ContainerAwareInterface
{
    use ContainerAwareTrait;
    use LoggerAwareTrait;
    use SerializableTrait;

    private string $debugUrl = '';

    protected FileInfo|null $cssInfos = null;

    private CacheObject $cacheObj;

    private bool $isLastKey = false;

    public function __construct(
        private SettingsRegistry $params,
        private CorrectUrls $correctUrlsCallback,
        private ExtractCriticalCss $extractCriticalCssCallback,
        private FormatCss $formatCssCallback,
        private HandleAtRules $handleAtRulesCallback,
        private PostProcessCriticalCss $postProcessCriticalCssCallback,
        private JchProfilerInterface $profiler
    ) {
        $this->cacheObj = new CacheObject();
    }

    public function setCssInfos(FileInfo $cssInfo): void
    {
        $this->cssInfos = $cssInfo;
        $this->correctUrlsCallback->setCssInfo($cssInfo);
        $this->handleAtRulesCallback->setCssInfo($cssInfo);
        $this->extractCriticalCssCallback->setCssInfo($cssInfo);
        $this->debugUrl = $cssInfo->display();
    }

    public function setCacheObj(CacheObject $cacheObj): void
    {
        $this->cacheObj = $cacheObj;
    }

    public function getCacheObj(): CacheObject
    {
        return $this->cacheObj;
    }

    public function setCss(string $css): void
    {
        $this->cacheObj->setContents($this->removeZeroWidthNonBreakingSpace($css));
    }

    public function formatCss(): void
    {
        $oParser = new Parser();

        $bc = Parser::blockCommentToken();
        $cssRule = Parser::cssRuleToken();
        $regularAtRule = Parser::cssRegularAtRulesToken();
        $nestedAtRule = Parser::cssNestingAtRulesToken();

        $criteria = "(?!\s++|{$bc}|$cssRule|{$regularAtRule}|{$nestedAtRule})";

        $oSearchObject = new CssSearchObject();
        $oSearchObject->setCssMatchCriteria($criteria);
        $oSearchObject->setCssMatch(Parser::cssInvalidCssToken());
        $oParser->setCssSearchObject($oSearchObject);

        try {
            $this->cacheObj->setContents(
                $oParser->processMatchesWithCallback($this->cacheObj->getContents() . '}', $this->formatCssCallback)
            );
        } catch (Exception\PregErrorException $oException) {
            $this->logger?->error('FormatCss failed in {file} on {url}: {error}', [
                'file' => $this->debugUrl,
                'url' => $this->systemUri()->toString(),
                'error' => $oException->getMessage(),
                'exception' => $oException,
            ]);
        }
    }

    /**
     * The path to the combined CSS files differs from the original path so relative paths to images in the files are
     * converted to absolute paths. This method is used again to preload assets found in the Critical CSS after Optimize
     * CSS Delivery is performed
     */
    public function processUrls(): void
    {
        if ($this->optimizeCssDeliveryEnabled()) {
            //Already processed
            return;
        }

        $oParser = new Parser();
        $cssRule = new CssSearchObject();
        $cssRule->setCssMatch(CssRule::cssRuleWithCaptureValueToken());
        $oParser->setCssSearchObject($cssRule);

        $nestedAtRule = new CssSearchObject();
        $nestedAtRule->setCssMatch(NestingAtRule::cssNestingAtRuleWithCaptureGroupToken());
        $oParser->setCssSearchObject($nestedAtRule);

        try {
            $this->correctUrlsCallback->setHandlingCriticalCss(false);
            $this->cacheObj->setContents(
                $oParser->processMatchesWithCallback($this->cacheObj->getContents(), $this->correctUrlsCallback)
            );

            $this->cacheObj->merge($this->correctUrlsCallback->getCacheObject());
        } catch (Exception\PregErrorException $oException) {
            $this->logger?->error('Correcting URLs failed in {file} on {url}: {error}', [
                'file' => $this->debugUrl,
                'url' => $this->systemUri()->toString(),
                'error' => $oException->getMessage(),
                'exception' => $oException,
            ]);
        }
    }

    public function processAtRules(): void
    {
        $oParser = new Parser();
        $oParser->matchOnlyAtRules();

        $regularAtRule = new CssSearchObject();
        $regularAtRule->setCssMatchCriteria('(?=@(?:import|charset))');
        $regularAtRule->setCssMatch(Parser::cssRegularAtRulesToken());
        $oParser->setCssSearchObject($regularAtRule);

        $nestedAtRule = new CssSearchObject();
        $nestedAtRule->setCssMatchCriteria('(?=@(?:-[^-]++-)?(?:font-face|keyframes))');
        $nestedAtRule->setCssMatch(Parser::cssNestingAtRulesToken());
        $oParser->setCssSearchObject($nestedAtRule);

        try {
            $this->cacheObj->setContents(
                $this->cleanEmptyMedias(
                    $oParser->processMatchesWithCallback($this->cacheObj->getContents(), $this->handleAtRulesCallback)
                    . $this->handleAtRulesCallback->getAndResetFallbackFontFaces()
                )
            );
            $this->cacheObj->setPotentialCriticalCssAtRules(
                $this->handleAtRulesCallback->getAndResetSecondaryCss()
            );
            $this->cacheObj->merge($this->handleAtRulesCallback->getCacheObject());
        } catch (Exception\PregErrorException $oException) {
            $this->logger?->error('ProcessAtRules failed in {file} on {url}: {error}', [
                'file' => $this->debugUrl,
                'url' => $this->systemUri()->toString(),
                'error' => $oException->getMessage(),
                'exception' => $oException,
            ]);
        }

        $this->extractCriticalCssCallback->getDependencies()->addToPotentialCriticalCssAtRules(
            $this->cacheObj->getPotentialCriticalCssAtRules()
        );
    }

    public function processDynamicCssFile(string $css): CacheObject
    {
        $parser = new Parser();
        $regularAtRule = new CssSearchObject();
        $regularAtRule->setCssMatchCriteria('(?=@(?:import|charset))');
        $regularAtRule->setCssMatch(Parser::cssRegularAtRulesToken());
        $parser->setCssSearchObject($regularAtRule);

        try {
            $this->cacheObj->setContents(
                $this->cleanEmptyMedias(
                    $parser->processMatchesWithCallback($css, $this->handleAtRulesCallback)
                )
            );
            $this->cacheObj->merge($this->handleAtRulesCallback->getCacheObject());
        } catch (Exception\PregErrorException $e) {
            $this->logger?->error('ProcessDynamicCss failed in {file} on {url}: {error}', [
                'file' => $this->debugUrl,
                'url' => $this->systemUri()->toString(),
                'error' => $e->getMessage(),
                'exception' => $e,
            ]);
            $this->cacheObj->setContents($css);
        }

        return $this->cacheObj;
    }

    /**
     * @throws PregErrorException
     */
    public function cleanEmptyMedias(string $css): string
    {
        $bc = Parser::blockCommentToken();
        $criteria = "(?=@(?>[^{};/]++|{$bc})++{\s*+})";

        $parser = new Parser();
        $parser->matchOnlyAtRules();
        $oCssEmptyMediaObject = new CssSearchObject();
        $oCssEmptyMediaObject->setCssMatchCriteria($criteria);
        $oCssEmptyMediaObject->setCssMatch(Parser::cssNestingAtRulesToken());

        $parser->setCssSearchObject($oCssEmptyMediaObject);

        return $parser->replaceMatches($css, '');
    }

    /**
     * Adds the metric-matched fallback font after each web font family in the font stacks.
     */
    public function processFontFallbacks(): void
    {
        if (
            !$this->getContainer()->get(EditionInterface::class)->isPro()
            || !$this->params->isEnabled(Settings::OPTIMIZE_FONTS_ENABLE)
            || !$this->params->isEnabled(Settings::FONT_FALLBACKS)
        ) {
            return;
        }

        /** @see FallbackFonts::rewriteFontStacks() */
        $this->cacheObj->setContents(
            $this->getContainer()->get(FallbackFonts::class)->rewriteFontStacks($this->cacheObj->getContents())
        );
    }

    public function processConditionalAtRules(): void
    {
        if (($media = $this->getCssInfos()->getMedia()) !== '') {
            $this->cacheObj->setContents("@media {$media}{{$this->cacheObj->getContents()}}");
        }

        if (($supports = $this->getCssInfos()->getSupports()) !== '') {
            $this->cacheObj->setContents("@supports {$supports}{{$this->cacheObj->getContents()}}");
        }

        if (($layer = $this->getCssInfos()->getLayer()) !== '') {
            $this->cacheObj->setContents("@layer {$layer}{{$this->cacheObj->getContents()}}");
        }
    }

    public function optimizeCssDelivery(): void
    {
        if (!$this->optimizeCssDeliveryEnabled()) {
            return;
        }

        $this->profiler->profile(
            'OptimizeCssDelivery',
            fn() => $this->internalOptimizeCssDelivery()
        );
    }

    private function internalOptimizeCssDelivery(): void
    {
        $callback = $this->extractCriticalCssCallback;

        $oParser = new Parser();
        $oCssSearchObject = new CssSearchObject();
        $oCssSearchObject->setCssMatch(CssRule::cssRuleWithCaptureValueToken());
        $oParser->setCssSearchObject($oCssSearchObject);

        $atRuleSearchObject = new CssSearchObject();
        $atRuleSearchObject->setCssMatch(NestingAtRule::cssNestingAtRuleWithCaptureGroupToken());
        $oParser->setCssSearchObject($atRuleSearchObject);

        try {
            $processed = $oParser->processMatchesWithCallback($this->cacheObj->getContents(), $callback);

            $this->cacheObj->setContents($processed);
            $this->cacheObj->setCriticalCss($callback->getAndResetSecondaryCss());
            if (!empty($this->params->getArray(Settings::DYNAMIC_SELECTORS))) {
                $this->cacheObj->setDynamicCriticalCss($callback->getAndResetTertiaryCss());
            }
        } catch (PregErrorException $e) {
            $this->logger?->error('Extracting Critical CSS failed on {url}: {error}', [
                'url' => $this->systemUri()->toString(),
                'error' => $e->getMessage(),
                'exception' => $e,
            ]);
        }
        $this->cacheObj->merge($callback->getMergedCacheObject());
        $callback->getDependencies()
            ->addToCriticalCssAggregate($this->cacheObj->getCriticalCss())
            ->addToDynamicCriticalCssAggregate($this->cacheObj->getDynamicCriticalCss());
    }

    private function optimizeCssDeliveryEnabled(): bool
    {
        if ($this->getCssInfos()->isAboveFold()) {
            return true;
        }

        return $this->params->isEnabled(Settings::OPTIMIZE_CSS_DELIVERY_ENABLE)
            && class_exists('DOMDocument') && class_exists('DOMXPath');
    }

    public function postProcessCriticalCss(): void
    {
        if (!$this->isLastKey) {
            return;
        }

        $parser = new Parser();
        $atRuleSearchObject = new CssSearchObject();
        $atRuleSearchObject->setCssMatch(NestingAtRule::cssNestingAtRuleWithCaptureGroupToken());
        $parser->setCssSearchObject($atRuleSearchObject);

        $criticalCssDependencies = $this->postProcessCriticalCssCallback->getDependencies();

        try {
            $this->cacheObj->appendCriticalCss(
                $parser->processMatchesWithCallback(
                    $criticalCssDependencies->getPotentialCriticalCssAtRules(),
                    $this->postProcessCriticalCssCallback
                )
            );
            $this->cacheObj->setBelowFoldFontsKeyFrame(
                $this->postProcessCriticalCssCallback->getAndResetSecondaryCss()
            );
            $this->postProcessCriticalCssCallback->addFontPreloads();
            $this->cacheObj->merge($this->postProcessCriticalCssCallback->getCacheObject());
            $criticalCssDependencies->reset();
        } catch (PregErrorException $e) {
            $this->logger?->error('Post processing critical CSS failed on {url}: {error}', [
                'url' => $this->systemUri()->toString(),
                'error' => $e->getMessage(),
                'exception' => $e,
            ]);
        }
    }

    public function processSprite(): void
    {
        if ($this->params->isEnabled(Settings::CSG_ENABLE)) {
            try {
                /** @var Generator $oSpriteGenerator */
                $oSpriteGenerator = $this->getContainer()->get(Generator::class);
                $aSpriteCss = $oSpriteGenerator->getSprite($this->cacheObj->getContents());

                if (!empty($aSpriteCss) && !empty($aSpriteCss['needles']) && !empty($aSpriteCss['replacements'])) {
                    $this->cacheObj->setContents(
                        str_replace($aSpriteCss['needles'], $aSpriteCss['replacements'], $this->cacheObj->getContents())
                    );
                    $this->cacheObj->setCriticalCss(
                        str_replace(
                            $aSpriteCss['needles'],
                            $aSpriteCss['replacements'],
                            $this->cacheObj->getCriticalCss()
                        )
                    );
                }
            } catch (\Exception $ex) {
                $this->logger?->error('Generating the sprite failed: {error}', [
                    'error' => $ex->getMessage(),
                    'exception' => $ex,
                ]);
            }
        }
    }

    public function setIsLastKey(bool $isLastKey): static
    {
        $this->isLastKey = $isLastKey;

        return $this;
    }

    public function getCssInfos(): FileInfo
    {
        if ($this->cssInfos !== null) {
            return $this->cssInfos;
        }

        throw new Exception\PropertyNotFoundException('Css Info not set');
    }

    private function removeZeroWidthNonBreakingSpace(string $css): string
    {
        $cleanedCss = preg_replace('#[\x{200B}-\x{200D}\x{FEFF}]#u', '', $css);

        if ($cleanedCss === null) {
            return $css;
        }

        return $cleanedCss;
    }

    private function systemUri(): SystemUriResolverInterface
    {
        return $this->getContainer()->get(SystemUriResolverInterface::class);
    }
}
