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

namespace JchOptimize\Core\PageCache;

use function ceil;
use function defined;
use function max;
use function min;
use function range;

defined('_JCH_EXEC') or die('Restricted access');

/**
 * The page links of a list shown a page at a time: the current page, the first, previous, next and last, and up to
 * $range page numbers around the current one, which slide along with it. For a platform without a pagination of its
 * own (WordPress); Joomla's ListModel has one.
 */
final class PageListPages
{
    /**
     * @param int<1, max> $current
     * @param list<int<1, max>> $pagesInRange
     */
    private function __construct(
        public readonly int $pageCount,
        public readonly int $current,
        public readonly int $first,
        public readonly int $last,
        public readonly ?int $previous,
        public readonly ?int $next,
        public readonly array $pagesInRange,
        public readonly int $offset,
        public readonly int $limit
    ) {
    }

    /**
     * @param int $total How many rows the list has
     * @param int $limit Rows on a page; 0 or less shows them all on one page
     * @param int $page The page asked for, kept between the first and the last
     * @param int $range How many page numbers to link to
     */
    public static function create(int $total, int $limit, int $page, int $range = 10): self
    {
        $total = max(0, $total);
        $pageCount = $limit > 0 ? (int)ceil($total / $limit) : ($total > 0 ? 1 : 0);
        $current = max(1, min($page, $pageCount));
        $range = min(max(1, $range), max(1, $pageCount));
        $delta = (int)ceil($range / 2);

        // The current page is in the middle of the range, until the range reaches the first or the last page
        if ($current - $delta > $pageCount - $range) {
            $lower = max(1, $pageCount - $range + 1);
        } else {
            $lower = max(1, $current - $delta + 1);
        }

        $upper = max($lower, min($pageCount, $lower + $range - 1));

        return new self(
            $pageCount,
            $current,
            1,
            max(1, $pageCount),
            $current > 1 ? $current - 1 : null,
            $current < $pageCount ? $current + 1 : null,
            $pageCount > 0 ? range($lower, $upper) : [],
            $limit > 0 ? ($current - 1) * $limit : 0,
            max(0, $limit)
        );
    }
}
