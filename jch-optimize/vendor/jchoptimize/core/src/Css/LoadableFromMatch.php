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

namespace JchOptimize\Core\Css;

/**
 * A CSS component built from the groups the parser's regex captured, instead of parsing its CSS again
 */
interface LoadableFromMatch extends CssComponents
{
    /**
     * @param array<array-key, string> $matches
     */
    public static function loadFromMatch(array $matches): static;
}
