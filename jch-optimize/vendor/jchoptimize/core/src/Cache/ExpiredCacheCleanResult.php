<?php

/**
 * JCH Optimize - Performs several front-end optimizations for fast downloads
 *
 * @package   jchoptimize/core
 * @author    Samuel Marshall <samuel@jch-optimize.net>
 * @copyright Copyright (c) 2026 Samuel Marshall / JCH Optimize
 * @license   GNU/GPLv3, or later. See LICENSE file
 *
 *  If LICENSE file missing, see <http://www.gnu.org/licenses/>.
 */

namespace JchOptimize\Core\Cache;

use function defined;

defined('_JCH_EXEC') or die('Restricted access');

/**
 * The outcome of one run of the expired cache cleaner.
 */
final class ExpiredCacheCleanResult
{
    /**
     * @param int $pagesDeleted Cached pages deleted because they expired or used an expired item.
     * @param int $itemsDeleted Expired optimized files and other cache items deleted.
     * @param int $itemsKept Expired cache items kept because the run was asked to keep the files.
     */
    public function __construct(
        public readonly ExpiredCacheCleanOutcome $outcome,
        public readonly int $pagesDeleted = 0,
        public readonly int $itemsDeleted = 0,
        public readonly int $itemsKept = 0,
    ) {
    }
}
