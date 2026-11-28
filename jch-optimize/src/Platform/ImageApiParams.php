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

use JchOptimize\Core\Platform\ImageApiParamsInterface;
use JchOptimize\Core\Settings\SettingsRegistry;
use JchOptimize\WordPress\Model\ImageApiParams as ImageApiParamsModel;

/**
 * The image API options from the given settings, as the Optimize Images page and scheduled optimization build them,
 * for an optimization run's image step.
 */
class ImageApiParams implements ImageApiParamsInterface
{
    public function get(SettingsRegistry $params): array
    {
        return (new ImageApiParamsModel($params))->get();
    }
}
