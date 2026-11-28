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

namespace JchOptimize\Core\Css\Sprite;

use function defined;
use function implode;
use function in_array;

defined('_JCH_EXEC') or die('Restricted access');

/**
 * How the sprite is built
 */
final class SpriteOptions
{
    /**
     * @param string $fileRegex Only images whose file name matches this are included; its first group names the image
     * @param ?int $imageNumColours Reduce GIF and PNG sprites to this many colours, or keep true colour when null
     * @param int $widthResize Scale the images to this percentage of their width (scaling up isn't supported)
     * @param int $heightResize Scale the images to this percentage of their height
     */
    public function __construct(
        public readonly string $spritePath,
        public readonly SpriteDirection $buildDirection = SpriteDirection::Vertical,
        public readonly bool $wrapColumns = false,
        public readonly string $fileRegex = '',
        public readonly int $verticalOffset = 50,
        public readonly int $horizontalOffset = 50,
        public readonly string $background = '',
        public readonly string $imageOutput = 'PNG',
        public readonly ?int $imageNumColours = null,
        public readonly int $imageQuality = 100,
        public readonly int $widthResize = 100,
        public readonly int $heightResize = 100,
        public readonly bool $mergeDuplicates = true
    ) {
    }

    public function isTransparent(): bool
    {
        return in_array($this->imageOutput, ['GIF', 'PNG'], true);
    }

    public function isResized(): bool
    {
        return $this->widthResize != 100 && $this->heightResize != 100;
    }

    /**
     * Changes when any option that affects the sprite image changes
     */
    public function fingerprint(): string
    {
        return implode('|', [
            $this->buildDirection->value,
            (int)$this->wrapColumns,
            $this->fileRegex,
            $this->verticalOffset,
            $this->horizontalOffset,
            $this->background,
            $this->imageOutput,
            $this->imageNumColours ?? 'true-colour',
            $this->imageQuality,
            $this->widthResize,
            $this->heightResize,
            (int)$this->mergeDuplicates,
        ]);
    }
}
