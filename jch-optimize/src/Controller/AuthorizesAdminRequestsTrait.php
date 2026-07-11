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

namespace JchOptimize\WordPress\Controller;

use function current_user_can;
use function wp_die;

trait AuthorizesAdminRequestsTrait
{
    /**
     * @param string|string[] $capabilities
     */
    private function authorizeAnyCapability(string|array $capabilities): bool
    {
        foreach ((array)$capabilities as $capability) {
            if (current_user_can($capability)) {
                return true;
            }
        }

        wp_die('', '', ['response' => 403]);

        return false;
    }

    private function authorizeManageOptions(): bool
    {
        return $this->authorizeAnyCapability('manage_options');
    }
}
