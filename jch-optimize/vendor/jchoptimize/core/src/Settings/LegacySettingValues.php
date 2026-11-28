<?php

/**
 * JCH Optimize - Performs several front-end optimizations for fast downloads
 *
 * @package   jchoptimize/core
 * @author    Samuel Marshall <samuel@jch-optimize.net>
 * @copyright Copyright (c) 2026 Samuel Marshall / JCH Optimize
 * @license   GNU/GPLv3, or later. See LICENSE file
 *
 *  If LICENSE file missing, see <http://www.gnu.org/licenses/>.
 */

declare(strict_types=1);

namespace JchOptimize\Core\Settings;

use JchOptimize\Core\Cdn\CdnScheme;

use function array_key_exists;
use function in_array;

/**
 * Rewrites persisted setting values whose format or key has changed into the current one, so the settings forms show what
 * the site actually uses and the analysis service is sent the values it plans with. The platforms run it on the saved
 * settings when the plugin is updated; runtime code reads both formats through SettingsSchema in the meantime.
 */
final class LegacySettingValues
{
    /**
     * Settings saved under a key that has since been renamed: old key => current setting. loadAsynchronous was the
     * key Defer JavaScript was saved under while defer_js went unread; the setting is now defer_js (2026-10-28).
     */
    private const RENAMED = [
        'loadAsynchronous' => Settings::DEFER_JS,
    ];

    /**
     * @param array<array-key, mixed> $settings Saved settings, keyed by Settings::value
     * @return array<array-key, mixed> The same settings with legacy values rewritten
     */
    public static function upgrade(array $settings): array
    {
        // The old key's value wins over anything saved under the new one: it is what the site has been using.
        foreach (self::RENAMED as $old => $setting) {
            if (array_key_exists($old, $settings)) {
                $settings[$setting->value] = $settings[$old];
                unset($settings[$old]);
            }
        }

        // The three ways of delivering the combined files with PHP became one, through the platform's own request
        // handling: the two URL rewrite options (1 and 3) are now the PHP option (2026-11-02)
        $key = Settings::HTACCESS->value;

        if (in_array($settings[$key] ?? null, ['1', '3', 1, 3], true)) {
            $settings[$key] = HtaccessMode::PhpQuery->value;
        }

        // Delete expired cache became how often it runs, on WordPress; Joomla's is set on its scheduled task. Yes is
        // daily (2026-11-02)
        $key = Settings::DELETE_EXPIRY->value;

        if (in_array($settings[$key] ?? null, ['1', 1], true)) {
            $settings[$key] = ExpiredCacheFrequency::Daily->value;
        }

        $key = Settings::CDN_SCHEME->value;

        if (array_key_exists($key, $settings)) {
            $settings[$key] = CdnScheme::fromSetting($settings[$key])->value;
        }

        return $settings;
    }

    /**
     * @param array<array-key, mixed> $settings
     */
    public static function needsUpgrade(array $settings): bool
    {
        return self::upgrade($settings) !== $settings;
    }
}
