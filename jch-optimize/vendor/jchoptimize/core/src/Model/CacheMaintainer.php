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

namespace JchOptimize\Core\Model;

use _JchOptimizeVendor\V91\Joomla\Filesystem\Folder;
use _JchOptimizeVendor\V91\Laminas\Cache\Exception\ExceptionInterface;
use _JchOptimizeVendor\V91\Laminas\Cache\Storage\Adapter\AdapterOptions;
use _JchOptimizeVendor\V91\Laminas\Cache\Storage\Adapter\Filesystem;
use _JchOptimizeVendor\V91\Laminas\Cache\Storage\ClearByNamespaceInterface;
use _JchOptimizeVendor\V91\Laminas\Cache\Storage\FlushableInterface;
use _JchOptimizeVendor\V91\Laminas\Cache\Storage\IterableInterface;
use _JchOptimizeVendor\V91\Laminas\Cache\Storage\MetadataCapableInterface;
use _JchOptimizeVendor\V91\Laminas\Cache\Storage\OptimizableInterface;
use _JchOptimizeVendor\V91\Laminas\Cache\Storage\StorageInterface;
use _JchOptimizeVendor\V91\Laminas\Cache\Storage\TaggableInterface;
use _JchOptimizeVendor\V91\Psr\Log\LoggerAwareInterface;
use _JchOptimizeVendor\V91\Psr\Log\LoggerAwareTrait;
use Exception;
use FilesystemIterator;
use JchOptimize\Core\Cache\CacheAdapter;
use JchOptimize\Core\Cloudflare\CloudflareManager;
use JchOptimize\Core\Exception\RuntimeException;
use JchOptimize\Core\Helper;
use JchOptimize\Core\PageCache\PageCacheInvalidator;
use JchOptimize\Core\PageCache\PageCacheRepository;
use JchOptimize\Core\Platform\CacheInterface;
use JchOptimize\Core\Platform\PathsInterface;
use JchOptimize\Core\Preview\PreviewOverlayStore;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;
use Throwable;

use function defined;
use function file_exists;
use function floor;
use function in_array;
use function log10;
use function max;
use function md5;
use function microtime;
use function min;
use function number_format;
use function pow;
use function sprintf;
use function strlen;

use const INF;

defined('_JCH_EXEC') or die('Restricted access');

class CacheMaintainer implements LoggerAwareInterface
{
    use LoggerAwareTrait;

    protected int $size = 0;

    protected int $numFiles = 0;

    /**
     * Counting stops after this many seconds, so a cache that has grown very large can't keep the
     * admin page waiting until PHP's time limit ends the request
     */
    protected float $sizeTimeLimit = 5.0;

    private float $sizeDeadline = INF;

    private bool $sizeIncomplete = false;

    /**
     * @var StorageInterface<AdapterOptions>
     */
    protected StorageInterface $pageCacheStorage;

    /**
     * @param StorageInterface<AdapterOptions> $cache
     */
    public function __construct(
        protected StorageInterface $cache,
        protected TaggableInterface $taggableCache,
        protected PageCacheRepository $pageCacheRepository,
        protected PageCacheInvalidator $pageCacheInvalidator,
        protected PathsInterface $paths,
        protected CacheInterface $cacheUtils,
        protected ?CloudflareManager $cloudflarePurger = null,
        protected CacheAdapter $configuredAdapter = CacheAdapter::Filesystem
    ) {
        $this->pageCacheStorage = $pageCacheRepository->getStorage();
    }

    /**
     * Whether the cache storage fell back to the filesystem because the configured adapter couldn't be reached from
     * this process, such as APCu on the command line. Cleaning the cache then doesn't clean the site's cache, but
     * does delete the cache records (in the database, or in the taggable cache, which is always on the filesystem).
     */
    public function isUsingFallbackStorage(): bool
    {
        return $this->configuredAdapter !== CacheAdapter::Filesystem
            && ($this->cache instanceof Filesystem || $this->pageCacheStorage instanceof Filesystem);
    }

    /**
     * @return array{string, string} The size, formatted with a unit, and the number of files, formatted
     */
    public function getCacheSize(): array
    {
        $this->sizeDeadline = microtime(true) + $this->sizeTimeLimit;
        $this->sizeIncomplete = false;
        $this->size = 0;
        $this->numFiles = 0;

        // The cached pages, which on a large site are most of the cache, from the sizes recorded with them in the
        // database: reading each of their files didn't finish in time on a site with 36,000 of them
        $cachedPages = null;

        try {
            $cachedPages = $this->pageCacheRepository->getRecords()->cachedPagesSize();
        } catch (RuntimeException $e) {
            $this->logger?->debug('Couldn\'t read the cached pages\' size: {error}', ['error' => $e->getMessage()]);
        }

        if ($cachedPages !== null) {
            $this->size += $cachedPages->bytes;
            $this->numFiles += $cachedPages->files;
        }

        if ($this->cache instanceof IterableInterface) {
            $this->getIterableCacheSize($this->cache);
        }

        if ($cachedPages === null && $this->pageCacheStorage instanceof IterableInterface) {
            $this->getIterableCacheSize($this->pageCacheStorage);
        }

        //Iterate through the static files
        if (file_exists($this->paths->cachePath(false))) {
            $directory = new RecursiveDirectoryIterator($this->paths->cachePath(false), FilesystemIterator::SKIP_DOTS);
            $iterator = new RecursiveIteratorIterator($directory);

            foreach ($iterator as $file) {
                if ($this->sizeTimeIsUp()) {
                    break;
                }

                if (!$file instanceof SplFileInfo) {
                    continue;
                }

                if (in_array($file->getFilename(), ['index.html', '.htaccess'])) {
                    continue;
                }

                $this->size += $file->getSize();
                $this->numFiles++;
            }
        }

        return self::formatCacheSize($this->size, $this->numFiles, $this->sizeIncomplete);
    }

    /**
     * The size with a unit, and the number of files. When counting stopped before the end they are only a lower
     * bound, so each is rounded down to its first digit (173.81M to 100M, 6,847 to 6,000) and marked with a '+',
     * which reads as at least that much rather than as a figure that changes every time it is counted.
     *
     * @return array{string, string}
     */
    public static function formatCacheSize(int $size, int $numFiles, bool $incomplete): array
    {
        $units = 'BKMGTP';
        $factor = $size > 0 ? min(strlen($units) - 1, (int)floor((strlen((string)$size) - 1) / 3)) : 0;
        $value = $size / pow(1024, $factor);
        $unit = $units[$factor];

        if (!$incomplete) {
            return [sprintf('%.2f', $value) . $unit, number_format($numFiles)];
        }

        [$value, $decimals] = self::roundDownToFirstDigit($value);
        [$files] = self::roundDownToFirstDigit((float)$numFiles);

        return [number_format($value, $decimals, '.', '') . $unit . '+', number_format($files) . '+'];
    }

    /**
     * @return array{float, int} The value, and the decimals that show it
     */
    private static function roundDownToFirstDigit(float $value): array
    {
        if ($value <= 0) {
            return [0.0, 0];
        }

        $magnitude = (int)floor(log10($value));
        $step = pow(10, $magnitude);

        return [floor($value / $step + 1e-9) * $step, max(0, -$magnitude)];
    }

    /**
     * @param IterableInterface<array-key, string>&StorageInterface<AdapterOptions> $cache
     */
    private function getIterableCacheSize(IterableInterface&StorageInterface $cache): void
    {
        try {
            $iterator = $cache->getIterator();

            foreach ($iterator as $item) {
                if ($this->sizeTimeIsUp()) {
                    break;
                }

                //Let's skip the 'test' cache set on instantiation in container
                if ($item === '' || $item == md5('__ITEM__')) {
                    continue;
                }

                $this->numFiles++;

                //A file removed or unreadable mid-count fails Laminas' assert() when zend.assertions is on
                try {
                    $metaData = $cache instanceof MetadataCapableInterface ? $cache->getMetadata($item) : null;
                } catch (Throwable) {
                    continue;
                }

                if (isset($metaData->filesize) && is_numeric($metaData->filesize)) {
                    $this->size += (int)$metaData->filesize;
                } elseif (isset($metaData->size) && is_numeric($metaData->size)) {
                    $this->size += (int)$metaData->size;
                }
            }
        } catch (ExceptionInterface | Exception $e) {
            $this->logger?->debug('Couldn\'t measure the cache size: {error}', [
                'error' => $e->getMessage(),
                'exception' => $e,
            ]);
        }
    }

    private function sizeTimeIsUp(): bool
    {
        if (microtime(true) > $this->sizeDeadline) {
            $this->sizeIncomplete = true;
        }

        return $this->sizeIncomplete;
    }

    /**
     * Cleans cache from the server
     *
     * @return bool
     */
    public function cleanCache(): bool
    {
        $success = 1;

        //First try to delete the Http request cache
        //Delete any static combined files
        $staticCachePath = $this->paths->cachePath(false);

        try {
            if (file_exists($staticCachePath)) {
                Folder::delete($staticCachePath);
            }
        } catch (Exception) {
            try {
                //Didn't work, Joomla can't handle paths containing backslash, let's try another way
                Helper::deleteFolder($staticCachePath);
            } catch (Exception) {
            }
        }

        if (file_exists($staticCachePath)) {
            $success = 0;
            $this->logger?->warning('Cleaning the cache: couldn\'t delete the folder {path}', [
                'path' => $staticCachePath,
            ]);
        }

        $staticCacheCleaned = $success;

        // An optimization run's previews are kept in this storage: taken out here and put back once it is cleared, so
        // cleaning the cache in the middle of a run doesn't end it (PreviewOverlayStore).
        $previews = new PreviewOverlayStore($this->cache);
        $livePreviews = [];

        try {
            $livePreviews = $previews->live();

            //Clean all cache generated by Storage
            if ($this->cache instanceof ClearByNamespaceInterface) {
                $success &= (int)$this->cache->clearByNamespace($this->cacheUtils->getGlobalCacheNamespace());
            } elseif ($this->cache instanceof FlushableInterface) {
                $success &= (int)$this->cache->flush();
            }

            if ($this->cache instanceof OptimizableInterface) {
                $this->cache->optimize();
            }

            $previews->restore($livePreviews);
            $livePreviews = [];

            //And page cache
            if ($this->pageCacheStorage instanceof ClearByNamespaceInterface) {
                $success &= (int)$this->pageCacheStorage->clearByNamespace(
                    $this->cacheUtils->getPageCacheNamespace()
                );
            } elseif ($this->cache instanceof FlushableInterface) {
                $success &= (int)$this->pageCacheInvalidator->deleteAllItems();
            }

            if ($this->pageCacheStorage instanceof OptimizableInterface) {
                $this->pageCacheStorage->optimize();
            }

            if ($staticCacheCleaned && !$success) {
                $this->logger?->warning('Cleaning the cache: the cache storage reported items it couldn\'t delete', [
                    'adapter' => $this->configuredAdapter->value,
                ]);
            }
        } catch (Exception $e) {
            $success = false;
            $this->logger?->warning('Cleaning the cache failed: {error}', [
                'error' => $e->getMessage(),
                'exception' => $e,
            ]);

            try {
                // Whatever was cleared before it failed, the previews go back
                $previews->restore($livePreviews);
            } catch (Exception) {
            }
        }

        //If all goes well, also delete the cache's records, and the taggable cache, where sites without MySQL keep them
        //and earlier versions kept them on every site
        if ($success) {
            $this->pageCacheRepository->getRecords()->clear();

            if ($this->taggableCache instanceof ClearByNamespaceInterface) {
                $this->taggableCache->clearByNamespace($this->cacheUtils->getTaggableCacheNamespace());
            } elseif ($this->taggableCache instanceof FlushableInterface) {
                $this->taggableCache->flush();
            }

            if ($this->taggableCache instanceof OptimizableInterface) {
                $this->taggableCache->optimize();
            }
        }

        //Clean third party cache
        $this->cloudflarePurger?->purge();
        $this->cacheUtils->cleanThirdPartyPageCache();

        return (bool)$success;
    }
}
