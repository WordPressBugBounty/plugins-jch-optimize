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

namespace JchOptimize\Core\Css\Callbacks;

use _JchOptimizeVendor\V91\Joomla\DI\Container;
use _JchOptimizeVendor\V91\Psr\Http\Message\UriInterface;
use JchOptimize\Core\Build\EditionInterface;
use JchOptimize\Core\Css\Callbacks\Dependencies\CriticalCssDependencies;
use JchOptimize\Core\Css\Components\CssUrl;
use JchOptimize\Core\Css\Components\FontFaceAtRule;
use JchOptimize\Core\Css\Components\KeyFrames;
use JchOptimize\Core\Css\CssComponents;
use JchOptimize\Core\Css\ModifyCssUrlsProcessor;
use JchOptimize\Core\Fonts\BlankFont;
use JchOptimize\Core\Settings\Settings;
use JchOptimize\Core\Settings\SettingsRegistry;
use JchOptimize\Core\Uri\Utils;

use function array_slice;
use function array_unique;
use function array_values;
use function hexdec;
use function max;
use function min;
use function preg_match;
use function preg_match_all;
use function preg_split;
use function str_contains;
use function str_replace;
use function strtolower;
use function trim;
use function usort;

use const PREG_SET_ORDER;

class PostProcessCriticalCss extends AbstractCallback implements ModifyCssUrlsProcessor
{
    public function __construct(
        Container $container,
        SettingsRegistry $params,
        private CriticalCssDependencies $dependencies
    ) {
        parent::__construct($container, $params);
    }

    public function getDependencies(): CriticalCssDependencies
    {
        return $this->dependencies;
    }

    /**
     * Font files of the critical @font-face rules that can be preloaded, with how likely they are to render the
     * text above the fold.
     *
     * @var list<array{uri: UriInterface, score: int}>
     */
    private array $fontPreloadCandidates = [];

    /**
     * @var UriInterface[] The URLs of the @font-face rule being processed
     */
    private array $fontFaceUris = [];

    /**
     * @var int[]|null
     */
    private ?array $usedFontWeights = null;

    /**
     * @var array<string, true> The at-rules processed outside any nesting at-rule, as they were written
     */
    private array $processedAtRules = [];

    private function addFontPreloadCandidate(FontFaceAtRule $cssComponent): void
    {
        $this->fontFaceUris = [];
        $cssComponent->modifyCssUrls($this);
        $uri = $this->getPreloadableUri();

        if ($uri instanceof UriInterface && !$cssComponent->isIconFont()) {
            $this->fontPreloadCandidates[] = ['uri' => $uri, 'score' => $this->scoreFontFace($cssComponent)];
        }
    }

    public function processCssUrls(CssUrl $cssUrl): ?CssUrl
    {
        $uri = $cssUrl->getUri();

        if ($uri instanceof UriInterface) {
            $this->fontFaceUris[] = $uri;
        }

        return $cssUrl;
    }

    /**
     * Optimize Fonts preloads the two font files most likely to render the text above the fold. An icon font is never
     * one of them (FontFaceAtRule::isIconFont()).
     */
    public function addFontPreloads(): void
    {
        $candidates = $this->fontPreloadCandidates;
        $this->fontPreloadCandidates = [];

        if (
            !$this->getContainer()->get(EditionInterface::class)->isPro()
            || !$this->params->isEnabled(Settings::OPTIMIZE_FONTS_ENABLE)
        ) {
            return;
        }

        usort($candidates, fn(array $a, array $b): int => $b['score'] <=> $a['score']);

        foreach (array_slice($candidates, 0, 2) as $candidate) {
            $this->cacheObject->addFontPreload($candidate['uri']);
        }
    }

    /**
     * The first WOFF2 file of the rule, or its first WOFF file. Browsers use the first format they support,
     * which is WOFF2 for all current ones.
     */
    private function getPreloadableUri(): ?UriInterface
    {
        foreach (['woff2', 'woff'] as $extension) {
            foreach ($this->fontFaceUris as $uri) {
                if (Utils::fileExtension($uri) === $extension) {
                    return $uri;
                }
            }
        }

        return null;
    }

    /**
     * Scores a rule higher when it covers basic Latin text, is upright, and has a weight the critical CSS uses,
     * preferring the regular weight body text is usually set in.
     */
    private function scoreFontFace(FontFaceAtRule $cssComponent): int
    {
        $score = 0;
        $unicodeRange = $cssComponent->getDescriptor('unicode-range');

        if ($unicodeRange === '' || self::unicodeRangeIncludes($unicodeRange, 0x61)) {
            $score += 4;
        }

        if (preg_match('#italic|oblique#i', $cssComponent->getDescriptor('font-style'))) {
            $score -= 2;
        }

        [$minWeight, $maxWeight] = self::weightRange($cssComponent->getDescriptor('font-weight'));

        foreach ($this->getUsedFontWeights() as $weight) {
            if ($weight >= $minWeight && $weight <= $maxWeight) {
                $score += $weight === 400 ? 3 : 2;

                break;
            }
        }

        return $score;
    }

    private static function unicodeRangeIncludes(string $unicodeRange, int $codePoint): bool
    {
        preg_match_all('#U\+([0-9a-f?]++)(?:-([0-9a-f]++))?#i', $unicodeRange, $ranges, PREG_SET_ORDER);

        foreach ($ranges as $range) {
            $start = hexdec(str_replace('?', '0', $range[1]));
            $end = isset($range[2]) ? hexdec($range[2]) : hexdec(str_replace('?', 'f', $range[1]));

            if ($codePoint >= $start && $codePoint <= $end) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return array{0: int, 1: int}
     */
    private static function weightRange(string $fontWeight): array
    {
        $fontWeight = strtolower(trim($fontWeight));
        $weights = [];

        foreach (preg_split('#\s++#', $fontWeight) ?: [] as $value) {
            $weights[] = match ($value) {
                '', 'normal' => 400,
                'bold' => 700,
                default => (int)$value,
            };
        }

        if ($weights === []) {
            return [400, 400];
        }

        return [min($weights), max($weights)];
    }

    /**
     * The weights the critical CSS sets, the regular weight, and bold when the HTML above the fold has headings
     * or bold text, which browsers show in bold by default.
     *
     * @return int[]
     */
    private function getUsedFontWeights(): array
    {
        if ($this->usedFontWeights === null) {
            $css = $this->dependencies->getCriticalCssAggregate()
                . $this->dependencies->getDynamicCriticalCssAggregate();
            $weights = [400];

            preg_match_all(
                '#font(?:-weight)?\s*+:[^;}]*?\b([1-9]00|bold)\b#i',
                $css,
                $matches
            );

            foreach ($matches[1] as $weight) {
                $weights[] = strtolower($weight) === 'bold' ? 700 : (int)$weight;
            }

            if (preg_match('#<(?:h[1-6]|b|strong|th)[\s>]#i', $this->dependencies->getHtmlAboveFold())) {
                $weights[] = 700;
            }

            $this->usedFontWeights = array_values(array_unique($weights));
        }

        return $this->usedFontWeights;
    }

    /**
     * Leaves out an at-rule written the same way as one before it. Stylesheets that import the same file each carry
     * its rules, so a page with two of them had every @font-face rule twice in its critical CSS.
     *
     * @param array<array-key, string> $matches
     */
    public function processMatches(array $matches): string
    {
        if ($this->recursionLevel === 0 && !empty($matches[0])) {
            if (isset($this->processedAtRules[$matches[0]])) {
                return '';
            }

            $this->processedAtRules[$matches[0]] = true;
        }

        return parent::processMatches($matches);
    }

    protected function internalProcessMatches(CssComponents $cssComponent): string
    {
        if ($cssComponent instanceof FontFaceAtRule && $this->fontIncludedInCriticalCss($cssComponent)) {
            $this->addFontPreloadCandidate($cssComponent);

            // Inline in the critical CSS, the browser finds the font with the HTML, not after another stylesheet loads.
            return $cssComponent->render();
        }

        // A deferred icon font's placeholder must come before the deferred rule that replaces it, which only the
        // critical CSS does: the below-the-fold fonts load after it (with Reduce Unused CSS, not until the visitor
        // interacts), and the placeholder, defined last, then kept the icons blank for good. The icons it would
        // have kept blank are below the fold; the deferred rule draws them. On seenearme (2026-12-01) Line Awesome
        // Brands, deferred and used only by the social links below the fold, never drew them.
        // Pro only: the free packages leave out src/Fonts/, and BlankFont with it, and only Pro writes placeholders.
        if (
            $cssComponent instanceof FontFaceAtRule
            && $this->getContainer()->get(EditionInterface::class)->isPro()
            && BlankFont::isPlaceholder($cssComponent)
        ) {
            return '';
        }

        if ($cssComponent instanceof KeyFrames && $this->keyframeIncludedInCriticalCss($cssComponent)) {
            return $cssComponent->render();
        }

        $this->addToSecondaryCss($cssComponent);

        return '';
    }

    private function keyframeIncludedInCriticalCss(KeyFrames $cssComponent): bool
    {
        $name = trim($cssComponent->getName());

        return str_contains($this->dependencies->getCriticalCssAggregate(), $name)
            || str_contains($this->dependencies->getDynamicCriticalCssAggregate(), $name);
    }

    private function fontIncludedInCriticalCss(FontFaceAtRule $cssComponent): bool
    {
        return str_contains($this->dependencies->getCriticalCssAggregate(), $cssComponent->getFontFamily())
            || str_contains($this->dependencies->getDynamicCriticalCssAggregate(), $cssComponent->getFontFamily());
    }

    protected function supportedCssComponents(): array
    {
        return [
            FontFaceAtRule::class,
            KeyFrames::class,
        ];
    }

    public function postProcessModifiedCssComponent(CssComponents $cssComponent): void
    {
    }
}
