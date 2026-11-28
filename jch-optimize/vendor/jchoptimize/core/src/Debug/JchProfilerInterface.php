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

namespace JchOptimize\Core\Debug;

interface JchProfilerInterface
{
    public function start(string $name): void;

    public function stop(): void;

    /**
     * @template T
     * @param callable(): T $fn
     * @return T
     */
    public function profile(string $name, callable $fn): mixed;

    /**
     * @template T
     * @param callable(): T $fn
     * @return T
     */
    public function measure(string $name, callable $fn): mixed;
}
