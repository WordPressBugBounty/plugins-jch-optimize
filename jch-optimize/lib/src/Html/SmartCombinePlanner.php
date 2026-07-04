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

namespace JchOptimize\Core\Html;

final class SmartCombinePlanner
{
    public const BUNDLE_LIMIT = 60000;

    public function shouldStartNewBundle(
        bool $hasExistingItems,
        bool $combineFiles,
        bool $smartCombine,
        bool $hasGroupBoundary,
        int $currentBundleSize,
        ?int $nextFileSize
    ): bool {
        if (!$hasExistingItems) {
            return false;
        }

        if (!$combineFiles) {
            return true;
        }

        if ($hasGroupBoundary) {
            return true;
        }

        if (!$smartCombine) {
            return false;
        }

        if ($nextFileSize === null) {
            return true;
        }

        if ($nextFileSize > self::BUNDLE_LIMIT) {
            return true;
        }

        return ($currentBundleSize + $nextFileSize) > self::BUNDLE_LIMIT;
    }
}
