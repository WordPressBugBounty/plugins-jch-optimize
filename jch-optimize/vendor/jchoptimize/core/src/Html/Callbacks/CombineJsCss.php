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

namespace JchOptimize\Core\Html\Callbacks;

use _JchOptimizeVendor\V91\Joomla\DI\Container;
use _JchOptimizeVendor\V91\Psr\Http\Message\UriInterface;
use JchOptimize\Core\Helper;
use JchOptimize\Core\Html\Elements\Link;
use JchOptimize\Core\Html\Elements\Script;
use JchOptimize\Core\Html\Elements\Style;
use JchOptimize\Core\Html\Excludes\SectionExcludes;
use JchOptimize\Core\Html\FilesManager;
use JchOptimize\Core\Html\HtmlElementInterface;
use JchOptimize\Core\Html\HtmlProcessor;
use JchOptimize\Core\Platform\ExcludesInterface;
use JchOptimize\Core\Settings\Settings;
use JchOptimize\Core\Settings\SettingsRegistry;

use function array_map;
use function array_merge;
use function defined;
use function stripslashes;

defined('_JCH_EXEC') or die('Restricted access');

class CombineJsCss extends AbstractCallback
{
    /**
     * @var array<string, SectionExcludes> Section keyed by 'head', 'body'
     */
    protected array $excludes = [];

    /**
     * @var string        Section of the HTML being processed
     */
    protected string $section = 'head';

    /**
     * CombineJsCss constructor.
     */
    public function __construct(
        Container $container,
        SettingsRegistry $params,
        protected FilesManager $filesManager,
        protected HtmlProcessor $htmlProcessor,
        protected ExcludesInterface $platformExcludes
    ) {
        parent::__construct($container, $params);

        $this->setupExcludes();
    }

    /**
     * Retrieves all exclusion parameters for the Combine Files feature
     *
     * @return void
     */
    private function setupExcludes(): void
    {
        $aExcludes = [];
        $params = $this->params;

        //These parameters will be excluded while preserving execution order
        $aExJsComp = $this->getExComp($params->getArray(Settings::EXCLUDE_JS_COMPONENTS_PEO));
        $aExCssComp = $this->getExComp($params->getArray(Settings::EXCLUDE_CSS_COMPONENTS));

        $aExcludeJs_peo = $params->getArray(Settings::EXCLUDE_JS_PEO);
        $aExcludeCss_peo = $params->getArray(Settings::EXCLUDE_CSS);
        $aExcludeScript_peo = $params->getArray(Settings::EXCLUDE_SCRIPTS_PEO);
        $aExcludeStyle_peo = $params->getArray(Settings::EXCLUDE_STYLES);

        $aExcludeScript_peo = array_map(function ($script) {
            if (isset($script['script'])) {
                $script['script'] = stripslashes($script['script']);
            }

            return $script;
        }, $aExcludeScript_peo);

        $aExcludes['excludes_peo']['js'] = array_merge($aExcludeJs_peo, $aExJsComp, [
            ['url' => '.com/maps/api/js'],
            ['url' => '.com/jsapi'],
            ['url' => '.com/uds'],
            ['url' => 'typekit.net'],
            ['url' => 'cdn.ampproject.org'],
            ['url' => 'googleadservices.com/pagead/conversion']
        ], $this->platformExcludes->head('js'));
        $aExcludes['excludes_peo']['css'] = array_merge(
            $aExcludeCss_peo,
            $aExCssComp,
            $this->platformExcludes->head('css')
        );
        $aExcludes['excludes_peo']['js_script'] = $aExcludeScript_peo;
        $aExcludes['excludes_peo']['css_script'] = $aExcludeStyle_peo;

        $aExcludes['critical_js']['js'] = array_merge(
            $params->getArray(Settings::CRITICAL_JS),
            $params->getArray(Settings::CRITICAL_MODULES),
            $params->getArray(Settings::CRITICAL_JS_CONFIGURE_HELPER_ITEMS),
            $params->getArray(Settings::CRITICAL_MODULES_CONFIGURE_HELPER)
        );
        $aExcludes['critical_js']['script'] = array_merge(
            $params->getArray(Settings::CRITICAL_SCRIPTS),
            $params->getArray(Settings::CRITICAL_MODULES_SCRIPTS),
            $params->getArray(Settings::CRITICAL_SCRIPTS_CONFIGURE_HELPER),
            $params->getArray(Settings::CRITICAL_MODULES_SCRIPTS_CONFIGURE_HELPER)
        );

        $aExcludes['remove']['js'] = $params->getArray(Settings::REMOVE_JS);
        $aExcludes['remove']['css'] = $params->getArray(Settings::REMOVE_CSS);

        $this->excludes['head'] = SectionExcludes::fromArray($aExcludes);

        if ($params->isEnabled(Settings::BOTTOM_JS)) {
            $aExcludes['excludes_peo']['js_script'] = array_merge(
                $aExcludes['excludes_peo']['js_script'],
                [
                    ['script' => 'var google_conversion'],
                    [
                        'script' => '.write(',
                        'dontmove' => 'on'
                    ]
                ],
                $this->platformExcludes->body('js', 'script')
            );
            $aExcludes['excludes_peo']['js'] = array_merge(
                $aExcludes['excludes_peo']['js'],
                [
                    ['url' => '.com/recaptcha/api'],
                ],
                $this->platformExcludes->body('js')
            );

            $this->excludes['body'] = SectionExcludes::fromArray($aExcludes);
        }
    }

    /**
     * Generates regex for excluding components set in plugin params
     *
     * @param $excludedComParams
     *
     * @return array
     */
    private function getExComp($excludedComParams): array
    {
        $components = $excludedComParams;
        $excludedComponents = [];

        if (!empty($components)) {
            $excludedComponents = array_map(function ($value) {
                if (isset($value['url'])) {
                    $value['url'] = Helper::appendTrailingSlash($value['url']);
                } else {
                    $value = Helper::appendTrailingSlash($value);
                }

                return $value;
            }, $components);
        }

        return $excludedComponents;
    }

    protected function internalProcessMatches(HtmlElementInterface $element): string
    {
        if ($element instanceof Script && $element->hasAttribute('src')) {
            $src = $element->getSrc();

            if ($src === '' || ($src instanceof UriInterface && Helper::uriInvalid($src))) {
                return '';
            }

            if (is_string($src)) {
                return $element->render();
            }
        }

        if ($element instanceof Link && $element->hasAttribute('href')) {
            $href = $element->getHref();

            if ($href === '' || ($href instanceof UriInterface && Helper::uriInvalid($href))) {
                return '';
            }

            if (is_string($href)) {
                return $element->render();
            }
        }

        $sectionExcludes = $this->excludes[$this->section];
        //Remove js files
        if (
            $element instanceof Script && $element->hasAttribute('src')
            && Helper::findExcludes($sectionExcludes->remove->js, $element->getSrc())
        ) {
            return '';
        }

        //Remove css files
        if (
            $element instanceof Link
            && Helper::findExcludes($sectionExcludes->remove->css, $element->getHref())
        ) {
            return '';
        }

        if (
            $element instanceof Script && (!$this->params->isEnabled(Settings::JAVASCRIPT)
                || !$this->params->isEnabled(Settings::COMBINE_FILES_ENABLE)
                || $this->htmlProcessor->isAmpPage)
        ) {
            return $element->render();
        }

        if (
            ($element instanceof Link || $element instanceof Style)
            && (!$this->params->isEnabled(Settings::CSS)
                || !$this->params->isEnabled(Settings::COMBINE_FILES_ENABLE)
                || $this->htmlProcessor->isAmpPage)
        ) {
            return $element->render();
        }

        $this->filesManager->setExcludes($this->excludes[$this->section]);

        return $this->filesManager->processFiles($element);
    }

    public function setSection(string $section): void
    {
        $this->section = $section;
    }
}
