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

namespace JchOptimize\WordPress\Platform;

use JchOptimize\Core\Admin\AdminTasks;
use JchOptimize\Core\Cloudflare\CloudflareManager;
use JchOptimize\Core\Model\CacheMaintainer;
use JchOptimize\Core\Platform\ModeSwitcherInterface;
use JchOptimize\Core\Settings\Settings;
use JchOptimize\Core\Settings\SettingsRegistry;

use function get_option;
use function is_array;
use function update_option;

defined('_WP_EXEC') or die('Restricted access');

/**
 * The site's mode is the Optimize setting (`Settings::OPTIMIZE_ENABLE`): in Development mode the plugin stays active
 * and its pages, the run panel and Optimize Images stay available, but no page is optimized for visitors
 * (Loader::init()). Until 2026-11 Development mode deactivated the plugin, from a must-use plugin that outlived it.
 *
 * The page cache has a switch of its own (`Settings::CACHE_ENABLE`), as on Joomla, where optimizing and page caching
 * are two plugins and the Mode Switcher has a switch for each: switched on in Development mode, it stores and serves
 * the pages as the site makes them.
 *
 * What goes with switching the mode: the page cache, off going into Development and on going into Production, while
 * Integrate mode switcher is on (`Settings::PAGE_CACHE_INTEGRATION_ENABLE`, as Joomla's Mode Switcher does with its
 * integrated page cache plugin); a new cache key going into Production; the cache cleaned in both directions (what
 * was stored in the other mode isn't what visitors should get in this one), which purges Cloudflare where that is
 * enabled; and Cloudflare's development mode following, while its Mode switcher integration is on
 * (`Settings::CF_MODE_SWITCHER_INTEGRATION`), as on Joomla.
 */
final class ModeSwitcher implements ModeSwitcherInterface
{
    public function __construct(
        private SettingsRegistry $params,
        private AdminTasks $tasks,
        private CacheMaintainer $cacheMaintainer,
        private ?CloudflareManager $cloudflare = null
    ) {
    }

    public function isProduction(): bool
    {
        return $this->params->isEnabled(Settings::OPTIMIZE_ENABLE);
    }

    public function setProduction(): void
    {
        // The new key is saved with the settings as the plugin loaded them, so the mode is saved after it
        $this->tasks->generateNewCacheKey();
        $this->save(Settings::OPTIMIZE_ENABLE, '1');

        if ($this->params->isEnabled(Settings::PAGE_CACHE_INTEGRATION_ENABLE)) {
            $this->save(Settings::CACHE_ENABLE, '1');
        }

        // Pages the page cache stored in Development mode aren't optimized
        $this->cacheMaintainer->cleanCache();
        $this->setCloudflareDevelopmentMode(false);
    }

    public function setDevelopment(): void
    {
        $this->save(Settings::OPTIMIZE_ENABLE, '0');

        if ($this->params->isEnabled(Settings::PAGE_CACHE_INTEGRATION_ENABLE)) {
            $this->save(Settings::CACHE_ENABLE, '0');
        }

        $this->cacheMaintainer->cleanCache();
        $this->setCloudflareDevelopmentMode(true);
    }

    public function isPageCacheEnabled(): bool
    {
        return $this->params->isEnabled(Settings::CACHE_ENABLE);
    }

    /**
     * The page cache alone, in either mode. The stored pages are left as they are, as with the dashboard's switch;
     * in Pro the capture cache's .htaccess rules follow the saved setting (Loader::respondToOptionUpdates()).
     */
    public function setPageCacheEnabled(bool $enabled): void
    {
        $this->save(Settings::CACHE_ENABLE, $enabled ? '1' : '0');
    }

    /**
     * The Mode Switcher's indicator, named as Joomla's are: `production` with both on, `page-cache-disabled` with
     * only optimizing on, `page-cache-only` with only the page cache on, `development` with both off.
     */
    public function status(): string
    {
        return match (true) {
            $this->isProduction() && $this->isPageCacheEnabled() => 'production',
            $this->isProduction() => 'page-cache-disabled',
            $this->isPageCacheEnabled() => 'page-cache-only',
            default => 'development',
        };
    }

    private function setCloudflareDevelopmentMode(bool $enabled): void
    {
        if ($this->params->isEnabled(Settings::CF_MODE_SWITCHER_INTEGRATION)) {
            $this->cloudflare?->setDevelopmentMode($enabled);
        }
    }

    /**
     * Only this setting is changed in the saved settings: the registry this request loaded can be behind them.
     */
    private function save(Settings $setting, string $value): void
    {
        $options = get_option('jch-optimize_settings');
        $options = is_array($options) ? $options : [];
        $options[$setting->value] = $value;

        update_option('jch-optimize_settings', $options);
        $this->params->set($setting, $value);
    }
}
