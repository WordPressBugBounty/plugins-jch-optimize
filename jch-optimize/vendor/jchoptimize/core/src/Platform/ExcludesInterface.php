<?php

/**
 * JCH Optimize - Performs several front-end optimizations for fast downloads
 *
 * @package   jchoptimize/core
 * @author    Samuel Marshall <samuel@jch-optimize.net>
 * @copyright Copyright (c) 2022 Samuel Marshall / JCH Optimize
 * @license   GNU/GPLv3, or later. See LICENSE file
 *
 *  If LICENSE file missing, see <http://www.gnu.org/licenses/>.
 */

namespace JchOptimize\Core\Platform;

use function defined;

defined('_JCH_EXEC') or die('Restricted access');

interface ExcludesInterface
{
    /**
     *
     * @return string
     */
    public function extensions(): string;

    /**
     * Files or inline content the platform always leaves where they are in the head
     *
     * @param string $type js or css
     * @param string $section file or script
     *
     * @return list<array{url?: string, script?: string, ieo?: string, dontmove?: string}|string>
     *     For js, rows with a url or script pattern; for css, patterns
     */
    public function head(string $type, string $section = 'file'): array;

    /**
     * Files or inline content the platform always leaves where they are in the body
     *
     * @param string $type js or css
     * @param string $section file or script
     *
     * @return list<array{url?: string, script?: string, ieo?: string, dontmove?: string}|string>
     *     For js, rows with a url or script pattern; for css, patterns
     */
    public function body(string $type, string $section = 'file'): array;

    /**
     * @param string $url
     *
     * @return bool
     */
    public function editors(string $url): bool;

    /**
     * @return list<string> Patterns of the files Smart Combine groups, in order
     */
    public function smartCombine(): array;
}
