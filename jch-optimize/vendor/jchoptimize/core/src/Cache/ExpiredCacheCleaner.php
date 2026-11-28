<?php

/**
 * JCH Optimize - Performs several front-end optimizations for fast downloads
 *
 * @package   jchoptimize/core
 * @author    Samuel Marshall <samuel@jch-optimize.net>
 * @copyright Copyright (c) 2025 Samuel Marshall / JCH Optimize
 * @license   GNU/GPLv3, or later. See LICENSE file
 *
 *  If LICENSE file missing, see <http://www.gnu.org/licenses/>.
 */

namespace JchOptimize\Core\Cache;

use _JchOptimizeVendor\V91\Joomla\Filesystem\File;
use _JchOptimizeVendor\V91\Laminas\Cache\Exception\ExceptionInterface;
use _JchOptimizeVendor\V91\Laminas\Cache\Storage\Adapter\AdapterOptions;
use _JchOptimizeVendor\V91\Laminas\Cache\Storage\IterableInterface;
use _JchOptimizeVendor\V91\Laminas\Cache\Storage\OptimizableInterface;
use _JchOptimizeVendor\V91\Laminas\Cache\Storage\MetadataCapableInterface;
use _JchOptimizeVendor\V91\Laminas\Cache\Storage\StorageInterface;
use _JchOptimizeVendor\V91\Laminas\Cache\Storage\TaggableInterface;
use _JchOptimizeVendor\V91\Psr\Log\LoggerAwareInterface;
use _JchOptimizeVendor\V91\Psr\Log\LoggerAwareTrait;
use Exception;
use InvalidArgumentException;
use JchOptimize\Core\Cloudflare\CloudflareManager;
use JchOptimize\Core\Model\CacheMaintainer;
use JchOptimize\Core\PageCache\PageCacheInvalidator;
use JchOptimize\Core\PageCache\PageCacheKeyFactory;
use JchOptimize\Core\PageCache\PageCacheRepository;
use JchOptimize\Core\Platform\CacheInterface;
use JchOptimize\Core\Platform\PathsInterface;
use JchOptimize\Core\Platform\ProfilerInterface;
use JchOptimize\Core\Settings\HtaccessMode;
use JchOptimize\Core\Settings\SettingsSchema;
use JchOptimize\Core\Settings\SettingsRegistry;
use JchOptimize\Core\Uri\Utils;
use JchOptimize\Core\TypeCast;

use function array_keys;
use function array_unique;
use function array_values;
use function count;
use function defined;
use function filemtime;
use function glob;
use function ini_get;
use function is_array;
use function is_int;
use function is_numeric;
use function microtime;
use function max;
use function min;
use function pathinfo;
use function preg_match;
use function strlen;
use function substr;
use function time;

use const GLOB_NOSORT;
use const INF;
use const JCH_DEBUG;

defined('_JCH_EXEC') or die('Restricted access');

/**
 * Deletes expired items from the cache, with the cached pages that use them. The platforms run it from a scheduled
 * task (a Joomla Scheduler task or console command, a WordPress WP-Cron event), never on page requests, since a run
 * reads every item in the cache.
 */
class ExpiredCacheCleaner implements LoggerAwareInterface
{
    use LoggerAwareTrait;

    /**
     * @var string
     */
    public const FLAG = '__CLEAR_EXPIRED_BY_FACTOR_RUNNING__';

    /**
     * How many seconds a run may spend reading the cache, unless the caller gives a time limit.
     */
    public const DEFAULT_TIME_LIMIT = 60.0;

    /**
     * Static css/js files newer than this many seconds are never swept by
     * cleanUnreferencedStaticArtifacts(), even if its reachability snapshot doesn't yet
     * show them as referenced. This closes the window between taking that snapshot and
     * deleting files against it: a file written by a concurrent request (and possibly
     * already embedded in an HTML response) won't have been seen by the snapshot yet,
     * but is too new to be mistaken for an orphan.
     */
    private const ARTIFACT_GRACE_PERIOD = 300;

    /**
     * A run that was cut short (a fatal error, or the time limit) never removes its flag.
     * The flag holds the time the run started, and is ignored after this many seconds, so
     * page caching isn't left disabled for the whole page cache lifetime.
     */
    private const FLAG_TIMEOUT = 300;

    /**
     * Holds the time the last run that deleted assets ended. A page that was rendering
     * during that run may link to an asset it deleted, so the page isn't cached.
     */
    private const ASSETS_DELETED = '__CLEAR_EXPIRED_BY_FACTOR_ASSETS_DELETED__';

    private float $deadline = INF;

    private bool $assetsDeleted = false;

    private int $pagesDeleted = 0;

    private int $itemsDeleted = 0;

    private bool $keepFiles = false;

    private int $itemsKept = 0;

    /**
     * @param StorageInterface<AdapterOptions> $storage
     * @param StorageInterface<AdapterOptions>&TaggableInterface&IterableInterface<array-key, string> $taggableCache
     */
    public function __construct(
        private SettingsRegistry $params,
        private ProfilerInterface $profiler,
        private PageCacheRepository $pageCacheRepository,
        private PageCacheKeyFactory $pageCacheKeyFactory,
        private PageCacheInvalidator $pageCacheInvalidator,
        private StorageInterface $storage,
        private StorageInterface&TaggableInterface&IterableInterface $taggableCache,
        private PathsInterface $paths,
        private CacheInterface $cacheUtilities,
        private ?CloudflareManager $cloudflarePurger = null,
        private ?CacheMaintainer $cacheMaintainer = null,
    ) {
    }

    /**
     * Deletes the expired items. Whether and how often it runs is the platform's scheduled job's business: Joomla's
     * scheduled task or CRON job, WordPress's Delete expired cache frequency.
     *
     * A run reads every item in the cache. When the cache is too large to read in $timeLimit seconds (or a third of
     * PHP's time limit, if that is shorter), the run would be ended by the time limit before deleting anything, and
     * the next run would fail the same way, so the whole cache is cleaned instead. Page caching is off while a run
     * reads the cache, so the limit is also kept well inside the time after which a run's flag is ignored.
     *
     * With $keepFiles, only expired cached pages are deleted: expired optimized files are kept, and a cache too large
     * to read in time isn't cleaned. The platform asks for this when it can't purge another page cache that may still
     * serve pages linking to those files, such as LiteSpeed's from the command line, where there is no response to
     * send its purge header with. A later run that can purge it deletes them.
     *
     * @throws Exception
     * @throws ExceptionInterface
     */
    public function run(float $timeLimit = self::DEFAULT_TIME_LIMIT, bool $keepFiles = false): ExpiredCacheCleanResult
    {
        $this->keepFiles = $keepFiles;

        return $this->clearExpired($timeLimit);
    }

    /**
     * @return non-empty-string
     */
    public static function getFlagId(): string
    {
        return md5(self::FLAG);
    }

    /**
     * Page caching is disabled while a run is in progress
     *
     * @param StorageInterface<AdapterOptions> $pageCacheStorage
     * @throws ExceptionInterface
     */
    public static function isRunning(StorageInterface $pageCacheStorage): bool
    {
        $started = $pageCacheStorage->getItem(self::getFlagId());

        // Flags written before the start time was stored hold the FLAG string
        return is_int($started) && time() - $started < self::FLAG_TIMEOUT;
    }

    /**
     * @return non-empty-string
     */
    public static function getAssetsDeletedId(): string
    {
        return md5(self::ASSETS_DELETED);
    }

    /**
     * Whether a run that deleted assets ended at or after this time, e.g. the time a request started
     *
     * @param StorageInterface<AdapterOptions> $pageCacheStorage
     * @throws ExceptionInterface
     */
    public static function deletedAssetsSince(StorageInterface $pageCacheStorage, float $time): bool
    {
        $ended = $pageCacheStorage->getItem(self::getAssetsDeletedId());

        return is_numeric($ended) && (float)$ended >= $time;
    }

    /**
     * @throws ExceptionInterface
     */
    private function clearExpired(float $timeLimit): ExpiredCacheCleanResult
    {
        !JCH_DEBUG ?: $this->profiler->start('ClearExpired');

        try {
            //If already running in another process, abort
            if (self::isRunning($this->pageCacheRepository->getStorage())) {
                $this->logger?->info('Deleting expired cache skipped: another run is in progress');

                return new ExpiredCacheCleanResult(ExpiredCacheCleanOutcome::AlreadyRunning);
            } else {
                //else set flag to disable page caching while running to prevent
                //errors with race conditions
                $this->pageCacheRepository->getStorage()->setItem(self::getFlagId(), time());
            }
        } catch (ExceptionInterface $e) {
            //just return if this didn't work. We'll try again next time
            $this->logger?->warning('Deleting expired cache skipped: couldn\'t set the running flag: {error}', [
                'error' => $e->getMessage(),
                'exception' => $e,
            ]);

            return new ExpiredCacheCleanResult(ExpiredCacheCleanOutcome::Unavailable);
        }

        $this->assetsDeleted = false;
        $this->pagesDeleted = 0;
        $this->itemsDeleted = 0;
        $this->itemsKept = 0;
        $this->deadline = microtime(true) + $this->getScanTimeLimit($timeLimit);

        try {
            $complete = $this->clearExpiredItems();
        } finally {
            try {
                //Recorded before the flag is removed, so no request rendering during the run can be cached
                if ($this->assetsDeleted) {
                    $this->pageCacheRepository->getStorage()->setItem(self::getAssetsDeletedId(), microtime(true));
                }
            } finally {
                //remove flag, even when the run failed
                $this->pageCacheRepository->getStorage()->removeItem(self::getFlagId());
            }
        }

        if ($this->storage instanceof OptimizableInterface) {
            $this->storage->optimize();
        }

        $s = $this->pageCacheRepository->getStorage();
        if ($s instanceof OptimizableInterface) {
            $s->optimize();
        }

        if ($this->taggableCache instanceof OptimizableInterface) {
            $this->taggableCache->optimize();
        }

        $result = new ExpiredCacheCleanResult(
            $complete ? ExpiredCacheCleanOutcome::Cleaned : ExpiredCacheCleanOutcome::CacheTooLarge,
            $this->pagesDeleted,
            $this->itemsDeleted,
            $this->itemsKept
        );

        $this->logger?->info('Deleted expired cache: {pages} cached pages and {items} cache items', [
            'outcome' => $result->outcome->value,
            'pages' => $result->pagesDeleted,
            'items' => $result->itemsDeleted,
            'kept' => $result->itemsKept,
        ]);

        return $result;
    }

    /**
     * @return bool False when the cache was too large to scan in time, so all of it was cleaned
     * @throws ExceptionInterface
     * @phpstan-impure
     */
    private function clearExpiredItems(): bool
    {
        $ttl = $this->storage->getOptions()->getTtl();
        $pageCacheTtl = $this->pageCacheRepository->getStorage()->getOptions()->getTtl();
        $time = time();
        $itemDeletedFlag = false;
        $expiredPageUrls = [];
        /** @var array<string, list<non-empty-string>> $pageCacheIdsByUrl */
        $pageCacheIdsByUrl = [];
        /** @var list<array{non-empty-string, list<string>}> $expiredAssets */
        $expiredAssets = [];

        foreach ($this->taggableCache as $item) {
            //Without every item, it isn't known which pages link to an expired asset
            if ($this->timeIsUp()) {
                //Cleaning the whole cache deletes the files too. The expired pages seen so far are deleted.
                if ($this->keepFiles) {
                    break;
                }

                $this->cleanCacheTooLargeToScan();
                !JCH_DEBUG ?: $this->profiler->stop('ClearExpired', true);

                return false;
            }

            if ($item === '') {
                continue;
            }

            $metaData = $this->taggableCache instanceof MetadataCapableInterface
                ? $this->taggableCache->getMetadata($item)
                : null;

            if (!isset($metaData->lastModifiedTime)) {
                continue;
            }

            $mtime = TypeCast::toInt($metaData->lastModifiedTime);

            //Canonical content rows are tagged with the current page URL the same as
            //any other cache entry (see CacheManager::loadCache()/storeCriticalCssOutput()),
            //so they fall through to the same multi-referrer-safe tag-based expiry below
            //rather than being purged purely by age regardless of what still references them.
            $tags = TypeCast::toStringList($this->taggableCache->getTags($item));

            if (empty($tags)) {
                continue;
            }

            if ($tags[0] == 'pagecache') {
                $deleted = false;

                if ($mtime && $time > $mtime + (int)$pageCacheTtl) {
                    $deleted = $this->pageCacheInvalidator->deleteItemById($item);

                    if ($deleted) {
                        $this->pagesDeleted++;
                    }

                    if (isset($tags[1])) {
                        $expiredPageUrls[] = $tags[1];
                    }
                }

                //Pages still cached, so they're deleted with any expired asset they link to
                if (!$deleted && isset($tags[1])) {
                    $pageCacheIdsByUrl[$tags[1]][] = $item;
                }

                continue;
            }

            //Assets are deleted after every page has been seen, so all pages linking to them are known
            if ($mtime && $time > $mtime + (int)$ttl) {
                if ($this->keepFiles) {
                    $this->itemsKept++;
                } else {
                    $expiredAssets[] = [$item, $tags];
                }
            }
        }

        foreach ($expiredAssets as [$item, $tags]) {
            //Each asset is deleted with its pages, so the rest can wait for the next run
            if ($this->timeIsUp()) {
                break;
            }

            $allRelatedPageCachesSuccessfullyProcessed = true; // Initialize flag

            foreach ($tags as $pageCacheUrl) {
                //A page is cached under a different id for each device, and for each set of settings
                //and platform key parts it was cached with, so the ids the current request would use
                //aren't enough: every page cached for the URL links to the asset.
                $cachedPageIds = $pageCacheIdsByUrl[$pageCacheUrl] ?? [];
                $pageCacheIds = $cachedPageIds;

                try {
                    $pageCacheIds[] = $this->pageCacheKeyFactory->create(Utils::uriFor($pageCacheUrl));
                } catch (InvalidArgumentException) {
                    //Pages aren't cached under a URL the page cache key rejects (e.g. an invalid
                    //Host header). Throwing here would stop every run at this item, leaving it
                    //and everything after it in the cache.
                    if ($pageCacheIds === []) {
                        continue;
                    }
                }

                foreach (array_unique($pageCacheIds) as $pageCacheId) {
                    if (!$this->pageCacheInvalidator->deleteItemById($pageCacheId)) {
                        $allRelatedPageCachesSuccessfullyProcessed = false;
                        $this->logger?->warning(
                            "ExpiredCacheCleaner: Failed to delete page cache '$pageCacheUrl'
                                 when processing asset '$item'. Asset will not be deleted in this run."
                        );
                        break 2; // Break from iterating this asset's tags
                    }
                }

                //Only the pages the scan found were cached are counted
                $this->pagesDeleted += count(array_unique($cachedPageIds));
                unset($pageCacheIdsByUrl[$pageCacheUrl]);
                // The page at Cloudflare still links to the asset that is about to be deleted
                $expiredPageUrls[] = $pageCacheUrl;
            }

            if ($allRelatedPageCachesSuccessfullyProcessed) {
                $this->assetsDeleted = true;
                $this->storage->removeItem($item);
                $deleteTag = !$this->storage->hasItem($item);

                if ($deleteTag) {
                    $this->taggableCache->removeItem($item);
                    $itemDeletedFlag = true; // Set if item and its related files are successfully deleted
                    $this->itemsDeleted++;
                }
            }
        }

        // Only the expired pages; purging with no URLs would purge the whole zone
        if ($expiredPageUrls !== []) {
            $this->cloudflarePurger?->purge(array_values(array_unique($expiredPageUrls)));
        }

        if ($itemDeletedFlag) {
            //Finally attempt to clean any third party page cache
            $this->cacheUtilities->cleanThirdPartyPageCache();

            $this->cleanUnreferencedStaticArtifacts();
        }

        !JCH_DEBUG ?: $this->profiler->stop('ClearExpired', true);

        return true;
    }

    private function cleanUnreferencedStaticArtifacts(): void
    {
        if ($this->params->getEnum(SettingsSchema::htaccessMode()) !== HtaccessMode::StaticFiles) {
            return;
        }

        $cutoff = time();
        $referencedArtifacts = [];

        foreach ($this->taggableCache as $item) {
            //Files missing from an incomplete snapshot would be deleted while still in use
            if ($this->timeIsUp()) {
                return;
            }

            if ($item === '') {
                continue;
            }

            //The real payload lives in $storage; $taggableCache only ever holds the
            //tag-bookkeeping placeholder written by CacheManager::tagStorage().
            $value = $this->storage->getItem($item);
            CallbackCache::collectContentReferences($value, $referencedArtifacts);
        }

        foreach (array_keys($referencedArtifacts) as $reference) {
            if (CallbackCache::isCanonicalKey($reference)) {
                $referencedArtifacts[substr($reference, strlen(CallbackCache::CANONICAL_PREFIX))] = true;
            }
        }

        $cachePath = $this->paths->cachePath(false);

        foreach (['css', 'js'] as $type) {
            $files = glob($cachePath . '/' . $type . '/*.' . $type, GLOB_NOSORT);

            if ($files === false) {
                continue;
            }

            foreach ($files as $file) {
                $artifactId = pathinfo($file, PATHINFO_FILENAME);

                if (!preg_match('/^[a-f0-9]{64}$/', $artifactId) || isset($referencedArtifacts[$artifactId])) {
                    continue;
                }

                $mtime = filemtime($file);

                if ($mtime !== false && $mtime < $cutoff - self::ARTIFACT_GRACE_PERIOD) {
                    try {
                        File::delete($file);
                    } catch (Exception $e) {
                        $this->logger?->warning(
                            "ExpiredCacheCleaner: Failed to delete unreferenced artifact '$file': " . $e->getMessage()
                        );
                    }
                }
            }
        }
    }

    private function getScanTimeLimit(float $timeLimit): float
    {
        $timeLimit = min(max(0.0, $timeLimit), self::FLAG_TIMEOUT / 2);
        $maxExecutionTime = (int)ini_get('max_execution_time');

        if ($maxExecutionTime > 0) {
            return min($timeLimit, $maxExecutionTime / 3);
        }

        return $timeLimit;
    }

    private function timeIsUp(): bool
    {
        return microtime(true) > $this->deadline;
    }

    /**
     * @throws ExceptionInterface
     */
    private function cleanCacheTooLargeToScan(): void
    {
        if ($this->cacheMaintainer === null) {
            return;
        }

        $this->logger?->warning(
            'ExpiredCacheCleaner: The cache was too large to check for expired items in time, so it was cleaned.'
        );

        //Pages rendering now may link to deleted assets
        $this->assetsDeleted = true;
        $this->cacheMaintainer->cleanCache();
    }
}
