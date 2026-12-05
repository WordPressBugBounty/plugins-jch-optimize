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
use JchOptimize\Core\Admin\AdminHelper;
use JchOptimize\Core\Admin\AdminTasks;
use JchOptimize\Core\Admin\OptimizedImages\OptimizedImages;
use JchOptimize\Core\Build\EditionInterface;
use JchOptimize\Core\Log\LogChannel;
use JchOptimize\Core\Log\LogManager;
use JchOptimize\Core\Platform\DatabaseInterface;
use JchOptimize\Core\Platform\PathsInterface;
use JchOptimize\Core\Platform\PluginInterface;
use JchOptimize\Core\Settings\SettingsRegistry;

class Admin implements ServiceProviderInterface
{
    /**
     * @inheritDoc
     */
    public function register(Container $container): void
    {
        $container->share(AdminHelper::class, function () use ($container): AdminHelper {
            $adminHelper = new AdminHelper($container->get(PathsInterface::class));
            $adminHelper->setLogger($container->get(LogManager::class)->logger(LogChannel::IMAGE_OPTIMIZATION));

            return $adminHelper;
        });

        $container->share(OptimizedImages::class, function () use ($container): OptimizedImages {
            $optimizedImages = new OptimizedImages(
                $container->get(PathsInterface::class),
                $container->get(AdminHelper::class),
                // The free edition keeps the records in the file
                $container->get(EditionInterface::class)->isPro() && $container->has(DatabaseInterface::class)
                    ? $container->get(DatabaseInterface::class)
                    : null
            );
            $optimizedImages->setLogger($container->get(LogManager::class)->logger(LogChannel::IMAGE_OPTIMIZATION));

            return $optimizedImages;
        });

        $container->share(AdminTasks::class, function () use ($container): AdminTasks {
            $tasks = new AdminTasks(
                $container->get(SettingsRegistry::class),
                $container->get(AdminHelper::class),
                $container->get(OptimizedImages::class),
                $container->get(PathsInterface::class),
                $container->get(PluginInterface::class),
            );

            $tasks->setLogger($container->get(LogManager::class)->logger(LogChannel::IMAGE_OPTIMIZATION));
            $tasks->setContainer($container);

            return $tasks;
        });
    }
}
