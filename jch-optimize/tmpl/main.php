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
use JchOptimize\Core\Admin\Icons;

/** @var Icons $icons */
$aToggleIcons = $icons->compileToggleFeaturesIcons($icons->getToggleSettings());
$aAdvancedToggleIcons = $icons->compileToggleFeaturesIcons($icons->getAdvancedToggleSettings());
/**
 *
 */
/** @var PhpRenderer $iconRenderer */
$iconRenderer = clone $this;
$iconRenderer->setTemplatePath(JCH_PLUGIN_DIR . 'layouts/dashicons');

?>

<div class="jch-dashboard">
    <section class="jch-dashboard-hero">
        <div>
            <span class="jch-dashboard-eyebrow"><?= __('Performance Control Center', 'jch-optimize') ?></span>
            <h2><?= __('JCH Optimize Dashboard', 'jch-optimize') ?></h2>
            <p>
                <?= __(
                        'Tune file delivery, media loading, caching, and maintenance tasks from one focused workspace.',
                        'jch-optimize'
                ) ?>
            </p>
        </div>
        <?php $button = $icons->compileToggleFeaturesIcons($icons->getCombineFilesEnableSetting())[0]; ?>
        <div class="jch-dashboard-status">
            <span class="jch-dashboard-status__label"><?= __('File optimization', 'jch-optimize') ?></span>
            <div class="jch-dash-icons-switcher">
                <div id="<?= $button['id'] ?>" <?= $button['script']; ?>>
                    <div class="form-check form-switch d-flex align-items-center">
                        <input class="form-check-input me-2" type="checkbox" role="switch"
                                <?= $button['enabled'] ? 'checked' : ''; ?> id="jch-combine-files-enable">
                        <label class="form-check-label" for="jch-combine-files-enable">
                            <?= $button['enabled'] ? __('Enabled', 'jch-optimize') : __('Disabled', 'jch-optimize'); ?>
                        </label>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <div class="jch-dashboard-grid">
        <div class="jch-dashboard-column jch-dashboard-column--workflow">
            <section class="jch-dashboard-panel jch-dashboard-panel--workflow jch-dashboard-panel--primary">
                <header class="jch-dashboard-panel__header">
                    <span class="jch-dashboard-panel__step">1</span>
                    <span class="jch-dashboard-panel__icon fa fa-file-download"></span>
                    <div>
                        <h3><?= __('Optimize Files Automatic Settings', 'jch-optimize') ?></h3>
                        <p>
                            <?= __(
                                    'Choose how aggressively JCH Optimize combines and streamlines front-end files.',
                                    'jch-optimize'
                            ) ?>
                        </p>
                    </div>
                </header>
                <nav class="jch-dash-icons">
                    <ul class="nav d-grid flex-wrap m-0">
                        <?php $buttons = $icons->compileAutoSettingsIcons($icons->getAutoSettingsArray()) ?>
                        <?php foreach ($buttons as $button) : ?>
                            <?= $iconRenderer->fetch('icon.php', ['displayData' => $button]) ?>
                        <?php endforeach; ?>
                    </ul>
                </nav>
            </section>

            <section class="jch-dashboard-panel jch-dashboard-panel--workflow">
                <header class="jch-dashboard-panel__header">
                    <span class="jch-dashboard-panel__step">2</span>
                    <span class="jch-dashboard-panel__icon fa fa-image"></span>
                    <div>
                        <h3><?= __('Image/CDN Features', 'jch-optimize') ?></h3>
                        <p>
                            <?= __(
                                    'Control image optimization, responsive delivery, lazy loading, and CDN-related features.',
                                    'jch-optimize'
                            ) ?>
                        </p>
                    </div>
                </header>
                <nav class="jch-dash-icons">
                    <ul class="nav d-grid flex-wrap m-0">
                        <?php $buttons = $icons->compileToggleFeaturesIcons($icons->getToggleSettings('images')); ?>
                        <?php foreach ($buttons as $button) : ?>
                            <?= $iconRenderer->fetch('icon.php', ['displayData' => $button]) ?>
                        <?php endforeach; ?>
                    </ul>
                </nav>
            </section>

            <section class="jch-dashboard-panel jch-dashboard-panel--workflow">
                <header class="jch-dashboard-panel__header">
                    <span class="jch-dashboard-panel__step">3</span>
                    <span class="jch-dashboard-panel__icon fa fa-css3-alt"></span>
                    <div>
                        <h3><?= __('CSS Features', 'jch-optimize') ?></h3>
                        <p><?= __(
                                    'Refine CSS delivery options that influence render speed and page stability.',
                                    'jch-optimize'
                            ) ?></p>
                    </div>
                </header>
                <nav class="jch-dash-icons">
                    <ul class="nav d-grid flex-wrap m-0">
                        <?php $buttons = $icons->compileToggleFeaturesIcons($icons->getToggleSettings('css')); ?>
                        <?php foreach ($buttons as $button) : ?>
                            <?= $iconRenderer->fetch('icon.php', ['displayData' => $button]) ?>
                        <?php endforeach; ?>
                    </ul>
                </nav>
            </section>

            <section class="jch-dashboard-panel jch-dashboard-panel--workflow jch-dashboard-panel--advanced">
                <header class="jch-dashboard-panel__header">
                    <span class="jch-dashboard-panel__step">4</span>
                    <span class="jch-dashboard-panel__icon fa fa-sliders-h"></span>
                    <div>
                        <h3><?= __('Advanced Features', 'jch-optimize') ?></h3>
                        <p><?= __(
                                    'Access expert-level switches for deeper optimization and compatibility tuning.',
                                    'jch-optimize'
                            ) ?></p>
                    </div>
                </header>
                <nav class="jch-dash-icons">
                    <ul class="nav d-grid flex-wrap m-0">
                        <?php $buttons = $icons->compileToggleFeaturesIcons($icons->getAdvancedToggleSettings()); ?>
                        <?php foreach ($buttons as $button) : ?>
                            <?= $iconRenderer->fetch('icon.php', ['displayData' => $button]) ?>
                        <?php endforeach; ?>
                    </ul>
                </nav>
            </section>
        </div>

        <div class="jch-dashboard-column jch-dashboard-column--supporting">
            <section class="jch-dashboard-panel jch-dashboard-panel--alerts">
                <header class="jch-dashboard-panel__header">
                    <span class="jch-dashboard-panel__icon fa fa-exclamation-circle"></span>
                    <div>
                        <h3><?= __('Notifications', 'jch-optimize') ?></h3>
                        <p><?= __(
                                    'Review setup issues and recommendations before changing optimization levels.',
                                    'jch-optimize'
                            ) ?></p>
                    </div>
                </header>
                <nav class="jch-dash-icons">
                    <ul class="nav d-grid flex-wrap m-0">
                        <?php foreach ($notifications as $notification) : ?>
                            <?= $iconRenderer->fetch('icon.php', ['displayData' => $notification]) ?>
                        <?php endforeach; ?>
                    </ul>
                </nav>
            </section>

            <section class="jch-dashboard-panel">
                <header class="jch-dashboard-panel__header">
                    <span class="jch-dashboard-panel__icon fa fa-tasks"></span>
                    <div>
                        <h3><?= __('Utility Tasks', 'jch-optimize') ?></h3>
                        <p><?= __(
                                    'Handle cache hygiene, browser caching, plugin ordering, and bulk settings.',
                                    'jch-optimize'
                            ) ?></p>
                    </div>
                </header>
                <nav class="jch-dash-icons">
                    <ul class="nav d-grid flex-wrap m-0">
                        <?php
                        $buttons = $icons->compileUtilityIcons(
                                $icons->getUtilityArray(
                                        [
                                                'browsercaching',
                                                'orderplugins',
                                                'keycache',
                                                'recache',
                                                'bulksettings',
                                                'cleancache'
                                        ]
                                )
                        ) ?>
                        <?php foreach ($buttons as $button) : ?>
                            <?= $iconRenderer->fetch('icon.php', ['displayData' => $button]) ?>
                        <?php endforeach; ?>
                    </ul>
                </nav>
            </section>

            <section class="jch-dashboard-panel jch-dashboard-panel--snapshot">
                <header class="jch-dashboard-panel__header">
                    <span class="jch-dashboard-panel__icon fa fa-chart-line"></span>
                    <div>
                        <h3><?= __('Optimization Snapshot', 'jch-optimize') ?></h3>
                        <p>
                            <?= __(
                                    'Current cache, page cache, and image workflow status at a glance.',
                                    'jch-optimize'
                            ) ?>
                        </p>
                    </div>
                </header>
                <div class="jch-dashboard-snapshot">
                    <div class="jch-dashboard-snapshot__item">
                        <span class="jch-dashboard-snapshot__label"><?= __('Total cache size', 'jch-optimize') ?></span>
                        <strong class="jch-dashboard-snapshot__value">
                            <?= esc_html($optimizationSnapshot['cacheSize']) ?>
                        </strong>
                        <span class="jch-dashboard-snapshot__meta">
                            <?= sprintf(
                            /* translators: %s: number of cache files */
                                    __('%s files', 'jch-optimize'),
                                    esc_html($optimizationSnapshot['cacheFiles'])
                            ) ?>
                        </span>
                    </div>
                    <div class="jch-dashboard-snapshot__item">
                        <span class="jch-dashboard-snapshot__label"><?= __('Last cleared', 'jch-optimize') ?></span>
                        <strong class="jch-dashboard-snapshot__value">
                            <?php if ($optimizationSnapshot['lastCleared']) : ?>
                                <?= esc_html(
                                        sprintf(
                                        /* translators: %s: relative time since cache was last cleared */
                                                __('%s ago', 'jch-optimize'),
                                                human_time_diff($optimizationSnapshot['lastCleared'])
                                        )
                                ) ?>
                            <?php else : ?>
                                <?= __('Not recorded', 'jch-optimize') ?>
                            <?php endif; ?>
                        </strong>
                        <span class="jch-dashboard-snapshot__meta">
                            <?= __('Updates after the next cache clean.', 'jch-optimize') ?>
                        </span>
                    </div>
                    <div class="jch-dashboard-snapshot__item">
                        <span class="jch-dashboard-snapshot__label"><?= __('Pages cached', 'jch-optimize') ?></span>
                        <strong class="jch-dashboard-snapshot__value">
                            <?= esc_html(number_format_i18n($optimizationSnapshot['pageCacheCount'])) ?>
                        </strong>
                        <span class="jch-dashboard-snapshot__meta">
                            <?= __('Page cache records', 'jch-optimize') ?>
                        </span>
                    </div>
                    <div class="jch-dashboard-snapshot__item">
                        <span class="jch-dashboard-snapshot__label">
                            <?= __('Optimized Images', 'jch-optimize') ?>
                        </span>
                        <strong class="jch-dashboard-snapshot__value">
                            <?= esc_html(number_format_i18n($optimizationSnapshot['optimizedImages'])) ?>
                        </strong>
                        <span class="jch-dashboard-snapshot__meta">
                            <?= sprintf(
                            /* translators: 1: WEBP image count, 2: AVIF image count */
                                    __('%1$s WEBP / %2$s AVIF', 'jch-optimize'),
                                    esc_html(number_format_i18n($optimizationSnapshot['webpImages'])),
                                    esc_html(number_format_i18n($optimizationSnapshot['avifImages']))
                            ) ?>
                            <?php if ($optimizationSnapshot['webpAvifEnabled']) : ?>
                                <span class="jch-dashboard-snapshot__status is-enabled">
                                    <?= __('On', 'jch-optimize') ?>
                                </span>
                            <?php else : ?>
                                <span class="jch-dashboard-snapshot__status is-disabled">
                                    <?= __('Off', 'jch-optimize') ?>
                                </span>
                            <?php endif; ?>
                        </span>
                    </div>
                </div>
            </section>

            <section class="jch-dashboard-panel jch-dashboard-panel--nextsteps">
                <header class="jch-dashboard-panel__header">
                    <span class="jch-dashboard-panel__icon fa fa-route"></span>
                    <div>
                        <h3><?= __('Recommended Next Steps', 'jch-optimize') ?></h3>
                        <p><?= __(
                                    'Quick links for the follow-up tasks that most often improve current results.',
                                    'jch-optimize'
                            ) ?></p>
                    </div>
                </header>
                <div class="jch-dashboard-nextsteps">
                    <a class="jch-dashboard-nextsteps__item"
                       href="<?= esc_url($optimizationSnapshot['optimizeImagesUrl']) ?>">
                        <span class="fa fa-image"></span>
                        <strong><?= __('Optimize Images', 'jch-optimize') ?></strong>
                        <small><?= __('Review media files', 'jch-optimize') ?></small>
                    </a>
                    <a class="jch-dashboard-nextsteps__item"
                       href="<?= esc_url($optimizationSnapshot['pageCacheUrl']) ?>">
                        <span class="fa fa-database"></span>
                        <strong><?= __('Review Page Cache', 'jch-optimize') ?></strong>
                        <small><?= __('Check cached records', 'jch-optimize') ?></small>
                    </a>
                    <a class="jch-dashboard-nextsteps__item"
                       href="<?= esc_url($optimizationSnapshot['configurationsUrl']) ?>">
                        <span class="fa fa-sliders-h"></span>
                        <strong><?= __('Tune Settings', 'jch-optimize') ?></strong>
                        <small><?= __('Refine feature options', 'jch-optimize') ?></small>
                    </a>
                </div>
            </section>
        </div>
    </div>
    <script>
        (function () {
            const grids = document.querySelectorAll('.jch-dashboard-column')

            if (!grids.length) {
                return
            }

            let resizeFrame = null

            const resizeGridItems = (grid) => {
                const gridItems = grid.querySelectorAll('.jch-dashboard-panel')
                const computedStyle = window.getComputedStyle(grid)
                const rowHeight = parseInt(computedStyle.getPropertyValue('grid-auto-rows'), 10)
                const rowGap = parseInt(computedStyle.getPropertyValue('row-gap'), 10) || 0

                if (!rowHeight || !gridItems.length) {
                    return
                }

                gridItems.forEach((item) => {
                    item.style.gridRowEnd = 'auto'

                    const contentHeight = item.scrollHeight
                    const rowSpan = Math.ceil((contentHeight + rowGap) / (rowHeight + rowGap))

                    item.style.gridRowEnd = `span ${rowSpan}`
                })
            }

            const requestResizeGridItems = () => {
                if (resizeFrame) {
                    window.cancelAnimationFrame(resizeFrame)
                }

                resizeFrame = window.requestAnimationFrame(() => {
                    resizeFrame = null
                    grids.forEach(resizeGridItems)
                })
            }

            grids.forEach(resizeGridItems)
            window.addEventListener('load', requestResizeGridItems)
            window.addEventListener('resize', requestResizeGridItems)

            if ('ResizeObserver' in window) {
                const observer = new ResizeObserver(requestResizeGridItems)

                grids.forEach((grid) => {
                    grid.querySelectorAll('.jch-dashboard-panel').forEach((item) => {
                        observer.observe(item)
                    })
                })
            }
        })()
    </script>

    <section class="jch-dashboard-support">
        <div>
            <span class="fa fa-copyright me-2"></span>
            JCH Optimize Pro <?= (new \JchOptimize\WordPress\Service\Version())->getRelease() ?> Copyright <?= date('Y') ?> &copy;
            <a href="https://www.jch-optimize.net/" target="_blank" rel="noopener">JCH Optimize</a>
        </div>
        <div>
            <?php if (!(new \JchOptimize\WordPress\Service\Edition())->isPro()) : ?>
                <a class="btn btn-primary btn-sm me-3"
                   href="https://www.jch-optimize.net/subscribes/subscribe-wordpress/new/wpstarter.html?layout=default&coupon=JCHGOPRO20"
                   target="_blank" rel="noopener">
                    <?= __('Upgrade to Pro', 'jch-optimize') ?>
                </a>
                <span class="jch-dashboard-support__note"><?= __(
                            'Save 20% with coupon JCHGOPRO20.',
                            'jch-optimize'
                    ) ?></span>
            <?php else : ?>
                <span class="jch-dashboard-support__note me-3">
                <span class="fa fa-cogs me-2"></span>
                <?= __(
                        'Need help with configuring for best results? Check out our optimizing services.',
                        'jch-optimize'
                ) ?>
            </span>
                <a href="https://www.jch-optimize.net/subscribes/subscribe-wordpress/wordpress-optimize/optimize-services-for-wordpress-article.html"
                   class="btn btn-primary btn-sm" target="_blank" rel="noopener">
                    <?= __('Get Help!', 'jch-optimize') ?>
                </a>
            <?php endif; ?>
        </div>
    </section>

</div>
<div id="bulk-settings-modal-container" class="modal fade" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title"><?= __('Bulk Settings Operations', 'jch-optimize') ?></h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="close"></button>
            </div>
            <div class="modal-body p-4">
                <?= $this->fetch('main_bulk_settings.php', $data) ?>
            </div>
        </div>
    </div>
</div>
