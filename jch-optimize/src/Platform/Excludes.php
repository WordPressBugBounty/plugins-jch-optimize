<?php

/**
 * JCH Optimize - Performs several front-end optimizations for fast downloads
 *
 * @package   jchoptimize/wordpress-platform
 * @author    Samuel Marshall <samuel@jch-optimize.net>
 * @copyright Copyright (c) 2020 Samuel Marshall / JCH Optimize
 * @license   GNU/GPLv3, or later. See LICENSE file
 *
 * If LICENSE file missing, see <http://www.gnu.org/licenses/>.
 */

namespace JchOptimize\WordPress\Platform;

use JchOptimize\Core\Platform\ExcludesInterface;
use JchOptimize\Core\Uri\Utils;

use function plugins_url;
use function preg_match;
use function preg_quote;
use function trailingslashit;

defined('_WP_EXEC') or die('Restricted access');

class Excludes implements ExcludesInterface
{
    /**
     * @param   string  $type
     * @param   string  $section
     *
     * @return array
     */
    public function body(string $type, string $section = 'file'): array
    {
        if ($type == 'js') {
            if ($section == 'script') {
                return array();
            } else {
                return [['url' => 'js.stripe.com']];
            }
        }

        if ($type == 'css') {
            return array();
        }

        return[];
    }

    /**
     * Where other extensions' files are: the plugins folder's URL path (for example /wp-content/plugins/), as part
     * of a regex delimited by #
     */
    public function extensions(): string
    {
        static $pluginsPath;

        if (!isset($pluginsPath)) {
            $pluginsPath = preg_quote(trailingslashit(Utils::uriFor(plugins_url())->getPath()), '#');
        }

        return $pluginsPath;
    }

    /**
     * @param   string  $type
     * @param   string  $section
     *
     * @return array
     */
    public function head(string $type, string $section = 'file'): array
    {
        if ($type == 'js') {
            if ($section == 'script') {
                return array();
            } else {
                return [['url' => 'js.stripe.com']];
            }
        }

        if ($type == 'css') {
            return array();
        }

        return [];
    }

    /**
     * @param   string  $url
     *
     * @return bool
     */
    public function editors(string $url): bool
    {
        return (bool)preg_match('#/editors/#i', $url);
    }

    public function smartCombine(): array
    {
        return [
                'wp-includes/',
                'wp-content/themes/',
                '.'
        ];
    }
}
