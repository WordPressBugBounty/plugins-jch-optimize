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

namespace JchOptimize\WordPress\Service;


use JchOptimize\Core\Settings\Settings;
use _JchOptimizeVendor\V91\Joomla\DI\Container;
use _JchOptimizeVendor\V91\Joomla\DI\ServiceProviderInterface;
use JchOptimize\Core\Settings\SettingsRegistry;

use function define;
use function defined;
use function get_option;

class ConfigurationProvider implements ServiceProviderInterface
{
    public function register(Container $container): void
    {
        $container->alias('params', SettingsRegistry::class)
            ->share(
                SettingsRegistry::class,
                function (): SettingsRegistry {
                    $params = new SettingsRegistry(get_option('jch-optimize_settings'));

                    if (!defined('JCH_DEBUG')) {
                        define('JCH_DEBUG', ($params->get(Settings::DEBUG, 0)));
                    }

                    return $params;
                },
            );
    }
}
