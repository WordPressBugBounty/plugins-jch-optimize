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

namespace JchOptimize\Core\Css\Components;

use CodeAlfa\RegexTokenizer\Css;
use JchOptimize\Core\Css\CssComponents;
use JchOptimize\Core\Css\LoadableFromMatch;
use JchOptimize\Core\Css\ModifyCssUrlsProcessor;
use JchOptimize\Core\Css\ModifyCssUrlsTrait;
use JchOptimize\Core\Exception\InvalidArgumentException;

use function array_filter;
use function array_values;
use function preg_match_all;
use function preg_replace_callback;
use function rtrim;
use function str_contains;

class CssRule implements CssComponents, LoadableFromMatch
{
    use Css;
    use ModifyCssUrlsTrait;

    protected string $selectorList;

    protected string $declarationList;

    protected ?bool $criticalCss = null;

    /**
     * CSS rendered right after the rule, at the same level of nesting, for what can't be nested in it
     */
    protected string $followingCss = '';

    final public function __construct(string $selectorList = '', string $declarationList = '')
    {
        $this->selectorList = $selectorList;
        $this->declarationList = $declarationList;
    }

    public static function load(string $css): static
    {
        $cssRuleRegex = self::cssRuleWithCaptureValueToken();

        if (!preg_match("#^{$cssRuleRegex}$#s", $css, $matches)) {
            throw new InvalidArgumentException('Invalid CSS rule: ' . $css);
        }

        return self::loadFromMatch($matches);
    }

    /**
     * @param array<array-key, string> $matches
     */
    public static function loadFromMatch(array $matches): static
    {
        // Fallback to old behaviour if groups are missing.
        if (empty($matches['selectorList']) && empty($matches['declarationList'])) {
            return static::load($matches[0]);
        }

        $selectorList = $matches['selectorList'];
        $declarationList = $matches['declarationList'];

        return new static($selectorList, $declarationList);
    }

    public function render(): string
    {
        if ($this->selectorList !== '') {
            return "{$this->selectorList}{{$this->declarationList}}{$this->followingCss}";
        }

        return $this->declarationList . $this->followingCss;
    }

    public static function cssRuleWithCaptureValueToken(): string
    {
        $selectors = self::cssSelectorListToken();
        $declarations = self::cssDeclarationListToken();

        return "(?<selectorList>{$selectors}){(?<declarationList>{$declarations})}";
    }

    public function getSelectorList(): string
    {
        return $this->selectorList;
    }

    public function setSelectorList(string $selectorList): static
    {
        $this->selectorList = $selectorList;

        return $this;
    }

    public function appendSelectorList(string $selectorList): static
    {
        $this->selectorList .= ", {$selectorList}";

        return $this;
    }

    public function getDeclarationList(): string
    {
        return $this->declarationList;
    }

    public function setDeclarationList(string $declarationList): static
    {
        $this->declarationList = $declarationList;

        return $this;
    }

    public function prependDeclarationList(string $cssRule): static
    {
        $this->declarationList = $cssRule . $this->declarationList;

        return $this;
    }

    public function appendDeclarationList(string $cssRule): static
    {
        $this->declarationList = $this->appendSemiColon($this->declarationList) . $cssRule;

        return $this;
    }

    /**
     * Adds CSS rendered right after the rule, such as a rule for the same selectors that can't be nested in this one
     */
    public function appendFollowingCss(string $css): static
    {
        $this->followingCss .= $css;

        return $this;
    }

    private function appendSemiColon(string $declaration): string
    {
        $declaration = rtrim($declaration, " ;\n\r\t\v\x00");

        if ($declaration !== '' && !str_ends_with($declaration, '}')) {
            $declaration .= ';';
        }

        return $declaration;
    }

    public function modifyCssUrls(ModifyCssUrlsProcessor $cssUrlProcessor): void
    {
        $this->setDeclarationList(
            $this->parseDeclarationList($cssUrlProcessor, $this->getDeclarationList())
        );

        $cssUrlProcessor->postProcessModifiedCssComponent($this);
    }

    public function isModified(): bool
    {
        return $this->modified;
    }

    /**
     * @return list<CssUrl>
     */
    public function getCssUrls(): array
    {
        $regex = self::cssUrlStringToken();

        preg_match_all("#{$regex}#", $this->getDeclarationList(), $matches);

        return array_values(array_map(
            fn(string $match): CssUrl => CssUrl::load($match),
            array_filter($matches[0], fn(string $match): bool => $match !== '')
        ));
    }

    private function parseDeclarationList(ModifyCssUrlsProcessor $cssUrlsProcessor, string $declarationList): string
    {
        $dec = self::cssDeclarationToken();
        $cssRule = self::cssRuleToken();
        $atRule = self::cssNestingAtRulesToken();
        $comment = self::blockCommentToken();

        return preg_replace_callback(
            "#{$comment}|(?<declarations>(?>{$dec})++)|(?<cssRule>{$cssRule})|(?<atRule>{$atRule})#ix",
            function ($matches) use ($cssUrlsProcessor) {
                if (!empty($matches['declarations'])) {
                    if (str_contains($matches['declarations'], 'url(')) {
                        return $this->internalModifyCssUrls($cssUrlsProcessor, $matches['declarations']);
                    } else {
                        return $matches['declarations'];
                    }
                }

                if (!empty($matches['cssRule'])) {
                    try {
                        $cssRule = CssRule::load($matches['cssRule']);
                        $cssRule->modifyCssUrls($cssUrlsProcessor);

                        return $cssRule->render();
                    } catch (InvalidArgumentException) {
                        return $matches['cssRule'];
                    }
                }

                if (!empty($matches['atRule'])) {
                    try {
                        return $this->parseAtRulesForCssUrls(
                            $cssUrlsProcessor,
                            NestingAtRule::load($matches['atRule'])
                        );
                    } catch (InvalidArgumentException) {
                        return $matches['atRule'];
                    }
                }

                return $matches[0];
            },
            $declarationList
        ) ?? $declarationList;
    }

    private function parseAtRulesForCssUrls(ModifyCssUrlsProcessor $cssUrlsProcessor, NestingAtRule $atRule): string
    {
        return $atRule->setCssRuleList(
            $this->parseDeclarationList($cssUrlsProcessor, $atRule->getCssRuleList())
        )->render();
    }

    public function isCriticalCss(): ?bool
    {
        return $this->criticalCss;
    }

    public function inCriticalCss(): void
    {
        $this->criticalCss = true;
    }
}
