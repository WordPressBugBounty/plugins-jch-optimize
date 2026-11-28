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

namespace JchOptimize\Core\Admin;

use JchOptimize\Core\Settings\Settings;
use _JchOptimizeVendor\V91\Joomla\DI\ContainerAwareInterface;
use _JchOptimizeVendor\V91\Joomla\DI\ContainerAwareTrait;
use JchOptimize\Core\Build\EditionInterface;
use JchOptimize\Core\Platform\CacheInterface;
use JchOptimize\Core\Platform\AdminInterface;
use JchOptimize\Core\Platform\PathsInterface;
use JchOptimize\Core\Platform\UtilityInterface;
use JchOptimize\Core\Settings\SettingsRegistry;

use function array_column;
use function array_combine;
use function array_flip;
use function array_intersect_key;
use function array_keys;
use function array_map;
use function array_slice;
use function defined;
use function htmlspecialchars;
use function is_scalar;
use function str_replace;
use function strtolower;
use function trim;

defined('_JCH_EXEC') or die('Restricted access');

class Icons implements ContainerAwareInterface
{
    use ContainerAwareTrait;

    public function __construct(
        private SettingsRegistry $params,
        private CacheInterface $cache,
        private PathsInterface $paths,
        private UtilityInterface $utility,
        private EditionInterface $edition,
        private AdminInterface $admin
    ) {
    }

    /**
     * @return list<AutoSetting>
     */
    public static function getAutoSettingsArray(): array
    {
        return [
            new AutoSetting('Minimum', 'fa fa-compress-alt', 1),
            new AutoSetting('Intermediate', 'fa fa-align-center', 2),
            new AutoSetting('Average', 'fa fa-chart-area', 3),
            new AutoSetting('Deluxe', 'fa fa-step-forward', 4),
            new AutoSetting('Premium', 'fa fa-fast-forward', 5),
            new AutoSetting('Optimum', 'fa fa-tachometer-alt fa-fw', 6),
        ];
    }

    /**
     * @param list<AutoSetting> $settings
     *
     * @return list<IconButton>
     */
    public function compileAutoSettingsIcons(array $settings): array
    {
        // The level whose settings are all the current ones is shown enabled
        $currentLevel = $this->params->isEnabled(Settings::COMBINE_FILES_ENABLE)
            ? self::currentAutoSetting($this->params)
            : null;
        $buttons = [];

        foreach ($settings as $setting) {
            $id = $this->generateIdFromName($setting->name);
            $nonce = $this->utility->getNonce('s' . $setting->level);
            $enabled = $setting->level === $currentLevel;
            $buttons[] = new IconButton(
                id: $id,
                name: $setting->name,
                icon: $setting->icon,
                script: "onclick=\"jchPlatform.applyAutoSettings('{$setting->level}', '{$id}', '{$nonce}');"
                    . ' return false;"',
                class: ['auto-setting', $enabled ? 'enabled' : 'disabled'],
                tooltip: htmlspecialchars($this->generateAutoSettingTooltip($setting->level)),
                isPro: $this->edition->isPro(),
                enabled: $enabled
            );
        }

        return $buttons;
    }

    /**
     * The automatic settings level the given settings match, if any
     *
     * A setting the site hasn't saved counts as its default, so the settings a reset leaves match Minimum.
     *
     * @return int<1, 6>|null
     */
    public static function currentAutoSetting(SettingsRegistry $params): ?int
    {
        $autoSettings = self::autoSettingsArrayMap();
        $currentSettings = [];

        foreach ($autoSettings as $setting => $levels) {
            $value = $params->get(Settings::from($setting));
            $currentSettings[] = is_scalar($value) ? (string)$value : '0';
        }

        for ($level = 1; $level <= 6; $level++) {
            if ($currentSettings === array_column($autoSettings, 's' . $level)) {
                return $level;
            }
        }

        return null;
    }

    private function generateIdFromName(string $name): string
    {
        return strtolower(str_replace([' ', '/'], ['-', ''], trim($name)));
    }

    private function generateAutoSettingTooltip(int $setting): string
    {
        $aAutoSettingsMap = self::autoSettingsArrayMap();
        $aCurrentSettingValues = array_column($aAutoSettingsMap, 's' . $setting);
        $aCurrentSettingArray = array_combine(array_keys($aAutoSettingsMap), $aCurrentSettingValues);
        $aSetting = array_map(function ($v) {
            return ($v == '1') ? 'on' : 'off';
        }, $aCurrentSettingArray);

        return <<<HTML
<h4 class="list-header">CSS</h4>
<ul class="unstyled list-unstyled">
<li>Optimize CSS <i class="toggle fa fa-toggle-{$aSetting['css']}"></i></li>
<li>Minify CSS <i class="toggle fa fa-toggle-{$aSetting['css_minify']}"></i></li>
<li>Resolve @imports <i class="toggle fa fa-toggle-{$aSetting['replaceImports']}"></i></li>
<li>Include in-page styles <i class="toggle fa fa-toggle-{$aSetting['inlineStyle']}"></i></li>
</ul>
<h4 class="list-header">JavaScript</h4>
<ul class="unstyled list-unstyled">
<li>Optimize JavaScript <i class="toggle fa fa-toggle-{$aSetting['javascript']}"></i></li>
<li>Minify JavaScript <i class="toggle fa fa-toggle-{$aSetting['js_minify']}"></i></li>
<li>Include in-page scripts <i class="toggle fa fa-toggle-{$aSetting['inlineScripts']}"></i></li>
<li>Place JavaScript at bottom <i class="toggle fa fa-toggle-{$aSetting['bottom_js']}"></i></li>
<li>Defer JavaScript <i class="toggle fa fa-toggle-{$aSetting['defer_js']}"></i></li>
</ul>
<h4 class="list-header">Optimize files</h4>
<ul class="unstyled list-unstyled">
<li>Minify HTML <i class="toggle fa fa-toggle-{$aSetting['html_minify']}"></i> </li>
<li>Include third-party files <i class="toggle fa fa-toggle-{$aSetting['includeAllExtensions']}"></i></li>
<li>Include external files <i class="toggle fa fa-toggle-{$aSetting['phpAndExternal']}"></i></li>
</ul>
HTML;
    }

    /**
     * The value of each automatic setting at each level, s1 (Minimum) to s6 (Optimum)
     *
     * @return array<string, array<string, string>>
     */
    public static function autoSettingsArrayMap(): array
    {
        return [
            'css' => [
                's1' => '1',
                's2' => '1',
                's3' => '1',
                's4' => '1',
                's5' => '1',
                's6' => '1'
            ],
            'javascript' => [
                's1' => '1',
                's2' => '1',
                's3' => '1',
                's4' => '1',
                's5' => '1',
                's6' => '1'
            ],
            'css_minify' => [
                's1' => '0',
                's2' => '1',
                's3' => '1',
                's4' => '1',
                's5' => '1',
                's6' => '1'
            ],
            'js_minify' => [
                's1' => '0',
                's2' => '1',
                's3' => '1',
                's4' => '1',
                's5' => '1',
                's6' => '1'
            ],
            'html_minify' => [
                's1' => '0',
                's2' => '1',
                's3' => '1',
                's4' => '1',
                's5' => '1',
                's6' => '1'
            ],
            'includeAllExtensions' => [
                's1' => '0',
                's2' => '0',
                's3' => '1',
                's4' => '1',
                's5' => '1',
                's6' => '1'
            ],
            'replaceImports' => [
                's1' => '0',
                's2' => '0',
                's3' => '0',
                's4' => '1',
                's5' => '1',
                's6' => '1'
            ],
            'phpAndExternal' => [
                's1' => '0',
                's2' => '0',
                's3' => '0',
                's4' => '1',
                's5' => '1',
                's6' => '1'
            ],
            'inlineStyle' => [
                's1' => '0',
                's2' => '0',
                's3' => '0',
                's4' => '1',
                's5' => '1',
                's6' => '1'
            ],
            'inlineScripts' => [
                's1' => '0',
                's2' => '0',
                's3' => '0',
                's4' => '1',
                's5' => '1',
                's6' => '1'
            ],
            'bottom_js' => [
                's1' => '0',
                's2' => '0',
                's3' => '0',
                's4' => '0',
                's5' => '1',
                's6' => '1'
            ],
            'defer_js' => ['s1' => '0', 's2' => '0', 's3' => '0', 's4' => '0', 's5' => '0', 's6' => '1']
        ];
    }

    /**
     * @return array<string, UtilityAction>
     */
    public function getApi2UtilityArray(): array
    {
        return self::getUtilityArray(['restoreimages', 'deletebackups']);
    }

    /**
     * @param list<string> $actions The actions to return, or all of them when empty
     *
     * @return array<string, UtilityAction>
     */
    public function getUtilityArray(array $actions = []): array
    {
        $aUtilities = [
            'browsercaching' => new UtilityAction(
                'browsercaching',
                'Optimize .htaccess',
                'fa fa-file-alt',
                $this->utility->translate(
                    'Use this button to add codes to your htaccess file to enable leverage browser'
                    . ' caching and gzip compression.'
                )
            ),
            'filepermissions' => new UtilityAction(
                'filepermissions',
                'Fix file permissions',
                'file_permissions.png',
                $this->utility->translate(
                    "If your site has lost CSS formatting after enabling the plugin,' 
                    . ' the problem could be that the plugin files were installed with incorrect file permissions' 
                    . ' so the browser cannot access the cached combined file.' 
                    . ' Click here to correct the plugin's file permissions."
                )
            ),
            'cleancache' => new UtilityAction(
                'cleancache',
                'Clean Cache',
                'fa fa-trash-alt',
                $this->utility->translate(
                    "Click this button to clean the plugin's cache and page cache.' 
                    . ' If you have edited any CSS or JavaScript files you need to clean the cache' 
                    . ' so the changes can be visible."
                ),
                details: '<span class="fileSize-container"><span class="fa fa-spinner"></span></span>
                <script>window.addEventListener(\'DOMContentLoaded\', () => {jchPlatform.getCacheInfo();});</script>'
            ),
            'orderplugins' => new UtilityAction(
                'orderplugins',
                'Order Plugin',
                'fa fa-sort',
                $this->utility->translate(
                    'The published order of the plugin is important!'
                    . ' When you click on this icon, it will attempt to order the plugin correctly.'
                )
            ),
            'keycache' => new UtilityAction(
                'keycache',
                'Generate new cache key',
                'fa fa-key',
                $this->utility->translate(
                    "If you've made any changes to your files generate a new cache' 
                    . 'key to counter browser caching of the old content."
                )
            ),
            'recache' => new UtilityAction(
                'recache',
                'Recache',
                'fa fa-redo',
                $this->utility->translate(
                    "Rebuild the cache for all the pages of the site."
                ),
                proOnly: true
            ),
            'bulksettings' => new UtilityAction(
                'bulksettings',
                'Bulk Settings',
                'fa fa-sitemap',
                $this->utility->translate(
                    "Opens a modal that provides options to import/export settings, or restore to default values."
                ),
                script: 'onclick="loadBulkSettingsModal(); return false;"'
            ),
            'restoreimages' => new UtilityAction(
                'restoreimages',
                'Restore Original Images',
                'fa fa-trash-restore',
                $this->utility->translate(
                    "If you're not satisfied with the images that were optimized you can restore the original "
                    . 'ones by clicking this button if they were not deleted. '
                    . 'This will also remove any WebP or AVIF image created from the restored file.'
                ),
                proOnly: true
            ),
            'deletebackups' => new UtilityAction(
                'deletebackups',
                'Delete Backup Images',
                'fa fa-trash',
                $this->utility->translate(
                    'This will permanently delete the images that were backed up. They are the originals your '
                    . 'images are optimized again from; without them, images are optimized again from their '
                    . "optimized files, which loses a little more quality each time. There's no way to undo this."
                ),
                proOnly: true,
                script: 'onclick="return confirm(\'Are you sure? The originals of your images will be deleted. This cannot be undone!\');"'
            ),
        ];

        if (empty($actions)) {
            return $aUtilities;
        } else {
            return array_intersect_key($aUtilities, array_flip($actions));
        }
    }

    /**
     * @param array<array-key, UtilityAction> $utilityIcons
     *
     * @return list<IconButton>
     */
    public function compileUtilityIcons(array $utilityIcons): array
    {
        $icons = [];

        foreach ($utilityIcons as $utilityIcon) {
            $icons[] = new IconButton(
                id: $this->generateIdFromName($utilityIcon->name),
                name: $this->utility->translate($utilityIcon->name),
                icon: $utilityIcon->icon,
                link: $this->paths->adminController($utilityIcon->action),
                script: $utilityIcon->script,
                tooltip: $utilityIcon->tooltip,
                proOnly: $utilityIcon->proOnly,
                isPro: $this->edition->isPro(),
                details: $utilityIcon->details
            );
        }

        return $icons;
    }

    /**
     * @param string $context images or css for those features only, or empty for all of them
     *
     * @return list<FeatureToggle>
     */
    public function getToggleSettings(string $context = ''): array
    {
        $pageCacheTooltip = $this->admin->getPageCacheTooltip()
            . $this->utility->translate('Toggles on/off the Page Cache feature.');

        $features = [
            new FeatureToggle(
                'Add Image Attributes',
                'img_attributes_enable',
                'fa fa-file-code',
                $this->params->isEnabled(Settings::IMG_ATTRIBUTES_ENABLE),
                tooltip: $this->utility->translate(
                    'Adds \'height\' and/or \'width\' attributes to &lt:img&gt;\'s, if missing, to reduce CLS.'
                )
            ),
            new FeatureToggle(
                'Lazy Load Images',
                'lazyload_enable',
                'fa fa-images',
                $this->params->isEnabled(Settings::LAZYLOAD_ENABLE),
                tooltip: $this->utility->translate('Defer images that fall below the fold.')
            ),
            new FeatureToggle(
                'Load WEBP/AVIF',
                'load_avif_webp_images',
                'fa fa-file-image',
                $this->params->isEnabled(Settings::LOAD_AVIF_WEBP_IMAGES),
                tooltip: $this->utility->translate(
                    'Loads generated WEBP or AVIF images in place of the original ones.'
                    . 'These images must be generated on the Optimize Image tab first.'
                ),
                proOnly: true
            ),
            new FeatureToggle(
                'Load Responsive',
                'pro_load_responsive_images',
                'fa fa-mobile',
                $this->params->isEnabled(Settings::LOAD_RESPONSIVE_IMAGES),
                tooltip: $this->utility->translate(
                    'Use responsive images where available.'
                    . 'These images must be generated on the Optimize Image tab first.'
                ),
                proOnly: true
            ),
            new FeatureToggle(
                'LCP Images',
                'pro_lcp_images_enable',
                'fa fa-portrait',
                $this->params->isEnabled(Settings::LCP_IMAGES_ENABLE),
                tooltip: $this->utility->translate(
                    'Preload LCP images with a high fetch priority.'
                    . 'These images must be added on the Options page to be discovered.'
                ),
                proOnly: true
            ),
            new FeatureToggle(
                'CDN',
                'cookielessdomain_enable',
                'fa fa-network-wired',
                $this->params->isEnabled(Settings::COOKIELESSDOMAIN_ENABLE),
                tooltip: $this->utility->translate(
                    'Loads static assets from a CDN server.'
                    . 'Requires the CDN domain(s) to be configured on the Configuration tab.'
                )
            ),
            new FeatureToggle(
                'Sprite Generator',
                'csg_enable',
                'fa fa-object-group',
                $this->params->isEnabled(Settings::CSG_ENABLE),
                tooltip: $this->utility->translate('Combines select background images into a sprite.')
            ),
            new FeatureToggle(
                'Optimize CSS Delivery',
                'optimizeCssDelivery_enable',
                'fa fa-css3',
                $this->params->isEnabled(Settings::OPTIMIZE_CSS_DELIVERY_ENABLE),
                tooltip: $this->utility->translate('Eliminates CSS render-blocking')
            ),
            new FeatureToggle(
                'Http/2 Push',
                'http2_push_enable',
                'fa fa-cloud-upload-alt',
                $this->params->isEnabled(Settings::HTTP2_PUSH_ENABLE),
                tooltip: $this->utility->translate('Preloads JavaScript modules and the files you choose.')
            ),
            new FeatureToggle(
                'Optimize Fonts',
                'pro_optimizeFonts_enable',
                'fa fa-fonticons',
                $this->params->isEnabled(Settings::OPTIMIZE_FONTS_ENABLE),
                tooltip: $this->utility->translate('Optimizes the loading of fonts, including Google Fonts.'),
                proOnly: true
            ),
            new FeatureToggle(
                'Preconnects',
                'pro_preconnect_domains_enable',
                'fa fa-wifi',
                $this->params->isEnabled(Settings::PRECONNECT_DOMAINS_ENABLE),
                tooltip: $this->utility->translate(
                    'Preconnect external origins to reduce the impact of third-party domains.'
                ),
                proOnly: true
            ),
            new FeatureToggle(
                'Custom CSS',
                'custom_css_enable',
                'fa fa-code',
                $this->params->isEnabled(Settings::CUSTOM_CSS_ENABLE),
                tooltip: $this->utility->translate('Add custom CSS on the Options page.')
            ),
            new FeatureToggle(
                'Page Cache',
                'integrated_page_cache_enable',
                'fa fa-archive',
                $this->cache->isPageCacheEnabled($this->params),
                tooltip: $pageCacheTooltip
            ),
        ];

        return match ($context) {
            'images' => array_slice($features, 0, 6),
            'css' => array_slice($features, 6, 6),
            default => $features,
        };
    }

    /**
     * @return list<FeatureToggle>
     */
    public function getCombineFilesEnableSetting(): array
    {
        $nonce = $this->utility->getNonce('combine_files_enable');

        return [
            new FeatureToggle(
                'Combine Files Enable',
                'combine_files_enable',
                'combine_files_enable.png',
                $this->params->isEnabled(Settings::COMBINE_FILES_ENABLE),
                script: "onclick=\"jchPlatform.toggleCombineFilesEnable('$nonce'); return false;\""
            ),
        ];
    }

    /**
     * @return list<FeatureToggle>
     */
    public function getOptimizeEnableSetting(): array
    {
        $nonce = $this->utility->getNonce(Settings::OPTIMIZE_ENABLE->value);

        // The dashboard's switch between Production and Development mode, where the setting is the switch
        return [
            new FeatureToggle(
                'Optimize Enable',
                Settings::OPTIMIZE_ENABLE->value,
                'fa fa-power-off',
                $this->params->isEnabled(Settings::OPTIMIZE_ENABLE),
                script: "onclick=\"jchPlatform.toggleOptimizeEnable('$nonce'); return false;\""
            ),
        ];
    }

    /**
     * @return list<FeatureToggle>
     */
    public function getAdvancedToggleSettings(): array
    {
        return [
            new FeatureToggle(
                'Reduce Unused CSS',
                'pro_reduce_unused_css',
                'fa fa-file-archive',
                $this->params->isEnabled(Settings::REDUCE_UNUSED_CSS),
                tooltip: $this->utility->translate(
                    'Loads only the critical CSS required for rendering the page above the fold until user'
                    . ' interacts with the page. Requires Optimize CSS Delivery to be enabled and may need the CSS'
                    . ' Dynamic Selectors setting to be configured to work properly.'
                ),
                proOnly: true,
                class: 'warning'
            ),
            new FeatureToggle(
                'Reduce Unused JavaScript',
                'pro_reduce_unused_js_enable',
                'fa fa-file-export',
                $this->params->isEnabled(Settings::REDUCE_UNUSED_JS_ENABLE),
                tooltip: $this->utility->translate(
                    'Will defer the loading of JavaScript until the user interacts with the page to improve'
                    . ' performance affected by unused JavaScript. If your site uses JavaScript to perform the initial'
                    . ' render you may need to \'exclude\' these critical JavaScript. These will be bundled together,'
                    . ' preloaded and loaded asynchronously.'
                ),
                proOnly: true,
                class: 'warning'
            ),
            new FeatureToggle(
                'Reduce DOM',
                'pro_reduce_dom',
                'fa fa-compress-arrows-alt',
                $this->params->isEnabled(Settings::REDUCE_DOM),
                tooltip: $this->utility->translate(
                    '\'Defers\' the loading of some HTML block elements to speed up page rendering.'
                ),
                proOnly: true,
                class: 'warning'
            ),
        ];
    }

    /**
     * @param list<FeatureToggle> $settings
     *
     * @return list<IconButton>
     */
    public function compileToggleFeaturesIcons(array $settings): array
    {
        $buttons = [];

        foreach ($settings as $setting) {
            $id = $this->generateIdFromName($setting->name);
            $nonce = $this->utility->getNonce($setting->setting);
            $class = $setting->class !== '' ? [$setting->class] : [];
            $class[] = $setting->enabled ? 'enabled' : 'disabled';

            $buttons[] = new IconButton(
                id: $id,
                name: $this->utility->translate($setting->name),
                icon: $setting->icon,
                script: $setting->script ?? "onclick=\"jchPlatform.toggleSetting('{$setting->setting}', '{$id}', "
                    . "'{$nonce}'); return false;\"",
                class: $class,
                tooltip: $setting->tooltip,
                proOnly: $setting->proOnly,
                isPro: $this->edition->isPro(),
                enabled: $setting->enabled
            );
        }

        return $buttons;
    }
}
