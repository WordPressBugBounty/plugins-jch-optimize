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

namespace JchOptimize\Core\Model;

use function defined;

defined('_JCH_EXEC') or die('Restricted access');

/**
 * A script on the page, as the Critical JavaScript configure helper lists it, or the error that stopped it listing them
 */
final class CriticalJsHelperRow
{
    /**
     * @param string $displayValue The file or the start of the inline script, or the error
     * @param string|null $type module, async, defer or empty; null for an error
     * @param string|null $value The value the setting saves; null for an error
     * @param string|null $name The setting it is saved to; null for an error
     */
    public function __construct(
        public readonly string $displayValue,
        public readonly ?string $type = null,
        public readonly ?string $value = null,
        public readonly ?string $name = null
    ) {
    }
}
