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

namespace JchOptimize\Core\Html\JsLayout;

use JchOptimize\Core\Html\Elements\Script;

final class JsItem
{
    private function __construct(
        public int $ordinal,      // 0,1,2,... in DOM order
        public ?int $groupIndex,   // FilesManager iIndex_js / bucket
        public bool $isProcessed, // true => goes through Combiner
        public bool $isExcluded,  // true => NOT processed
        public bool $isGate,      // true => excluded + dontmove
        public bool $isIeo,       // ignore execution order (IEO)
        public bool $isDeferred,  // deferred/module etc
        public bool $isSensitive,
        public bool $isCritical,
        public ?Script $node       // HTML element for this script
    ) {
    }

    public static function excluded(
        int $ordinal,
        bool $isGate,
        bool $isIeo,
        bool $isDeferred,
        bool $isSensitive,
        Script $node
    ): self {
        return new self(
            ordinal: $ordinal,
            groupIndex: null,
            isProcessed: false,
            isExcluded: true,
            isGate: $isGate,
            isIeo: $isIeo,
            isDeferred: $isDeferred,
            isSensitive: $isSensitive,
            isCritical: false,
            node: $node
        );
    }

    public static function sensitive(
        int $ordinal,
        bool $isExcluded,
        bool $isGate,
        bool $isIeo,
        bool $isDeferred,
        bool $isCritical,
        Script $node
    ): self {
        return new self(
            ordinal: $ordinal,
            groupIndex: null,
            isProcessed: false,
            isExcluded: $isExcluded,
            isGate: $isGate,
            isIeo: $isIeo,
            isDeferred: $isDeferred,
            isSensitive: true,
            isCritical: $isCritical,
            node: $node
        );
    }

    public static function deferred(
        int $ordinal,
        bool $isCritical,
        Script $node
    ): self {
        return new self(
            ordinal: $ordinal,
            groupIndex: null,
            isProcessed: false,
            isExcluded: false,
            isGate: false,
            isIeo: false,
            isDeferred: true,
            isSensitive: false,
            isCritical: $isCritical,
            node: $node
        );
    }

    public static function processed(
        int $ordinal,
        int $groupIndex,
        bool $isCritical,
        ?Script $node
    ): self {
        return new self(
            ordinal: $ordinal,
            groupIndex: $groupIndex,
            isProcessed: true,
            isExcluded: false,
            isGate: false,
            isIeo: false,
            isDeferred: false,
            isSensitive: false,
            isCritical: $isCritical,
            node: $node
        );
    }

    public function isGroupBoundary(ScriptDecision $decision): bool
    {
        return ($decision->isCritical !== $this->isCritical)
            || ($this->isExcluded && !$this->isIeo)
            || $this->isSensitive;
    }
}
