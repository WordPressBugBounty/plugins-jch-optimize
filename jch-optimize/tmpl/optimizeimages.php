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

use JchOptimize\Core\Admin\Icons;

$url = admin_url('admin-ajax.php');
$isPro = (new \JchOptimize\WordPress\Service\Edition())->isPro();
$page = wp_nonce_url(add_query_arg(
    [
        'action' => 'optimizeimages',
        'mode' => 'byUrls'
    ],
    $url
), 'jch_optimize_image');

$aAutoOptimize = [
        'link'    => '',
        'icon'    => 'fa fa-crop',
        'name'    => __('Crawl image URLs', 'jch-optimize'),
        'details' => __('Crawler', 'jch-optimize'),
        'script'  => 'onclick="jchOptimizeImageApi.optimizeImages(\'' . $page . '\', \'auto\'); return false;"',
        'id'      => 'auto-optimize-images',
        'class'   => [],
        'proonly' => true,
        'isPro'   => $isPro
];

$page = wp_nonce_url(add_query_arg(
    [
        'action' => 'optimizeimages',
        'mode' => 'byFolders'
    ],
    $url
), 'jch_optimize_image');

$aManualOptimize = [
        'link'    => '',
        'icon'    => 'fa fa-crop-alt',
        'name'    => __('Optimize by folders', 'jch-optimize'),
        'details' => __('Folders', 'jch-optimize'),
        'script'  => 'onclick="jchOptimizeImageApi.optimizeImages(\'' . $page . '\', \'manual\'); return false;"',
        'id'      => 'manual-optimize-images',
        'class'   => [],
        'proonly' => true,
        'isPro'   => $isPro
];

$iconsRenderer = clone $this;
$iconsRenderer->setTemplatePath(JCH_PLUGIN_DIR . 'layouts/dashicons');

/** @var Icons $icons */
?>

<div class="jch-dashboard jch-dashboard--images">
    <section class="jch-dashboard-hero">
        <div>
            <span class="jch-dashboard-eyebrow"><?= __('Media Optimization Workspace', 'jch-optimize') ?></span>
            <h2><?= __('Optimize Images', 'jch-optimize') ?></h2>
            <p>
                <?= __(
                    'Browse local image folders or crawl site pages, then send discovered images to the optimization API.',
                    'jch-optimize'
                ) ?>
            </p>
        </div>
        <div class="jch-dashboard-status">
            <span class="jch-dashboard-status__label"><?= __('Optimization mode', 'jch-optimize') ?></span>
            <strong><?= $isPro ? __('Pro API enabled', 'jch-optimize') : __('Pro feature', 'jch-optimize') ?></strong>
        </div>
    </section>

    <div class="jch-dashboard-grid">
        <div class="jch-dashboard-column jch-dashboard-column--workflow">
            <section class="jch-dashboard-panel jch-dashboard-panel--workflow jch-dashboard-panel--primary">
                <header class="jch-dashboard-panel__header">
                    <span class="jch-dashboard-panel__icon fa fa-folder-open"></span>
                    <div>
                        <h3><?= __('Image Browser', 'jch-optimize') ?></h3>
                        <p><?= __('Browse local folders, review detected image files, and choose what should be sent to the optimization API.', 'jch-optimize') ?></p>
                    </div>
                </header>
                <script>
                    jQuery(document).ready(function () {
                        jQuery('#file-tree-container').fileTree(
                            {
                                root: '',
                                script: ajaxurl + '?action=filetree&_wpnonce=' + jch_filetree_url_nonce,
                                expandSpeed: 1000,
                                collapseSpeed: 1000,
                                multiFolder: false
                            }, function (file) {
                            })
                    })
                </script>
                <div id="optimize-images-container" class="jch-optimize-images-browser">
                    <section class="jch-optimize-images-browser__pane">
                        <header>
                            <span class="fa fa-folder-open"></span>
                            <h4><?= __('Folders', 'jch-optimize') ?></h4>
                        </header>
                        <div id="file-tree-container" class="jch-optimize-images-browser__content">
                            <img src="<?= JCH_PLUGIN_URL . '/media/core/images/loader.gif' ?>" alt="">
                        </div>
                    </section>
                    <section class="jch-optimize-images-browser__pane">
                        <header>
                            <span class="fa fa-images"></span>
                            <h4><?= __('Files', 'jch-optimize') ?></h4>
                        </header>
                        <div id="files-container" class="jch-optimize-images-browser__content">
                            <img src="<?= JCH_PLUGIN_URL . '/media/core/images/loader.gif' ?>" alt="">
                        </div>
                    </section>
                </div>
            </section>
        </div>

        <div class="jch-dashboard-column jch-dashboard-column--supporting">
            <section class="jch-dashboard-panel">
                <header class="jch-dashboard-panel__header">
                    <span class="jch-dashboard-panel__icon fa fa-folder-open"></span>
                    <div>
                        <h3><?= __('Optimize By Folders', 'jch-optimize') ?></h3>
                        <p><?= __('Send selected local folders or files to the image optimization API.', 'jch-optimize') ?></p>
                    </div>
                </header>
                <nav class="jch-dash-icons">
                    <ul class="nav d-grid flex-wrap m-0">
                        <?= $iconsRenderer->fetch('icon.php', ['displayData' => $aManualOptimize]) ?>
                    </ul>
                </nav>
            </section>

            <section class="jch-dashboard-panel">
                <header class="jch-dashboard-panel__header">
                    <span class="jch-dashboard-panel__icon fa fa-external-link-square-alt"></span>
                    <div>
                        <h3><?= __('Optimize By URLs', 'jch-optimize') ?></h3>
                        <p><?= __('Crawl site pages to discover image URLs to send to the API.', 'jch-optimize') ?></p>
                    </div>
                </header>
                <nav class="jch-dash-icons">
                    <ul class="nav d-grid flex-wrap m-0">
                        <?= $iconsRenderer->fetch('icon.php', ['displayData' => $aAutoOptimize]) ?>
                    </ul>
                </nav>
            </section>
        </div>

        <div class="jch-dashboard-column jch-dashboard-column--supporting">
            <section class="jch-dashboard-panel">
                <header class="jch-dashboard-panel__header">
                    <span class="jch-dashboard-panel__icon fa fa-tools"></span>
                    <div>
                        <h3><?= __('Utility Settings', 'jch-optimize') ?></h3>
                        <p><?= __('Open image API utilities and supporting maintenance actions.', 'jch-optimize') ?></p>
                    </div>
                </header>
                <nav class="jch-dash-icons">
                    <ul class="nav d-grid flex-wrap m-0">
                        <?php $buttons = $icons->compileUtilityIcons($icons->getApi2UtilityArray()) ?>
                        <?php foreach ($buttons as $button) : ?>
                            <?= $iconsRenderer->fetch('icon.php', ['displayData' => $button]) ?>
                        <?php endforeach; ?>
                    </ul>
                </nav>
            </section>
        </div>
    </div>
</div>

<div id="optimize-images-modal-container" class="modal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title"><?= __('Optimizing Images', 'jch-optimize') ?></h5>
            </div>
            <div class="modal-body">

            </div>
        </div>
    </div>
</div>
