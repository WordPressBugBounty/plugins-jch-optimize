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
use JchOptimize\WordPress\Service\Version;

use function admin_url;
use function wp_add_inline_script;
use function wp_create_nonce;
use function wp_enqueue_script;
use function wp_enqueue_style;
use function wp_json_encode;

use const JCH_PLUGIN_URL;

/**
 * The Logs tab: JCH Optimize's logs, one tab each, rendered by core's media/js/logs.js.
 */
class LogsHtml extends View
{
    public function loadResources(): void
    {
        $version = (new Version())->getRelease();
        wp_enqueue_style('jch-logs', JCH_PLUGIN_URL . 'media/core/css/logs.css', [], $version);
        wp_enqueue_script('jch-logs', JCH_PLUGIN_URL . 'media/core/js/logs.js', [], $version, true);

        $config = [
            'url' => admin_url('admin-ajax.php?action=jch_logs'),
            'token' => ['name' => '_wpnonce', 'value' => wp_create_nonce('jch_optimize_logs')],
            // The Log level setting is on the General tab
            'optionsUrl' => admin_url('options-general.php?page=jch_optimize&tab=configurations#general'),
        ];
        wp_add_inline_script('jch-logs', 'window.jchLogsConfig = ' . wp_json_encode($config) . ';', 'before');
    }
}
