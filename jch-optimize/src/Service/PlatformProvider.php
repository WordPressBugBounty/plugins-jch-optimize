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

namespace JchOptimize\WordPress\Service;

use _JchOptimizeVendor\V91\Joomla\DI\Container;
use _JchOptimizeVendor\V91\Joomla\DI\ServiceProviderInterface;
use _JchOptimizeVendor\V91\Psr\Http\Client\ClientInterface;
use _JchOptimizeVendor\V91\Psr\Log\LoggerInterface;
use JchOptimize\Core\Admin\AdminTasks;
use JchOptimize\Core\Cloudflare\CloudflareManager;
use JchOptimize\Core\Model\CacheMaintainer;
use JchOptimize\Core\Platform\AdminInterface;
use JchOptimize\Core\Platform\CacheInterface;
use JchOptimize\Core\Platform\ConversionPagesInterface;
use JchOptimize\Core\Platform\CookieOptionsInterface;
use JchOptimize\Core\Platform\DatabaseInterface;
use JchOptimize\Core\Platform\DebugModeInterface;
use JchOptimize\Core\Platform\DownloadIdInterface;
use JchOptimize\Core\Platform\ExcludesInterface;
use JchOptimize\Core\Platform\HooksInterface;
use JchOptimize\Core\Platform\HtmlInterface;
use JchOptimize\Core\Platform\ImageApiParamsInterface;
use JchOptimize\Core\Platform\ModeSwitcherInterface;
use JchOptimize\Core\Platform\PathsInterface;
use JchOptimize\Core\Platform\PluginInterface;
use JchOptimize\Core\Platform\ProfilerInterface;
use JchOptimize\Core\Platform\UtilityInterface;
use JchOptimize\Core\Settings\SettingsRegistry;
use JchOptimize\Core\SystemUri\SystemUriResolverInterface;
use JchOptimize\WordPress\Platform\Admin;
use JchOptimize\WordPress\Platform\Cache;
use JchOptimize\WordPress\Platform\ConversionPages;
use JchOptimize\WordPress\Platform\CookieOptions;
use JchOptimize\WordPress\Platform\Database;
use JchOptimize\WordPress\Platform\DebugMode;
use JchOptimize\WordPress\Platform\DownloadId;
use JchOptimize\WordPress\Platform\Excludes;
use JchOptimize\WordPress\Platform\Hooks;
use JchOptimize\WordPress\Platform\Html;
use JchOptimize\WordPress\Platform\ImageApiParams;
use JchOptimize\WordPress\Platform\ModeSwitcher;
use JchOptimize\WordPress\Platform\Paths;
use JchOptimize\WordPress\Platform\Plugin;
use JchOptimize\WordPress\Platform\Profiler;
use JchOptimize\WordPress\Platform\Utility;

class PlatformProvider implements ServiceProviderInterface
{
    public function register(Container $container): void
    {
        $container->share(CacheInterface::class, function (): CacheInterface {
            return new Cache();
        });

        $container->share(ConversionPagesInterface::class, function (): ConversionPagesInterface {
            return new ConversionPages();
        });

        $container->share(ImageApiParamsInterface::class, function (): ImageApiParamsInterface {
            return new ImageApiParams();
        });

        $container->share(DebugModeInterface::class, function (): DebugModeInterface {
            return new DebugMode();
        });

        // The admin bar's menu takes the platform's own class, which also switches the page cache
        $container->alias(ModeSwitcherInterface::class, ModeSwitcher::class);
        $container->share(ModeSwitcher::class, function (Container $container): ModeSwitcher {
            return new ModeSwitcher(
                $container->get(SettingsRegistry::class),
                $container->get(AdminTasks::class),
                $container->get(CacheMaintainer::class),
                $container->get(CloudflareManager::class)
            );
        });

        $container->share(CookieOptionsInterface::class, function (): CookieOptionsInterface {
            return new CookieOptions();
        });

        $container->share(ExcludesInterface::class, function (): ExcludesInterface {
            return new Excludes();
        });

        $container->share(HooksInterface::class, function (Container $container): HooksInterface {
            $hooks = new Hooks();
            $hooks->setLogger($container->get(LoggerInterface::class));

            return $hooks;
        });

        $container->share(PathsInterface::class, function (Container $container): PathsInterface {
            return new Paths(
                static fn(): SystemUriResolverInterface => $container->get(SystemUriResolverInterface::class)
            );
        });

        $container->share(PluginInterface::class, function (): PluginInterface {
            return new Plugin();
        });

        $container->share(DownloadIdInterface::class, function (Container $container): DownloadIdInterface {
            return new DownloadId($container->get(SettingsRegistry::class));
        });

        $container->share(UtilityInterface::class, function (): UtilityInterface {
            return new Utility();
        });

        $container->share(HtmlInterface::class, function (Container $container): HtmlInterface {
            $html = new Html(
                $container->get(ClientInterface::class),
                $container->get(ProfilerInterface::class),
                $container->get(UtilityInterface::class),
                $container->get(SystemUriResolverInterface::class)
            );
            $html->setLogger($container->get(LoggerInterface::class));

            return $html;
        });

        $container->share(ProfilerInterface::class, function (Container $container): ProfilerInterface {
            return new Profiler();
        });

        $container->share(AdminInterface::class, static fn(): AdminInterface => new Admin());

        $container->share(DatabaseInterface::class, static function (): DatabaseInterface {
            global $wpdb;

            return new Database($wpdb);
        });
    }
}
