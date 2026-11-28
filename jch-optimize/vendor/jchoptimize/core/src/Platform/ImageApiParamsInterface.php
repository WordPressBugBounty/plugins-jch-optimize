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

use JchOptimize\Core\Settings\SettingsRegistry;

defined('_JCH_EXEC') or die('Restricted access');

/**
 * The options the site sends with each image optimization request (its Download ID and the image settings), built
 * from the given settings, the way the Optimize Images page and scheduled optimization build them. An optimization
 * run's image step uses it with the run's image settings (see the analysis service's
 * docs/design/optimization-strategy.md, phase 2). Optional: without it, a run's image step reports that this
 * platform can't optimize images in a run, and the run goes on.
 */
interface ImageApiParamsInterface
{
    /**
     * @return array<string, mixed>
     */
    public function get(SettingsRegistry $params): array;
}
