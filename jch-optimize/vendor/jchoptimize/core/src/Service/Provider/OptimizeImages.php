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

namespace JchOptimize\Core\Service\Provider;

use _JchOptimizeVendor\V91\Joomla\DI\Container;
use _JchOptimizeVendor\V91\Joomla\DI\ServiceProviderInterface;
use JchOptimize\Container\ContainerFactory;
use JchOptimize\Core\Admin\AdminHelper;
use JchOptimize\Core\Admin\OptimizedImages\OptimizedImages;
use JchOptimize\Core\Admin\Ajax\OptimizeImage;
use JchOptimize\Core\Admin\API\Optimization\Enrollment\OptimizationSiteEnroller;
use JchOptimize\Core\Admin\API\Optimization\Run\SignedRequestSigner;
use JchOptimize\Core\Admin\API\OptimizeImages\ClockInterface;
use JchOptimize\Core\Admin\API\OptimizeImages\DeferredImagePackages;
use JchOptimize\Core\Admin\API\OptimizeImages\HtmlCrawlerInterface as OptimizeImagesHtmlCrawlerInterface;
use JchOptimize\Core\Admin\API\OptimizeImages\ImageOptimizationBatchBuilder;
use JchOptimize\Core\Admin\API\OptimizeImages\ImageOptimizationBatchConfig;
use JchOptimize\Core\Admin\API\OptimizeImages\ImageOptimizationRequestFactory;
use JchOptimize\Core\Admin\API\OptimizeImages\ImagesFromHtml;
use JchOptimize\Core\Admin\API\OptimizeImages\ImagesFromHtmlInterface;
use JchOptimize\Core\Admin\API\OptimizeImages\ProcessImagesQueueFactory;
use JchOptimize\Core\Admin\API\OptimizeImages\ScheduledImageOptimizer;
use JchOptimize\Core\Admin\API\OptimizeImages\ScheduledRunState;
use JchOptimize\Core\Admin\API\OptimizeImages\SpatieHtmlCrawler;
use JchOptimize\Core\Admin\API\OptimizeImages\SystemClock;
use JchOptimize\Core\Admin\API\RecordingMessageEvent;
use JchOptimize\Core\Build\VersionInterface;
use JchOptimize\Core\Log\LogChannel;
use JchOptimize\Core\Log\LogManager;
use JchOptimize\Core\Platform\PathsInterface;
use JchOptimize\Core\Settings\Settings;
use JchOptimize\Core\Settings\SettingsRegistry;

class OptimizeImages implements ServiceProviderInterface
{
    /**
     * @inheritDoc
     */
    public function register(Container $container): void
    {
        $container->share(OptimizeImagesHtmlCrawlerInterface::class, [$this, 'getOptimizeImagesHtmlCrawlerService']);
        $container->share(ImagesFromHtmlInterface::class, [$this, 'getImagesFromHtmlService']);
        $container->share(ProcessImagesQueueFactory::class, [$this, 'getProcessImagesQueueFactoryService']);
        $container->share(ImageOptimizationRequestFactory::class, [$this, 'getImageOptimizationRequestFactoryService']);
        $container->share(ClockInterface::class, fn(): ClockInterface => new SystemClock());
        $container->share(
            ImageOptimizationBatchConfig::class,
            fn(): ImageOptimizationBatchConfig => new ImageOptimizationBatchConfig()
        );
        $container->share(ImageOptimizationBatchBuilder::class, [$this, 'getImageOptimizationBatchBuilderService']);
        $container->share(
            ScheduledRunState::class,
            fn(Container $container): ScheduledRunState => new ScheduledRunState(
                $container->get(PathsInterface::class)
            )
        );
        $container->share(
            ScheduledImageOptimizer::class,
            fn(Container $container): ScheduledImageOptimizer => new ScheduledImageOptimizer(
                $container->get(ScheduledRunState::class),
                $container->get(SettingsRegistry::class),
                $container->get(ClockInterface::class),
                // Batches use this container, so settings overridden for the run (CLI options) apply.
                static function (RecordingMessageEvent $events, object $data, string $mode) use ($container): void {
                    OptimizeImage::forScheduledRun($events, $mode, $container)->optimize($data);
                }
            )
        );
        $container->share(
            DeferredImagePackages::class,
            fn(Container $container): DeferredImagePackages => new DeferredImagePackages(
                $container->get(PathsInterface::class)
            )
        );
    }

    public function getOptimizeImagesHtmlCrawlerService(Container $container): OptimizeImagesHtmlCrawlerInterface
    {
        return new SpatieHtmlCrawler(
            $container->get(LogManager::class)->logger(LogChannel::IMAGE_OPTIMIZATION),
            $container->get(VersionInterface::class)
        );
    }

    public function getImagesFromHtmlService(Container $container): ImagesFromHtmlInterface
    {
        return new ImagesFromHtml(
            fn(): Container => ContainerFactory::create(),
            $container->get(LogManager::class)->logger(LogChannel::IMAGE_OPTIMIZATION)
        );
    }

    public function getProcessImagesQueueFactoryService(Container $container): ProcessImagesQueueFactory
    {
        return new ProcessImagesQueueFactory($container);
    }

    public function getImageOptimizationRequestFactoryService(Container $container): ImageOptimizationRequestFactory
    {
        // Development only: point image optimization at a local or staging API.
        $endpoint = getenv('JCH_OPTIMIZE_IMAGE_API_ENDPOINT');

        return new ImageOptimizationRequestFactory(
            $container->get(AdminHelper::class),
            $container->get(OptimizedImages::class),
            is_string($endpoint) && str_starts_with($endpoint, 'http') ? $endpoint : null,
            $this->siteSigner($container)
        );
    }

    /**
     * A site enrolled for AI-assisted optimization signs its image requests with its site secret, so an AI plan,
     * which covers image optimization for its licensed site only, can be charged for them
     */
    private function siteSigner(Container $container): ?SignedRequestSigner
    {
        // Free builds leave the optimization classes out
        if (
            !class_exists(SignedRequestSigner::class)
            || !class_exists(OptimizationSiteEnroller::class)
            || !$container->has(SettingsRegistry::class)
        ) {
            return null;
        }

        $params = $container->get(SettingsRegistry::class);

        // Not with an enrollment made with another service, which doesn't know the site's id
        if (!OptimizationSiteEnroller::isEnrolled($params)) {
            return null;
        }

        return new SignedRequestSigner(
            $params->getString(Settings::OPTIMIZATION_SITE_ID),
            $params->getString(Settings::OPTIMIZATION_SITE_SECRET)
        );
    }

    public function getImageOptimizationBatchBuilderService(Container $container): ImageOptimizationBatchBuilder
    {
        return new ImageOptimizationBatchBuilder(
            $container->get(ProcessImagesQueueFactory::class),
            $container->get(ImageOptimizationRequestFactory::class),
            $container->get(ClockInterface::class),
            $container->get(ImageOptimizationBatchConfig::class),
            $container->get(AdminHelper::class),
            $container->get(LogManager::class)->logger(LogChannel::IMAGE_OPTIMIZATION)
        );
    }
}
