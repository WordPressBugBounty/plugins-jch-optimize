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

namespace JchOptimize\WordPress\Controller;

use _JchOptimizeVendor\V91\Joomla\Input\Input;
use JchOptimize\Core\Cache\ExpiredCacheCleanOutcome;
use JchOptimize\Core\Mvc\Controller;
use JchOptimize\WordPress\Log\WordpressNoticeLogger;
use JchOptimize\WordPress\Model\ExpiredCache;

use function __;
use function admin_url;
use function check_admin_referer;
use function sprintf;
use function wp_safe_redirect;

/**
 * Utility Tasks' Delete expired cache: the run WP-Cron makes as often as the Delete expired cache setting says, now.
 * Unlike Clean Cache, the pages and files still current are kept, so visitors keep getting cached pages.
 */
class DeleteExpiredCache extends Controller
{
    use AuthorizesAdminRequestsTrait;

    public function __construct(private ExpiredCache $expiredCache, ?Input $input = null)
    {
        parent::__construct($input);
    }

    public function execute(): bool
    {
        $this->authorizeManageOptions();
        check_admin_referer('deleteexpiredcache');
        /** @var WordpressNoticeLogger $logger */
        $logger = $this->logger;
        $result = $this->expiredCache->run();

        match ($result?->outcome) {
            ExpiredCacheCleanOutcome::Cleaned => $logger->success(sprintf(
                /* translators: 1: number of cached pages, 2: number of other cache items */
                __('Expired cache deleted: %1$d cached pages and %2$d other items.', 'jch-optimize'),
                $result->pagesDeleted,
                $result->itemsDeleted
            )),
            ExpiredCacheCleanOutcome::CacheTooLarge => $logger->success(
                __('The cache was too large to check in the time allowed, so all of it was deleted.', 'jch-optimize')
            ),
            ExpiredCacheCleanOutcome::AlreadyRunning => $logger->warning(
                __('Expired cache is already being deleted. Try again in a few minutes.', 'jch-optimize')
            ),
            default => $logger->error(__('Expired cache couldn\'t be deleted: the cache storage couldn\'t be reached.', 'jch-optimize')),
        };

        wp_safe_redirect(admin_url('options-general.php?page=jch_optimize'));

        return $result !== null && $result->outcome !== ExpiredCacheCleanOutcome::Unavailable;
    }
}
