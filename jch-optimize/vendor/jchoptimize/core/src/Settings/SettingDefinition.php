<?php

/**
 * JCH Optimize - Performs several front-end optimizations for fast downloads
 *
 * @package   jchoptimize/core
 * @author    Samuel Marshall <samuel@jch-optimize.net>
 * @copyright Copyright (c) 2022 Samuel Marshall / JCH Optimize
 * @license   GNU/GPLv3, or later. See LICENSE file
 *
 *  If LICENSE file missing, see <http://www.gnu.org/licenses/>.
 */

declare(strict_types=1);

namespace JchOptimize\Core\Settings;

use BackedEnum;
use Closure;
use JchOptimize\Core\Settings\Settings as SettingKey;

/**
 * @template T of BackedEnum
 */
final class SettingDefinition
{
    /**
     * @param T $default
     * @param Closure(mixed):T $decode
     * @param Closure(T):string $encode
     */
    public function __construct(
        public readonly SettingKey $key,
        public readonly mixed $default,
        public readonly Closure $decode,
        public readonly Closure $encode,
    ) {
    }

    /** @return T */
    public function decode(mixed $value): mixed
    {
        return ($this->decode)($value);
    }

    /** @param T $value */
    public function encode(mixed $value): mixed
    {
        return ($this->encode)($value);
    }
}
