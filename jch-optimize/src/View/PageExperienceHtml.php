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

namespace JchOptimize\WordPress\View;

use JchOptimize\Core\Mvc\View;
use JchOptimize\WordPress\Service\Edition;
use JchOptimize\WordPress\Service\Version;

use function admin_url;
use function wp_add_inline_script;
use function wp_create_nonce;
use function wp_enqueue_script;
use function wp_enqueue_style;
use function wp_json_encode;

use const JCH_PLUGIN_URL;

/**
 * The Page Experience tab: Core Web Vitals measured in visitors' browsers,
 * rendered by core's media/js/page-experience.js.
 */
class PageExperienceHtml extends View
{
    public function loadResources(): void
    {
        if (!(new Edition())->isPro()) {
            return;
        }

        $version = (new Version())->getRelease();
        wp_enqueue_style('jch-page-experience', JCH_PLUGIN_URL . 'media/core/css/page-experience.css', [], $version);
        wp_enqueue_script(
            'jch-page-experience',
            JCH_PLUGIN_URL . 'media/core/js/page-experience.js',
            [],
            $version,
            true
        );

        $config = [
            'url' => admin_url('admin-ajax.php?action=jch_page_experience'),
            'token' => ['name' => '_wpnonce', 'value' => wp_create_nonce('jch_optimize_page_experience')],
        ];
        wp_add_inline_script(
            'jch-page-experience',
            'window.jchPageExperienceConfig = ' . wp_json_encode($config) . ';',
            'before'
        );
    }
}
