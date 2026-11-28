<?php

/**
 * JCH Optimize - Performs several front-end optimizations for fast downloads
 *
 * @package   jchoptimize/wordpress-platform
 * @author    Samuel Marshall <samuel@jch-optimize.net>
 * @copyright Copyright (c) 2022 Samuel Marshall / JCH Optimize
 * @license   GNU/GPLv3, or later. See LICENSE file
 *
 * If LICENSE file missing, see <http://www.gnu.org/licenses/>.
 */

namespace JchOptimize\WordPress\Platform;

use _JchOptimizeVendor\V91\Psr\Log\LoggerAwareInterface;
use _JchOptimizeVendor\V91\Psr\Log\LoggerAwareTrait;
use JchOptimize\Core\Platform\HooksInterface;
use SplObjectStorage;

use function apply_filters;
use function do_action;

class Hooks implements HooksInterface, LoggerAwareInterface
{
    use LoggerAwareTrait;

    /**
     * @inheritDoc
     */
    public function onPageCacheSetCaching(): bool
    {
        if (apply_filters('jch_optimize_page_cache_set_caching', true)) {
            return true;
        }

        // The filter's result doesn't say which callback returned false, so they're all named for the page cache's
        // own log entry
        $this->logger?->debug(
            'Plugins that can switch off the page cache with jch_optimize_page_cache_set_caching: {listeners}',
            ['listeners' => HookCallbacks::names('jch_optimize_page_cache_set_caching')]
        );

        return false;
    }

    /**
     * @inheritDoc
     */
    public function onPageCacheGetKey(array $parts): array
    {
        return apply_filters('jch_optimize_get_page_cache_id', $parts);
    }

    /**
     * @inheritDoc
     */
    public function onUserPostForm(): void
    {
        do_action('jch_optimize_user_post_form');
    }

    /**
     * @inheritDoc
     */
    public function onUserPostFormDeleteCookie(): void
    {
        do_action('jch_optimize_user_post_form_delete_cookie');
    }

    /**
     * @inheritDoc
     */
    public function onHttp2GetPreloads(SplObjectStorage $preloads): mixed
    {
        return apply_filters('jch_optimize_get_http2_preloads', $preloads);
    }
}
