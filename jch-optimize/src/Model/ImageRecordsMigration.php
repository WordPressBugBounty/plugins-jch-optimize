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

use JchOptimize\Core\Admin\OptimizedImages\OptimizedImages;

use function time;
use function wp_next_scheduled;
use function wp_schedule_single_event;

/**
 * Moves the records of optimized images into the store they are kept in (core's OptimizedImages::migrate()) through
 * WP-Cron, a batch at a time, until none are left. Admin pages used to do all of it in their own request, which on a
 * site with hundreds of thousands of images ran past PHP's time limit on every admin page, and never finished.
 *
 * Admin pages only schedule it. Each run works for up to RUN_SECONDS (less when PHP's time limit comes first) and
 * schedules the next while records are left, so WP-Cron runs it again on its next spawn. Requests that read the records
 * still help for a moment (core), which finishes the migration where WP-Cron doesn't run.
 *
 * WP-CLI can run the event too: wp cron event run jch_optimize_migrate_image_records
 */
class ImageRecordsMigration
{
    public const CRON_HOOK = 'jch_optimize_migrate_image_records';

    /** A WP-Cron request does nothing else, so a run can take longer than OptimizedImages::MIGRATE_SECONDS. */
    private const RUN_SECONDS = 60.0;

    public function __construct(private OptimizedImages $optimizedImages)
    {
    }

    /**
     * Schedules a run now when records are left to move and none is scheduled.
     */
    public function schedule(): void
    {
        if ($this->optimizedImages->isMigrating() && wp_next_scheduled(self::CRON_HOOK) === false) {
            wp_schedule_single_event(time(), self::CRON_HOOK);
        }
    }

    public function run(): void
    {
        $this->optimizedImages->migrate(self::RUN_SECONDS);
        // WP-Cron removed this event before running it, so the next is scheduled anew.
        $this->schedule();
    }

    public function clearSchedule(): void
    {
        CronSchedule::clear(self::CRON_HOOK);
    }
}
