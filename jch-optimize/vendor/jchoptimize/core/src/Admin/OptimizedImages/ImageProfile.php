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

use _JchOptimizeVendor\V91\GuzzleHttp\Psr7\Uri;
use _JchOptimizeVendor\V91\Joomla\Registry\Registry;
use JchOptimize\Core\FeatureHelpers\ResponsiveImages;
use JchOptimize\Core\Helper;
use JchOptimize\Core\Settings\Settings;
use JchOptimize\Core\Settings\SettingsRegistry;
use JchOptimize\Core\TypeCast;

use function array_diff;
use function array_map;
use function array_values;
use function defined;
use function is_array;
use function is_iterable;
use function is_object;
use function sort;

defined('_JCH_EXEC') or die('Restricted access');

/**
 * What an image's outputs are made with: how the image itself is compressed, and which copies are made (WebP, AVIF,
 * the responsive widths, a crop for phones). Built from the settings, for what a site wants, or from a request's
 * options, for what was made. The compression of an image optimized before the records were kept is unknown (null).
 */
final class ImageProfile
{
    /** The widths the API makes when a request names none. */
    public const DEFAULT_BREAKPOINTS = [576, 768];

    /**
     * @param list<int> $breakpoints The responsive widths, smallest first; empty when none are made
     * @param string|null $crop The crop for phones, "gravity:width", or null when the image isn't cropped
     */
    public function __construct(
        public readonly ?bool $lossy,
        public readonly ?int $quality,
        public readonly ?bool $saveMetadata,
        public readonly bool $webp,
        public readonly bool $avif,
        public readonly array $breakpoints,
        public readonly ?string $crop
    ) {
    }

    /**
     * What a site's settings ask for, for one image: the settings the Optimize Images page and a run's image step
     * send to the API (each platform's ImageApiParamsInterface builds the request from the same ones).
     */
    public static function fromSettings(SettingsRegistry $params, string $image): self
    {
        return new self(
            $params->getBool(Settings::LOSSY),
            TypeCast::toInt($params->getString(Settings::QUALITY)),
            $params->getBool(Settings::SAVE_METADATA),
            $params->getBool(Settings::NEXT_GEN_IMAGES),
            $params->getBool(Settings::GEN_AVIF_IMAGES),
            $params->getBool(Settings::GEN_RESPONSIVE_IMAGES)
                ? self::widths(ResponsiveImages::normalizeApiBreakpoints($params->get(Settings::RESPONSIVE_IMAGE_WIDTHS)))
                : [],
            self::cropFor($params->getArray(Settings::CROPGRAVITY), $image)
        );
    }

    /**
     * What a request to the API asked for, for one image: the request's options, with the image's own resize entry
     * (ImageOptimizationBatchBuilder turns the crops for phones into those).
     */
    public static function fromOptions(Registry $options, string $clientFileName): self
    {
        $crop = null;

        if ((bool)$options->get("resize/$clientFileName/crop")) {
            $crop = TypeCast::toString($options->get("resize/$clientFileName/gravity"))
                . ':' . TypeCast::toInt($options->get("resize/$clientFileName/width"));
        }

        $breakpoints = $options->get('breakpoints');

        return new self(
            (bool)$options->get('lossy'),
            TypeCast::toInt($options->get('quality')),
            (bool)$options->get('save_metadata'),
            (bool)$options->get('webp'),
            (bool)$options->get('avif'),
            (bool)$options->get('responsive')
                ? (is_iterable($breakpoints) ? self::widths($breakpoints) : self::DEFAULT_BREAKPOINTS)
                : [],
            $crop
        );
    }

    /**
     * Whether outputs made with this profile give everything the wanted one asks for. Copies made beyond what is
     * wanted don't matter; compression only matters when it is known, and quality only for lossy compression.
     */
    public function covers(self $wanted): bool
    {
        if (
            ($this->lossy !== null && $wanted->lossy !== null && $this->lossy !== $wanted->lossy)
            || ($this->saveMetadata !== null && $wanted->saveMetadata !== null && $this->saveMetadata !== $wanted->saveMetadata)
            || ($wanted->lossy && $this->quality !== null && $wanted->quality !== null && $this->quality !== $wanted->quality)
        ) {
            return false;
        }

        return ($this->webp || !$wanted->webp)
            && ($this->avif || !$wanted->avif)
            && array_diff($wanted->breakpoints, $this->breakpoints) === []
            && $this->crop === $wanted->crop;
    }

    /**
     * @return array{lossy: ?bool, quality: ?int, save_metadata: ?bool, webp: bool, avif: bool, breakpoints: list<int>, crop: ?string}
     */
    public function toArray(): array
    {
        return [
            'lossy' => $this->lossy,
            'quality' => $this->quality,
            'save_metadata' => $this->saveMetadata,
            'webp' => $this->webp,
            'avif' => $this->avif,
            'breakpoints' => $this->breakpoints,
            'crop' => $this->crop,
        ];
    }

    /**
     * @param array<array-key, mixed> $data A profile as toArray() stored it in the records file
     */
    public static function fromArray(array $data): self
    {
        return new self(
            isset($data['lossy']) ? (bool)$data['lossy'] : null,
            isset($data['quality']) ? TypeCast::toInt($data['quality']) : null,
            isset($data['save_metadata']) ? (bool)$data['save_metadata'] : null,
            (bool)($data['webp'] ?? false),
            (bool)($data['avif'] ?? false),
            self::widths(is_array($data['breakpoints'] ?? null) ? $data['breakpoints'] : []),
            isset($data['crop']) ? TypeCast::toString($data['crop']) : null
        );
    }

    /**
     * The crop for phones the "Crop these images" setting gives an image, as ImageOptimizationBatchBuilder applies it
     *
     * @param iterable<mixed> $crops
     */
    public static function cropFor(iterable $crops, string $image): ?string
    {
        foreach ($crops as $crop) {
            $crop = is_object($crop) ? (array)$crop : $crop;

            if (!is_array($crop) || !isset($crop['url'], $crop['gravity'], $crop['cropwidth'])) {
                continue;
            }

            $path = (new Uri(TypeCast::toString($crop['url'])))->getPath();

            if ($path !== '' && Helper::findExcludes([$path], $image)) {
                return TypeCast::toString($crop['gravity']) . ':' . TypeCast::toInt($crop['cropwidth']);
            }
        }

        return null;
    }

    /**
     * @param iterable<mixed> $widths
     * @return list<int>
     */
    private static function widths(iterable $widths): array
    {
        $list = [];

        foreach ($widths as $width) {
            $width = TypeCast::toInt($width);

            if ($width > 0) {
                $list[$width] = $width;
            }
        }

        $list = array_values($list);
        sort($list);

        return array_values(array_map('intval', $list));
    }
}
