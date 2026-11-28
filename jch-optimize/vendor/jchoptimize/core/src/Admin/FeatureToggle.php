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
 * A setting switched on and off from the dashboard
 */
final class FeatureToggle
{
    /**
     * @param string $name Untranslated
     * @param string $setting The stored key of the setting
     * @param string $class A class added to the button, such as warning for a feature that needs testing
     * @param ?string $script Attributes added to the button's link, instead of the ones that toggle the setting
     */
    public function __construct(
        public readonly string $name,
        public readonly string $setting,
        public readonly string $icon,
        public readonly bool $enabled,
        public readonly string $tooltip = '',
        public readonly bool $proOnly = false,
        public readonly string $class = '',
        public readonly ?string $script = null
    ) {
    }
}
