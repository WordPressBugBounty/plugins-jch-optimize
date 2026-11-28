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
 * A button on the dashboard or an admin page
 */
final class IconButton
{
    /**
     * @param string $script Attributes added to the button's link, such as an onclick handler
     * @param list<string> $class Classes added to the button's link
     * @param string $tooltip HTML, escaped for an attribute value, shown when hovering over the button
     * @param string $details HTML shown in the button under its icon
     * @param ?bool $enabled Whether the setting the button toggles is on, or null for a button that isn't a toggle
     */
    public function __construct(
        public readonly string $id,
        public readonly string $name,
        public readonly string $icon,
        public readonly string $link = '',
        public readonly string $script = '',
        public readonly array $class = [],
        public readonly string $tooltip = '',
        public readonly bool $proOnly = false,
        public readonly bool $isPro = false,
        public readonly string $details = '',
        public readonly ?bool $enabled = null
    ) {
    }

    /**
     * A Pro feature's button in the free edition, which is shown disabled
     */
    public function isBlocked(): bool
    {
        return $this->proOnly && !$this->isPro;
    }
}
