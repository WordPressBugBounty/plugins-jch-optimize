<?php

/**
 * JCH Optimize - Performs several front-end optimizations for fast downloads
 *
 * @package   jchoptimize/wordpress-platform
 * @author    Samuel Marshall <samuel@jch-optimize.net>
 * @copyright Copyright (c) 2026 Samuel Marshall / JCH Optimize
 * @license   GNU/GPLv3, or later. See LICENSE file
 *
 * If LICENSE file missing, see <http://www.gnu.org/licenses/>.
 */

use JchOptimize\Core\Admin\AdminHelper;

defined('_JCH_EXEC') or die('Restricted Access');

if ((new \JchOptimize\WordPress\Service\Edition())->isPro()) : ?>
    <div id="jch-page-experience"></div>
    <noscript><?php esc_html_e('The Page Experience tab needs JavaScript.', 'jch-optimize'); ?></noscript>
<?php else : ?>
    <p>
        <?php
        esc_html_e(
            'Page Experience shows how fast the site is for real visitors (Web Vitals, measured in their browsers) over time, compared with a baseline you choose, and notify you when it gets slower.',
            'jch-optimize'
        );
        ?>
    </p>
    <?= AdminHelper::proOnlyField(); ?>
<?php endif; ?>
