<?php

/**
 * JCH Optimize - Performs several front-end optimizations for fast downloads
 *
 *  @package   jchoptimize/core
 *  @author    Samuel Marshall <samuel@jch-optimize.net>
 *  @copyright Copyright (c) 2025 Samuel Marshall / JCH Optimize
 *  @license   GNU/GPLv3, or later. See LICENSE file
 *
 *  If LICENSE file missing, see <http://www.gnu.org/licenses/>.
 */

namespace JchOptimize\Core\Html\Excludes;

use JchOptimize\Core\TypeCast;

final class RemoveConfig
{
    /**
     * @param string[] $js
     * @param string[] $css
     */
    public function __construct(
        public array $js,
        public array $css
    ) {
    }

    /**
     * @param array<array-key, mixed> $raw
     */
    public static function fromArray(array $raw): self
    {
        return new self(
            js: TypeCast::toStringList($raw['js'] ?? []),
            css: TypeCast::toStringList($raw['css'] ?? [])
        );
    }
}
