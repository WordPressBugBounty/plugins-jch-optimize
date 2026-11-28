<?php

/**
 * JCH Optimize - Performs several front-end optimizations for fast downloads
 *
 * @package   jchoptimize/wordpress-platform
 * @author    Samuel Marshall <samuel@jch-optimize.net>
 * @copyright Copyright (c) 2025 Samuel Marshall / JCH Optimize
 * @license   GNU/GPLv3, or later. See LICENSE file
 *
 * If LICENSE file missing, see <http://www.gnu.org/licenses/>.
 */

namespace JchOptimize\WordPress\View;

use JchOptimize\Core\Admin\API\ApiEndpoints;
use JchOptimize\Core\Mvc\Renderer;
use JchOptimize\Core\Mvc\View;
use JchOptimize\Core\Settings\SettingsRegistry;
use JchOptimize\WordPress\Model\ImageApiParams;

use function __;
use function class_exists;
use function json_encode;
use function wp_add_inline_script;
use function wp_create_nonce;
use function wp_enqueue_script;
use function wp_enqueue_script_module;
use function wp_enqueue_style;
use function wp_register_script;
use function wp_register_script_module;
use function wp_register_style;

use const JCH_PLUGIN_URL;

class OptimizeImageHtml extends View
{
    public function __construct(private SettingsRegistry $params, Renderer $renderer)
    {
        parent::__construct($renderer);
    }

    public function loadResources(): void
    {
        wp_register_style('jch-file-tree', JCH_PLUGIN_URL . 'media/filetree/jquery.filetree.css', [], (new \JchOptimize\WordPress\Service\Version())->getRelease());

        wp_register_script(
            'jch-file-tree',
            JCH_PLUGIN_URL . 'media/filetree/jquery.filetree.js',
            ['jquery', 'jch-platform-wordpress'],
            (new \JchOptimize\WordPress\Service\Version())->getRelease(),
            true
        );

        $filetree_nonce = wp_create_nonce('jch_optimize_filetree');
        $js = <<<JS
const jch_filetree_url_nonce = '{$filetree_nonce}';
JS;

        wp_add_inline_script('jch-platform-wordpress', $js, 'before');

        if ((new \JchOptimize\WordPress\Service\Edition())->isPro()) {
            wp_register_script_module(
                'jch-optimize-image',
                JCH_PLUGIN_URL . 'media/core/js/optimize-image.js',
                [],
                (new \JchOptimize\WordPress\Service\Version())->getRelease()
            );
            wp_enqueue_script_module('jch-optimize-image');
        }

        wp_enqueue_style('jch-file-tree');
        wp_enqueue_script('jch-file-tree');

        $params = json_encode((new ImageApiParams($this->params))->get());


        $message = __('Please open a directory to optimize images.', 'jch-optimize');
        $noProID = __('Please enter your Download ID on the Configurations tab.', 'jch-optimize');
        $selectMessage = esc_js(__('Please select images or subfolders first.', 'jch-optimize'));
        $confirmDelete = esc_js(
            __(
                'Are you sure? The backups of the selected images are their originals and will be permanently deleted. The images will then be optimized again from their optimized files. This cannot be undone!',
                'jch-optimize'
            )
        );
        // The relay's location lives in core's ApiEndpoints (excluded from free builds, hence the guard);
        // empty makes the script use its EventSource fallback.
        $wssUrl = class_exists(ApiEndpoints::class) ? ApiEndpoints::websocketUrl() : '';

        $script = <<<JS
window.jchOptimizeImageData ={
    message : '{$message}',
    noproid: '{$noProID}',
    selectMessage: '{$selectMessage}',
    confirmDelete: '{$confirmDelete}',
    wssUrl: '{$wssUrl}',
    params: JSON.parse('{$params}')
}
JS;
        wp_add_inline_script('jch-platform-wordpress', $script, 'before');
    }
}
