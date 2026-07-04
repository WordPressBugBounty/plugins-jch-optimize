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

namespace JchOptimize\Core\Html\JsLayout;

final class ScriptDecision
{
    public function __construct(
        public bool $isProcessed = false,
        public bool $isExcluded = false,
        public bool $isGate = false,
        public bool $isIeo = false,
        public bool $isDeferred = false,
        public bool $isSensitive = false,
        public bool $isCritical = false
    ) {
    }
}
