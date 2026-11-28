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

namespace JchOptimize\Core\Preview;

use _JchOptimizeVendor\V91\Joomla\DI\Container;
use _JchOptimizeVendor\V91\Laminas\Cache\Storage\StorageInterface;
use JchOptimize\Core\Settings\SettingsRegistry;

use function array_replace;

defined('_JCH_EXEC') or die('Restricted access');

/**
 * The single override point a preview token acts through: for the rest of
 * the request, every consumer of `SettingsRegistry::class` sees the site's
 * persisted settings with the token's overlay (only the settings the preview
 * changes) applied on top, without the persisted settings ever being written
 * to. A preview request is also never served from, or stored in, the page
 * cache (see `PageCachePolicy`). Neither platform's
 * settings service provider (Joomla's `Params`, WordPress's
 * `ConfigurationProvider`) needs to know preview exists - this decorates
 * their binding afterwards via the DI container's `extend()`, which wraps
 * the existing factory closure rather than replacing it, so a missing or
 * expired token falls straight through to normal behaviour.
 *
 * The overlay lookup happens once, here, rather than lazily inside the
 * wrapped closure: platform bootstrap needs to know synchronously whether a
 * live overlay was actually found, so it can emit the `X-Jch-Preview`
 * response header the analysis service checks for (see `PreviewMarker`) -
 * only when the overlay is genuinely in effect, never merely because a
 * token was present in the request. `install()` may be called any time
 * after the platform's own settings provider has registered its binding,
 * but must happen before anything in the request has already resolved
 * `SettingsRegistry::class` - platform bootstrap should call it immediately
 * once the container exists, alongside where the preview query parameter
 * itself is read from the request.
 */
final class PreviewOverlay
{
    /**
     * The query parameter that carries the token, agreed with the analysis
     * service's `config('optimization.run.preview_parameter')` default.
     */
    public const QUERY_PARAM = 'jch_preview';

    /**
     * Container key set while a preview overlay is active for this request. `JCH_DEBUG` is fixed
     * from the site's own settings before the overlay is installed, so a preview cannot switch it
     * on; what a preview may show that normally needs debug mode (the above-the-fold marker the
     * configure helpers measure against) checks this instead.
     */
    public const ACTIVE = 'jch.preview.active';

    /** @return bool Whether a live overlay was found and installed - platform bootstrap should emit the marker header only when this is true. */
    public static function install(Container $container, ?string $token): bool
    {
        if ($token === null || $token === '') {
            return false;
        }

        $store = new PreviewOverlayStore($container->get(StorageInterface::class));
        $settings = $store->retrieve($token);

        if ($settings === null) {
            return false;
        }

        // The overlay holds only the settings a preview changes; everything else must stay as the
        // site has it, or a preview would run with every other setting at its default.
        $container->set(self::ACTIVE, true);

        $container->extend(
            SettingsRegistry::class,
            static fn (SettingsRegistry $original): SettingsRegistry => new SettingsRegistry(
                array_replace($original->toArray(), $settings)
            )
        );

        return true;
    }

    public static function isActive(Container $container): bool
    {
        return $container->has(self::ACTIVE) && $container->get(self::ACTIVE) === true;
    }
}
