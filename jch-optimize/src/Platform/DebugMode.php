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

namespace JchOptimize\WordPress\Platform;

use Closure;
use JchOptimize\Core\Platform\DebugModeInterface;

use function __;
use function constant;
use function defined;

/**
 * WordPress's debug mode with its errors displayed (WP_DEBUG, with WP_DEBUG_DISPLAY left on, as it is unless
 * wp-config.php turns it off), which prints PHP notices into visitors' pages.
 */
class DebugMode implements DebugModeInterface
{
    private const DEBUG_DISPLAY = 'debug_display';

    /**
     * @param Closure(string): mixed|null $constant Reads a constant, null when it isn't defined (tests replace it)
     */
    public function __construct(private ?Closure $constant = null)
    {
    }

    public function visitorDebugOutput(): array
    {
        $debug = (bool)$this->constant('WP_DEBUG');
        $display = $this->constant('WP_DEBUG_DISPLAY');

        if (!$debug || ($display !== null && !$display)) {
            return [];
        }

        return [
            self::DEBUG_DISPLAY => __(
                'WP_DEBUG is on and its errors are shown in your pages: in wp-config.php, set WP_DEBUG_DISPLAY'
                . ' to false (errors are then only logged), or WP_DEBUG to false.',
                'jch-optimize'
            ),
        ];
    }

    private function constant(string $name): mixed
    {
        if ($this->constant !== null) {
            return ($this->constant)($name);
        }

        return defined($name) ? constant($name) : null;
    }
}
