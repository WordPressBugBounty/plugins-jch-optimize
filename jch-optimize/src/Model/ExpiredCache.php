<?php

/**
 * JCH Optimize - Performs several front-end optimizations for fast downloads
 *
 * @package   jchoptimize/wordpress-platform
 * @author    Samuel Marshall <samuel@jch-optimize.net>
 * @copyright Copyright (c) 2026 Samuel Marshall / JCH Optimize
 * @license   GNU/GPLv3, or later. See LICENSE file
 *
 * If LICENSE file missing, see <http://www.gnu.org/licenses/>.
 */

namespace JchOptimize\WordPress\Model;

use _JchOptimizeVendor\V91\Psr\Log\LoggerInterface;
use JchOptimize\Core\Cache\ExpiredCacheCleaner;
use JchOptimize\Core\Cache\ExpiredCacheCleanResult;
use JchOptimize\Core\Model\CacheMaintainer;
use JchOptimize\Core\Settings\ExpiredCacheFrequency;
use JchOptimize\Core\Settings\SettingsRegistry;
use JchOptimize\Core\Settings\SettingsSchema;

use function time;
use function wp_get_schedule;
use function wp_get_schedules;
use function wp_next_scheduled;
use function wp_schedule_event;

use const DAY_IN_SECONDS;
use const PHP_SAPI;

/**
 * Deletes expired cache through WP-Cron, as often as the Delete expired cache setting says, in both editions. Page
 * requests used to do it, which made the request that ran it slow, since a run reads every item in the cache.
 *
 * WP-CLI can run the event too: wp cron event run jch_optimize_clear_expired
 */
class ExpiredCache
{
    public const CRON_HOOK = 'jch_optimize_clear_expired';

    public function __construct(
        private SettingsRegistry $params,
        private ExpiredCacheCleaner $cleaner,
        private CacheMaintainer $cacheMaintainer,
        private LoggerInterface $logger
    ) {
    }

    /**
     * Returns null when the run couldn't reach the site's cache
     */
    public function run(): ?ExpiredCacheCleanResult
    {
        // From the command line, storage like APCu falls back to the filesystem, which isn't the site's cache
        if (PHP_SAPI === 'cli' && $this->cacheMaintainer->isUsingFallbackStorage()) {
            $this->logger->warning(
                'Expired cache wasn\'t deleted: the cache storage can\'t be reached from the command line'
            );

            return null;
        }

        return $this->cleaner->run();
    }

    /**
     * Schedules the job at the Delete expired cache frequency, or removes it when that is Disabled. Pass the settings
     * just saved, since the container's are those the request started with. A job already scheduled at that frequency
     * is left alone, so saving the settings doesn't postpone its next run.
     */
    public function reSchedule(?SettingsRegistry $params = null): void
    {
        $frequency = ($params ?? $this->params)->getEnum(SettingsSchema::expiredCacheFrequency());

        if ($frequency === ExpiredCacheFrequency::Disabled) {
            $this->clearSchedule();

            return;
        }

        if (wp_next_scheduled(self::CRON_HOOK) && wp_get_schedule(self::CRON_HOOK) === $frequency->value) {
            return;
        }

        $this->clearSchedule();
        // The first run is one interval away, since a new cache has nothing expired yet
        $interval = wp_get_schedules()[$frequency->value]['interval'] ?? DAY_IN_SECONDS;
        wp_schedule_event(time() + (int)$interval, $frequency->value, self::CRON_HOOK);
    }

    public function clearSchedule(): void
    {
        CronSchedule::clear(self::CRON_HOOK);
    }
}
