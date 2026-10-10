<?php

/**
 * JCH Optimize - Performs several front-end optimizations for fast downloads
 *
 * @package   jchoptimize/wordpress-platform
 * @author    Samuel Marshall <samuel@jch-optimize.net>
 * @copyright Copyright (c) 2022 Samuel Marshall / JCH Optimize
 * @license   GNU/GPLv3, or later. See LICENSE file
 *
 * If LICENSE file missing, see <http://www.gnu.org/licenses/>.
 */

defined('_JCH_EXEC') or die('Restricted Access');

?>

<!-- Toolbar -->
<section class="jch-dashboard-panel jch-page-cache-actions" aria-label="<?= esc_attr__('Page cache actions', 'jch-optimize') ?>">
    <header class="jch-dashboard-panel__header">
        <span class="jch-dashboard-panel__icon fa fa-bolt"></span>
        <div>
            <h3><?= __('Cache Actions', 'jch-optimize') ?></h3>
            <p><?= __('Remove selected records, clear the full page cache, or start a fresh recache crawl.', 'jch-optimize') ?></p>
        </div>
    </header>
    <div class="jch-page-cache-actions__controls">
        <button id="delete-button" type="submit" name="action" value="delete" class="button button-secondary">
            <span class="fa fa-trash"></span>
            <?= __('Delete selected', 'jch-optimize') ?>
        </button>
        <button id="deleteall-button" type="submit" name="action" value="deleteall" class="button button-secondary jch-button-danger">
            <span class="fa fa-trash-alt"></span>
            <?= __('Delete all', 'jch-optimize') ?>
        </button>
        <button id="recache-button" type="submit" name="action" value="recache" class="button button-primary"
        <?php if (!(new \JchOptimize\WordPress\Service\Edition())->isPro()) : ?>
                disabled
            <?php endif; ?>
        >
            <span class="fa fa-sync-alt"></span>
            <?= __('Recache', 'jch-optimize') ?>
        <?php if (!(new \JchOptimize\WordPress\Service\Edition())->isPro()) : ?>
                <span class="jch-page-cache-pro-lock">
                    <span class="fa fa-lock"></span>
                    <?= __('Pro', 'jch-optimize') ?>
                </span>
            <?php endif; ?>
        </button>
    </div>
</section>

<!--Filters -->
<section class="jch-dashboard-panel jch-page-cache-filters" aria-label="<?= esc_attr__('Page cache filters', 'jch-optimize') ?>">
    <header class="jch-dashboard-panel__header">
        <span class="jch-dashboard-panel__icon fa fa-filter"></span>
        <div>
            <h3><?= __('Find Cached Pages', 'jch-optimize') ?></h3>
            <p><?= __('Filter by URL, cache time, device, storage adapter, and request source.', 'jch-optimize') ?></p>
        </div>
    </header>
    <div class="jch-page-cache-filter-grid">
        <div class="jch-page-cache-search">
            <?= $searchInput ?>
            <button type="submit" class="button button-secondary" id="filter-search-button">
                <span class="fa fa-search"></span>
                <?= __('Search', 'jch-optimize') ?>
            </button>
        </div>
        <?= $filterTime1SelectHtml ?>
        <?= $filterTime2SelectHtml ?>
        <?= $filterDeviceSelectHtml ?>
        <?= $filterAdapterSelectHtml ?>
        <?php if ((new \JchOptimize\WordPress\Service\Edition())->isPro()) : ?>
            <?= $filterHttpRequestSelectHtml ?>
        <?php endif; ?>
        <button id="clear-search" type="submit" class="button button-secondary">
            <span class="fa fa-times"></span>
            <?= __('Clear filters', 'jch-optimize') ?>
        </button>
    </div>
    <div class="jch-page-cache-view-options">
        <label for="list_fullordering"><?= __('Sort', 'jch-optimize') ?></label>
        <select id="list_fullordering" name="list[fullordering]" onchange="this.form.submit();"
                aria-label="<?= esc_attr__('Order by list', 'jch-optimize') ?>">
            <?= $orderOptionsHtml ?>
        </select>

        <label for="list_limit"><?= __('Rows', 'jch-optimize') ?></label>
        <select id="list_limit" name="list[limit]" onchange="this.form.submit();"
                aria-label="<?= esc_attr__('List limit', 'jch-optimize') ?>">
            <?= $limitOptionsHtml ?>
        </select>
    </div>
</section>
