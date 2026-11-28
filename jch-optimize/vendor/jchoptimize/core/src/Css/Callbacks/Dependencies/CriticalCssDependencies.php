<?php

/**
 * JCH Optimize - Performs several front-end optimizations for fast downloads
 *
 * @package   jchoptimize/joomla-platform
 * @author    Samuel Marshall <samuel@jch-optimize.net>
 * @copyright Copyright (c) 2024 Samuel Marshall / JCH Optimize
 * @license   GNU/GPLv3, or later. See LICENSE file
 *
 * If LICENSE file missing, see <http://www.gnu.org/licenses/>.
 */

namespace JchOptimize\Core\Css\Callbacks\Dependencies;

use DOMAttr;
use DOMDocument;
use DOMXPath;
use JchOptimize\Core\Debug\JchProfilerInterface;
use JchOptimize\Core\Exception\PregErrorException;
use JchOptimize\Core\Html\HtmlProcessor;

use function array_keys;
use function array_map;
use function in_array;
use function libxml_clear_errors;
use function libxml_use_internal_errors;
use function md5;
use function json_encode;
use function ksort;
use function preg_split;
use function sort;
use function str_contains;
use function str_ends_with;
use function str_starts_with;
use function strtolower;

use const PREG_SPLIT_NO_EMPTY;

class CriticalCssDependencies
{
    private DOMXPath $DOMXPath;

    private string $criticalCssAggregate = '';

    private string $dynamicCriticalCssAggregate = '';

    private string $potentialCriticalCssAtRules = '';

    private string $htmlAboveFold = '';

    /**
     * @var array<string, bool> Whether each selector list is critical
     */
    public array $selectorListCache = [];

    /**
     * @var array<string, bool> Whether each selector is critical
     */
    public array $selectorCache = [];

    /**
     * @var array<string, 'static'|'dynamic'> Whether each critical selector list is critical always, or only when
     *                                       its element is added by JavaScript
     */
    public array $criticalTypeBySelectorListCache = [];

    // indexes of the above the fold HTML
    /** @var array<string, true> ['div' => true, 'header' => true] */
    private array $tagNames = [];
    /** @var array<string, true> ['main-header' => true] */
    private array $ids = [];
    /** @var array<string, true> ['btn-primary' => true] */
    private array $classes = [];
    /** @var array<string, array<array-key, true>> ['data-foo' => ['bar' => true, '*' => true]] */
    private array $attrs = [];
    /** @var array<string, array<array-key, true>> the same as $attrs, without values that change per request or session */
    private array $signatureAttrs = [];

    /**
     * @var array<string, CssSelectorVocabulary> By hash of the stylesheet
     */
    private array $vocabularies = [];

    /**
     * Attributes whose values are left out of the DOM signature on every element. A CSP nonce
     * changes on every request, and no stylesheet selects on it.
     */
    private const VOLATILE_ATTRIBUTES = ['nonce'];


    public function __construct(HtmlProcessor $processor, private JchProfilerInterface $profiler)
    {
        $loadedDOMDocument = $this->loadHtmlInDom($processor);

        $this->DOMXPath = new DOMXPath($loadedDOMDocument);
    }

    public function getDOMXPath(): DOMXPath
    {
        return $this->DOMXPath;
    }

    private function loadHtmlInDom(HtmlProcessor $processor): DOMDocument
    {
        try {
            $html = $processor->removeScriptsFromHtml($processor->getBodyHtml());
        } catch (PregErrorException $e) {
            $html = '';
        }
        $this->htmlAboveFold = <<<HTML
<html>
<head>
<title></title>
</head>
 {$processor->getAboveFoldHtml($html)}
 </body>
</html>
HTML;

        $oDom = new DOMDocument();

        //Load HTML in DOM
        $prev = libxml_use_internal_errors(true);
        $oDom->loadHtml($this->htmlAboveFold);
        libxml_clear_errors();
        libxml_use_internal_errors($prev);

        $this->buildIndexes($oDom);

        return $oDom;
    }

    private function buildIndexes(DOMDocument $dom): void
    {
        $all = $dom->getElementsByTagName('*');

        foreach ($all as $el) {
            $tag = strtolower($el->tagName);
            $this->tagNames[$tag] = true;

            if ($el->hasAttribute('id')) {
                $this->ids[$el->getAttribute('id')] = true;
            }

            if ($el->hasAttribute('class')) {
                $classes = preg_split('/\s+/', $el->getAttribute('class'), -1, PREG_SPLIT_NO_EMPTY) ?: [];
                foreach ($classes as $cls) {
                    $this->classes[$cls] = true;
                }
            }

            if ($el->hasAttributes()) {
                //Hidden inputs are never rendered, and hold CSRF tokens that change per session, so
                //their values would give every visitor a new critical CSS cache key
                $isHiddenInput = $tag === 'input' && strtolower($el->getAttribute('type')) === 'hidden';

                foreach ($el->attributes as $attr) {
                    /** @var DOMAttr $attr */
                    $name = strtolower($attr->name);
                    $value = $attr->value;

                    $this->attrs[$name] ??= [];
                    $this->attrs[$name][$value] = true;
                    // Also record existence-only
                    $this->attrs[$name]['*'] = true;

                    $this->signatureAttrs[$name]['*'] = true;

                    if (!$isHiddenInput && !in_array($name, self::VOLATILE_ATTRIBUTES, true)) {
                        $this->signatureAttrs[$name][$value] = true;
                    }
                }
            }
        }
    }

    // Small helpers:
    public function hasTag(string $tag): bool
    {
        return isset($this->tagNames[strtolower($tag)]);
    }

    public function hasId(string $id): bool
    {
        return isset($this->ids[$id]);
    }

    public function hasClass(string $class): bool
    {
        return isset($this->classes[$class]);
    }

    public function hasAttrName(string $name): bool
    {
        return isset($this->attrs[strtolower($name)]);
    }

    public function hasAttrValue(string $name, string $value): bool
    {
        $name = strtolower($name);

        if (isset($this->attrs[$name]['*'])) {
            foreach ($this->attrs[$name] as $attrValue => $bool) {
                if (str_contains((string)$attrValue, $value)) {
                    return true;
                }
            }
        }

        return false;
    }

    public function getHtmlKey(): string
    {
        return md5(json_encode($this->getDomSignature(), JSON_UNESCAPED_SLASHES) ?: '');
    }

    /**
     * Returns a canonical summary of the above-fold DOM facts used by the critical CSS extractor.
     *
     * @return array<string, array<mixed>>
     */
    public function getDomSignature(?string $css = null): array
    {
        $vocabulary = $css === null ? null : $this->getVocabulary($css);

        $tags = array_keys($this->tagNames);
        sort($tags);

        $ids = $this->filterNames(array_keys($this->ids), $vocabulary);
        $classes = $this->filterNames(array_keys($this->classes), $vocabulary);

        $attributes = [];
        foreach ($this->signatureAttrs as $name => $values) {
            $attributes[$name] = $this->getAttributeSignature((string)$name, $values, $vocabulary);
        }
        ksort($attributes);

        return [
            'tags' => $tags,
            'ids' => $ids,
            'classes' => $classes,
            'attributes' => $attributes,
        ];
    }

    private function getVocabulary(string $css): CssSelectorVocabulary
    {
        return $this->vocabularies[md5($css)] ??= new CssSelectorVocabulary($css);
    }

    /**
     * @param list<string|int> $names
     * @return list<string>
     */
    private function filterNames(array $names, ?CssSelectorVocabulary $vocabulary): array
    {
        $kept = [];

        foreach ($names as $name) {
            $name = (string)$name;

            if ($vocabulary === null || $vocabulary->mayReferToName($name)) {
                $kept[] = $name;
            }
        }

        sort($kept);

        return $kept;
    }

    /**
     * Without a stylesheet, every value of the attribute. With one, the values are replaced by how they compare
     * with each value the stylesheet's attribute selectors test the attribute for, which is all a selector can tell
     * apart. A product's link or image URL then no longer gives each product page its own critical CSS.
     *
     * @param array<string|int, true> $values
     * @return list<string>|array<string, int>
     */
    private function getAttributeSignature(string $name, array $values, ?CssSelectorVocabulary $vocabulary): array
    {
        if (
            $vocabulary === null
            || $vocabulary->keepsAllAttributeValues()
            || $vocabulary->keepsAllValuesOf($name)
        ) {
            $attrValues = array_map('strval', array_keys($values));
            sort($attrValues);

            return $attrValues;
        }

        //Existence alone is enough for [name] and the pseudo-classes that test for an attribute
        $signature = ['*' => 0];

        foreach ($vocabulary->getNeedles($name) as $needle) {
            $mask = 0;

            foreach ($values as $value => $true) {
                if ($value === '*') {
                    continue;
                }

                $mask |= self::compareAttributeValue((string)$value, $needle);
            }

            if ($mask !== 0) {
                $signature['=' . $needle] = $mask;
            }
        }

        ksort($signature);

        return $signature;
    }

    /**
     * A bit for each attribute selector operator the value satisfies, case-sensitively and then case-insensitively
     */
    private static function compareAttributeValue(string $value, string $needle): int
    {
        $mask = 0;

        foreach ([0 => [$value, $needle], 6 => [strtolower($value), strtolower($needle)]] as $shift => [$v, $n]) {
            if (!str_contains($v, $n)) {
                continue;
            }

            $words = preg_split('/\s+/', $v, -1, PREG_SPLIT_NO_EMPTY) ?: [];
            $tests = [
                $v === $n,                                    // =
                str_starts_with($v, $n),                      // ^=
                str_ends_with($v, $n),                        // $=
                true,                                         // *=
                in_array($n, $words, true),                   // ~=
                $v === $n || str_starts_with($v, $n . '-'),   // |=
            ];

            foreach ($tests as $bit => $passes) {
                if ($passes) {
                    $mask |= 1 << ($bit + $shift);
                }
            }
        }

        return $mask;
    }

    public function getCriticalCssAggregate(): string
    {
        return $this->criticalCssAggregate;
    }

    public function getDynamicCriticalCssAggregate(): string
    {
        return $this->dynamicCriticalCssAggregate;
    }

    public function getPotentialCriticalCssAtRules(): string
    {
        return $this->potentialCriticalCssAtRules;
    }

    public function addToCriticalCssAggregate(string $cssAggregate): static
    {
        $this->criticalCssAggregate .= $cssAggregate;

        return $this;
    }

    public function addToDynamicCriticalCssAggregate(string $cssAggregate): static
    {
        $this->dynamicCriticalCssAggregate .= $cssAggregate;

        return $this;
    }

    public function addToPotentialCriticalCssAtRules(string $cssAtRule): static
    {
        $this->potentialCriticalCssAtRules .= $cssAtRule;

        return $this;
    }

    public function getHtmlAboveFold(): string
    {
        return $this->htmlAboveFold;
    }

    public function reset(): void
    {
        $this->criticalCssAggregate = '';
        $this->dynamicCriticalCssAggregate = '';
        $this->potentialCriticalCssAtRules = '';
    }

    public function getProfiler(): JchProfilerInterface
    {
        return $this->profiler;
    }
}
