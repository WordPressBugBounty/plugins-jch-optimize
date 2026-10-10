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
<!--Table body when records are present -->
<?php $i = 0; ?>
<?php foreach ($items as $item): ?>
    <tr>
        <td class="jch-page-cache-check">
            <input type="checkbox" id="cb<?= $i++ ?>" name="cid[]" value="<?= esc_attr($item['id']) ?>"
                   class="form-check-input">
        </td>
        <td class="jch-page-cache-date">
            <?= date('l, F d, Y h:i:s A', $item['mtime']) ?> GMT
        </td>
        <td class="jch-page-cache-url-cell">
            <a title="<?= esc_attr($item['url']) ?>" href="<?= esc_url($item['url']) ?>" class="page-cache-url"
               target="_blank">
                <span class="fa fa-external-link"></span>
                <span><?= esc_html($item['url']) ?></span>
            </a>
        </td>
        <td class="text-center">
            <?php if ($item['device'] == 'Desktop'): ?>
                <span class="fa fa-desktop" data-bs-toggle="tooltip" title="<?= esc_attr($item['device']) ?>"
                      tabindex="0"></span>
            <?php else: ?>
                <span class="fa fa-mobile-alt" data-bs-toggle="tooltip" title="<?= esc_attr($item['device']) ?>"
                      tabindex="0"></span>
            <?php endif; ?>
        </td>
        <td>
            <?= esc_html($item['adapter']) ?>
        </td>
        <td class="text-center">
            <?php if ($item['http-request'] == 'yes'): ?>
                <span class="jch-page-cache-request is-enabled fa fa-check-circle"
                      title="<?= esc_attr__('HTTP request capture enabled', 'jch-optimize') ?>"></span>
            <?php else: ?>
                <span class="jch-page-cache-request is-disabled fa fa-times-circle"
                      title="<?= esc_attr__('HTTP request capture disabled', 'jch-optimize') ?>"></span>
            <?php endif; ?>
        </td>
        <td class="jch-page-cache-id d-none d-sm-none d-md-none d-lg-table-cell">
            <?= esc_html($item['id']) ?>
        </td>
    </tr>
<?php endforeach; ?>
