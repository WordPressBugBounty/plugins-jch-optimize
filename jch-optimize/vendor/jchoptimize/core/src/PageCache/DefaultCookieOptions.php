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

namespace JchOptimize\Core\PageCache;

use JchOptimize\Core\Platform\CookieOptionsInterface;
use JchOptimize\Core\Platform\PathsInterface;
use JchOptimize\Core\SystemUri\SystemUriResolverInterface;

use function defined;

defined('_JCH_EXEC') or die('Restricted access');

/**
 * For platforms without cookie settings of their own. The cookies cover the whole site, not just the folder of the
 * page that set them, and are HTTPS only when the request is. On a site that serves both HTTP and HTTPS, a cookie set
 * over HTTPS isn't sent to its HTTP pages; a platform with a "force HTTPS" setting should use that in its own
 * CookieOptionsInterface instead, as Joomla does.
 */
final class DefaultCookieOptions implements CookieOptionsInterface
{
    public function __construct(private SystemUriResolverInterface $uriResolver, private PathsInterface $paths)
    {
    }

    public function getOptions(int $expires): array
    {
        return [
            'expires' => $expires,
            'path' => $this->uriResolver->homePagePathReference($this->paths),
            'domain' => '',
            'secure' => $this->uriResolver->currentUri()->getScheme() === 'https',
            'httponly' => true,
            'samesite' => 'Lax',
        ];
    }
}
