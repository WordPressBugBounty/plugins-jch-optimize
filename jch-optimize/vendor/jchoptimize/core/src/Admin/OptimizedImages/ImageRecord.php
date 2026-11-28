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

namespace JchOptimize\Core\Admin\OptimizedImages;

use JchOptimize\Core\TypeCast;

use function count;
use function defined;
use function is_array;

defined('_JCH_EXEC') or die('Restricted access');

/**
 * What the plugin did to one image: the file it left in place, whether the stored copy is that image's original, and
 * what the image and its copies were made with.
 */
final class ImageRecord
{
    /**
     * @param string $hash The SHA-1 of the file the plugin left in place, to tell when the image is replaced
     * @param bool $original Whether the copy in the backup folder is this image's original, which it is optimized from
     * @param array{0: int, 1: int}|null $size The image's width and height, when it was resized from its original
     */
    public function __construct(
        public readonly string $hash,
        public readonly bool $original,
        public readonly ImageProfile $made,
        public readonly ?array $size = null,
        public readonly string $at = ''
    ) {
    }

    public function withOriginal(bool $original): self
    {
        return new self($this->hash, $original, $this->made, $this->size, $this->at);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'hash' => $this->hash,
            'original' => $this->original,
            'made' => $this->made->toArray(),
            'size' => $this->size,
            'at' => $this->at,
        ];
    }

    /**
     * @param array<array-key, mixed> $data A record as toArray() stored it in the records file
     */
    public static function fromArray(array $data): ?self
    {
        $size = $data['size'] ?? null;

        if (!isset($data['hash']) || !is_array($data['made'] ?? null)) {
            return null;
        }

        return new self(
            TypeCast::toString($data['hash']),
            (bool)($data['original'] ?? false),
            ImageProfile::fromArray($data['made']),
            is_array($size) && count($size) === 2 ? [TypeCast::toInt($size[0] ?? 0), TypeCast::toInt($size[1] ?? 0)] : null,
            TypeCast::toString($data['at'] ?? '')
        );
    }
}
