<?php

/**
 * JCH Optimize - Performs several front-end optimizations for fast downloads
 *
 * @package   jchoptimize/core
 * @author    Samuel Marshall <samuel@jch-optimize.net>
 * @copyright Copyright (c) 2023 Samuel Marshall / JCH Optimize
 * @license   GNU/GPLv3, or later. See LICENSE file
 *
 *  If LICENSE file missing, see <http://www.gnu.org/licenses/>.
 */

namespace JchOptimize\Core\Uri;

use _JchOptimizeVendor\V91\GuzzleHttp\Psr7\Uri;
use _JchOptimizeVendor\V91\GuzzleHttp\Psr7\UriComparator as GuzzleComparator;
use _JchOptimizeVendor\V91\GuzzleHttp\Psr7\UriResolver;
use _JchOptimizeVendor\V91\Psr\Http\Message\UriInterface;
use JchOptimize\Core\SystemUri\SystemUriResolverInterface;

final class UriComparator
{
    public static function isCrossOrigin(UriInterface $modified, SystemUriResolverInterface $systemUri): bool
    {
        $systemDomain = new Uri($systemUri->currentBaseFull());
        $modified = UriResolver::resolve($systemUri->documentBaseUri(), $modified);

        return GuzzleComparator::isCrossOrigin($systemDomain, $modified);
    }
}
