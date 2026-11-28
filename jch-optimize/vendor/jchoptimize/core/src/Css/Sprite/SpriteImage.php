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

defined('_JCH_EXEC') or die('Restricted access');

/**
 * An image in the sprite, and where it goes
 */
final class SpriteImage
{
    public function __construct(
        public readonly string $path,
        public readonly string $extension,
        public readonly int $originalWidth,
        public readonly int $originalHeight,
        public readonly int $width,
        public readonly int $height,
        public readonly int $x,
        public readonly int $y
    ) {
    }
}
