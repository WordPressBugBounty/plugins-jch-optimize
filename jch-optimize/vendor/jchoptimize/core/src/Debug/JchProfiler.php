<?php

/**
 * JCH Optimize - Performs several front-end optimizations for fast downloads
 *
 * @package   jchoptimize/core
 * @author    Samuel Marshall <samuel@jch-optimize.net>
 * @copyright Copyright (c) 2025 Samuel Marshall / JCH Optimize
 * @license   GNU/GPLv3, or later. See LICENSE file
 *
 *  If LICENSE file missing, see <http://www.gnu.org/licenses/>.
 */

namespace JchOptimize\Core\Debug;

use function str_contains;
use function str_starts_with;

final class JchProfiler implements JchProfilerInterface
{
    /** @var array<string, array{time: float, count: int, max: float}> */
    private array $stats = [];

    /** @var array<int, array{name: string, start: float}> */
    private array $rootStack = [];

    /** @var array<int, array{name: string, start: float}> */
    private array $childStack = [];

    /* -------------------------
     * Top-level entry
     * ------------------------- */
    public function profile(string $name, callable $fn): mixed
    {
        if (!$this->shouldProfile($name)) {
            return $fn();
        }

        $this->rootStack[] = [
            'name' => $name,
            'start' => microtime(true),
        ];

        try {
            return $fn();
        } finally {
            $this->stopRoot();
        }
    }

    private function stopRoot(): void
    {
        $root = array_pop($this->rootStack);

        if ($root === null) {
            return;
        }

        $duration = microtime(true) - $root['start'];

        $this->addSample($root['name'], $duration);
    }

    /* -------------------------
     * Child profiling
     * ------------------------- */
    public function start(string $name): void
    {
        // ❗ Ignore if no active root
        if (empty($this->rootStack)) {
            return;
        }

        $this->childStack[] = [
            'name' => $name,
            'start' => microtime(true),
        ];
    }

    public function stop(): void
    {
        if (empty($this->rootStack)) {
            return;
        }

        $child = array_pop($this->childStack);

        if ($child === null) {
            return;
        }

        $duration = microtime(true) - $child['start'];

        $rootName = $this->rootStack[array_key_last($this->rootStack)]['name'];

        $key = $rootName . ' > ' . $child['name'];

        $this->addSample($key, $duration);
    }

    public function measure(string $name, callable $fn): mixed
    {
        if (empty($this->rootStack)) {
            return $fn();
        }

        $this->start($name);

        try {
            return $fn();
        } finally {
            $this->stop();
        }
    }

    /* -------------------------
     * Stats
     * ------------------------- */
    private function addSample(string $key, float $duration): void
    {
        if (!isset($this->stats[$key])) {
            $this->stats[$key] = ['time' => 0.0, 'count' => 0, 'max' => 0.0];
        }

        $this->stats[$key]['time'] += $duration;
        $this->stats[$key]['count']++;

        if ($duration > $this->stats[$key]['max']) {
            $this->stats[$key]['max'] = $duration;
        }
    }

    /**
     * @return array<string, array{time: float, count: int, max: float}>
     */
    public function snapshot(): array
    {
        return $this->stats;
    }

    /**
     * @return array<string, array{time: float, count: int, max: float}>
     */
    public function filterByParent(string $parent): array
    {
        $results = [];

        foreach ($this->stats as $key => $stat) {
            if (
                $key === $parent ||
                str_starts_with($key, $parent . ' > ')
            ) {
                $results[$key] = $stat;
            }
        }

        return $results;
    }

    /**
     * @param list<string> $parents
     * @return array<string, array<string, array{time: float, count: int, max: float}>>
     */
    public function filterMany(array $parents): array
    {
        $results = [];

        foreach ($parents as $parent) {
            $results[$parent] = $this->filterByParent($parent);
        }

        return $results;
    }

    private function shouldProfile(string $name): bool
    {
        return match (true) {
            str_contains($name, 'bootstrap5') => true,
            str_starts_with($name, 'getCssContents') => true,
            default => false,
        };
    }
}
