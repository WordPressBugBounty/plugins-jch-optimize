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
 * How a run of the expired cache cleaner ended.
 */
enum ExpiredCacheCleanOutcome: string
{
    /** Another run was in progress, so nothing was done. */
    case AlreadyRunning = 'already-running';

    /** The cache storage couldn't record that a run started, so nothing was done. */
    case Unavailable = 'unavailable';

    /** Expired items, and the cached pages that used them, were deleted. */
    case Cleaned = 'cleaned';

    /** The cache was too large to check in the time allowed, so all of it was cleaned. */
    case CacheTooLarge = 'cache-too-large';
}
