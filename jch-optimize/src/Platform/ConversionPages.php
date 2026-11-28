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

use JchOptimize\Core\Platform\ConversionPagesInterface;

use function function_exists;
use function get_option;
use function home_url;
use function is_string;
use function wc_get_page_permalink;
use function wp_login_url;
use function wp_lostpassword_url;
use function wp_registration_url;

/**
 * WordPress's own conversion pages (log in, lost password, and registration when it is open) and WooCommerce's cart,
 * checkout and account pages when it is active.
 */
class ConversionPages implements ConversionPagesInterface
{
    public function urls(): array
    {
        $urls = [wp_login_url(), wp_lostpassword_url()];

        if (get_option('users_can_register')) {
            $urls[] = wp_registration_url();
        }

        if (function_exists('wc_get_page_permalink')) {
            foreach (['cart', 'checkout', 'myaccount'] as $page) {
                $urls[] = wc_get_page_permalink($page);
            }
        }

        // WooCommerce answers a page that isn't set up with the home page, which is never a conversion page
        $home = home_url('/');

        return array_values(array_unique(array_filter(
            $urls,
            static fn(mixed $url): bool => is_string($url) && $url !== '' && rtrim($url, '/') !== rtrim($home, '/')
        )));
    }
}
