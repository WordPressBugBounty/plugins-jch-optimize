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

namespace JchOptimize\Core\Platform;

use function defined;

defined('_JCH_EXEC') or die('Restricted access');

/**
 * Options for the cookies JCH Optimize sets to keep visitors out of the page cache, so they follow the site's own
 * cookie settings where the platform has them (path, domain, HTTPS only).
 *
 * Optional: a platform that doesn't register one gets core's DefaultCookieOptions, which covers the whole site.
 */
interface CookieOptionsInterface
{
    /**
     * @param int $expires Unix timestamp; 0 for a session cookie, a past time to delete the cookie
     *
     * @return array{expires: int, path: string, domain: string, secure: bool, httponly: bool, samesite: string}
     *     The options array of setcookie()
     */
    public function getOptions(int $expires): array;
}
