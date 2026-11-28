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
 * A Google Fonts stylesheet the CSS imports, which Optimize Fonts preloads instead
 */
final class FontStylesheet
{
    /**
     * @param string $media The media queries of the @import
     */
    public function __construct(
        public readonly UriInterface $uri,
        public readonly string $media
    ) {
    }
}
