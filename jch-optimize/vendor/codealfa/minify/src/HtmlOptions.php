<?php

declare(strict_types=1);

/**
 * @package   codealfa/minify
 * @author    Samuel Marshall <sdmarshall73@gmail.com>
 * @copyright Copyright (c) 2026 Samuel Marshall
 * @license   GNU/GPLv3, or later. See LICENSE file
 *
 * If LICENSE file missing, see <http://www.gnu.org/licenses/>.
 */

namespace CodeAlfa\Minify;

use Closure;
use InvalidArgumentException;

final class HtmlOptions
{
    public function __construct(public readonly bool $isXhtml = \false, public readonly bool $isHtml5 = \false, public readonly int $minifyLevel = 0, public readonly ?Closure $cssMinifier = null, public readonly ?Closure $jsMinifier = null, public readonly ?Closure $jsonMinifier = null)
    {
    }
    public static function fromArray(array $options): self
    {
        return new self(isXhtml: self::boolOption($options, 'isXhtml'), isHtml5: self::boolOption($options, 'isHtml5'), minifyLevel: self::intOption($options, 'minifyLevel'), cssMinifier: self::callbackOption($options, 'cssMinifier'), jsMinifier: self::callbackOption($options, 'jsMinifier'), jsonMinifier: self::callbackOption($options, 'jsonMinifier'));
    }
    private static function boolOption(array $options, string $name): bool
    {
        $value = array_key_exists($name, $options) ? $options[$name] : \false;
        if (!is_bool($value)) {
            throw new InvalidArgumentException("The {$name} option must be a boolean.");
        }
        return $value;
    }
    private static function intOption(array $options, string $name): int
    {
        $value = array_key_exists($name, $options) ? $options[$name] : 0;
        if (!is_int($value)) {
            throw new InvalidArgumentException("The {$name} option must be an integer.");
        }
        return $value;
    }
    private static function callbackOption(array $options, string $name): ?Closure
    {
        $value = $options[$name] ?? null;
        if ($value === null) {
            return null;
        }
        if (!is_callable($value)) {
            throw new InvalidArgumentException("The {$name} option must be callable or null.");
        }
        return Closure::fromCallable($value);
    }
}
