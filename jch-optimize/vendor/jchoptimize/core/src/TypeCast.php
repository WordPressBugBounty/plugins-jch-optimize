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

use Stringable;

use function defined;
use function is_array;
use function is_scalar;

defined('_JCH_EXEC') or die('Restricted access');

/**
 * Converts untyped values (settings, request input, decoded JSON, cached data) the way a cast would, except that a
 * value a cast can't convert meaningfully, such as an array or an object, gives the default
 */
final class TypeCast
{
    public static function toString(mixed $value, string $default = ''): string
    {
        return is_scalar($value) || $value instanceof Stringable ? (string)$value : $default;
    }

    public static function toInt(mixed $value, int $default = 0): int
    {
        return is_scalar($value) ? (int)$value : $default;
    }

    /**
     * The scalar values of an array as strings, or an empty list for anything else
     *
     * @return list<string>
     */
    public static function toStringList(mixed $value): array
    {
        $list = [];

        foreach (is_array($value) ? $value : [] as $item) {
            if (is_scalar($item)) {
                $list[] = (string)$item;
            }
        }

        return $list;
    }
}
