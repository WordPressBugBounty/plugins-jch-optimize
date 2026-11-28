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
use ReflectionFunction;

use function get_debug_type;
use function is_array;
use function is_object;
use function is_string;

/**
 * Names the callbacks of a filter for the log. A filter's result doesn't say which callback decided it, so all of
 * them are named.
 */
final class HookCallbacks
{
    /**
     * @return list<string>
     */
    public static function names(string $hookName): array
    {
        $names = [];

        foreach ($GLOBALS['wp_filter'][$hookName]->callbacks ?? [] as $callbacks) {
            foreach ($callbacks as $callback) {
                $function = $callback['function'];

                if (is_array($function)) {
                    $class = is_object($function[0]) ? $function[0]::class : (string)$function[0];
                    $names[] = $class . '::' . (string)$function[1];
                } elseif (is_string($function)) {
                    $names[] = $function;
                } elseif ($function instanceof Closure) {
                    $reflection = new ReflectionFunction($function);
                    $names[] = 'Closure in ' . $reflection->getFileName() . ':' . $reflection->getStartLine();
                } else {
                    $names[] = get_debug_type($function);
                }
            }
        }

        return $names;
    }
}
