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
        <?php // Production or Development mode: off, the plugin stays active but no page is optimized; the page cache has its own switch ?>
        <?php $button = $icons->compileToggleFeaturesIcons($icons->getOptimizeEnableSetting())[0]; ?>
        <?php // data-jch-dashboard-refresh, here and below: drawn again from the saved settings after an optimization run changes them, without a reload (see MainHtml::loadOptimizationRunResources()) ?>
        <div class="jch-dashboard-status" data-jch-dashboard-refresh
             title="<?= esc_attr__('Switch off for Development mode: your pages are served without optimization, and your settings are kept.', 'jch-optimize') ?>">
            <span class="jch-dashboard-status__label"><?= __('Optimization', 'jch-optimize') ?></span>
            <div class="jch-dash-icons-switcher">
                <div id="<?= $button->id ?>" <?= $button->script; ?>>
                    <div class="form-check form-switch d-flex align-items-center">
                        <input class="form-check-input me-2" type="checkbox" role="switch"
                                <?= $button->enabled ? 'checked' : ''; ?> id="jch-optimize-enable">
                        <label class="form-check-label" for="jch-optimize-enable">
                            <?= $button->enabled ? __('Enabled', 'jch-optimize') : __('Disabled', 'jch-optimize'); ?>
                        </label>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <div class="jch-dashboard-grid">
        <div class="jch-dashboard-column jch-dashboard-column--workflow">
            <section class="jch-dashboard-panel jch-dashboard-panel--primary">
                <header class="jch-dashboard-panel__header">
                    <span class="jch-dashboard-panel__icon fa fa-robot"></span>
                    <div>
                        <h3><?= __('AI-Assisted Optimization', 'jch-optimize') ?></h3>
                        <p><?= __(
                                    'Let the AI planner run the optimization guide for you, stage by stage, with automatic regression checks.',
                                    'jch-optimize'
                            ) ?></p>
                    </div>
                </header>
                <?php if ((new \JchOptimize\WordPress\Service\Edition())->isPro()) : ?>
                    <div id="jch-optimization-run" class="p-3"></div>
                <?php else : ?>
                    <?php // Blocked out like the Pro-only icons; the free edition loads no run script ?>
                    <div class="jch-optimizerun--pro-only p-3" aria-disabled="true">
                        <p><?= __(
                                    'Let AI find the best settings for your site: it tries optimizations one step at a time and checks that your pages still look right. Available in JCH Optimize Pro.',
                                    'jch-optimize'
                            ) ?></p>
                        <div class="d-flex align-items-center flex-wrap gap-3">
                            <button type="button" class="btn btn-primary button button-primary" disabled>
                                <?= __('Start optimization run', 'jch-optimize') ?>
                            </button>
                            <small class="d-inline-flex align-items-center gap-1 text-nowrap">
                                <span class="fa fa-ban" aria-hidden="true"></span>
                                <span><?= __('Pro', 'jch-optimize') ?></span>
                            </small>
                        </div>
                    </div>
                <?php endif; ?>
            </section>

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
                <?php // File optimization on or off: the Enable switch of Configurations > Optimize Files, here as on Joomla's dashboard ?>
                <?php $button = $icons->compileToggleFeaturesIcons($icons->getCombineFilesEnableSetting())[0]; ?>
                <div class="jch-dashboard-panel__switch" data-jch-dashboard-refresh
                     title="<?= esc_attr__('Switch off to leave CSS and JavaScript files as your site makes them. The levels below take effect while it is on.', 'jch-optimize') ?>">
                    <span class="jch-dashboard-status__label"><?= __('File Optimization', 'jch-optimize') ?></span>
                    <div class="jch-dash-icons-switcher">
                        <div id="<?= $button->id ?>" <?= $button->script; ?>>
                            <div class="form-check form-switch d-flex align-items-center">
                                <input class="form-check-input me-2" type="checkbox" role="switch"
                                        <?= $button->enabled ? 'checked' : ''; ?> id="jch-combine-files-enable">
                                <label class="form-check-label" for="jch-combine-files-enable">
                                    <?= $button->enabled ? __('Enabled', 'jch-optimize') : __('Disabled', 'jch-optimize'); ?>
                                </label>
                            </div>
                        </div>
                    </div>
                </div>
                <nav class="jch-dash-icons" data-jch-dashboard-refresh>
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
                <nav class="jch-dash-icons" data-jch-dashboard-refresh>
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
                <nav class="jch-dash-icons" data-jch-dashboard-refresh>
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
                <nav class="jch-dash-icons" data-jch-dashboard-refresh>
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
                <nav class="jch-dash-icons" data-jch-dashboard-refresh>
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
                                    'Handle cache hygiene, browser caching, and bulk settings.',
                                    'jch-optimize'
                            ) ?></p>
                    </div>
                </header>
                <nav class="jch-dash-icons" data-jch-dashboard-refresh>
                    <ul class="nav d-grid flex-wrap m-0">
                        <?php
                        $utilities = $icons->getUtilityArray(
                                [
                                        'browsercaching',
                                        'keycache',
                                        'recache',
                                        'bulksettings',
                                        'cleancache'
                                ]
                        );
                        // Deletes only what has expired, as WP-Cron does on the Delete expired cache schedule
                        $utilities['deleteexpiredcache'] = new \JchOptimize\Core\Admin\UtilityAction(
                                'deleteexpiredcache',
                                __('Delete expired cache', 'jch-optimize'),
                                'fa fa-calendar-times',
                                esc_attr__(
                                        'Deletes only the cached pages and files that have expired, and keeps the rest, so visitors still get cached pages. WordPress also does this on the schedule set in Delete expired cache on the General tab.',
                                        'jch-optimize'
                                )
                        );
                        // Beside Clean Cache, which deletes everything
                        $position = array_search('cleancache', array_keys($utilities), true);
                        $position = $position === false ? count($utilities) - 1 : $position + 1;
                        $utilities = array_slice($utilities, 0, $position, true)
                                + array_slice($utilities, -1, 1, true)
                                + array_slice($utilities, $position, -1, true);
                        $buttons = $icons->compileUtilityIcons($utilities) ?>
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
                <div class="jch-dashboard-snapshot" data-jch-dashboard-refresh>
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

    <section class="jch-dashboard-panel jch-dashboard-support">
        <header class="jch-dashboard-panel__header">
            <span class="jch-dashboard-panel__icon fa fa-copyright"></span>
            <div>
                <h3><?= __('Copyright', 'jch-optimize') ?></h3>
            </div>
        </header>
        <div>
            JCH Optimize Pro <?= (new \JchOptimize\WordPress\Service\Version())->getRelease() ?> Copyright <?= date('Y') ?> &copy;
            <a href="https://www.jch-optimize.net/" target="_blank" rel="noopener">JCH Optimize</a>
        </div>
    </section>
    <script>
        (function () {
            const grids = document.querySelectorAll('.jch-dashboard-column')
            // The copyright bar goes at the foot of the shorter column rather than across both
            const support = document.querySelector('.jch-dashboard-support')
            const items = '.jch-dashboard-panel, .jch-dashboard-support'

            if (!grids.length) {
                return
            }

            let resizeFrame = null

            const resizeGridItems = (grid) => {
                const gridItems = grid.querySelectorAll(items)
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

            // Columns stacked on a narrow screen: the last one, so the bar stays at the bottom of the page.
            // Otherwise the column that is shorter without the bar; a tie keeps it where it is.
            const placeSupport = () => {
                if (!support) {
                    return
                }

                const columns = [...grids]
                const last = columns[columns.length - 1]
                let target = last

                if (columns[0].getBoundingClientRect().top === last.getBoundingClientRect().top) {
                    const heightWithout = (column) => {
                        if (!column.contains(support)) {
                            return column.offsetHeight
                        }

                        const rowGap = parseInt(window.getComputedStyle(column).getPropertyValue('row-gap'), 10) || 0

                        return column.offsetHeight - support.offsetHeight - rowGap
                    }

                    target = columns.reduce((shortest, column) => {
                        return heightWithout(column) < heightWithout(shortest) ? column : shortest
                    }, support.parentElement.matches('.jch-dashboard-column') ? support.parentElement : last)
                }

                if (support.parentElement !== target) {
                    target.appendChild(support)
                    resizeGridItems(target)
                }
            }

            const layout = () => {
                grids.forEach(resizeGridItems)
                placeSupport()
            }

            const requestResizeGridItems = () => {
                if (resizeFrame) {
                    window.cancelAnimationFrame(resizeFrame)
                }

                resizeFrame = window.requestAnimationFrame(() => {
                    resizeFrame = null
                    layout()
                })
            }

            layout()
            window.addEventListener('load', requestResizeGridItems)
            window.addEventListener('resize', requestResizeGridItems)

            if ('ResizeObserver' in window) {
                const observer = new ResizeObserver(requestResizeGridItems)

                grids.forEach((grid) => {
                    grid.querySelectorAll(items).forEach((item) => {
                        observer.observe(item)
                    })
                })

                if (support) {
                    observer.observe(support)
                }
            }
        })()
    </script>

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
