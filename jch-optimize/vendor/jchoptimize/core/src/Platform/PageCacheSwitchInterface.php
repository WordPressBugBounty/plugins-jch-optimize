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
 * Switches the integrated page cache on or off where that is not simply the
 * `Settings::CACHE_ENABLE` setting. On Joomla the page cache is a separate
 * plugin (`jchpagecache`), so persisting the setting alone changes nothing;
 * a platform where the setting is the switch (WordPress) does not register
 * this service. Used when an optimization run applies or rolls back its
 * page-caching stage (OPTIMIZATION_GUIDE.md, step 7).
 */
interface PageCacheSwitchInterface
{
    public function setPageCacheEnabled(bool $enabled): void;
}
