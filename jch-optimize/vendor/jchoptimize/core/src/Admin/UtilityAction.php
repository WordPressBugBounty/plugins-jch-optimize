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
 * A utility task run from the dashboard, such as cleaning the cache
 */
final class UtilityAction
{
    /**
     * @param string $action The admin controller task that runs it
     * @param string $name Untranslated
     * @param string $details HTML shown in the button under its icon
     * @param string $script Attributes added to the button's link, such as an onclick handler
     */
    public function __construct(
        public readonly string $action,
        public readonly string $name,
        public readonly string $icon,
        public readonly string $tooltip,
        public readonly string $details = '',
        public readonly bool $proOnly = false,
        public readonly string $script = ''
    ) {
    }
}
