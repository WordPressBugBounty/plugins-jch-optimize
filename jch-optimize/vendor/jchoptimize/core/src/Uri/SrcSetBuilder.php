<?php

/**
 * JCH Optimize - Performs several front-end optimizations for fast downloads
 *
 *  @package   jchoptimize/core
 *  @author    Samuel Marshall <samuel@jch-optimize.net>
 *  @copyright Copyright (c) 2026 Samuel Marshall / JCH Optimize
 *  @license   GNU/GPLv3, or later. See LICENSE file
 *
 *  If LICENSE file missing, see <http://www.gnu.org/licenses/>.
 */

namespace JchOptimize\Core\Uri;

final class SrcSetBuilder
{
    /**
     * @param list<SrcSetCandidate> $candidates
     */
    public static function build(array $candidates): string
    {
        return implode(', ', array_map(
            fn(SrcSetCandidate $c): string => HtmlUriPrinter::print($c->uri) . ' ' . $c->descriptor,
            $candidates
        ));
    }
}
