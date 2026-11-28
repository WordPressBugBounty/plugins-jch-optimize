<?php

namespace JchOptimize\WordPress\Service;

use _JchOptimizeVendor\V91\Joomla\DI\Container;
use _JchOptimizeVendor\V91\Joomla\DI\ServiceProviderInterface;
use _JchOptimizeVendor\V91\Psr\Log\LoggerInterface;
use JchOptimize\Core\Admin\OptimizedImages\OptimizedImages;
use JchOptimize\Core\Admin\AdminTasks;
use JchOptimize\Core\Cloudflare\CloudflareManager;
use JchOptimize\Core\Model\CacheMaintainer;
use JchOptimize\Core\PageCache\CaptureCacheStore;
use JchOptimize\Core\PageCache\PageCache;
use JchOptimize\Core\Build\EditionInterface;
use JchOptimize\Core\PageCache\PageCacheInvalidator;
use JchOptimize\Core\PageCache\PageCacheRepository;
use JchOptimize\Core\Platform\PathsInterface;
use JchOptimize\Core\Platform\UtilityInterface;
use JchOptimize\Core\Settings\SettingsRegistry;
use JchOptimize\WordPress\ControllerResolver;
use JchOptimize\WordPress\Model\CachePurger;
use JchOptimize\WordPress\Platform\ModeSwitcher;
use JchOptimize\WordPress\Plugin\Admin;
use JchOptimize\WordPress\Plugin\CachePurge;
use JchOptimize\WordPress\Plugin\Installer;
use JchOptimize\WordPress\Plugin\Loader;
use JchOptimize\WordPress\Plugin\ModeSwitcherMenu;
use JchOptimize\WordPress\Plugin\RestApi;
use JchOptimize\WordPress\Plugin\Updater;

class PluginProvider implements ServiceProviderInterface
{
    public function register(Container $container): void
    {
        $container->share(Loader::class, [$this, 'getLoaderService'], true);
        $container->share(Admin::class, [$this, 'getAdminService'], true);
        $container->share(Updater::class, [$this, 'getUpdaterService'], true);
        $container->share(Installer::class, [$this, 'getInstallerService'], true);
        $container->share(CachePurge::class, [$this, 'getCachePurgeService'], true);
        $container->share(CachePurger::class, [$this, 'getCachePurgerService'], true);
        $container->share(RestApi::class, [$this, 'getRestApiService'], true);
        $container->share(ModeSwitcherMenu::class, [$this, 'getModeSwitcherMenuService'], true);
    }

    /**
     * The capture cache and Cloudflare are Pro features, left out of free builds, as is this
     */
    public function getCachePurgeService(Container $container): CachePurge
    {
        return new CachePurge(
            $container->get(SettingsRegistry::class),
            static fn(): CachePurger => $container->get(CachePurger::class),
            $container->get(LoggerInterface::class)
        );
    }

    /**
     * Removes pages from the page cache, the capture cache and Cloudflare, for the purge on content changes and the
     * REST API. Left out of free builds with them.
     */
    public function getCachePurgerService(Container $container): CachePurger
    {
        return new CachePurger(
            $container->get(PageCacheRepository::class),
            $container->get(PageCacheInvalidator::class),
            $GLOBALS['wp']->public_query_vars ?? [],
            $container->get(CaptureCacheStore::class),
            $container->get(CloudflareManager::class),
            $container->get(LoggerInterface::class)
        );
    }

    /**
     * The REST API's routes are a Pro feature, left out of free builds
     */
    public function getRestApiService(Container $container): RestApi
    {
        return new RestApi(static fn(): CachePurger => $container->get(CachePurger::class));
    }

    /**
     * The admin bar's menu, in both editions
     */
    public function getModeSwitcherMenuService(Container $container): ModeSwitcherMenu
    {
        return new ModeSwitcherMenu(
            $container->get(ModeSwitcher::class),
            $container,
            $container->get(EditionInterface::class)
        );
    }

    public function getLoaderService(Container $container): Loader
    {
        $loader = new Loader(
            $container->get(SettingsRegistry::class),
            $container->get(Admin::class),
            $container->get(Installer::class),
            $container->get(PageCache::class),
            $container->get(UtilityInterface::class),
            $container->get(Updater::class),
        );
        $loader->setContainer($container)
               ->setLogger($container->get(LoggerInterface::class));

        return $loader;
    }

    public function getAdminService(Container $container): Admin
    {
        return (new Admin(
            $container->get('params'),
            $container->get(ControllerResolver::class),
            $container->get(PathsInterface::class),
        ))->setContainer($container);
    }

    public function getUpdaterService(Container $container): ?Updater
    {
        return new Updater($container->get('params'));
    }

    public function getInstallerService(Container $container): Installer
    {
        return new Installer(
            $container->get(SettingsRegistry::class),
            $container->get(AdminTasks::class),
            $container->get(OptimizedImages::class),
            $container->get(CacheMaintainer::class),
            $container
        );
    }
}
