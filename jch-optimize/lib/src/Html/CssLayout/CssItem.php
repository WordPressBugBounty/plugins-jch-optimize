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

namespace JchOptimize\Core\Html\CssLayout;

use JchOptimize\Core\Html\Elements\Link;
use JchOptimize\Core\Html\Elements\Style;

final class CssItem
{
    private function __construct(
        public int $ordinal,        // 0,1,2,... in DOM order
        public ?int $groupIndex,     // FilesManager iIndex_css bucket
        public bool $isProcessed,   // true => in aCss group
        public bool $isExcluded,    // excluded via PEO/IEO/etc
        public bool $isInline,      // <style> vs <link>
        public bool $isMarker,
        public bool $isSensitive,
        public ?string $media,      // media attr, if any
        public Link|Style|null $node     // original element
    ) {
    }

    public static function excluded(
        int $ordinal,
        bool $isInline,
        bool $isMarker,
        bool $isSensitive,
        ?string $media,
        Link|Style|null $node
    ): self {
        return new self(
            ordinal: $ordinal,
            groupIndex: null,
            isProcessed: false,
            isExcluded: true,
            isInline: $isInline,
            isMarker: $isMarker,
            isSensitive: $isSensitive,
            media: $media,
            node: $node
        );
    }

    public static function sensitive(
        int $ordinal,
        bool $isInline,
        bool $isMarker,
        ?string $media,
        Link|Style|null $node
    ): self {
        return new self(
            ordinal: $ordinal,
            groupIndex: null,
            isProcessed: false,
            isExcluded: false,
            isInline: $isInline,
            isMarker: $isMarker,
            isSensitive: true,
            media: $media,
            node: $node
        );
    }

    public static function processed(
        int $ordinal,
        int $groupIndex,
        bool $isInline,
        bool $isMarker,
        ?string $media,
        Link|Style|null $node
    ): self {
        return new self(
            ordinal: $ordinal,
            groupIndex: $groupIndex,
            isProcessed: true,
            isExcluded: false,
            isInline: $isInline,
            isMarker: $isMarker,
            isSensitive: false,
            media: $media,
            node: $node
        );
    }

    public function isGroupBoundary(): bool
    {
        return $this->isExcluded || $this->isSensitive;
    }
}
