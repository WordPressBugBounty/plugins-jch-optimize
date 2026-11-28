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

namespace JchOptimize\Core\Admin;

use function defined;

defined('_JCH_EXEC') or die('Restricted access');

/**
 * One of the automatic settings levels, Minimum to Optimum
 */
final class AutoSetting
{
    /**
     * @param int<1, 6> $level The level's column in Icons::autoSettingsArrayMap(), s1 to s6
     */
    public function __construct(
        public readonly string $name,
        public readonly string $icon,
        public readonly int $level
    ) {
    }
}
