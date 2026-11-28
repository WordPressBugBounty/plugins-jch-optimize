<?php

/**
 * JCH Optimize - Performs several front-end optimizations for fast downloads
 *
 * @package   jchoptimize/wordpress-platform
 * @author    Samuel Marshall <samuel@jch-optimize.net>
 * @copyright Copyright (c) 2021 Samuel Marshall / JCH Optimize
 * @license   GNU/GPLv3, or later. See LICENSE file
 *
 * If LICENSE file missing, see <http://www.gnu.org/licenses/>.
 */

namespace JchOptimize\WordPress\View;

use JchOptimize\Core\Mvc\View;

use function add_query_arg;
use function admin_url;
use function home_url;
use function json_encode;
use function wp_add_inline_script;
use function wp_create_nonce;
use function wp_enqueue_script;
use function wp_enqueue_script_module;
use function wp_register_script;
use function wp_register_script_module;

use const JCH_PLUGIN_URL;

class MainHtml extends View
{
    public function loadResources(): void
    {
        wp_register_script(
            'jch-fileupload-js',
            JCH_PLUGIN_URL . 'media/core/js/file_upload.js',
            ['jch-bootstrap'],
            (new \JchOptimize\WordPress\Service\Version())->getRelease(),
            true
        );

        wp_enqueue_script('jch-fileupload-js');

        if ((new \JchOptimize\WordPress\Service\Edition())->isPro()) {
            $this->loadOptimizationRunResources();
        }
    }

    /**
     * Wires the panel driven by media/core/js/optimization-run.js (see core's AGENTS.md,
     * "Optimization Run Step Engine"). This is the plugin's own "JCH Optimize Dashboard" page
     * (this view/tmpl/main.php), not the native wp-admin Dashboard - the run is meant to be the
     * goto way of configuring the plugin, so it belongs on the workspace admins already use for
     * that, not a separate widget on a screen they may never visit.
     */
    private function loadOptimizationRunResources(): void
    {
        wp_register_script_module(
            'jch-optimization-run',
            JCH_PLUGIN_URL . 'media/core/js/optimization-run.js',
            [],
            (new \JchOptimize\WordPress\Service\Version())->getRelease()
        );
        wp_enqueue_script_module('jch-optimization-run');

        $ajaxUrl = add_query_arg(
            ['action' => 'jch_optimization_run', '_wpnonce' => wp_create_nonce('jch_optimize_optimization_run')],
            admin_url('admin-ajax.php')
        );

        $config = json_encode([
            'ajaxUrl' => $ajaxUrl,
            'extraParams' => new \stdClass(),
            'mountId' => 'jch-optimization-run',
            // The run's modal must sit inside the wrapper the admin UI's Bootstrap CSS is scoped to
            'modalParentId' => 'jch-bs-admin-ui',
            'defaultBaselineUrl' => home_url('/'),
            // The dashboard's parts that show the site's settings and mode (tmpl/main.php's switches, icons and
            // snapshot, and the admin bar's Mode Switcher): the panel draws them again once a run has changed them
            'dashboardRefresh' => [
                '[data-jch-dashboard-refresh]',
                '#wp-admin-bar-jch-optimize-parent .ab-icon',
                '#wp-admin-bar-jch-optimize-mode-switcher > .ab-item',
                '#wp-admin-bar-jch-optimize-page-cache-switch > .ab-item',
            ],
            'i18n' => new \stdClass(),
        ]);

        // wp_add_inline_script() attaches to the classic-script registry, not the separate
        // registry wp_register_script_module() uses, so it can't target the module handle
        // itself - see OptimizeImageHtml's version of this same method. jch-fileupload-js is
        // already registered above on this exact page, so it doubles as the inline-script carrier.
        wp_add_inline_script('jch-fileupload-js', "window.jchOptimizationRunConfig = {$config};", 'before');
    }
}
