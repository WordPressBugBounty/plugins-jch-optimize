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

namespace JchOptimize\Core\Css\Sprite;

use _JchOptimizeVendor\V91\GuzzleHttp\Psr7\UriResolver;
use _JchOptimizeVendor\V91\Joomla\DI\ContainerAwareInterface;
use _JchOptimizeVendor\V91\Joomla\DI\ContainerAwareTrait;
use _JchOptimizeVendor\V91\Joomla\Filesystem\Folder;
use _JchOptimizeVendor\V91\Psr\Log\LoggerAwareInterface;
use _JchOptimizeVendor\V91\Psr\Log\LoggerAwareTrait;
use _JchOptimizeVendor\V91\Psr\Log\LoggerInterface;
use Exception;
use JchOptimize\Core\Css\Sprite\Handler\Gd;
use JchOptimize\Core\Css\Sprite\Handler\Imagick;
use JchOptimize\Core\Exception\MissingDependencyException;
use JchOptimize\Core\Platform\PathsInterface;
use JchOptimize\Core\Settings\Settings;
use JchOptimize\Core\Settings\SettingsRegistry;
use JchOptimize\Core\SystemUri\SystemUriResolverInterface;
use JchOptimize\Core\Uri\UriConverter;
use JchOptimize\Core\Uri\Utils;

use function array_search;
use function array_sum;
use function count;
use function defined;
use function extension_loaded;
use function file_exists;
use function file_get_contents;
use function getimagesize;
use function implode;
use function in_array;
use function md5;
use function pathinfo;
use function preg_match;
use function preg_replace;
use function max;
use function round;
use function str_ireplace;
use function str_replace;
use function str_starts_with;
use function strlen;
use function strtolower;
use function strtoupper;

use const DIRECTORY_SEPARATOR;
use const IMAGETYPE_GIF;
use const IMAGETYPE_JPEG;
use const IMAGETYPE_PNG;

defined('_JCH_EXEC') or die('Restricted access');

class Controller implements LoggerAwareInterface, ContainerAwareInterface
{
    use ContainerAwareTrait;
    use LoggerAwareTrait;

    private SpriteOptions $options;

    private Gd|Imagick $imageHandler;

    /**
     * The image formats the image library can read, in upper case
     *
     * @var list<string>
     */
    private array $imageTypes;

    private string $spriteFileName = '';

    private bool $validImages = false;

    /**
     * For each image passed to createSprite(), the index of its position in $positions, or null when it isn't in the
     * sprite
     *
     * @var list<int|null>
     */
    private array $backgrounds = [];

    /**
     * The background position of each image in the sprite
     *
     * @var array<int, string>
     */
    private array $positions = [];

    /**
     * @throws MissingDependencyException
     */
    public function __construct(
        SettingsRegistry $params,
        LoggerInterface $logger,
        private PathsInterface $paths,
    ) {
        $this->setLogger($logger);

        $this->options = new SpriteOptions(
            spritePath: $this->paths->spritePath(),
            buildDirection: SpriteDirection::tryFrom($params->getString(Settings::CSG_DIRECTION))
                ?? SpriteDirection::Vertical,
            wrapColumns: $params->getBool(Settings::CSG_WRAP_IMAGES)
        );

        $this->imageHandler = $this->createImageHandler();
        $this->imageHandler->setLogger($logger);
        $this->imageTypes = $this->imageHandler->getSupportedFormats();
    }

    /**
     * Uses Imagick when it's available, otherwise GD
     *
     * @throws MissingDependencyException
     */
    private function createImageHandler(): Gd|Imagick
    {
        if (!extension_loaded('exif')) {
            throw new MissingDependencyException('EXIF extension not loaded');
        }

        if (extension_loaded('imagick')) {
            return new Imagick($this->options);
        }

        if (!extension_loaded('gd')) {
            throw new MissingDependencyException('No image manipulation library installed');
        }

        return new Gd($this->options);
    }

    /**
     * @param list<string> $filePaths The URLs of the images
     * @param bool $returnValues Only work out which images can go in the sprite, and return them
     *
     * @return list<string>|null The images that can go in the sprite when $returnValues is true
     */
    public function createSprite(array $filePaths, bool $returnValues = false): ?array
    {
        $options = $this->options;
        /** @var list<SpriteImage> $images */
        $images = [];
        /** @var array<int, string> $imageHashes */
        $imageHashes = [];
        $validImages = [];
        $resize = $options->isResized();
        $horizontal = $options->buildDirection === SpriteDirection::Horizontal;
        // escape forward slashes, so the expression can't end the regex and change its modifiers
        $fileRegex = str_replace('/', '\/', $options->fileRegex);

        // building horizontally
        $rowCount = 1;
        /** @var array<int, int> $maxRowHeight */
        $maxRowHeight = [];
        $maxVOffset = 0;

        // building vertically
        $columnCount = 1;
        /** @var array<int, int> $maxColumnWidth */
        $maxColumnWidth = [];
        $maxHOffset = 0;

        $totalWidth = 0;
        $totalHeight = 0;
        $maxWidth = 0;
        $maxHeight = 0;
        $outputFormat = strtolower($options->imageOutput);

        /* This section works out the offsets */

        $systemUri = $this->getContainer()->get(SystemUriResolverInterface::class);

        foreach ($filePaths as $file) {
            $fileUri = Utils::uriFor($file);
            $fileUri = UriConverter::absToNetworkPathReference($fileUri);
            $fileUri = UriResolver::resolve($systemUri->documentBaseUri(), $fileUri);

            $filePath = str_replace($systemUri->currentBaseFull(), '', (string)$fileUri);
            $filePath = $this->paths->rootPath() . DIRECTORY_SEPARATOR . $filePath;
            $pathParts = pathinfo($filePath);
            $fileBaseName = $pathParts['basename'];
            $extension = $pathParts['extension'] ?? '';
            $imageInfo = @file_exists($filePath) ? @getimagesize($filePath) : false;

            if ($imageInfo === false) {
                $this->backgrounds[] = null;

                continue;
            }

            [$width, $height, $imageType] = $imageInfo;

            if ($fileRegex !== '') {
                // only images whose names match go in the sprite
                $fileClass = preg_match('/^' . $fileRegex . '$/i', $fileBaseName, $matches) ? $matches[1] ?? '' : '';
            } else {
                $fileClass = $fileBaseName;
            }

            // Images in a format the library can't read, and images 50px or more wide or high, are left out
            if (
                $this->formatClassName($fileClass) === ''
                || !in_array(strtoupper($extension), $this->imageTypes, true)
                || !in_array($imageType, [IMAGETYPE_GIF, IMAGETYPE_JPEG, IMAGETYPE_PNG], true)
                || str_starts_with($fileBaseName, '.')
                || $width >= 50
                || $height >= 50
                || $width <= 0
                || $height <= 0
            ) {
                $this->backgrounds[] = null;

                continue;
            }

            // an image whose content is already in the sprite uses the same position
            $fileHash = md5((string)file_get_contents($filePath));
            $duplicate = array_search($fileHash, $imageHashes, true);

            if ($duplicate !== false && $options->mergeDuplicates) {
                $this->backgrounds[] = $duplicate;

                continue;
            }

            $index = count($images);
            $this->backgrounds[] = $index;
            $imageHashes[$index] = $fileHash;

            if ($horizontal) {
                $maxWidth = max($maxWidth, $totalWidth + $options->horizontalOffset + $width);
            } else {
                $maxHeight = max($maxHeight, $totalHeight + $options->verticalOffset + $height);
            }

            // smaller than the original when resizing
            $spriteWidth = $resize ? (int)round(($width / 100) * $options->widthResize) : $width;
            $spriteHeight = $resize ? (int)round(($height / 100) * $options->heightResize) : $height;

            if ($horizontal) {
                // Opera 9 and earlier treat offsets below -2042px as -2042px, so wrap to a new row at 2000px
                if (($totalWidth + $options->horizontalOffset) >= 2000 && $options->wrapColumns) {
                    $rowCount++;
                    $totalWidth = 0;
                }

                // the tallest image in the row sets its height
                $maxHeight = max($maxHeight, $spriteHeight);
                $maxRowHeight[$rowCount] = $maxHeight;
                $maxVOffset = $options->verticalOffset * ($rowCount - 1);

                $x = $totalWidth;
                $totalWidth += $spriteWidth + $options->horizontalOffset;
                $y = $rowCount == 1
                    ? 0
                    : $options->verticalOffset * ($rowCount - 1)
                        + (array_sum($maxRowHeight) - $maxRowHeight[$rowCount]);
            } else {
                // Opera 9 and earlier treat offsets below -2042px as -2042px, so wrap to a new column at 2000px
                if (($totalHeight + $options->verticalOffset) >= 2000 && $options->wrapColumns) {
                    $columnCount++;
                    $totalHeight = 0;
                }

                // the widest image in the column sets its width
                $maxWidth = max($maxWidth, $spriteWidth);
                $maxColumnWidth[$columnCount] = $maxWidth;
                $maxHOffset = $options->horizontalOffset * ($columnCount - 1);

                $y = $totalHeight;
                $totalHeight += $spriteHeight + $options->verticalOffset;
                $x = $columnCount == 1
                    ? 0
                    : $options->horizontalOffset * ($columnCount - 1)
                        + (array_sum($maxColumnWidth) - $maxColumnWidth[$columnCount]);
            }

            $images[] = new SpriteImage($filePath, $extension, $width, $height, $spriteWidth, $spriteHeight, $x, $y);
            $validImages[] = $file;

            if (count($images) > 30) {
                break;
            }
        }

        if ($returnValues) {
            return $validImages;
        }

        /* This section generates the sprite image and the background positions */

        // the sprite needs at least two images
        if (count($images) < 2) {
            return null;
        }

        try {
            if ($horizontal) {
                $spriteWidth = $maxWidth - $options->horizontalOffset;
                $spriteHeight = array_sum($maxRowHeight) + $maxVOffset;
            } else {
                $spriteHeight = $maxHeight - $options->verticalOffset;
                $spriteWidth = array_sum($maxColumnWidth) + $maxHOffset;
            }

            $bgColour = $this->sixDigitHex(str_replace('#', '', $options->background));

            foreach ($images as $i => $image) {
                $x = $image->x != 0 ? '-' . $image->x . 'px' : '0';
                $y = $image->y != 0 ? '-' . $image->y . 'px' : '0';
                $this->positions[$i] = $x . ' ' . $y;
            }

            $path = $options->spritePath;
            $this->spriteFileName = 'csg-' . md5(implode($imageHashes) . $options->fingerprint()) . ".$outputFormat";
            $spriteFile = $path . DIRECTORY_SEPARATOR . $this->spriteFileName;

            if (!file_exists($path)) {
                Folder::create($path);
            }

            if (!file_exists($spriteFile)) {
                $this->imageHandler->writeSprite(
                    $images,
                    $spriteWidth,
                    $spriteHeight,
                    $bgColour,
                    $outputFormat,
                    $spriteFile
                );
            }

            $this->validImages = true;
        } catch (Exception $e) {
            $this->logger?->error('Creating the sprite image failed: {error}', [
                'error' => $e->getMessage(),
                'exception' => $e,
            ]);
        }

        return null;
    }

    /**
     * Converts a 3 digit hex colour to its 6 digit equivalent
     */
    private function sixDigitHex(string $colour): string
    {
        if (strlen($colour) != 3) {
            return $colour;
        }

        return $colour[0] . $colour[0] . $colour[1] . $colour[1] . $colour[2] . $colour[2];
    }

    /**
     * The file name without its extension, with only the characters a class name can have
     */
    private function formatClassName(string $className): string
    {
        $extensions = [];

        foreach ($this->imageTypes as $type) {
            $extensions[] = ".$type";
        }

        return preg_replace('/[^a-z0-9_-]+/i', '', str_ireplace($extensions, '', $className)) ?? '';
    }

    public function validImages(): bool
    {
        return $this->validImages;
    }

    public function getSpriteFileName(): string
    {
        return $this->spriteFileName;
    }

    /**
     * The background position in the sprite of each image passed to createSprite(), or null for one that isn't in it
     *
     * @return list<string|null>
     */
    public function getCssBackground(): array
    {
        $cssBackground = [];

        foreach ($this->backgrounds as $background) {
            $cssBackground[] = $background !== null ? $this->positions[$background] ?? null : null;
        }

        return $cssBackground;
    }
}
