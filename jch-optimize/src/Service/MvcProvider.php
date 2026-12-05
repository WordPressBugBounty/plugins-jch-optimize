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
use _JchOptimizeVendor\V91\Joomla\Input\Input;
use _JchOptimizeVendor\V91\Joomla\Registry\Registry;
use _JchOptimizeVendor\V91\Psr\Http\Client\ClientInterface;
use _JchOptimizeVendor\V91\Psr\Log\LoggerInterface;
use _JchOptimizeVendor\V91\Slim\Views\PhpRenderer;
use JchOptimize\Core\Admin\AdminTasks;
use JchOptimize\Core\Admin\Icons;
use JchOptimize\Core\Cloudflare\CloudflareVerifyService;
use JchOptimize\Core\Log\LogChannel;
use JchOptimize\Core\Log\LogManager;
use JchOptimize\Core\Admin\OptimizedImages\OptimizedImages;
use JchOptimize\Core\Cache\ExpiredCacheCleaner;
use JchOptimize\Core\Model\CacheMaintainer;
use JchOptimize\Core\Mvc\Renderer;
use JchOptimize\Core\Mvc\View;
use JchOptimize\Core\PageCache\PageCacheInvalidator;
use JchOptimize\Core\PageCache\PageCacheItemQuery;
use JchOptimize\Core\PageCache\PageCacheRepository;
use JchOptimize\Core\Platform\CacheInterface;
use JchOptimize\Core\Platform\PathsInterface;
use JchOptimize\Core\Activity\ActivityLog;
use JchOptimize\Core\Platform\DatabaseInterface;
use JchOptimize\Core\Rum\BeaconEndpoint;
use JchOptimize\Core\Rum\DashboardStatus;
use JchOptimize\Core\Rum\ScheduledRumJob;
use JchOptimize\Core\Settings\SettingsRegistry;
use JchOptimize\Core\SystemUri\SystemUriResolverInterface;
use JchOptimize\WordPress\Controller\ApplyAutoSetting;
use JchOptimize\WordPress\Controller\BrowserCaching;
use JchOptimize\WordPress\Controller\CfVerifyToken;
use JchOptimize\WordPress\Controller\CleanCache;
use JchOptimize\WordPress\Controller\Configurations;
use JchOptimize\WordPress\Controller\DeleteBackups;
use JchOptimize\WordPress\Controller\DeleteExpiredCache;
use JchOptimize\WordPress\Controller\DeleteSelectedBackups;
use JchOptimize\WordPress\Controller\ExportSettings;
use JchOptimize\WordPress\Controller\GetCacheInfo;
use JchOptimize\WordPress\Controller\Help;
use JchOptimize\WordPress\Controller\ImportSettings;
use JchOptimize\WordPress\Controller\KeyCache;
use JchOptimize\WordPress\Controller\Logs;
use JchOptimize\WordPress\Controller\Main;
use JchOptimize\WordPress\Controller\OptimizeImages;
use JchOptimize\WordPress\Controller\PageCache;
use JchOptimize\WordPress\Controller\PageExperience;
use JchOptimize\WordPress\Controller\ReCache;
use JchOptimize\WordPress\Controller\RestoreImages;
use JchOptimize\WordPress\Controller\RestoreSelectedImages;
use JchOptimize\WordPress\Controller\SetDefaultSettings;
use JchOptimize\WordPress\Controller\ToggleSetting;
use JchOptimize\WordPress\ControllerResolver;
use JchOptimize\WordPress\Log\WordpressNoticeLogger;
use JchOptimize\WordPress\Model\ExpiredCache;
use JchOptimize\WordPress\Model\ImageRecordsMigration;
use JchOptimize\WordPress\Model\BulkSettings;
use JchOptimize\WordPress\Model\Configure;
use JchOptimize\WordPress\Model\NotificationIcons;
use JchOptimize\WordPress\Model\OtherPageCaches;
use JchOptimize\WordPress\Model\PageCache as PageCacheModel;
use JchOptimize\WordPress\Model\ImageApiParams;
use JchOptimize\WordPress\Model\ReCache as ReCacheModel;
use JchOptimize\WordPress\Model\PageExperience as PageExperienceModel;
use JchOptimize\WordPress\Model\ScheduledImageOptimization;
use JchOptimize\WordPress\Platform\ModeSwitcher;
use JchOptimize\Core\Admin\API\OptimizeImages\ScheduledImageOptimizer;
use JchOptimize\WordPress\Plugin\Updater;
use JchOptimize\WordPress\View\CfVerifyJson;
use JchOptimize\WordPress\View\ConfigurationsHtml;
use JchOptimize\WordPress\View\LogsHtml;
use JchOptimize\WordPress\View\MainHtml;
use JchOptimize\WordPress\View\OptimizeImageHtml;
use JchOptimize\WordPress\View\PageExperienceHtml;
use JchOptimize\WordPress\View\PageCacheHtml;

class MvcProvider implements ServiceProviderInterface
{
    public function register(Container $container): void
    {
        //MVC dependencies
        $container->share(WordpressNoticeLogger::class, [$this, 'getWordpressNoticeLoggerService']);
        $container->share(ControllerResolver::class, [$this, 'getControllerResolverService']);

        //controllers
        $container->alias(ApplyAutoSetting::class, 'applyautosetting')
                  ->share('applyautosetting', [$this, 'getControllerApplyAutoSettingService']);
        $container->alias(BrowserCaching::class, 'browsercaching')
                  ->share('browsercaching', [$this, 'getControllerBrowserCachingService']);
        $container->alias(CleanCache::class, 'cleancache')
                  ->share('cleancache', [$this, 'getControllerCleanCacheService']);
        $container->alias(Configurations::class, 'configurations')
                  ->share('configurations', [$this, 'getControllerConfigurationsService']);
        $container->alias(DeleteExpiredCache::class, 'deleteexpiredcache')
                  ->share('deleteexpiredcache', [$this, 'getControllerDeleteExpiredCacheService']);
        $container->alias(DeleteBackups::class, 'deletebackups')
                  ->share('deletebackups', [$this, 'getControllerDeleteBackupsService']);
        $container->alias(Help::class, 'help')
                  ->share('help', [$this, 'getControllerHelpService']);
        $container->alias(KeyCache::class, 'keycache')
                  ->share('keycache', [$this, 'getControllerKeyCacheService']);
        $container->alias(Logs::class, 'logs')
                  ->share('logs', [$this, 'getControllerLogsService']);
        $container->alias(Main::class, 'main')
                  ->share('main', [$this, 'getControllerMainService']);
        $container->alias(OptimizeImages::class, 'optimizeimages')
                  ->share('optimizeimages', [$this, 'getControllerOptimizeImagesService']);
        $container->alias(RestoreImages::class, 'restoreimages')
                  ->share('restoreimages', [$this, 'getControllerRestoreImagesService']);
        $container->alias(RestoreSelectedImages::class, 'restoreselectedimages')
                  ->share('restoreselectedimages', [$this, 'getControllerRestoreSelectedImagesService']);
        $container->alias(DeleteSelectedBackups::class, 'deleteselectedbackups')
                  ->share('deleteselectedbackups', [$this, 'getControllerDeleteSelectedBackupsService']);
        $container->alias(ToggleSetting::class, 'togglesetting')
                  ->share('togglesetting', [$this, 'getControllerToggleSettingService']);
        $container->alias(PageCache::class, 'pagecache')
                  ->share('pagecache', [$this, 'getControllerPageCacheService']);
        $container->alias(PageExperience::class, 'pageexperience')
                  ->share('pageexperience', [$this, 'getControllerPageExperienceService']);
        $container->alias(SetDefaultSettings::class, 'setdefaultsettings')
                  ->share('setdefaultsettings', [$this, 'getControllerSetDefaultSettingsService']);
        $container->alias(ExportSettings::class, 'exportsettings')
                  ->share('exportsettings', [$this, 'getControllerExportSettingsService']);
        $container->alias(ImportSettings::class, 'importsettings')
                  ->share('importsettings', [$this, 'getControllerImportSettingsService']);
        $container->alias(GetCacheInfo::class, 'getcacheinfo')
                  ->share('getcacheinfo', [$this, 'getControllerGetCacheInfoService']);

        //Models
        $container->share(Configure::class, [$this, 'getModelConfigureService']);
        $container->share(PageCacheModel::class, [$this, 'getModelPageCacheModelService']);
        $container->share(BulkSettings::class, [$this, 'getModelBulkSettingsService']);
        $container->share(NotificationIcons::class, [$this, 'getModelNotificationIconsService']);
        $container->share(
            ExpiredCache::class,
            fn(Container $container): ExpiredCache => new ExpiredCache(
                $container->get(SettingsRegistry::class),
                $container->get(ExpiredCacheCleaner::class),
                $container->get(CacheMaintainer::class),
                $container->get(LoggerInterface::class)
            )
        );
        $container->share(
            ImageRecordsMigration::class,
            fn(Container $container): ImageRecordsMigration => new ImageRecordsMigration(
                $container->get(OptimizedImages::class)
            )
        );

        //Views
        $container->share(View::class, [$this, 'getViewHtmlService']);
        $container->share(MainHtml::class, [$this, 'getViewMainHtmlService']);
        $container->share(ConfigurationsHtml::class, [$this, 'getViewConfigurationsHtmlService']);
        $container->share(PageCacheHtml::class, [$this, 'getViewPageCacheHtmlService']);
        $container->share(OptimizeImageHtml::class, [$this, 'getViewOptimizeImageHtmlService']);
        $container->share(PageExperienceHtml::class, [$this, 'getViewPageExperienceHtmlService']);
        $container->share(LogsHtml::class, [$this, 'getViewLogsHtmlService']);

        //Renderer
        $container->share(Renderer::class, [$this, 'getRendererService']);

        if ((new \JchOptimize\WordPress\Service\Edition())->isPro()) {
            $container->alias(ReCache::class, 'recache')
                      ->share('recache', [$this, 'getControllerReCacheService']);
            $container->alias(CfVerifyToken::class, 'CfVerifyToken')
                      ->share('CfVerifyToken', [$this, 'getControllerCfVerifyTokenService']);
            $container->share(ReCacheModel::class, [$this, 'getModelReCacheModelService']);
            $container->share(
                ScheduledImageOptimization::class,
                fn(Container $container): ScheduledImageOptimization => new ScheduledImageOptimization(
                    $container->get(SettingsRegistry::class),
                    $container->get(ScheduledImageOptimizer::class),
                    new ImageApiParams($container->get(SettingsRegistry::class))
                )
            );
            $container->share(
                PageExperienceModel::class,
                fn(Container $container): PageExperienceModel => new PageExperienceModel(
                    $container->get(SettingsRegistry::class),
                    $container->get(DatabaseInterface::class),
                    $container->get(ScheduledRumJob::class),
                    $container->get(BeaconEndpoint::class)
                )
            );
        }
    }

    public function getWordpressNoticeLoggerService(Container $container): WordpressNoticeLogger
    {
        return new WordpressNoticeLogger($container->get(LoggerInterface::class));
    }

    public function getControllerResolverService(Container $container): ControllerResolver
    {
        return new ControllerResolver(
            $container,
            $container->get(Input::class)
        );
    }

    public function getControllerApplyAutoSettingService(Container $container): ApplyAutoSetting
    {
        $controller = new ApplyAutoSetting(
            $container->get(Configure::class),
            $container->get(Input::class)
        );

        $controller->setLogger($container->get(WordpressNoticeLogger::class));

        return $controller;
    }

    public function getControllerBrowserCachingService(Container $container): BrowserCaching
    {
        $controller = new BrowserCaching(
            $container->get(AdminTasks::class),
            $container->get(Input::class)
        );

        $controller->setLogger($container->get(WordpressNoticeLogger::class));

        return $controller;
    }

    public function getControllerDeleteExpiredCacheService(Container $container): DeleteExpiredCache
    {
        $controller = new DeleteExpiredCache(
            $container->get(ExpiredCache::class),
            $container->get(Input::class)
        );

        $controller->setLogger($container->get(WordpressNoticeLogger::class));

        return $controller;
    }

    public function getControllerCleanCacheService(Container $container): CleanCache
    {
        $controller = new CleanCache(
            $container->get(CacheMaintainer::class),
            $container->get(Input::class),
            $container->has(ActivityLog::class) ? $container->get(ActivityLog::class) : null
        );

        $controller->setLogger($container->get(WordpressNoticeLogger::class));

        return $controller;
    }

    public function getControllerConfigurationsService(Container $container): Configurations
    {
        return new Configurations(
            $container->get(ConfigurationsHtml::class),
            $container->get(PathsInterface::class),
            $container->get(SystemUriResolverInterface::class),
            $container->get(Input::class)
        );
    }

    public function getControllerDeleteBackupsService(Container $container): DeleteBackups
    {
        $controller = new DeleteBackups(
            $container->get(AdminTasks::class),
            $container->get(Input::class)
        );

        $controller->setLogger($container->get(WordpressNoticeLogger::class));

        return $controller;
    }

    public function getControllerHelpService(Container $container): Help
    {
        return new Help(
            $container->get(View::class),
            $container->get(Input::class)
        );
    }

    public function getControllerKeyCacheService(Container $container): KeyCache
    {
        $controller = new KeyCache(
            $container->get(AdminTasks::class),
            $container->get(Input::class)
        );

        $controller->setLogger($container->get(WordpressNoticeLogger::class));

        return $controller;
    }

    public function getControllerMainService(Container $container): Main
    {
        return (new Main(
            $container->get(MainHtml::class),
            $container->get(Icons::class),
            $container->get(NotificationIcons::class),
            $container->get(Input::class)
        ))->setContainer($container);
    }

    public function getControllerOptimizeImagesService(Container $container): OptimizeImages
    {
        $controller = new OptimizeImages(
            $container->get(OptimizeImageHtml::class),
            $container->get(Icons::class),
            $container->get(Input::class),
            $container->has(ScheduledImageOptimization::class)
                ? $container->get(ScheduledImageOptimization::class)
                : null
        );

        $controller->setLogger($container->get(WordpressNoticeLogger::class));

        return $controller;
    }


    public function getControllerRestoreImagesService(Container $container): RestoreImages
    {
        $controller = new RestoreImages(
            $container->get(AdminTasks::class),
            $container->get(Input::class)
        );

        $controller->setLogger($container->get(WordpressNoticeLogger::class));

        return $controller;
    }

    public function getControllerRestoreSelectedImagesService(Container $container): RestoreSelectedImages
    {
        $controller = new RestoreSelectedImages(
            $container->get(AdminTasks::class),
            $container->get(Input::class)
        );

        $controller->setLogger($container->get(WordpressNoticeLogger::class));

        return $controller;
    }

    public function getControllerDeleteSelectedBackupsService(Container $container): DeleteSelectedBackups
    {
        $controller = new DeleteSelectedBackups(
            $container->get(AdminTasks::class),
            $container->get(Input::class)
        );

        $controller->setLogger($container->get(WordpressNoticeLogger::class));

        return $controller;
    }

    public function getControllerToggleSettingService(Container $container): ToggleSetting
    {
        $controller = new ToggleSetting(
            $container->get(Configure::class),
            $container->get(ModeSwitcher::class),
            $container->get(Input::class)
        );

        $controller->setLogger($container->get(WordpressNoticeLogger::class));

        return $controller;
    }

    public function getControllerPageCacheService(Container $container): PageCache
    {
        $controller = new PageCache(
            $container->get(SettingsRegistry::class),
            $container->get(PageCacheHtml::class),
            $container->get(PageCacheModel::class),
            $container,
            $container->get(Input::class)
        );

        $controller->setLogger($container->get(WordpressNoticeLogger::class));

        return $controller;
    }

    public function getControllerReCacheService(Container $container): ReCache
    {
        return new ReCache(
            $container->get(ReCacheModel::class),
            $container->get(WordpressNoticeLogger::class),
        );
    }

    public function getControllerSetDefaultSettingsService(Container $container): SetDefaultSettings
    {
        $controller = new SetDefaultSettings(
            $container->get(BulkSettings::class)
        );

        $controller->setLogger($container->get(WordpressNoticeLogger::class));

        return $controller;
    }

    public function getControllerExportSettingsService(Container $container): ExportSettings
    {
        $controller = new ExportSettings(
            $container->get(BulkSettings::class)
        );

        $controller->setLogger($container->get(WordpressNoticeLogger::class));

        return $controller;
    }

    public function getControllerImportSettingsService(Container $container): ImportSettings
    {
        $controller = new ImportSettings(
            $container->get(BulkSettings::class),
            $container->get(Input::class)
        );

        $controller->setLogger($container->get(WordpressNoticeLogger::class));

        return $controller;
    }

    public function getControllerGetCacheInfoService(Container $container): GetCacheInfo
    {
        return new GetCacheInfo(
            $container->get(CacheMaintainer::class),
            $container->get(Input::class)
        );
    }

    public function getControllerCfVerifyTokenService(Container $container): CfVerifyToken
    {
        return new CfVerifyToken(
            $container->get(CloudflareVerifyService::class),
            new CfVerifyJson(),
            $container->get(SystemUriResolverInterface::class),
            $container->get(Input::class)
        );
    }

    public function getModelConfigureService(Container $container): Configure
    {
        $model = new Configure($container->get(CacheInterface::class));
        $model->setState(new Registry($container->get(SettingsRegistry::class)->toArray()));
        $model->setContainer($container);

        return $model;
    }

    public function getModelNotificationIconsService(Container $container): NotificationIcons
    {
        return new NotificationIcons(
            $container->get(SettingsRegistry::class),
            $container->get(Updater::class),
            static fn(): CacheMaintainer => $container->get(CacheMaintainer::class),
            new OtherPageCaches(),
            $container->get(PathsInterface::class),
            // Page Experience is Pro, so only Pro containers have it
            $container->has(DashboardStatus::class)
                ? static fn(): DashboardStatus => $container->get(DashboardStatus::class)
                : null
        );
    }

    public function getModelPageCacheModelService(Container $container): PageCacheModel
    {
        return new PageCacheModel(
            $container->get(Input::class),
            $container->get(PageCacheItemQuery::class),
            $container->get(PageCacheInvalidator::class),
            $container->get(PageCacheRepository::class),
            $container
        );
    }

    public function getModelReCacheModelService(Container $container): ReCacheModel
    {
        $reCacheModel = new ReCacheModel(
            $container->get(SettingsRegistry::class),
            $container->get(SystemUriResolverInterface::class),
            $container->get(CacheMaintainer::class)
        );
        $reCacheModel->setLogger($container->get(LogManager::class)->logger(LogChannel::RECACHE));
        $reCacheModel->setContainer($container);

        return $reCacheModel;
    }

    public function getModelBulKSettingsService(Container $container): BulkSettings
    {
        $model = new BulkSettings();
        $model->setState(new Registry($container->get(SettingsRegistry::class)->toArray()));

        return $model;
    }

    public function getViewHtmlService(Container $container): View
    {
        $view = new View($container->get(Renderer::class));

        $layout = $container->get(Input::class)->get('tab', 'main') . '.php';
        $view->setLayout($layout);

        return $view;
    }

    public function getViewOptimizeImageHtmlService(Container $container): OptimizeImageHtml
    {
        return (new OptimizeImageHtml(
            $container->get(SettingsRegistry::class),
            $container->get(Renderer::class)
        ))->setLayout('optimizeimages.php');
    }

    public function getViewPageExperienceHtmlService(Container $container): PageExperienceHtml
    {
        return (new PageExperienceHtml(
            $container->get(Renderer::class)
        ))->setLayout('pageexperience.php');
    }

    public function getControllerPageExperienceService(Container $container): PageExperience
    {
        return new PageExperience(
            $container->get(PageExperienceHtml::class),
            $container->get(Input::class)
        );
    }

    public function getViewLogsHtmlService(Container $container): LogsHtml
    {
        return (new LogsHtml(
            $container->get(Renderer::class)
        ))->setLayout('logs.php');
    }

    public function getControllerLogsService(Container $container): Logs
    {
        return new Logs(
            $container->get(LogsHtml::class),
            $container->get(Input::class)
        );
    }

    public function getViewMainHtmlService(Container $container): MainHtml
    {
        return (new MainHtml(
            $container->get(Renderer::class)
        ))->setLayout('main.php');
    }

    public function getViewConfigurationsHtmlService(Container $container): ConfigurationsHtml
    {
        return (new ConfigurationsHtml(
            $container->get(Renderer::class),
        ))->setLayout('configurations.php');
    }

    public function getViewPageCacheHtmlService(Container $container): PageCacheHtml
    {
        return (new PageCacheHtml(
            $container->get(Renderer::class),
        ))->setLayout('pagecache.php');
    }

    public function getRendererService(Container $container): Renderer
    {
        $engine = new PhpRenderer(
            $container->get(PathsInterface::class)->templatePath(),
            [],
            'template.php'
        );

        return new Renderer($engine);
    }
}
