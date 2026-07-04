<?php

/**
 * JCH Optimize - Performs several front-end optimizations for fast downloads
 *
 * @package   jchoptimize/worpress-platform
 * @author    Samuel Marshall <samuel@jch-optimize.net>
 * @copyright Copyright (c) 2022 Samuel Marshall / JCH Optimize
 * @license   GNU/GPLv3, or later. See LICENSE file
 *
 * If LICENSE file missing, see <http://www.gnu.org/licenses/>.
 */

defined('_JCH_EXEC') or die('Restricted Access');

$recordCount = method_exists($items, 'getTotalItemCount') ? $items->getTotalItemCount() : count($items);
?>
<!-- Administrator form for browse views -->
<form action="<?= $action ?>" method="post" name="adminForm" id="adminForm">
    <div id="j-main-container" class="j-main-container jch-dashboard jch-dashboard--page-cache">
        <section class="jch-dashboard-hero">
            <div>
                <span class="jch-dashboard-eyebrow"><?= __('Cache Operations', 'jch-optimize') ?></span>
                <h2><?= __('Page Cache', 'jch-optimize') ?></h2>
                <p>
                    <?= __(
                        'Review cached pages, delete stale entries, and start a recache crawl from one focused table.',
                        'jch-optimize'
                    ) ?>
                </p>
            </div>
            <div class="jch-page-cache-status" aria-label="<?= esc_attr__('Page cache status', 'jch-optimize') ?>">
                <div>
                    <span><?= __('Records', 'jch-optimize') ?></span>
                    <strong><?= $recordCount ?></strong>
                </div>
                <div>
                    <span><?= __('Storage', 'jch-optimize') ?></span>
                    <strong><?= $adapter ?></strong>
                </div>
                <div>
                    <span><?= __('HTTP request', 'jch-optimize') ?></span>
                    <strong class="<?= $httpRequest == 'yes' ? 'is-enabled' : 'is-disabled' ?>">
                        <?= $httpRequest == 'yes' ? __('On', 'jch-optimize') : __('Off', 'jch-optimize') ?>
                    </strong>
                </div>
            </div>
        </section>

        <?= $this->fetch('pagecache_filters.php', $data); ?>

        <?php if (!$recordCount): ?>
            <section class="jch-dashboard-panel jch-page-cache-empty">
                <span class="jch-dashboard-panel__icon fa fa-database"></span>
                <div>
                    <h3><?= __('No cached pages found', 'jch-optimize') ?></h3>
                    <p><?= __('Cached page records will appear here after page cache has generated entries.', 'jch-optimize') ?></p>
                </div>
            </section>
        <?php else: ?>

            <section class="jch-dashboard-panel jch-page-cache-table-panel">
                <div class="jch-page-cache-table-wrap">
                    <table class="table" id="itemsList">
                        <thead>
                        <?= $this->fetch('pagecache_table_header.php', $data); ?>
                        </thead>
                        <tfoot>
                        <?= $this->fetch('pagecache_table_footer.php', $data); ?>
                        </tfoot>
                        <tbody>
                        <?= $this->fetch('pagecache_body_with_records.php', $data); ?>
                        </tbody>
                    </table>
                </div>
            </section>

        <?php endif; ?>

        <div>
            <input type="hidden" name="page" id="page" value="jch_optimize"/>
            <input type="hidden" name="tab" id="tab" value="pagecache"/>
            <?php wp_nonce_field('jch_pagecache'); ?>
        </div>
    </div>
    <script>
    (function () {
        const form = document.getElementById('adminForm');

        if (!form) {
            return;
        }

        const checkAll = document.getElementById('check-all');
        const deleteButton = document.getElementById('delete-button');
        const clearSearch = document.getElementById('clear-search');

        if (checkAll) {
            checkAll.addEventListener('click', function () {
                form.querySelectorAll('input[name="cid[]"]').forEach((checkbox) => {
                    checkbox.checked = this.checked;
                });
            });
        }

        if (deleteButton) {
            deleteButton.addEventListener('click', function (event) {
                if (!form.querySelectorAll('input[name="cid[]"]:checked').length) {
                    alert('<?= esc_js(__('Please select an item', 'jch-optimize')) ?>');
                    event.preventDefault();
                }
            });
        }

        if (clearSearch) {
            clearSearch.addEventListener('click', function () {
                [
                    'filter_search',
                    'filter_time-1',
                    'filter_time-2',
                    'filter_device',
                    'filter_adapter',
                    'filter_http-request',
                    'list_limit',
                    'list_fullordering'
                ].forEach((id) => {
                    const field = document.getElementById(id);

                    if (field) {
                        field.value = '';
                    }
                });
            });
        }
    })();
    </script>
</form>
