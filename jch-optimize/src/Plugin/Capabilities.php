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

namespace JchOptimize\WordPress\Plugin;

use function add_filter;
use function current_user_can;
use function get_userdata;
use function is_array;

defined('ABSPATH') || exit;

/**
 * Who may clear the cache without being able to change the settings: users with the jch_clear_page_cache
 * capability. They get the Page Cache page under Tools, Delete Cache in the admin bar's menu and the REST API
 * (Pro). Everything else in the plugin needs manage_options.
 *
 * The capability isn't stored in any role. It is worked out here, the same in both editions: a user has it when a
 * role editor gave it to them or to their role, and otherwise when they can delete other users' pages, which the
 * Editor role and those above it can. Authors and Contributors can delete only their own posts, so they don't.
 */
final class Capabilities
{
    public const CLEAR_PAGE_CACHE = 'jch_clear_page_cache';

    /**
     * What stands in for the capability for users who weren't given it
     */
    public const EDITORS_AND_ABOVE = 'delete_others_pages';

    public static function register(): void
    {
        add_filter('map_meta_cap', [self::class, 'mapMetaCap'], 10, 3);
    }

    /**
     * @param string[] $caps The primitive capabilities WordPress would require
     * @return string[]
     */
    public static function mapMetaCap(array $caps, string $cap, int $userId): array
    {
        if ($cap !== self::CLEAR_PAGE_CACHE) {
            return $caps;
        }

        $user = get_userdata($userId);

        if ($user && is_array($user->allcaps) && !empty($user->allcaps[self::CLEAR_PAGE_CACHE])) {
            return [self::CLEAR_PAGE_CACHE];
        }

        return [self::EDITORS_AND_ABOVE];
    }

    /**
     * Whether the current user may clear the cache: with the capability, or by managing the settings
     */
    public static function currentUserCanClearCache(): bool
    {
        return current_user_can(self::CLEAR_PAGE_CACHE) || current_user_can('manage_options');
    }
}
