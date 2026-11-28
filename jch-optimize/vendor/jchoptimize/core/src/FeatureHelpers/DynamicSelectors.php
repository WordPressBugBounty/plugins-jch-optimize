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

namespace JchOptimize\Core\FeatureHelpers;

use _JchOptimizeVendor\V91\Joomla\DI\Container;
use JchOptimize\Core\Css\Callbacks\ExtractCriticalCss;
use JchOptimize\Core\Settings\Settings;
use JchOptimize\Core\Settings\SettingsRegistry;

use function array_map;
use function array_merge;
use function array_unique;
use function defined;
use function implode;
use function preg_match;
use function preg_quote;

defined('_JCH_EXEC') or die('Restricted access');

class DynamicSelectors extends AbstractFeatureHelper
{
    protected string $dynamicSelectorRegex;

    /**
     * @var array<string, string> The selectors keyed by their normalized form
     */
    protected array $dynamicCssSelectors = [];

    public function __construct(Container $container, SettingsRegistry $params)
    {
        parent::__construct($container, $params);

        //Add all CSS containing any specified dynamic CSS to the critical CSS
        $dynamicSelectors = $this->params->getStringList(Settings::DYNAMIC_SELECTORS);
        $dynamicSelectors = array_map(
            fn(string $a) => preg_quote($a, '#'),
            array_unique(
                array_merge(
                    $dynamicSelectors,
                    ['offcanvas', 'off-canvas', 'mobilemenu', 'mobile-menu', '.jch-lazyloaded', '.active']
                )
            )
        );

        $this->dynamicSelectorRegex = implode('|', $dynamicSelectors);
        $dynamicCssSelectors = $this->params->getStringList(Settings::DYNAMIC_CSS_SELECTORS);

        foreach ($dynamicCssSelectors as $dynamicCssSelector) {
            $this->dynamicCssSelectors[ExtractCriticalCss::normalizeSelectorList(
                $dynamicCssSelector
            )] = $dynamicCssSelector;
        }
    }

    public function ruleHasDynamicToken(string $selectorList): bool
    {
        if (preg_match('#' . $this->dynamicSelectorRegex . '#', $selectorList)) {
            return true;
        }

        return false;
    }

    public function selectorIsDynamic(string $selector): bool
    {
        return isset($this->dynamicCssSelectors[ExtractCriticalCss::normalizeSelectorList($selector)]);
    }
}
