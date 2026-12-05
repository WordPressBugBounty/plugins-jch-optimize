<?php

/**
 * JCH Optimize - Performs several front-end optimizations for fast downloads
 *
 * @package   jchoptimize/core
 * @author    Samuel Marshall <samuel@jch-optimize.net>
 * @copyright Copyright (c) 2022 Samuel Marshall / JCH Optimize
 * @license   GNU/GPLv3, or later. See LICENSE file
 *
 *  If LICENSE file missing, see <http://www.gnu.org/licenses/>.
 */

namespace JchOptimize\Core\Service\Provider;

use _JchOptimizeVendor\V91\Joomla\DI\Container;
use _JchOptimizeVendor\V91\Joomla\DI\ServiceProviderInterface;
use _JchOptimizeVendor\V91\Joomla\Filesystem\File;
use _JchOptimizeVendor\V91\Laminas\Cache\Exception\ExceptionInterface;
use _JchOptimizeVendor\V91\Laminas\Cache\Pattern\CaptureCache;
use _JchOptimizeVendor\V91\Laminas\Cache\Pattern\PatternOptions;
use _JchOptimizeVendor\V91\Laminas\Cache\Service\StorageCacheAbstractServiceFactory;
use _JchOptimizeVendor\V91\Laminas\Cache\Storage\Adapter\AdapterOptions;
use _JchOptimizeVendor\V91\Laminas\Cache\Storage\Adapter\Apcu;
use _JchOptimizeVendor\V91\Laminas\Cache\Storage\Adapter\Filesystem;
use _JchOptimizeVendor\V91\Laminas\Cache\Storage\Adapter\Memcached;
use _JchOptimizeVendor\V91\Laminas\Cache\Storage\Adapter\Redis;
use _JchOptimizeVendor\V91\Laminas\Cache\Storage\IterableInterface;
use _JchOptimizeVendor\V91\Laminas\Cache\Storage\Plugin\ExceptionHandler;
use _JchOptimizeVendor\V91\Laminas\Cache\Storage\PluginCapableInterface;
use _JchOptimizeVendor\V91\Laminas\Cache\Storage\StorageInterface;
use _JchOptimizeVendor\V91\Laminas\Cache\Storage\TaggableInterface;
use _JchOptimizeVendor\V91\Psr\Log\LoggerInterface;
use JchOptimize\Core\Cache\CacheAdapter;
use JchOptimize\Core\Cache\CacheRecordsInterface;
use JchOptimize\Core\Cache\CallbackCache;
use JchOptimize\Core\Cache\CallbackCacheInterface;
use JchOptimize\Core\Cache\DatabaseCacheRecords;
use JchOptimize\Core\Cache\TaggableCacheRecords;
use JchOptimize\Core\Cloudflare\CloudflareManager;
use JchOptimize\Core\Exception;
use JchOptimize\Core\Helper;
use JchOptimize\Core\Laminas\CacheConfigurationContainerFactory;
use JchOptimize\Core\Cache\ExpiredCacheCleaner;
use JchOptimize\Core\Model\CacheMaintainer;
use JchOptimize\Core\Laminas\RedisSocketResourceManager;
use JchOptimize\Core\PageCache\PageCacheInvalidator;
use JchOptimize\Core\PageCache\PageCacheRepository;
use JchOptimize\Core\Platform\CacheInterface;
use JchOptimize\Core\Platform\DatabaseInterface;
use JchOptimize\Core\Platform\PathsInterface;
use JchOptimize\Core\Platform\ProfilerInterface;
use JchOptimize\Core\Platform\UtilityInterface;
use JchOptimize\Core\Settings\Settings;
use JchOptimize\Core\Settings\SettingsSchema;
use JchOptimize\Core\Settings\SettingsRegistry;
use Throwable;

use function defined;
use function file_exists;
use function max;
use function ucfirst;

defined('_JCH_EXEC') or die('Restricted access');

class LaminasCache implements ServiceProviderInterface
{
    /**
     * @var array<string, bool> Whether each cache adapter connected, once tried
     */
    private array $adapterStatus = [];

    private ?Container $laminasCacheContainer = null;

    public function register(Container $container): void
    {
        $container->share(StorageInterface::class, [$this, 'getStorageInterfaceService']);
        $container->share(CallbackCacheInterface::class, [$this, 'getCallbackCacheService']);
        $container->share(CaptureCache::class, [$this, 'getCaptureCacheService']);
        $container->share('page_cache', [$this, 'getPageCacheStorageService']);

        $container->alias('Filesystem', Filesystem::class)
                  ->share(Filesystem::class, [$this, 'getFilesystemService']);
        $container->alias('Redis', Redis::class)
                  ->share(Redis::class, [$this, 'getRedisService']);
        $container->alias('Apcu', Apcu::class)
                  ->share(Apcu::class, [$this, 'getApcuService']);
        $container->alias('Memcached', Memcached::class)
                  ->share(Memcached::class, [$this, 'getMemcachedService']);

        $container->share(TaggableInterface::class, [$this, 'getTaggableInterfaceService']);
        $container->share(CacheRecordsInterface::class, [$this, 'getCacheRecordsService']);
        // Run by the platforms' scheduled tasks, never on page requests
        $container->share(ExpiredCacheCleaner::class, [$this, 'getExpiredCacheCleanerService']);
    }

    /**
     * This will always fetch the Filesystem storage adapter
     *
     * @return StorageInterface<AdapterOptions>
     * @throws Exception\RuntimeException
     */
    public function getFilesystemService(Container $container): StorageInterface
    {
        $fsCache = $this->getCacheAdapter($container, CacheAdapter::Filesystem);
        $fsCache->getOptions()->setTtl(0);

        return $fsCache;
    }

    /**
     * @return StorageInterface<AdapterOptions>
     */
    private function getCacheAdapter(Container $container, CacheAdapter $adapter): StorageInterface
    {
        $adapterKey = $adapter->value;

        // If we already know this adapter failed, go straight to filesystem
        if (($this->adapterStatus[$adapterKey] ?? null) === false && $adapter !== CacheAdapter::Filesystem) {
            $adapter = CacheAdapter::Filesystem;
            $adapterKey = $adapter->value;
        }

        try {
            $cache = $this->createAdapter($container, $adapter);

            // Only test connection once per adapter
            if ($adapter !== CacheAdapter::Filesystem && !isset($this->adapterStatus[$adapterKey])) {
                self::testAdapterConnection($cache);
                $this->adapterStatus[$adapterKey] = true;
            }

            return $cache;
        } catch (Throwable $e) {
            $this->adapterStatus[$adapterKey] = false;

            $logger = $container->get(LoggerInterface::class);

            $message = 'Error in JCH Optimize retrieving ' . ucfirst($adapterKey) . ' storage adapter with message: '
                       . $e->getMessage();

            if ($adapter !== CacheAdapter::Filesystem) {
                $message .= ': Using the filesystem storage instead';
            }

            $logger->error($message, ['adapter' => $adapterKey, 'exception' => $e]);
            $container->get(UtilityInterface::class)->publishAdminMessages($message, 'error');

            if ($adapter === CacheAdapter::Filesystem) {
                throw new Exception\RuntimeException($message);
            }

            // fallback without recursion loop risk
            return $this->getCacheAdapter($container, CacheAdapter::Filesystem);
        }
    }

    /**
     * @return StorageInterface<AdapterOptions>
     */
    private function createAdapter(Container $container, CacheAdapter $adapter): StorageInterface
    {
        if ($adapter === CacheAdapter::Filesystem) {
            Helper::createCacheFolder($container);
        }

        $laminasContainer = $this->laminasCacheContainer ??= CacheConfigurationContainerFactory::create($container);
        $factory = new StorageCacheAbstractServiceFactory();

        $cache = $factory($laminasContainer, $adapter->value);

        if (!$cache instanceof StorageInterface) {
            throw new Exception\RuntimeException("The {$adapter->value} cache adapter isn't a cache storage");
        }

        if ($cache instanceof Redis) {
            $cache->setResourceManager(new RedisSocketResourceManager($cache->getOptions()));
        }

        $cache->getOptions()
              ->setNamespace($container->get(CacheInterface::class)->getGlobalCacheNamespace());

        return $cache;
    }

    /**
     * @param StorageInterface<AdapterOptions> $cache
     * @throws ExceptionInterface
     */
    public static function testAdapterConnection(StorageInterface $cache): void
    {
        if (!$cache instanceof PluginCapableInterface) {
            return;
        }

        foreach ($cache->getPluginRegistry() as $plugin) {
            if ($plugin instanceof ExceptionHandler) {
                $options = $plugin->getOptions();
                $throwException = $options->getThrowExceptions();

                $options->setThrowExceptions(true);

                try {
                    $cache->addItem('__jch_test__', '__jch_test__');
                } finally {
                    $options->setThrowExceptions($throwException);
                }
                break;
            }
        }
    }

    /**
     * @return StorageInterface<AdapterOptions>
     * @throws Exception\RuntimeException
     */
    public function getRedisService(Container $container): StorageInterface
    {
        $redisCache = $this->getCacheAdapter($container, CacheAdapter::Redis);
        $redisCache->getOptions()->setTtl(0);

        return $redisCache;
    }

    /**
     * @return StorageInterface<AdapterOptions>
     * @throws Exception\RuntimeException
     */
    public function getApcuService(Container $container): StorageInterface
    {
        $apcuCache = $this->getCacheAdapter($container, CacheAdapter::Apcu);
        $apcuCache->getOptions()->setTtl(0);

        return $apcuCache;
    }

    /**
     * @return StorageInterface<AdapterOptions>
     * @throws Exception\RuntimeException
     */
    public function getMemcachedService(Container $container): StorageInterface
    {
        $memcachedCache = $this->getCacheAdapter($container, CacheAdapter::Memcached);
        $memcachedCache->getOptions()->setTtl(0);

        return $memcachedCache;
    }

    /**
     * This will get the storage adapter that is configured in the plugin parameters
     *
     * @return StorageInterface<AdapterOptions>
     * @throws Exception\RuntimeException
     */
    public function getStorageInterfaceService(Container $container): StorageInterface
    {
        /** @var SettingsRegistry $params */
        $params = $container->get(SettingsRegistry::class);

        $cache = $this->getCacheAdapter(
            $container,
            $params->getEnum(SettingsSchema::cacheAdapter())
        );

        $ttl = max(
            $params->getInt(Settings::CACHE_LIFETIME),
            $params->getInt(Settings::PAGE_CACHE_LIFETIME)
        );
        $cache->getOptions()
              ->setNamespace($container->get(CacheInterface::class)->getGlobalCacheNamespace())
              ->setTtl($ttl);

        return $cache;
    }

    public function getCallbackCacheService(Container $container): CallbackCache
    {
        return new CallbackCache(
            $container->get(StorageInterface::class),
            new PatternOptions(
                ['cache_output' => false]
            )
        );
    }

    public function getCaptureCacheService(Container $container): CaptureCache
    {
        $publicDir = $container->get(PathsInterface::class)->captureCacheDir();

        if (!file_exists($publicDir)) {
            $html = <<<HTML
<html><head><title></title></head><body></body></html>';
HTML;
            try {
                File::write($publicDir . '/index.html', $html);
            } catch (\Exception $e) {
                $container->get(LoggerInterface::class)->warning(
                    'Couldn\'t create the capture cache folder {path}: {error}',
                    ['path' => $publicDir, 'error' => $e->getMessage()]
                );
            }

            $htaccess = <<<APACHECONFIG
<IfModule mod_autoindex.c>
	Options -Indexes
</IfModule>
<IfModule mod_headers.c>
    Header always unset Content-Security-Policy
</IfModule>
APACHECONFIG;

            try {
                File::write($publicDir . '/.htaccess', $htaccess);
            } catch (\Exception $e) {
                $container->get(LoggerInterface::class)->warning(
                    'Couldn\'t protect the capture cache folder {path}: {error}',
                    ['path' => $publicDir, 'error' => $e->getMessage()]
                );
            }
        }

        return new CaptureCache(
            new PatternOptions(
                [
                    'public_dir'      => $publicDir,
                    'file_locking'    => true,
                    'file_permission' => 0644,
                    'dir_permission'  => 0755,
                    'umask'           => false,
                ]
            )
        );
    }

    /**
     * @return StorageInterface&TaggableInterface&IterableInterface
     */
    /**
     * The taggable cache service, which is also iterable: getTaggableInterfaceService() falls back to the
     * filesystem adapter when the configured one isn't both
     * @return StorageInterface<AdapterOptions>&TaggableInterface&IterableInterface<array-key, string> mixed>
     */
    public static function getTaggableCache(Container $container): StorageInterface&TaggableInterface&IterableInterface
    {
        return self::asTaggableCache($container->get(TaggableInterface::class));
    }

    /**
     * @return StorageInterface<AdapterOptions>&TaggableInterface&IterableInterface<array-key, string>
     */
    public function getTaggableInterfaceService(
        Container $container
    ): StorageInterface&TaggableInterface&IterableInterface {
        $cache = $this->getCacheAdapter(
            $container,
            $container->get(SettingsRegistry::class)->getEnum(SettingsSchema::cacheAdapter())
        );

        if (!$cache instanceof TaggableInterface || !$cache instanceof IterableInterface) {
            $cache = $this->getCacheAdapter($container, CacheAdapter::Filesystem);
        }

        $cache = self::asTaggableCache($cache);
        $cache->getOptions()
              ->setNamespace($container->get(CacheInterface::class)->getTaggableCacheNamespace())
              ->setTtl(0);

        return $cache;
    }

    /**
     * @return StorageInterface<AdapterOptions>&TaggableInterface&IterableInterface<array-key, string>
     */
    private static function asTaggableCache(mixed $cache): StorageInterface&TaggableInterface&IterableInterface
    {
        if (
            !$cache instanceof StorageInterface
            || !$cache instanceof TaggableInterface
            || !$cache instanceof IterableInterface
        ) {
            throw new Exception\RuntimeException('The taggable cache must be an iterable storage');
        }

        return $cache;
    }

    /**
     * @return StorageInterface<AdapterOptions>
     */
    public function getPageCacheStorageService(Container $container): StorageInterface
    {
        $cache = $this->getCacheAdapter(
            $container,
            $container->get(SettingsRegistry::class)->getEnum(SettingsSchema::cacheAdapter())
        );

        $cache->getOptions()
              ->setNamespace($container->get(CacheInterface::class)->getPageCacheNamespace())
              ->setTtl($container->get(SettingsRegistry::class)->getInt(Settings::PAGE_CACHE_LIFETIME));

        return $cache;
    }

    /**
     * The cache records: in the site's database where it's MySQL, otherwise in the taggable cache, which is on the
     * filesystem. Decided by the database alone, never by whether a query worked, so a site never keeps them in both.
     */
    public function getCacheRecordsService(Container $container): CacheRecordsInterface
    {
        $db = $container->has(DatabaseInterface::class) ? $container->get(DatabaseInterface::class) : null;

        $records = $db instanceof DatabaseInterface && $db->isMySql()
            ? new DatabaseCacheRecords($db)
            : new TaggableCacheRecords(self::getTaggableCache($container));
        $records->setLogger($container->get(LoggerInterface::class));

        return $records;
    }

    public function getExpiredCacheCleanerService(Container $container): ExpiredCacheCleaner
    {
        $service = new ExpiredCacheCleaner(
            $container->get(SettingsRegistry::class),
            $container->get(ProfilerInterface::class),
            $container->get(PageCacheRepository::class),
            $container->get(PageCacheInvalidator::class),
            $container->get(StorageInterface::class),
            $container->get(CacheRecordsInterface::class),
            $container->get(PathsInterface::class),
            $container->get(CacheInterface::class),
            // Purges the pages that link to deleted items at Cloudflare (null in the free build)
            $container->get(CloudflareManager::class),
            $container->get(CacheMaintainer::class),
        );
        $service->setLogger($container->get(LoggerInterface::class));

        return $service;
    }
}
