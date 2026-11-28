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

namespace JchOptimize\WordPress\Plugin;

use _JchOptimizeVendor\V91\Joomla\DI\Container;
use JchOptimize\Core\Admin\Website;
use JchOptimize\Core\Build\EditionInterface;
use JchOptimize\Core\Cloudflare\CloudflareManager;
use JchOptimize\Core\Model\CacheMaintainer;
use JchOptimize\WordPress\Platform\ModeSwitcher;
use Throwable;
use WP_Admin_Bar;

use function add_action;
use function add_query_arg;
use function admin_url;
use function class_exists;
use function current_user_can;
use function delete_transient;
use function esc_attr;
use function esc_html;
use function esc_html__;
use function esc_js;
use function esc_url;
use function esc_url_raw;
use function get_option;
use function get_transient;
use function is_admin_bar_showing;
use function is_network_admin;
use function remove_action;
use function remove_query_arg;
use function sanitize_key;
use function sanitize_text_field;
use function set_transient;
use function wp_kses;
use function wp_nonce_url;
use function wp_safe_redirect;
use function wp_unslash;
use function wp_verify_nonce;

defined('ABSPATH') || exit;

/**
 * The admin bar's JCH Optimize menu, in both editions as Joomla's Mode Switcher module is: the Mode Switcher between
 * Production and Development, the page cache's own switch, links to the settings and the page cache, Delete Cache and
 * the cache's size, and in the free edition an Upgrade to Pro link. Optimizing and page caching
 * are switched separately, as in Joomla's Mode Switcher module, and the menu's icon is coloured as that module's
 * indicator is: green with both on, grey with the page cache off, orange with only the page cache on, red with both
 * off (Platform\ModeSwitcher::status()).
 *
 * Until 2026-11 this was a must-use plugin (wp-content/mu-plugins/jch-optimize-mode-switcher.php), because Development
 * mode deactivated the plugin and the menu had to outlive it. The mode is now the Optimize setting
 * (Platform\ModeSwitcher), the plugin stays active in both modes, and the menu is part of it: deactivating the plugin
 * removes the menu with it.
 */
final class ModeSwitcherMenu
{
    /** Core constants */
    private const QUERY_TASK_KEY = 'jch_optimize_mode_switcher_task';
    private const NONCE_ACTION = 'jchoptimize_mode_switcher';
    private const NOTICE_TRANSIENT_KEY = 'jch-optimize-mode-switcher_notices';
    private const OPTION_SETTINGS = 'jch-optimize_settings';
    private const OPTION_DISABLE_FLAG = 'pro_disableModeSwitcher';

    /** Task values */
    private const TASK_SET_PRODUCTION = 'set_production';
    private const TASK_SET_DEVELOPMENT = 'set_development';

    private const TASK_TOGGLE_PAGE_CACHE = 'toggle_page_cache';

    private const TASK_DELETE_CACHE = 'delete_cache';

    private const TASK_SYNC_CLOUDFLARE = 'sync_cloudflare_mode';

    /** Admin bar IDs */
    private const BAR_PARENT_ID = 'jch-optimize-parent';
    private const BAR_SETTINGS_ID = 'jch-optimize-settings';
    private const BAR_SWITCHER_ID = 'jch-optimize-mode-switcher';

    private const BAR_PAGE_CACHE_ID = 'jch-optimize-page-cache';

    private const BAR_PAGE_CACHE_SWITCH_ID = 'jch-optimize-page-cache-switch';

    private const BAR_DELETE_CACHE_ID = 'jch-optimize-delete-cache';

    private const BAR_CACHE_INFO_ID = 'jch-optimize-cache-info';

    private const BAR_UPGRADE_ID = 'jch-optimize-upgrade';

    public const UPGRADE_URL = Website::BASE_URL . 'products/jch-optimize.html?platform=wordpress#g-pricing';

    public function __construct(
        private ModeSwitcher $mode,
        private Container $container,
        private EditionInterface $edition
    )
    {
    }

    public function register(): void
    {
        $this->retireMustUsePlugin();
        add_action('admin_bar_menu', [$this, 'adminBar'], 100);
        add_action('init', [$this, 'handleTask']);
        add_action('admin_notices', [$this, 'maybePublishNotices']);
        add_action('admin_head', [$this, 'adminHeadResource']);
        add_action('wp_head', [$this, 'adminHeadResource']);
    }

    public function adminBar(WP_Admin_Bar $bar): void
    {
        $userCanClearCache = current_user_can(Capabilities::CLEAR_PAGE_CACHE);
        // The mode is a setting of the site, so whoever manages the settings switches it
        $userCanChangeSettings = current_user_can('manage_options');

        if (is_network_admin() || (!$userCanClearCache && !$userCanChangeSettings)) {
            return;
        }

        if (!$this->isEnabled()) {
            return;
        }

        $title = esc_html__('JCH Optimize', 'jch-optimize');
        $isProduction = $this->mode->isProduction();
        $modeLabel = $isProduction ? esc_html__('Production', 'jch-optimize') : esc_html__('Development', 'jch-optimize');
        $isPageCacheEnabled = $this->mode->isPageCacheEnabled();
        $pageCacheLabel = $isPageCacheEnabled ? esc_html__('Enabled', 'jch-optimize') : esc_html__('Disabled', 'jch-optimize');
        $parentIcon = sprintf('<span class="ab-icon %s"></span>', esc_attr($this->mode->status()));
        $parentHref = $userCanChangeSettings
            ? admin_url('options-general.php?page=jch_optimize')
            : admin_url('tools.php?page=jch_optimize_page_cache');

        //Parent node
        $bar->add_node([
            'id'    => self::BAR_PARENT_ID,
            'title' => wp_kses($parentIcon . '<span class="ab-label">' . esc_html($title) . '</span>', [
                'span' => ['class' => [], 'style' => []],
            ]),
            'href'  => esc_url($parentHref),
        ]);

        // Settings link
        if ($userCanChangeSettings) {
            $bar->add_node([
                'parent' => self::BAR_PARENT_ID,
                'id'     => self::BAR_SETTINGS_ID,
                'title'  => wp_kses(
                    '<span class="dashicons dashicons-admin-generic jch-ms-icon"></span>' .
                    '<span>' . esc_html__('Settings', 'jch-optimize') . '</span>',
                    [
                        'span' => [
                            'class' => [],
                            'style' => [],
                        ],
                    ]
                ),
                'href'   => esc_url(admin_url('options-general.php?page=jch_optimize')),
            ]);
        } elseif ($userCanClearCache) {
            $bar->add_node([
                'parent' => self::BAR_PARENT_ID,
                'id'     => self::BAR_PAGE_CACHE_ID,
                'title'  => wp_kses(
                    '<span class="dashicons dashicons-database-import jch-ms-icon"></span>' .
                    '<span>' . esc_html__('Page Cache', 'jch-optimize') . '</span>',
                    [
                        'span' => [
                            'class' => [],
                            'style' => [],
                        ],
                    ]
                ),
                'href'   => esc_url(admin_url('tools.php?page=jch_optimize_page_cache')),
            ]);
        }

        // Mode switcher
        if ($userCanChangeSettings) {
            $bar->add_node([
                'parent' => self::BAR_PARENT_ID,
                'id'     => self::BAR_SWITCHER_ID,
                'title'  => wp_kses(
                    sprintf(
                        '<span class="dashicons dashicons-randomize jch-ms-icon"></span>' .
                        '<span>' . __('Mode: <i>%s</i>', 'jch-optimize') . '</span>',
                        esc_html($modeLabel)
                    ),
                    [
                        'span' => [
                            'class' => [],
                            'style' => [],
                        ],
                        'i'    => [],
                    ]
                ),
                'href'   => esc_url(
                    $this->taskUrl($isProduction ? self::TASK_SET_DEVELOPMENT : self::TASK_SET_PRODUCTION)
                ),
            ]);

            // Page cache switch: on its own, whichever mode the site is in
            $bar->add_node([
                'parent' => self::BAR_PARENT_ID,
                'id'     => self::BAR_PAGE_CACHE_SWITCH_ID,
                'title'  => wp_kses(
                    sprintf(
                        '<span class="dashicons dashicons-archive jch-ms-icon"></span>' .
                        '<span>' . __('Page Cache: <i>%s</i>', 'jch-optimize') . '</span>',
                        esc_html($pageCacheLabel)
                    ),
                    [
                        'span' => [
                            'class' => [],
                            'style' => [],
                        ],
                        'i'    => [],
                    ]
                ),
                'href'   => esc_url($this->taskUrl(self::TASK_TOGGLE_PAGE_CACHE)),
            ]);
        }

        // Cache info (lazy-loaded via AJAX)
        $bar->add_node([
            'parent' => self::BAR_PARENT_ID,
            'id'     => self::BAR_CACHE_INFO_ID,
            'meta'   => [
                'class' => 'jch-ms-cache-info',
            ],
            'title'  => wp_kses(
                '
        <div class="jch-ms-cache-card">
            <div class="jch-ms-cache-heading">
                <span class="jch-ms-cache-title">' . esc_html__('Cache status', 'jch-optimize') . '</span>
                <span class="dashicons dashicons-chart-area jch-ms-icon-right"></span>
            </div>
            <div class="jch-ms-cache-metrics">
                <div class="jch-ms-cache-metric">
                    <span class="jch-ms-cache-label">' . esc_html__('Size', 'jch-optimize') . '</span>
                    <span class="jch-ms-cache-size">–</span>
                </div>
                <div class="jch-ms-cache-metric">
                    <span class="jch-ms-cache-label">' . esc_html__('Files', 'jch-optimize') . '</span>
                    <span class="jch-ms-cache-files">–</span>
                </div>
            </div>
        </div>
        ',
                [
                    'div'  => ['class' => []],
                    'span' => ['class' => []],
                ]
            ),
        ]);

        //Clean cache
        $bar->add_node([
            'parent' => self::BAR_PARENT_ID,
            'id'     => self::BAR_DELETE_CACHE_ID,
            'title'  => wp_kses(
                '<span class="dashicons dashicons-trash jch-ms-icon"></span>' .
                '<span>' . esc_html__('Delete Cache', 'jch-optimize') . '</span>',
                [
                    'span' => [
                        'class' => [],
                        'style' => [],
                    ],
                ]
            ),
            'href'   => esc_url($this->taskUrl(self::TASK_DELETE_CACHE)),
        ]);

        // Buying Pro is for whoever manages the settings, so not for those who can only clear the cache
        if ($userCanChangeSettings && !$this->edition->isPro()) {
            $bar->add_node([
                'parent' => self::BAR_PARENT_ID,
                'id'     => self::BAR_UPGRADE_ID,
                'title'  => wp_kses(
                    '<span class="dashicons dashicons-star-filled jch-ms-icon"></span>' .
                    '<span>' . esc_html__('Upgrade to Pro', 'jch-optimize') . '</span>',
                    [
                        'span' => [
                            'class' => [],
                            'style' => [],
                        ],
                    ]
                ),
                'href'   => esc_url(self::UPGRADE_URL),
                'meta'   => [
                    'target' => '_blank',
                    'rel'    => 'noopener noreferrer',
                ],
            ]);
        }
    }

    public function handleTask(): void
    {
        if (!$this->isEnabled()) {
            return;
        }

        $task = isset($_GET[self::QUERY_TASK_KEY]) ? sanitize_key(wp_unslash($_GET[self::QUERY_TASK_KEY])) : null;
        if (!$task) {
            return;
        }

        if (
            !isset($_GET['_wpnonce']) ||
            !wp_verify_nonce(sanitize_text_field(wp_unslash($_GET['_wpnonce'])), self::NONCE_ACTION)
        ) {
            return;
        }

        $redirect = remove_query_arg(['jch_optimize_mode_switcher_task'], $this->currentAdminUri());

        switch ($task) {
            case self::TASK_SET_PRODUCTION:
                $this->setProduction($redirect);
                break;
            case self::TASK_SET_DEVELOPMENT:
                $this->setDevelopment($redirect);
                break;
            case self::TASK_TOGGLE_PAGE_CACHE:
                $this->togglePageCache($redirect);
                break;
            case self::TASK_DELETE_CACHE:
                $this->deleteCache($redirect);
                break;
            case self::TASK_SYNC_CLOUDFLARE:
                $this->syncCloudflare($redirect);
                break;
            default:
                wp_safe_redirect($redirect);
                exit;
        }
    }

    public function maybePublishNotices(): void
    {
        $message = get_transient(self::NOTICE_TRANSIENT_KEY);
        if ($message) {
            echo '<div class="notice notice-success is-dismissible"><p>' . esc_html($message) . '</p></div>';
            delete_transient(self::NOTICE_TRANSIENT_KEY);
        }

        $this->maybeDetectCloudflareDrift();
    }

    private function isEnabled(): bool
    {
        $opts = get_option(self::OPTION_SETTINGS);

        return empty($opts[self::OPTION_DISABLE_FLAG]);
    }

    private function taskUrl(string $task): string
    {
        $url = add_query_arg(self::QUERY_TASK_KEY, $task, $this->currentAdminUri());

        return wp_nonce_url($url, self::NONCE_ACTION);
    }

    private function currentAdminUri(): string
    {
        $uri = isset($_SERVER['REQUEST_URI']) ? esc_url_raw(wp_unslash($_SERVER['REQUEST_URI'])) : '';

        return $uri ?: '#';
    }

    private function setProduction(string $redirect): void
    {
        if (!current_user_can('manage_options')) {
            return;
        }

        $this->mode->setProduction();

        set_transient(
            self::NOTICE_TRANSIENT_KEY,
            esc_html__('JCH Optimize set in Production mode.', 'jch-optimize'),
            5 * MINUTE_IN_SECONDS
        );

        wp_safe_redirect($redirect);
        exit;
    }

    /**
     * The plugin stays active: only optimizing pages for visitors stops (Platform\ModeSwitcher).
     */
    private function setDevelopment(string $redirect): void
    {
        if (!current_user_can('manage_options')) {
            return;
        }

        $this->mode->setDevelopment();

        set_transient(
            self::NOTICE_TRANSIENT_KEY,
            esc_html__('JCH Optimize set in Development mode.', 'jch-optimize'),
            5 * MINUTE_IN_SECONDS
        );

        wp_safe_redirect($redirect);
        exit;
    }

    private function togglePageCache(string $redirect): void
    {
        if (!current_user_can('manage_options')) {
            return;
        }

        $enable = !$this->mode->isPageCacheEnabled();
        $this->mode->setPageCacheEnabled($enable);

        set_transient(
            self::NOTICE_TRANSIENT_KEY,
            $enable
                ? esc_html__('Page Cache successfully enabled.', 'jch-optimize')
                : esc_html__('Page Cache successfully disabled.', 'jch-optimize'),
            5 * MINUTE_IN_SECONDS
        );

        wp_safe_redirect($redirect);
        exit;
    }

    private function deleteCache(string $redirect): void
    {
        // Whoever is shown the item can use it (Capabilities)
        if (!Capabilities::currentUserCanClearCache()) {
            return;
        }

        if ($this->container->get(CacheMaintainer::class)->cleanCache()) {
            set_transient(
                self::NOTICE_TRANSIENT_KEY,
                esc_html__('Cache deleted successfully!', 'jch-optimize'),
                5 * MINUTE_IN_SECONDS
            );
        }

        wp_safe_redirect($redirect);
        exit;
    }

    private function syncCloudflare(string $redirect): void
    {
        if (!current_user_can('manage_options')) {
            return;
        }

        try {
            // Cloudflare's development mode follows the site's
            $this->container->get(CloudflareManager::class)?->setDevelopmentMode(!$this->mode->isProduction());
            delete_transient('jch_cf_dev_mode_check');

            set_transient(
                self::NOTICE_TRANSIENT_KEY,
                __('Cloudflare mode synchronized successfully.', 'jch-optimize'),
                5 * MINUTE_IN_SECONDS
            );
        } catch (Throwable $e) {
            set_transient(
                self::NOTICE_TRANSIENT_KEY,
                __('Cloudflare synchronization failed.', 'jch-optimize'),
                5 * MINUTE_IN_SECONDS
            );
        }

        wp_safe_redirect($redirect);
        exit;
    }

    private function maybeDetectCloudflareDrift(): void
    {
        if (!current_user_can('manage_options')) {
            return;
        }

        $opts = get_option(self::OPTION_SETTINGS);

        if (
            empty($opts['cf_mode_switcher_integration']) ||
            empty($opts['cf_enable']) ||
            empty($opts['cf_api_token']) ||
            empty($opts['cf_zone_id'])
        ) {
            return;
        }

        // Cache API lookup
        $cfDevMode = get_transient('jch_cf_dev_mode_check');

        if ($cfDevMode !== true) {
            try {
                $cfDevMode = $this->container->get(CloudflareManager::class)?->isDevelopmentMode();

                if ($cfDevMode === null) {
                    return;
                }

                set_transient(
                    'jch_cf_dev_mode_check',
                    $cfDevMode,
                    60
                );
            } catch (Throwable) {
                return;
            }
        }

        $isProduction = $this->mode->isProduction();

        if ($cfDevMode === !$isProduction) {
            return;
        }

        $this->renderCloudflareDriftNotice($cfDevMode, $isProduction);
    }

    /**
     * The must-use plugin of earlier versions, still installed after an update: it would add this menu a second time
     * and, on Development, deactivate the plugin. Its hooks are taken off for this request and its file is deleted,
     * so the next request doesn't load it.
     */
    private function retireMustUsePlugin(): void
    {
        $legacy = 'JchOptimizeModeSwitcher\\Plugin';

        if (!class_exists($legacy, false)) {
            return;
        }

        remove_action('admin_bar_menu', [$legacy, 'adminBar'], 100);
        remove_action('init', [$legacy, 'handleTask']);
        remove_action('admin_notices', [$legacy, 'maybePublishNotices']);
        remove_action('admin_head', [$legacy, 'adminHeadResource']);
        remove_action('wp_head', [$legacy, 'adminHeadResource']);

        $this->container->get(Installer::class)->deleteMUPlugin();
    }

    private function renderCloudflareDriftNotice(bool $cfDevMode, bool $isProduction): void
    {
        $syncUrl = esc_url($this->taskUrl(self::TASK_SYNC_CLOUDFLARE));

        if ($isProduction && $cfDevMode) {
            $message = __(
                'Cloudflare Development Mode is enabled while JCH Optimize is in Production mode.',
                'jch-optimize'
            );
        } else {
            $message = __(
                'Cloudflare Development Mode is disabled while JCH Optimize is in Development mode.',
                'jch-optimize'
            );
        }

        echo '<div class="notice notice-warning is-dismissible">';
        echo '<p>';
        echo esc_html($message);
        echo ' <a class="button button-small button-secondary" href="' . $syncUrl . '">';
        echo esc_html__('Sync Cloudflare', 'jch-optimize');
        echo '</a>';
        echo '</p>';
        echo '</div>';
    }

    public function adminHeadResource(): void
    {
        // The menu's styles and script are for whoever sees the admin bar, not for every visitor's page
        if (!is_admin_bar_showing() || !$this->isEnabled()) {
            return;
        }

        $loadingText = esc_js(__('Cache: loading…', 'jch-optimize'));
        $errorText = esc_js(__('Cache: unavailable', 'jch-optimize'));
        $ajaxUrl = esc_url_raw(admin_url('admin-ajax.php'));

        echo <<<HTML
<style>
#wpadminbar .jch-ms-icon, #wpadminbar .jch-ms-icon::before{
    font-family: dashicons;
    margin-right: 2px;
    font-size: 13px;
}

#wpadminbar .jch-ms-icon-right, #wpadminbar .jch-ms-icon-right::before{
    font-family: dashicons;
    margin-left: 2px;
    font-size: 13px;
}

#wpadminbar #wp-admin-bar-jch-optimize-parent .ab-icon::before {
    content: "\\f159";
    top: 2px;
}
#wpadminbar #wp-admin-bar-jch-optimize-parent .ab-icon.production::before {
    color: #00a32a;
}
#wpadminbar #wp-admin-bar-jch-optimize-parent .ab-icon.development::before {
    color: #d63638;
}
#wpadminbar #wp-admin-bar-jch-optimize-parent .ab-icon.page-cache-disabled::before {
    color: #a7aaad;
}
#wpadminbar #wp-admin-bar-jch-optimize-parent .ab-icon.page-cache-only::before {
    color: #dba617;
}

/* --- Cache card styles --- */
#wpadminbar .jch-ms-cache-card {
    padding: 6px 8px;
    margin: 4px 0 2px;
    background: #1d2327;
    border-radius: 4px;
    border: 1px solid rgba(255,255,255,0.08);
    box-shadow: 0 1px 2px rgba(0,0,0,0.3);
    display: inline-block;
    min-width: 0;
    width: 100%;
    box-sizing: border-box;
    white-space: nowrap; /* keeps the two metrics on one line each */
}

#wpadminbar .jch-ms-cache-card,
#wpadminbar .jch-ms-cache-card * {
    font-size: 11px;
    line-height: 1.4;
}

#wpadminbar .jch-ms-cache-heading {
    display: flex;
    align-items: end;
    margin-bottom: 4px;
    font-weight: 600;
}

#wpadminbar .jch-ms-cache-heading .jch-ms-cache-title {
    opacity: 0.9;
}

#wpadminbar .jch-ms-cache-metrics {
    display: flex;
    gap: 4px 12px;
}

#wpadminbar .jch-ms-cache-metric {
    display: flex;
    flex-direction: column;
}

#wpadminbar .jch-ms-cache-label {
    opacity: 0.7;
    font-size: 10px;
    text-transform: uppercase;
    letter-spacing: 0.03em;
}

#wpadminbar .jch-ms-cache-size,
#wpadminbar .jch-ms-cache-files {
    font-weight: 600;
}

/* Allow this submenu item to grow vertically instead of staying at 32px */
#wpadminbar #wp-admin-bar-jch-optimize-cache-info,
#wpadminbar #wp-admin-bar-jch-optimize-cache-info .ab-item {
    height: auto;
    line-height: 1.4;
}

/* Loading state */
#wpadminbar .jch-ms-cache-card.is-loading .jch-ms-cache-size::before,
#wpadminbar .jch-ms-cache-card.is-loading .jch-ms-cache-files::before {
    content: "\\f463"; /* dashicons-randomize */
    font-family: dashicons;
    display: inline-block;
    margin-right: 4px;
    animation: jch-ms-spin 1s linear infinite;
    position: relative;
    top: 2px;
}

@keyframes jch-ms-spin {
    0%   { transform: rotate(0deg); }
    100% { transform: rotate(360deg); }
}
</style>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const parent = document.getElementById('wp-admin-bar-jch-optimize-parent')
    const cacheItem = document.getElementById('wp-admin-bar-jch-optimize-cache-info')

    if (!parent || !cacheItem) {
        return;
    }

    const card      = cacheItem.querySelector('.jch-ms-cache-card')
    const sizeEl    = cacheItem.querySelector('.jch-ms-cache-size')
    const filesEl   = cacheItem.querySelector('.jch-ms-cache-files')

    if (!card || !sizeEl || !filesEl) {
        return;
    }

    let loaded = false 

    function loadCacheInfo() {
        if (loaded) {
            return;
        }
        loaded = true;

        card.classList.add('is-loading');
        sizeEl.textContent  = '{$loadingText}';
        filesEl.textContent = '';

        const url = '{$ajaxUrl}' + '?action=getcacheinfo'

        fetch(url, { credentials: 'same-origin' })
            .then(function (response) {
                if (!response.ok) {
                    throw new Error('Network error');
                }
                return response.json();
            })
            .then(function (data) {
                if (!data || typeof data.size === 'undefined' || typeof data.numFiles === 'undefined') {
                    throw new Error('Invalid response');
                }

                const filesLabel = (data.numFiles === '1' ? ' file' : ' files')

                sizeEl.textContent  = data.size;
                filesEl.textContent = String(data.numFiles) + filesLabel;

                card.classList.remove('is-loading');
            })
            .catch(function () {
                sizeEl.textContent  = '{$errorText}';
                filesEl.textContent = '';
                card.classList.remove('is-loading');
            });
    }

    // Lazy-load once when the parent is opened (hover/focus)
    parent.addEventListener('mouseenter', loadCacheInfo);
    parent.addEventListener('focus', loadCacheInfo, true);
});
</script>
HTML;
    }
}
