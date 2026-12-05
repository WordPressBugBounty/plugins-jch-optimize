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
 * What part of the cache takes on disk
 */
final class CacheSize
{
    public function __construct(
        public readonly int $bytes,
        public readonly int $files
    ) {
    }
}
