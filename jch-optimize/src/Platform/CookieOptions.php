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

namespace JchOptimize\WordPress\Platform;

use JchOptimize\Core\Platform\CookieOptionsInterface;

use function defined;
use function home_url;
use function is_ssl;
use function rtrim;
use function wp_parse_url;

use const PHP_URL_PATH;

/**
 * The page cache's cookies follow the COOKIEPATH and COOKIE_DOMAIN constants WordPress sets its own cookies with,
 * which wp-config.php can override.
 */
class CookieOptions implements CookieOptionsInterface
{
    public function getOptions(int $expires): array
    {
        return [
            'expires' => $expires,
            'path' => defined('COOKIEPATH') && COOKIEPATH !== '' ? (string)COOKIEPATH : $this->homePath(),
            'domain' => defined('COOKIE_DOMAIN') ? (string)COOKIE_DOMAIN : '',
            'secure' => is_ssl(),
            'httponly' => true,
            'samesite' => 'Lax',
        ];
    }

    private function homePath(): string
    {
        return rtrim((string)wp_parse_url(home_url('/'), PHP_URL_PATH), '/') . '/';
    }
}
