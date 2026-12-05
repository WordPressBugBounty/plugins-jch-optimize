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

namespace JchOptimize\Core\FeatureHelpers;

use _JchOptimizeVendor\V91\Psr\Http\Message\UriInterface;

use function defined;

defined('_JCH_EXEC') or die('Restricted access');

/**
 * An image, or a video, preloaded as the LCP element
 */
final class LcpImage
{
    /**
     * @param string $media The media query of the preload, empty for every device
     * @param string $as image or video
     * @param string $class Added to the preload, to tell how it was chosen
     * @param string $imageSrcset The srcset of the image, preloaded with it
     * @param ?string $fieldOriginal For a background image of the critical CSS that Page Experience may report as
     *                               the LCP element, the URL of the original image
     */
    public function __construct(
        public readonly UriInterface $src,
        public readonly string $media = '',
        public readonly string $as = 'image',
        public readonly string $class = '',
        public readonly string $imageSrcset = '',
        public readonly ?string $fieldOriginal = null
    ) {
    }

    public function withMedia(string $media): self
    {
        return new self($this->src, $media, $this->as, $this->class, $this->imageSrcset, $this->fieldOriginal);
    }

    public function withFieldOriginal(string $fieldOriginal): self
    {
        return new self($this->src, $this->media, $this->as, $this->class, $this->imageSrcset, $fieldOriginal);
    }

    /**
     * The image as one the settings configure: a candidate for Page Experience, preloaded because LCP Id/Class names
     * its element
     */
    public function asConfigured(): self
    {
        return new self($this->src, $this->media, $this->as, '', $this->imageSrcset);
    }

    /**
     * The attributes of the preload link besides its href and type
     *
     * @param string $imageSizes The sizes the image's srcset is read with (ResponsiveImages::sizes()), so the preload
     *                           fetches the candidate the image will use
     *
     * @return array<string, string>
     */
    public function preloadAttributes(string $imageSizes): array
    {
        $attributes = [];

        if ($this->media !== '') {
            $attributes['media'] = $this->media;
        }

        if ($this->class !== '') {
            $attributes['class'] = $this->class;
        }

        if ($this->imageSrcset !== '') {
            $attributes['imagesrcset'] = $this->imageSrcset;
            $attributes['imagesizes'] = $imageSizes;
        }

        $attributes['fetchpriority'] = 'high';

        return $attributes;
    }
}
