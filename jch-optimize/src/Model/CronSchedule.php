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

use function wp_cache_delete;
use function wp_unschedule_hook;

/**
 * Removing the plugin's own WP-Cron events.
 *
 * Each job used to loop, unscheduling the hook's next event until wp_next_scheduled() found none. That loop never
 * ended when WP-Cron, running the event in another process, had already taken it off the list: this request still
 * had the event in its own copy of the cron option, removing it changed nothing in the database, WordPress reported
 * the list as not saved and left its copy as it was. Two settings saves a moment apart (the dashboard's switches)
 * hung the second request until PHP's time limit.
 */
final class CronSchedule
{
    /**
     * Unschedules every event of the hook, in one call. When WordPress can't save the list, this request's copy of
     * it is read again from the database, so what is scheduled next is decided from what is really there.
     */
    public static function clear(string $hook): void
    {
        if (wp_unschedule_hook($hook) !== false) {
            return;
        }

        wp_cache_delete('alloptions', 'options');
        wp_cache_delete('cron', 'options');
        wp_unschedule_hook($hook);
    }
}
