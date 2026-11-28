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

interface ProfilerInterface
{
    /**
     * @return string|null What the platform's profiler gives back for the mark, if anything
     */
    public function mark(string $text): ?string;

    public function attachProfiler(string &$html, bool $isAmpPage = false): void;

    public function start(string $text, bool $mark = false): void;

    public function stop(string $text, bool $mark = false): void;
}
