<?php

/**
 * JCH Optimize - Performs several front-end optimizations for fast downloads
 *
 * @package   jchoptimize/wordpress-platform
 * @author    Samuel Marshall <samuel@jch-optimize.net>
 * @copyright Copyright (c) 2020 Samuel Marshall / JCH Optimize
 * @license   GNU/GPLv3, or later. See LICENSE file
 *
 * If LICENSE file missing, see <http://www.gnu.org/licenses/>.
 */

defined('_JCH_EXEC') or die('Restricted Access');

use _JchOptimizeVendor\V91\Slim\Views\PhpRenderer;
use JchOptimize\Core\Platform\PathsInterface;
use JchOptimize\Core\Platform\PluginInterface;
use JchOptimize\WordPress\Admin\Settings\SettingsPageLayout;

/**
 * @var PathsInterface  $pathsUtils
 * @var PluginInterface $plugin
 * @var string          $homePageUrl
 */

$modalData = [
    'baseUrl'          => $homePageUrl,
    'loadingImageUrl'  => $pathsUtils->mediaUrl() . '/core/images/loader.gif',
    'tableBodyAjaxUrl' => add_query_arg(
        ['action' => 'jch_configure_js_table_body', '_wpnonce' => wp_create_nonce('jch_configure_js_table_body')],
        admin_url('admin-ajax.php')
    ),
    'autoSaveAjaxUrl'  => add_query_arg(
        ['action' => 'jch_configure_js_auto_save', '_wpnonce' => wp_create_nonce('jch_configure_js_auto_save')],
        admin_url('admin-ajax.php')
    ),
    'version'          => (new \JchOptimize\WordPress\Service\Version())->getRelease(),
];
/** @var PhpRenderer $modalRenderer */
$modalRenderer = clone $this;
$modalRenderer->setTemplatePath(JCH_PLUGIN_DIR . 'layouts/configure_helper');

?>

<form action="options.php" method="post" id="jch-optimize-settings-form">
    <div class="jch-dashboard jch-dashboard--configurations">
        <section class="jch-dashboard-hero">
            <div>
                <span class="jch-dashboard-eyebrow"><?= __('Settings Workspace', 'jch-optimize') ?></span>
                <h2><?= __('Configurations', 'jch-optimize') ?></h2>
                <p>
                    <?= __(
                        'Tune optimization behavior across files, cache, media, CDN, and advanced delivery settings.',
                        'jch-optimize'
                    ) ?>
                </p>
            </div>
            <div class="jch-config-status" aria-label="<?= esc_attr__('Configuration summary', 'jch-optimize') ?>">
                <div>
                    <span><?= __('Sections', 'jch-optimize') ?></span>
                    <strong><?= __('10 groups', 'jch-optimize') ?></strong>
                </div>
                <div>
                    <span><?= __('Scope', 'jch-optimize') ?></span>
                    <strong><?= __('Site wide', 'jch-optimize') ?></strong>
                </div>
                <div>
                    <span><?= __('Saving', 'jch-optimize') ?></span>
                    <strong><?= __('Manual', 'jch-optimize') ?></strong>
                </div>
            </div>
        </section>

        <div class="jch-config-layout">
            <aside id="settings-navigation" class="jch-dashboard-panel jch-config-sidebar">
                <header class="jch-config-sidebar__header">
                    <span class="jch-dashboard-panel__icon fa fa-sliders-h" aria-hidden="true"></span>
                    <div>
                        <h3><?= __('Setting Sections', 'jch-optimize') ?></h3>
                        <p><?= __('Move between configuration groups.', 'jch-optimize') ?></p>
                    </div>
                </header>
                <ul class="nav nav-pills jch-config-nav">
                    <li class="nav-item">
                        <a class="nav-link active" href="#general-tab" data-bs-toggle="tab">
                            <div>
                                <div class="jch-config-nav__title"><?= __('General', 'jch-optimize') ?></div>
                                <small><?= __(
                                    'Download ID, Exclude menus, Combine files',
                                    'jch-optimize'
                                ) ?></small>
                            </div>
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="#combine-files-tab" data-bs-toggle="tab">
                            <div>
                                <div class="jch-config-nav__title"><?= __('Optimize Files', 'jch-optimize') ?></div>
                                <small><?= __(
                                    'Smart Combine, Files delivery, Minify HTML level'
                                ) ?></small>
                            </div>
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="#css-tab" data-bs-toggle="tab">
                            <div>
                                <div class="jch-config-nav__title"><?= __('CSS', 'jch-optimize') ?></div>
                                <small><?= __(
                                    'Exclude CSS, Google fonts, Optimize CSS delivery, Reduce unused CSS',
                                    'jch-optimize'
                                ) ?></small>
                            </div>
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="#javascript-tab" data-bs-toggle="tab">
                            <div>
                                <div class="jch-config-nav__title"><?= __('JavaScript', 'jch-optimize') ?></div>
                                <small><?= __(
                                    'Optimize JS, Exclude JS, Don\'t move to bottom, Remove JS',
                                    'jch-optimize'
                                ) ?></small>
                            </div>
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="#page-cache-tab" data-bs-toggle="tab">
                            <div>
                                <div class="jch-config-nav__title"><?= __('Page Cache', 'jch-optimize') ?></div>
                                <small><?= __(
                                    'Mobile caching, Cache lifetime, Exclude urls',
                                    'jch-optimize'
                                ) ?></small>
                            </div>
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="#media-tab" data-bs-toggle="tab">
                            <div>
                                <div class="jch-config-nav__title"><?= __('Media', 'jch-optimize') ?></div>
                                <small><?= __(
                                    'Lazy-load, Load AVIF/WEBP, Load responsive images',
                                    'jch-optimize'
                                ) ?></small>
                            </div>
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="#preloads-tab" data-bs-toggle="tab">
                            <div>
                                <div class="jch-config-nav__title"><?= __('Preloads', 'jch-optimize') ?></div>
                                <small><?= __(
                                    'Http/2 preload, Optimize fonts',
                                    'jch-optimize'
                                ) ?></small>
                            </div>
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="#cdn-tab" data-bs-toggle="tab">
                            <div>
                                <div class="jch-config-nav__title"><?= __('CDN', 'jch-optimize') ?></div>
                                <small><?= __(
                                    'Preconnect domains, Select file types, 3 Domains',
                                    'jch-optimize'
                                ) ?></small>
                            </div>
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="#optimize-image-tab" data-bs-toggle="tab">
                            <div>
                                <div class="jch-config-nav__title"><?= __('Optimize Images', 'jch-optimize') ?></div>
                                <small><?= __(
                                    'Webp generation, Optimize by page, Optimize by folders',
                                    'jch-optimize'
                                ) ?></small>
                            </div>
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="#page-experience-tab" data-bs-toggle="tab">
                            <div>
                                <div class="jch-config-nav__title"><?= __('Page Experience', 'jch-optimize') ?></div>
                                <small><?= __(
                                    'Real user monitoring, Regression alerts',
                                    'jch-optimize'
                                ) ?></small>
                            </div>
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="#miscellaneous-tab" data-bs-toggle="tab">
                            <div>
                                <div class="jch-config-nav__title">
                                    <span><?= __('Misc', 'jch-optimize') ?></span><span class="d-md-none d-lg-inline"><?= __('ellaneous', 'jch-optimize') ?></span>
                                </div>
                                <small><?= __(
                                    'Reduce DOM, Mode Switcher',
                                    'jch-optimize'
                                ) ?></small>
                            </div>
                        </a>
                    </li>
                </ul>
            </aside>
            <section id="settings-content" class="jch-dashboard-panel jch-dashboard-panel--workflow jch-config-content position-relative">
                <?= SettingsPageLayout::start() ?>

                <?php settings_fields('jchOptimizeOptionsPage') ?>
                <?php do_settings_sections('jchOptimizeOptionsPage') ?>

                <?= SettingsPageLayout::end() ?>

                <?= $modalRenderer->fetch('critical_js_configure_helper.php', $modalData) ?>
                <input type="hidden" id="jch-optimize_settings_hidden_api_secret"
                       name="jch-optimize_settings[hidden_api_secret]"
                       value="11e603aa">

                <div id="sticky-submit-button" class="jch-config-submit-bar">
                    <?php submit_button('Save Settings', 'primary large', 'jch-optimize_settings_submit') ?>
                </div>
                <div id="sticky-overlap-sentinel" class="position-absolute bottom-0 start-0 w-100 pe-none"
                     style="height: 1px"></div>
            </section>
        </div>
    </div>
</form>
