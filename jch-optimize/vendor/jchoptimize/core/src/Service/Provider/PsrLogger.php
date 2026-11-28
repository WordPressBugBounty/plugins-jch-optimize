<?php

/**
 * JCH Optimize - Performs several front-end optimizations for fast downloads
 *
 *  @package   jchoptimize/core
 *  @author    Samuel Marshall <samuel@jch-optimize.net>
 *  @copyright Copyright (c) 2024 Samuel Marshall / JCH Optimize
 *  @license   GNU/GPLv3, or later. See LICENSE file
 *
 *  If LICENSE file missing, see <http://www.gnu.org/licenses/>.
 */

namespace JchOptimize\Core\Service\Provider;

use _JchOptimizeVendor\V91\Joomla\DI\Container;
use _JchOptimizeVendor\V91\Joomla\DI\ServiceProviderInterface;
use _JchOptimizeVendor\V91\Psr\Log\LoggerInterface;
use JchOptimize\Core\Log\LogChannel;
use JchOptimize\Core\Log\LogManager;
use JchOptimize\Core\Log\LogThreshold;
use JchOptimize\Core\Platform\MvcLoggerInterface;
use JchOptimize\Core\Platform\PathsInterface;
use JchOptimize\Core\Settings\Settings;
use JchOptimize\Core\Settings\SettingsRegistry;

/**
 * All logging goes through LogManager. LoggerInterface is its general channel; services that
 * log to another channel take LogManager and ask for theirs.
 */
class PsrLogger implements ServiceProviderInterface
{
    public function register(Container $container): void
    {
        $container->share(LogManager::class, function (Container $container): LogManager {
            $level = $container->has(SettingsRegistry::class)
                ? $container->get(SettingsRegistry::class)->getString(Settings::LOG_LEVEL)
                : Settings::LOG_LEVEL->default();

            return new LogManager(
                $container->get(PathsInterface::class)->getLogsPath(),
                LogThreshold::fromSetting($level)
            );
        });

        $container->alias(MvcLoggerInterface::class, LoggerInterface::class)
            ->share(
                LoggerInterface::class,
                fn (Container $container): LoggerInterface => $container->get(LogManager::class)
                    ->logger(LogChannel::GENERAL)
            );
    }
}
