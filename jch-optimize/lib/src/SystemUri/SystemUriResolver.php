<?php

/**
 * JCH Optimize - Performs several front-end optimizations for fast downloads
 *
 *  @package   jchoptimize/core
 *  @author    Samuel Marshall <samuel@jch-optimize.net>
 *  @copyright Copyright (c) 2026 Samuel Marshall / JCH Optimize
 *  @license   GNU/GPLv3, or later. See LICENSE file
 *
 *  If LICENSE file missing, see <http://www.gnu.org/licenses/>.
 */

namespace JchOptimize\Core\SystemUri;

use _JchOptimizeVendor\V91\Psr\Http\Message\UriInterface;
use JchOptimize\Core\Helper;
use JchOptimize\Core\Platform\PathsInterface;

use function defined;

defined('_JCH_EXEC') or die('Restricted access');

final class SystemUriResolver implements SystemUriResolverInterface
{
    private SystemUri $systemUri;

    public function __construct(?UriInterface $currentUri = null)
    {
        $this->systemUri = new SystemUri($currentUri);
    }

    public function toString(): string
    {
        return $this->systemUri->requestUrl();
    }

    public function currentUrl(): string
    {
        return $this->systemUri->getCurrentUrl();
    }

    public function currentUri(): UriInterface
    {
        return $this->systemUri->getCurrentUri();
    }

    public function currentBaseFull(): string
    {
        return $this->systemUri->getCurrentBaseFull();
    }

    public function currentBasePath(): string
    {
        return $this->systemUri->getCurrentBasePath();
    }

    public function homePageAbsolute(PathsInterface $pathsUtils): string
    {
        return Helper::appendTrailingSlash($pathsUtils->homeBaseFullPath());
    }

    public function homePagePathReference(PathsInterface $pathsUtils): string
    {
        return Helper::appendTrailingSlash($pathsUtils->homeBasePath());
    }
}
