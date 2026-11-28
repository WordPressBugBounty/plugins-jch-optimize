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

defined('_JCH_EXEC') or die('Restricted access');

/**
 * The site's mode, as the platform's Mode Switcher sets it: in Production pages are optimized for visitors, in
 * Development they are served as the site makes them, with the saved settings left as they are. On Joomla the switch
 * is the System - JCH Optimize plugin; on WordPress it is `Settings::OPTIMIZE_ENABLE`, with the plugin left active.
 * Each platform also does what goes with the switch there (cleaning the cache, the page cache, Cloudflare's
 * development mode).
 *
 * Used by an optimization run: a run needs Production mode to preview its changes, and one whose settings don't
 * hold up on the live site leaves them saved and puts the site in Development mode. A platform without this service
 * is switched by the setting alone.
 */
interface ModeSwitcherInterface
{
    public function isProduction(): bool;

    public function setProduction(): void;

    public function setDevelopment(): void;
}
