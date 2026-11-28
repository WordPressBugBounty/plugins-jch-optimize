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

use ImagickException;
use ImagickPixel;
use JchOptimize\Core\Css\Sprite\SpriteImage;

use function defined;
use function in_array;

defined('_JCH_EXEC') or die('Restricted access');

/**
 * @extends AbstractHandler<\Imagick>
 */
class Imagick extends AbstractHandler
{
    public function getSupportedFormats(): array
    {
        $imageTypes = [];

        try {
            $imageFormats = (new \Imagick())->queryFormats();
        } catch (ImagickException $e) {
            $this->logger?->error('Imagick couldn\'t list its image formats: {error}', [
                'error' => $e->getMessage(),
                'exception' => $e,
            ]);

            return [];
        }

        if (in_array('PNG', $imageFormats, true)) {
            $imageTypes[] = 'PNG';
        }

        if (in_array('GIF', $imageFormats, true)) {
            $imageTypes[] = 'GIF';
        }

        if (in_array('JPG', $imageFormats, true) || in_array('JPEG', $imageFormats, true)) {
            $imageTypes[] = 'JPG';
        }

        return $imageTypes;
    }

    /**
     * @throws ImagickException
     */
    protected function createSprite(int $width, int $height, string $bgColour, string $outputFormat): \Imagick
    {
        $sprite = new \Imagick();
        $hasBackground = $this->options->background !== '';

        // set the background according to transparency
        if ($hasBackground) {
            $sprite->newImage($width, $height, new ImagickPixel("#$bgColour"), $outputFormat);
        } elseif ($this->options->isTransparent()) {
            $sprite->newImage($width, $height, new ImagickPixel('#000000'), $outputFormat);
        } else {
            $sprite->newImage($width, $height, new ImagickPixel('#ffffff'), $outputFormat);
        }

        // make the background colour, or black when there is none, transparent
        if ($this->options->isTransparent()) {
            $transparent = $hasBackground ? "#$bgColour" : '#000000';
            $sprite->transparentPaintImage(new ImagickPixel($transparent), 0.0, 0, false);
        }

        return $sprite;
    }

    protected function createImage(SpriteImage $image): ?\Imagick
    {
        // Imagick detects the image format from the file
        try {
            $imageObject = new \Imagick();
            $imageObject->readImage($image->path);
        } catch (ImagickException) {
            return null;
        }

        return $imageObject;
    }

    /**
     * @throws ImagickException
     */
    protected function createBlankImage(SpriteImage $image): \Imagick
    {
        $imageObject = new \Imagick();
        $imageObject->newImage($image->originalWidth, $image->originalHeight, new ImagickPixel('#ffffff'));

        return $imageObject;
    }

    /**
     * @throws ImagickException
     */
    protected function resizeImage(object $sprite, object $imageObject, SpriteImage $image): void
    {
        $imageObject->thumbnailImage($image->width, $image->height);
    }

    /**
     * @throws ImagickException
     */
    protected function copyImageToSprite(object $sprite, object $imageObject, SpriteImage $image, bool $resized): void
    {
        $sprite->compositeImage($imageObject, $imageObject->getImageCompose(), $image->x, $image->y);
    }

    protected function destroy(object $imageObject): void
    {
        $imageObject->clear();
    }

    /**
     * @throws ImagickException
     */
    protected function writeImage(object $imageObject, string $extension, string $fileName): void
    {
        $numColours = $this->options->imageNumColours;

        // resample to fewer colours to reduce the file size
        if (in_array($extension, ['gif', 'png'], true) && $numColours !== null) {
            $imageObject->quantizeImage($numColours, \Imagick::COLORSPACE_RGB, 0, false, false);
        }

        if (in_array($extension, ['jpg', 'jpeg'], true)) {
            $imageObject->setCompression(\Imagick::COMPRESSION_JPEG);
            $imageObject->setCompressionQuality($this->options->imageQuality);
        }

        $imageObject->writeImage($fileName);
    }
}
