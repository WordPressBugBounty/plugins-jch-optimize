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

namespace JchOptimize\Core\Admin;

use _JchOptimizeVendor\V91\Psr\Http\Message\UriInterface;
use JchOptimize\Core\FileInfo;

use function defined;

defined('_JCH_EXEC') or die('Restricted access');

/**
 * What the settings' multiselect fields offer, found on the home page
 */
final class AdminLinks
{
    /**
     * @param list<FileInfo> $css
     * @param list<FileInfo> $js
     * @param list<FileInfo> $criticalJs
     * @param list<FileInfo> $modules
     * @param list<FileInfo> $moduleScripts
     * @param list<string> $spriteImagesIncluded Background images that can be added to the sprite
     * @param list<string> $spriteImagesExcluded Background images in the sprite, which can be excluded
     * @param list<string> $lazyLoadClasses
     * @param list<UriInterface> $lazyLoadImages
     */
    public function __construct(
        public readonly array $css = [],
        public readonly array $js = [],
        public readonly array $criticalJs = [],
        public readonly array $modules = [],
        public readonly array $moduleScripts = [],
        public readonly array $spriteImagesIncluded = [],
        public readonly array $spriteImagesExcluded = [],
        public readonly array $lazyLoadClasses = [],
        public readonly array $lazyLoadImages = []
    ) {
    }

    /**
     * The files of a multiselect field's type
     *
     * @return list<FileInfo>
     */
    public function files(string $type): array
    {
        return match ($type) {
            'css' => $this->css,
            'js' => $this->js,
            'criticaljs' => $this->criticalJs,
            'modules' => $this->modules,
            'modulesScripts' => $this->moduleScripts,
            default => [],
        };
    }
}
