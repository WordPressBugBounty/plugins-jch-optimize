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

use function defined;

defined('_JCH_EXEC') or die('Restricted access');

/**
 * Links from the admin to pages of the JCH Optimize website. One place for its address: each branch keeps its own,
 * the development website on `development` and the production website on `master`, which releases are built from,
 * as ApiEndpoints::API_BASE_URL does. Keep each branch's own value when merging in either direction.
 */
final class Website
{
    public const BASE_URL = 'https://www.jch-optimize.net/index.php/';

    public static function url(string $path): string
    {
        return self::BASE_URL . $path;
    }

    /** JCH Optimize's plans and prices, on its product page, showing the plans for `$platform` when one is given. */
    public static function pricingUrl(string $platform = ''): string
    {
        $query = $platform === '' ? '' : '?platform=' . rawurlencode($platform);

        return self::url('products/jch-optimize.html' . $query . '#g-pricing');
    }
}
