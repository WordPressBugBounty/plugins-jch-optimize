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

namespace JchOptimize\Core\Css\Sprite\Handler;

use GdImage;
use JchOptimize\Core\Css\Sprite\SpriteImage;
use JchOptimize\Core\Exception\RuntimeException;

use function defined;
use function gd_info;
use function hexdec;
use function imagealphablending;
use function imagecolorallocate;
use function imagecolorallocatealpha;
use function imagecolortransparent;
use function imagecopy;
use function imagecopyresampled;
use function imagecreate;
use function imagecreatefromgif;
use function imagecreatefromjpeg;
use function imagecreatefrompng;
use function imagecreatefromstring;
use function imagecreatetruecolor;
use function imagefill;
use function imagegif;
use function imagejpeg;
use function imagepng;
use function imagesavealpha;
use function imagetruecolortopalette;
use function in_array;
use function max;

defined('_JCH_EXEC') or die('Restricted access');

/**
 * @extends AbstractHandler<GdImage>
 */
class Gd extends AbstractHandler
{
    public function getSupportedFormats(): array
    {
        // some versions of GD don't include GIF support
        $gdInfo = gd_info();
        $imageTypes = [];

        if (!empty($gdInfo['PNG Support'])) {
            $imageTypes[] = 'PNG';
        }

        if (!empty($gdInfo['GIF Create Support'])) {
            $imageTypes[] = 'GIF';
        }

        if (!empty($gdInfo['JPEG Support'])) {
            $imageTypes[] = 'JPG';
        }

        return $imageTypes;
    }

    protected function createSprite(int $width, int $height, string $bgColour, string $outputFormat): GdImage
    {
        $width = max(1, $width);
        $height = max(1, $height);

        if ($this->options->isTransparent() && $this->options->background !== '') {
            $sprite = imagecreate($width, $height);
        } else {
            $sprite = imagecreatetruecolor($width, $height);
        }

        if ($sprite === false) {
            throw new RuntimeException('GD couldn\'t create the sprite image');
        }

        if ($this->options->isTransparent()) {
            if ($outputFormat == 'png') {
                imagealphablending($sprite, false);
                $transparent = imagecolorallocatealpha($sprite, 0, 0, 0, 127);

                if ($transparent !== false) {
                    imagefill($sprite, 0, 0, $transparent);
                }

                imagesavealpha($sprite, true);
            } elseif ($outputFormat == 'gif') {
                $black = imagecolorallocate($sprite, 0, 0, 0);

                if ($black !== false) {
                    imagecolortransparent($sprite, $black);
                }
            }
        } else {
            $rgb = (int)hexdec($bgColour !== '' ? $bgColour : 'ffffff');
            $colour = imagecolorallocate($sprite, 0xFF & ($rgb >> 0x10), 0xFF & ($rgb >> 0x8), 0xFF & $rgb);

            if ($colour !== false) {
                imagefill($sprite, 0, 0, $colour);
            }
        }

        return $sprite;
    }

    protected function createImage(SpriteImage $image): ?GdImage
    {
        $imageObject = match ($image->extension) {
            'jpg', 'jpeg' => @imagecreatefromjpeg($image->path),
            'gif' => @imagecreatefromgif($image->path),
            'png' => @imagecreatefrompng($image->path),
            default => @imagecreatefromstring($image->path),
        };

        return $imageObject !== false ? $imageObject : null;
    }

    protected function createBlankImage(SpriteImage $image): GdImage
    {
        $imageObject = imagecreatetruecolor(max(1, $image->originalWidth), max(1, $image->originalHeight));

        if ($imageObject === false) {
            throw new RuntimeException('GD couldn\'t create a blank image');
        }

        imagecolorallocate($imageObject, 255, 255, 255);

        return $imageObject;
    }

    protected function resizeImage(object $sprite, object $imageObject, SpriteImage $image): void
    {
        imagecopyresampled(
            $sprite,
            $imageObject,
            $image->x,
            $image->y,
            0,
            0,
            $image->width,
            $image->height,
            $image->originalWidth,
            $image->originalHeight
        );
    }

    protected function copyImageToSprite(object $sprite, object $imageObject, SpriteImage $image, bool $resized): void
    {
        if (!$resized) {
            imagecopy($sprite, $imageObject, $image->x, $image->y, 0, 0, $image->width, $image->height);
        }
    }

    protected function destroy(object $imageObject): void
    {
        // GD frees an image when nothing refers to it any more
    }

    protected function writeImage(object $imageObject, string $extension, string $fileName): void
    {
        $numColours = $this->options->imageNumColours;

        // resample to fewer colours to reduce the file size
        if (in_array($extension, ['gif', 'png'], true) && $numColours !== null) {
            imagetruecolortopalette($imageObject, true, $numColours);
        }

        switch ($extension) {
            case 'jpg':
            case 'jpeg':
                imagejpeg($imageObject, $fileName, $this->options->imageQuality);
                break;
            case 'gif':
                // GIFs have at most 256 colours, and reducing them first gives a better result
                if ($this->options->isTransparent() && ($numColours === null || $numColours > 256)) {
                    imagetruecolortopalette($imageObject, true, 256);
                }

                imagegif($imageObject, $fileName);
                break;
            case 'png':
                imagepng($imageObject, $fileName, 0);
                break;
        }
    }
}
