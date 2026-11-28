<?php

/**
 * JCH Optimize - Performs several front-end optimizations for fast downloads
 *
 * @package   jchoptimize/core
 * @author    Samuel Marshall <samuel@jch-optimize.net>
 * @copyright Copyright (c) 2025 Samuel Marshall / JCH Optimize
 * @license   GNU/GPLv3, or later. See LICENSE file
 *
 *  If LICENSE file missing, see <http://www.gnu.org/licenses/>.
 */

namespace JchOptimize\Core\Html\Excludes;

use JchOptimize\Core\TypeCast;

final class CriticalJsConfig
{
    /**
     * @param string[] $urls
     * @param string[] $scripts
     */
    public function __construct(
        public array $urls,
        public array $scripts
    ) {
    }

    /**
     * @param array<array-key, mixed> $raw
     */
    public static function fromArray(array $raw): self
    {
        return new self(
            urls: TypeCast::toStringList($raw['js'] ?? []),
            scripts: TypeCast::toStringList($raw['script'] ?? [])
        );
    }
}
