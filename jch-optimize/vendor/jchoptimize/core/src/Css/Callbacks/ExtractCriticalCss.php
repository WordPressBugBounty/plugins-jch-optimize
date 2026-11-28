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

namespace JchOptimize\Core\Css\Callbacks;

use _JchOptimizeVendor\V91\Joomla\DI\Container;
use _JchOptimizeVendor\V91\Psr\Log\LoggerInterface;
use CodeAlfa\Css2Xpath\SelectorFactoryInterface;
use DOMNodeList;
use JchOptimize\Core\CacheObject;
use JchOptimize\Core\Css\Callbacks\Dependencies\CriticalCssDependencies;
use JchOptimize\Core\Css\Components\CssRule;
use JchOptimize\Core\Css\CssComponents;
use JchOptimize\Core\Css\Xpath\CssSelector as CssSelectorXpath;
use JchOptimize\Core\Css\Xpath\SelectorFactory;
use JchOptimize\Core\FeatureHelpers\DynamicSelectors;
use JchOptimize\Core\Settings\SettingsRegistry;

use function defined;
use function in_array;
use function preg_split;
use function str_contains;

use const PREG_SPLIT_NO_EMPTY;

defined('_JCH_EXEC') or die('Restricted access');

class ExtractCriticalCss extends AbstractCallback
{
    private bool $correctUrlsConfigured = false;

    private SelectorFactoryInterface $selectorFactory;

    public function getDependencies(): CriticalCssDependencies
    {
        return $this->dependencies;
    }

    public function __construct(
        Container $container,
        SettingsRegistry $params,
        private CriticalCssDependencies $dependencies,
        private DynamicSelectors $dynamicSelectors,
        private CorrectUrls $correctUrls,
        ?SelectorFactoryInterface $selectorFactory = null
    ) {
        parent::__construct($container, $params);

        $this->selectorFactory = $selectorFactory ?? new SelectorFactory();
    }

    protected function internalProcessMatches(CssComponents $cssComponent): string
    {
        if (!$cssComponent instanceof CssRule) {
            return $cssComponent->render();
        }

        $this->profiler->start('internal_process_matches');
        $selectorList = $cssComponent->getSelectorList();
        $selectorListKey = $this->normalizeSelectorList($selectorList);

        if ($this->getCssInfo()->isAboveFold() === true) {
            $this->dependencies->selectorListCache[$selectorListKey] = true;
        }

        if (
            ($this->dependencies->selectorListCache[$selectorListKey]
                ??= $this->evaluateSelectorLists($cssComponent)) === true
        ) {
            $this->modifyUrls($cssComponent, true);

            if ($this->isStaticSelectorList($selectorListKey)) {
                $this->addToSecondaryCss($cssComponent);
            }
            $this->addToTertiaryCss($cssComponent);
        } else {
            $this->modifyUrls($cssComponent, false);
        }
        $this->profiler->stop();

        return $cssComponent->render();
    }

    protected function evaluateSelectorLists(CssRule $cssComponent): bool
    {
        $selectorList = $cssComponent->getSelectorList();
        $selectorListKey = $this->normalizeSelectorList($selectorList);

        $selectors = $this->getSelectorsFromList($selectorList);

        foreach ($selectors as $selector) {
            if (
                ($this->dependencies->selectorCache[$this->normalizeSelectorList($selector)]
                    ??= $this->evaluateSelector($selector)) === true
            ) {
                $this->dependencies->criticalTypeBySelectorListCache[$selectorListKey] = 'static';

                return true;
            }
        }

        $hasDynamicToken = ($this->dynamicSelectors->ruleHasDynamicToken($selectorList) === true);

        if ($hasDynamicToken) {
            $this->dependencies->criticalTypeBySelectorListCache[$selectorListKey] = 'dynamic';

            return true;
        }

        return false;
    }

    protected function evaluateSelector(string $selector): bool
    {
        if ($this->dynamicSelectors->selectorIsDynamic($selector)) {
            return true;
        }

        $cssSelectorXpath = CssSelectorXpath::create($this->selectorFactory, $selector);

        if (!$cssSelectorXpath->isValid()) {
            return false;
        }

        $xPath = $cssSelectorXpath->renderFirstPerBranch();

        //Check CSS selector chain against HTMl above the fold to find a match
        $candidate = $this->checkCssAgainstDom($cssSelectorXpath);

        if (!$candidate) {
            return false;
        }

        if ($cssSelectorXpath->hasPseudoElement()) {
            return true;
        }

        $element = @$this->dependencies->getDOMXPath()->query($xPath);

        if ($element === false) {
            $this->getContainer()->get(LoggerInterface::class)->debug(
                'Invalid expression: Selector:- ' . $selector . ', XPath:- ' . $xPath
            );
        }

        return $element instanceof DOMNodeList && $element->length > 0;
    }

    protected function checkCssAgainstDom(CssSelectorXpath $selector): bool
    {
        $deps = $this->dependencies;

        if (
            !empty($type = $selector->getType())
            && !in_array($type->getName(), ['*', 'tbody', 'thead', 'tfoot'], true)
            && !$deps->hasTag($type->getName())
        ) {
            return false;
        }

        if (!empty($id = $selector->getId()) && !$deps->hasId($id->getName())) {
            return false;
        }

        foreach ($selector->getClasses() as $class) {
            if (!$deps->hasClass($class->getName())) {
                return false;
            }
        }

        foreach ($selector->getAttributes() as $attribute) {
            $name = $attribute->getName();
            $value = $attribute->getValue();

            if ($value !== '') {
                if (!$deps->hasAttrValue($name, $value)) {
                    return false;
                }
            } elseif (!$deps->hasAttrName($name)) {
                return false;
            }
        }

        if (($descendant = $selector->getDescendant()) instanceof CssSelectorXpath) {
            return $this->checkCssAgainstDom($descendant);
        }

        return true;
    }

    protected function supportedCssComponents(): array
    {
        return [
            CssRule::class,
        ];
    }

    /**
     * A selector list as a key to compare by: lowercased, without spaces around combinators and commas, the legacy
     * pseudo-elements with two colons, and attribute values without quotes. A browser writes a selector the way
     * the CSSOM serializes it (`.icon::before`, `[style*="color"]`), which needn't be how the stylesheet, minified,
     * wrote it (`.icon:before`, `[style*=color]`): a dynamic selector the analysis service found in the browser
     * must still match its rule (colormag, 2026-11-06).
     */
    public static function normalizeSelectorList(string $selectorList): string
    {
        $selectorList = strtolower($selectorList);
        $selectorList = preg_replace('#(?<!:):(before|after|first-line|first-letter)\b#', '::\1', $selectorList)
            ?? $selectorList;
        $selectorList = preg_replace_callback(
            '#\[\s*([^\s~|^$*=\]]+)\s*([~|^$*]?=)\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s\]]*))\s*([is])?\s*]#',
            fn(array $m): string => '[' . $m[1] . $m[2] . ($m[3] ?? '') . ($m[4] ?? '') . ($m[5] ?? '')
                . (($m[6] ?? '') !== '' ? ' ' . $m[6] : '') . ']',
            $selectorList
        ) ?? $selectorList;

        return trim(preg_replace('#\s*([,>+~])\s*#', '\1', $selectorList) ?? $selectorList);
    }

    private function isStaticSelectorList(string $selectorListKey): bool
    {
        return ($this->dependencies->criticalTypeBySelectorListCache[$selectorListKey] ?? null) === 'static';
    }

    private function modifyUrls(CssRule $cssComponent, bool $isCriticalCss): void
    {
        if (!str_contains($cssComponent->getDeclarationList(), "url(")) {
            return;
        }

        $this->getConfiguredCorrectUrls()
            ->setHandlingCriticalCss($isCriticalCss)
            ->processCssRule($cssComponent);
    }

    private function getConfiguredCorrectUrls(): CorrectUrls
    {
        if (!$this->correctUrlsConfigured) {
            $this->correctUrls->setCssInfo($this->getCssInfo());
        }

        return $this->correctUrls;
    }

    public function getMergedCacheObject(): CacheObject
    {
        $this->cacheObject->merge($this->correctUrls->getCacheObject());

        return $this->cacheObject;
    }

    /**
     * @return list<string>
     */
    private function getSelectorsFromList(string $selectorList): array
    {
        return preg_split("#(?>[^,(]++|\([^)]*+\))*?\K(?:,|$)#", $selectorList, 0, PREG_SPLIT_NO_EMPTY) ?: [];
    }
}
