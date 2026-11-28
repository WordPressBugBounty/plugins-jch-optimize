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

namespace JchOptimize\Core\Uri;

use _JchOptimizeVendor\V91\Psr\Http\Message\UriInterface;

use function defined;

defined('_JCH_EXEC') or die('Restricted access');

/**
 * An image in a srcset attribute
 */
final class SrcSetCandidate
{
    /**
     * @param string $descriptor Its width or pixel density, such as 640w or 2x
     */
    public function __construct(
        public readonly UriInterface $uri,
        public readonly string $descriptor
    ) {
    }
}
