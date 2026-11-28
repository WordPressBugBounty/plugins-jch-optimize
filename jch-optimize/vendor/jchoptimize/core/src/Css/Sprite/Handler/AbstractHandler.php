<?php

/**
 * JCH Optimize - Performs several front-end optimizations for fast downloads
 *
 * @package   jchoptimize/core
 * @author    Samuel Marshall <samuel@jch-optimize.net>
 * @copyright Copyright (c) 2022 Samuel Marshall / JCH Optimize
 * @license   GNU/GPLv3, or later. See LICENSE file
 *
 * If LICENSE file missing, see <http://www.gnu.org/licenses/>.
 */

namespace JchOptimize\Core\Css\Sprite\Handler;

use _JchOptimizeVendor\V91\Psr\Log\LoggerAwareInterface;
use _JchOptimizeVendor\V91\Psr\Log\LoggerAwareTrait;
use JchOptimize\Core\Css\Sprite\SpriteImage;
use JchOptimize\Core\Css\Sprite\SpriteOptions;

use function defined;

defined('_JCH_EXEC') or die('Restricted access');

/**
 * Builds the sprite with an image library
 *
 * @template TImage of object
 */
abstract class AbstractHandler implements LoggerAwareInterface
{
    use LoggerAwareTrait;

    public function __construct(protected SpriteOptions $options)
    {
    }

    /**
     * The image formats the library can read, in upper case
     *
     * @return list<string>
     */
    abstract public function getSupportedFormats(): array;

    /**
     * Draws the images onto a new sprite and saves it
     *
     * @param list<SpriteImage> $images
     */
    public function writeSprite(
        array $images,
        int $width,
        int $height,
        string $bgColour,
        string $outputFormat,
        string $fileName
    ): void {
        $sprite = $this->createSprite($width, $height, $bgColour, $outputFormat);
        $resize = $this->options->isResized();

        foreach ($images as $image) {
            // A valid but corrupt image still has its space in the sprite, so it is filled with a blank one
            $imageObject = $this->createImage($image) ?? $this->createBlankImage($image);

            if ($resize) {
                $this->resizeImage($sprite, $imageObject, $image);
            }

            $this->copyImageToSprite($sprite, $imageObject, $image, $resize);
            $this->destroy($imageObject);
        }

        $this->writeImage($sprite, $outputFormat, $fileName);
        $this->destroy($sprite);
    }

    /**
     * @return TImage
     */
    abstract protected function createSprite(int $width, int $height, string $bgColour, string $outputFormat): object;

    /**
     * @return TImage|null Null when the file can't be read
     */
    abstract protected function createImage(SpriteImage $image): ?object;

    /**
     * @return TImage
     */
    abstract protected function createBlankImage(SpriteImage $image): object;

    /**
     * @param TImage $sprite
     * @param TImage $imageObject
     */
    abstract protected function resizeImage(object $sprite, object $imageObject, SpriteImage $image): void;

    /**
     * @param TImage $sprite
     * @param TImage $imageObject
     * @param bool $resized Whether resizeImage() already copied the image to the sprite
     */
    abstract protected function copyImageToSprite(
        object $sprite,
        object $imageObject,
        SpriteImage $image,
        bool $resized
    ): void;

    /**
     * @param TImage $imageObject
     */
    abstract protected function destroy(object $imageObject): void;

    /**
     * @param TImage $imageObject
     */
    abstract protected function writeImage(object $imageObject, string $extension, string $fileName): void;
}
