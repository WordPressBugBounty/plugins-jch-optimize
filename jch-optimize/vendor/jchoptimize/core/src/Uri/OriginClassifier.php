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
use Exception;
use JchOptimize\Core\Cdn\Cdn;
use JchOptimize\Core\SystemUri\SystemUriResolverInterface;

final class OriginClassifier
{
    /** @var array<string, Origin> */
    private array $internalOrigins = [];

    public function __construct(
        private Cdn $cdn,
        private SystemUriResolverInterface $systemUri
    ) {
        $cdnDomains = $this->cdn->getCdnDomains();

        foreach ($cdnDomains as $domain) {
            $o = $domain->getOrigin();
            $this->internalOrigins[(string)$o] = $o;
        }

        $sysOrigin = Origin::fromString($this->systemUri->homePageAbsolute());
        $this->internalOrigins[(string)$sysOrigin] = $sysOrigin;
    }

    public function isInternal(UriInterface $uri): bool
    {
        try {
            $origin = Origin::fromUri($uri, $this->systemUri);
        } catch (Exception $e) {
            return false;
        }

        return isset($this->internalOrigins[(string)$origin]);
    }
}
