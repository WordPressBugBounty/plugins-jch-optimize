<?php

/**
 * JCH Optimize - Performs several front-end optimizations for fast downloads
 *
 * @package   jchoptimize/wordpress-platform
 * @author    Samuel Marshall <samuel@jch-optimize.net>
 * @copyright Copyright (c) 2026 Samuel Marshall / JCH Optimize
 * @license   GNU/GPLv3, or later. See LICENSE file
 *
 * If LICENSE file missing, see <http://www.gnu.org/licenses/>.
 */

namespace JchOptimize\WordPress\Model;

use JchOptimize\Core\FeatureHelpers\ResponsiveImages;
use JchOptimize\Core\Settings\Settings;
use JchOptimize\Core\Settings\SettingsRegistry;

/**
 * The image API options this site sends with each optimization request,
 * shared by the Optimize Images page and scheduled optimization.
 */
class ImageApiParams
{
    public const APPLICATION_SECRET = '11e603aa';

    public function __construct(private SettingsRegistry $params)
    {
    }

    /**
     * @return array<string, mixed>
     */
    public function get(): array
    {
        return [
            'auth'          => [
                'dlid' => $this->params->get(Settings::PRO_DOWNLOADID),
                'secret' => self::APPLICATION_SECRET,
            ],
            'resize_mode'   => $this->params->get(Settings::API_RESIZE_MODE) ? 'auto' : 'manual',
            'webp'          => (bool)$this->params->get(Settings::NEXT_GEN_IMAGES),
            'avif'          => (bool)$this->params->get(Settings::GEN_AVIF_IMAGES),
            'lossy'         => (bool)$this->params->get(Settings::LOSSY),
            'save_metadata' => (bool)$this->params->get(Settings::SAVE_METADATA),
            'quality'       => $this->params->get(Settings::QUALITY),
            'cropgravity'   => $this->params->get(Settings::CROPGRAVITY),
            'responsive'    => (bool)$this->params->get(Settings::GEN_RESPONSIVE_IMAGES),
            // As Joomla sends them, so what an image's record says was made matches what the settings ask for.
            // ResponsiveImages is left out of free builds.
            'breakpoints'   => class_exists(ResponsiveImages::class)
                ? ResponsiveImages::normalizeApiBreakpoints($this->params->get(Settings::RESPONSIVE_IMAGE_WIDTHS))
                : [],
        ];
    }
}
