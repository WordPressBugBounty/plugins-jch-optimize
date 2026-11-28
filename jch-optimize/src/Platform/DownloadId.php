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

use JchOptimize\Core\Platform\DownloadIdInterface;
use JchOptimize\Core\Settings\Settings;
use JchOptimize\Core\Settings\SettingsRegistry;

defined('_WP_EXEC') or die('Restricted access');

/**
 * On WordPress the Download ID is a plain persisted setting the admin
 * enters directly (see `Settings::PRO_DOWNLOADID`) - unlike Joomla, there is
 * no separate update-site/license-key subsystem to read it from. Mirrors
 * `View\OptimizeImageHtml::loadResources()`, which already reads it the same
 * way for the image-optimization flow.
 */
final class DownloadId implements DownloadIdInterface
{
    private const APPLICATION_SECRET = '11e603aa';

    public function __construct(private readonly SettingsRegistry $params)
    {
    }

    public function getCredentials(): array
    {
        return ['dlid' => $this->params->getString(Settings::PRO_DOWNLOADID), 'secret' => self::APPLICATION_SECRET];
    }
}
