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

namespace JchOptimize\Core\Laminas;

use _JchOptimizeVendor\V91\Joomla\Filesystem\File;
use _JchOptimizeVendor\V91\Laminas\Cache\Exception\ExceptionInterface;
use _JchOptimizeVendor\V91\Laminas\Cache\Storage\IterableInterface;
use _JchOptimizeVendor\V91\Laminas\Cache\Storage\OptimizableInterface;
use _JchOptimizeVendor\V91\Laminas\Cache\Storage\StorageInterface;
use _JchOptimizeVendor\V91\Laminas\Cache\Storage\TaggableInterface;
use _JchOptimizeVendor\V91\Psr\Log\LoggerAwareInterface;
use _JchOptimizeVendor\V91\Psr\Log\LoggerAwareTrait;
use Exception;
use JchOptimize\Core\Cache\CallbackCache;
use JchOptimize\Core\Cloudflare\CloudflareManager;
use JchOptimize\Core\PageCache\PageCache;
use JchOptimize\Core\Platform\CacheInterface;
use JchOptimize\Core\Platform\PathsInterface;
use JchOptimize\Core\Platform\ProfilerInterface;
use JchOptimize\Core\Settings\Settings;
use JchOptimize\Core\Settings\HtaccessMode;
use JchOptimize\Core\Settings\SettingsSchema;
use JchOptimize\Core\Settings\SettingsRegistry;
use JchOptimize\Core\Uri\Utils;

use function array_keys;
use function array_unique;
use function array_values;
use function defined;
use function filemtime;
use function glob;
use function is_array;
use function is_object;
use function pathinfo;
use function preg_match;
use function random_int;
use function strlen;
use function substr;
use function time;

use const GLOB_NOSORT;
use const JCH_DEBUG;

defined('_JCH_EXEC') or die('Restricted access');

class ClearExpiredByFactor implements LoggerAwareInterface
{
    use LoggerAwareTrait;

    /**
     * @var string
     */
    public const FLAG = '__CLEAR_EXPIRED_BY_FACTOR_RUNNING__';

    /**
     * Static css/js files newer than this many seconds are never swept by
     * cleanUnreferencedStaticArtifacts(), even if its reachability snapshot doesn't yet
     * show them as referenced. This closes the window between taking that snapshot and
     * deleting files against it: a file written by a concurrent request (and possibly
     * already embedded in an HTML response) won't have been seen by the snapshot yet,
     * but is too new to be mistaken for an orphan.
     */
    private const ARTIFACT_GRACE_PERIOD = 300;

    private int $factor = 10;

    public function __construct(
        private SettingsRegistry $params,
        private ProfilerInterface $profiler,
        private PageCache $pageCache,
        private StorageInterface $storage,
        /**
         * @var TaggableInterface&IterableInterface&StorageInterface
         */
        private TaggableInterface $taggableCache,
        private PathsInterface $paths,
        private CacheInterface $cacheUtilities,
        private ?CloudflareManager $cloudflarePurger = null,
    ) {
    }

    /**
     * @throws Exception
     * @throws ExceptionInterface
     */
    public function clearExpiredByFactor(): void
    {
        if ($this->params->isEnabled(Settings::DELETE_EXPIRY) && random_int(1, $this->factor) === 1) {
            $this->clearExpired();
        }
    }

    public static function getFlagId(): string
    {
        return md5(self::FLAG);
    }

    /**
     * @throws ExceptionInterface
     */
    private function clearExpired(): void
    {
        !JCH_DEBUG ?: $this->profiler->start('ClearExpired');

        try {
            //If plugin already running in another instance, abort
            if ($this->pageCache->getStorage()->hasItem(self::getFlagId())) {
                return;
            } else {
                //else set flag to disable page caching while running to prevent
                //errors with race conditions
                $this->pageCache->getStorage()->setItem(self::getFlagId(), self::FLAG);
            }
        } catch (ExceptionInterface) {
            //just return if this didn't work. We'll try again next time
            return;
        }

        $ttl = $this->storage->getOptions()->getTtl();
        $pageCacheTtl = $this->pageCache->getStorage()->getOptions()->getTtl();
        $time = time();
        $itemDeletedFlag = false;
        $expiredPageUrls = [];

        foreach ($this->taggableCache as $item) {
            $metaData = $this->taggableCache->getMetadata($item);

            if (
                is_object($metaData)
                && property_exists($metaData, 'lastModifiedTime')
            ) {
                $mtime = (int)$metaData->lastModifiedTime;
            } elseif (is_array($metaData) && isset($metaData['mtime'])) {
                $mtime = (int)$metaData['mtime'];
            } else {
                continue;
            }

            //Canonical content rows are tagged with the current page URL the same as
            //any other cache entry (see CacheManager::loadCache()/storeCriticalCssOutput()),
            //so they fall through to the same multi-referrer-safe tag-based expiry below
            //rather than being purged purely by age regardless of what still references them.
            $tags = $this->taggableCache->getTags($item);

            if (!is_array($tags) || empty($tags)) {
                continue;
            }

            if ($tags[0] == 'pagecache') {
                if ($mtime && $time > $mtime + (int)$pageCacheTtl) {
                    $this->pageCache->deleteItemById($item);

                    if (isset($tags[1])) {
                        $expiredPageUrls[] = $tags[1];
                    }
                }

                continue;
            }

            if ($mtime && $time > $mtime + (int)$ttl) {
                $allRelatedPageCachesSuccessfullyProcessed = true; // Initialize flag

                foreach ($tags as $pageCacheUrl) {
                    $pageCacheId = $this->pageCache->getPageCacheId(Utils::uriFor($pageCacheUrl));

                    if ($this->pageCache->deleteItemById($pageCacheId)) {
                        // The page at Cloudflare still links to the asset that is about to be deleted
                        $expiredPageUrls[] = $pageCacheUrl;
                    } else {
                        $allRelatedPageCachesSuccessfullyProcessed = false;
                        $this->logger?->warning(
                            "ClearExpiredByFactor: Failed to delete page cache '$pageCacheUrl'
                                 when processing asset '$item'. Asset will not be deleted in this run."
                        );
                        break; // Break from this inner loop (iterating tags)
                    }
                }

                if ($allRelatedPageCachesSuccessfullyProcessed) {
                    $this->storage->removeItem($item);
                    $deleteTag = !$this->storage->hasItem($item);

                    if ($deleteTag) {
                        $this->taggableCache->removeItem($item);
                        $itemDeletedFlag = true; // Set if item and its related files are successfully deleted
                    }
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

        //remove flag
        $this->pageCache->getStorage()->removeItem(self::getFlagId());

        if ($this->storage instanceof OptimizableInterface) {
            $this->storage->optimize();
        }

        $s = $this->pageCache->getStorage();
        if ($s instanceof OptimizableInterface) {
            $s->optimize();
        }

        if ($this->taggableCache instanceof OptimizableInterface) {
            $this->taggableCache->optimize();
        }
    }

    private function cleanUnreferencedStaticArtifacts(): void
    {
        if ($this->params->getEnum(SettingsSchema::htaccessMode()) !== HtaccessMode::StaticFiles) {
            return;
        }

        $cutoff = time();
        $referencedArtifacts = [];

        foreach ($this->taggableCache as $item) {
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
                    File::delete($file);
                }
            }
        }
    }
}
