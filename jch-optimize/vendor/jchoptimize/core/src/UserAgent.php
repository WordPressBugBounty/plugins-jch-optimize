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

namespace JchOptimize\Core;

use function defined;

defined('_JCH_EXEC') or die('Restricted access');

/**
 * The browser and operating system a user agent string names, as the platform detects them
 */
final class UserAgent
{
    /**
     * @param string $browser Such as Chrome or Firefox, or Unknown
     * @param string $os Such as Windows or iOS, or Unknown
     */
    public function __construct(
        public readonly string $browser = 'Unknown',
        public readonly string $browserVersion = 'Unknown',
        public readonly string $os = 'Unknown'
    ) {
    }
}
