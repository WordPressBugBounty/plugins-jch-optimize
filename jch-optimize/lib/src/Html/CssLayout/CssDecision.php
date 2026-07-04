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

namespace JchOptimize\Core\Html\CssLayout;

final class CssDecision
{
    public function __construct(
        public bool $isProcessed = false,
        public bool $isExcluded = false,
        public bool $isInline = false,
        public bool $isMarker = false,
        public bool $isSensitive = false
    ) {
    }
}
