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
 * The site's conversion pages the platform knows of: a shop's cart and checkout, the CMS's login and registration.
 * Sent to the analysis service when an optimization run starts, as the first signal for leaving conversion pages out
 * of optimization (see the analysis service's docs/decisions/runs.md, "Conversion pages are excluded from JCH
 * Optimize"). Optional: without it, the service finds them by crawling the site.
 */
interface ConversionPagesInterface
{
    /**
     * @return list<string> Absolute URLs on the site
     */
    public function urls(): array;
}
