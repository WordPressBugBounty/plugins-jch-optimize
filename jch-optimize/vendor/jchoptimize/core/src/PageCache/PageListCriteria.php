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

use function defined;
use function explode;
use function in_array;
use function mb_stripos;
use function strcasecmp;
use function strcmp;
use function strtoupper;

defined('_JCH_EXEC') or die('Restricted access');

/**
 * The filters and ordering of the Page Cache list, which the cache records apply: in a query where they are in the
 * database, otherwise to each page they read (matches(), compare()).
 */
final class PageListCriteria
{
    /**
     * The columns the list can be ordered by
     */
    public const COLUMNS = ['id', 'url', 'device', 'adapter', 'http-request', 'mtime'];

    /**
     * @param string $search Part of the URL, in any case
     * @param int $olderThan Only pages stored at least this many seconds ago, 0 for any
     * @param int $newerThan Only pages stored less than this many seconds ago, 0 for any
     * @param bool|null $captured Only pages the capture cache holds (true) or doesn't (false), null for any
     * @param string $orderBy One of COLUMNS
     * @param 'ASC'|'DESC' $direction
     * @param int $now The time the ages are measured from
     */
    public function __construct(
        public readonly string $search = '',
        public readonly string $device = '',
        public readonly string $adapter = '',
        public readonly int $olderThan = 0,
        public readonly int $newerThan = 0,
        public readonly ?bool $captured = null,
        public readonly string $orderBy = 'mtime',
        public readonly string $direction = 'ASC',
        public readonly int $now = 0
    ) {
    }

    /**
     * From the filter_ and list_ values the platforms' models have
     *
     * @param array<string, string> $filters Values keyed by filter_ and the field
     * @param string $fullOrdering Such as 'mtime ASC'
     * @param bool $hasCaptureCache Whether the edition has a capture cache; the http-request filter means nothing
     *                              without one
     */
    public static function fromFilters(array $filters, string $fullOrdering, bool $hasCaptureCache, int $now): self
    {
        $parts = explode(' ', $fullOrdering);
        $orderBy = in_array($parts[0], self::COLUMNS, true) ? $parts[0] : 'mtime';
        $direction = strtoupper($parts[1] ?? 'ASC') === 'DESC' ? 'DESC' : 'ASC';
        $httpRequest = $filters['filter_http-request'] ?? '';

        return new self(
            $filters['filter_search'] ?? '',
            $filters['filter_device'] ?? '',
            $filters['filter_adapter'] ?? '',
            (int)($filters['filter_time-1'] ?? 0),
            (int)($filters['filter_time-2'] ?? 0),
            $hasCaptureCache && $httpRequest !== '' ? $httpRequest === 'yes' : null,
            $orderBy,
            $direction,
            $now
        );
    }

    public function matches(PageRecord $page): bool
    {
        if ($this->olderThan > 0 && $this->now < $page->mtime + $this->olderThan) {
            return false;
        }

        if ($this->newerThan > 0 && $this->now >= $page->mtime + $this->newerThan) {
            return false;
        }

        if ($this->search !== '' && mb_stripos($page->url, $this->search) === false) {
            return false;
        }

        if ($this->device !== '' && $page->device !== $this->device) {
            return false;
        }

        if ($this->adapter !== '' && $page->adapter !== $this->adapter) {
            return false;
        }

        return $this->captured === null || $page->captured === $this->captured;
    }

    /**
     * In the list's order, then by id, so pages that sort the same keep their place from one page of the list to the
     * next
     */
    public function compare(PageRecord $a, PageRecord $b): int
    {
        $result = match ($this->orderBy) {
            'id' => strcmp($a->id, $b->id),
            // In any case, as the database's collation orders them
            'url' => strcasecmp($a->url, $b->url),
            'device' => strcmp($a->device, $b->device),
            'adapter' => strcmp($a->adapter, $b->adapter),
            'http-request' => $a->captured <=> $b->captured,
            default => $a->mtime <=> $b->mtime,
        };

        if ($this->direction === 'DESC') {
            $result = -$result;
        }

        return $result !== 0 ? $result : strcmp($a->id, $b->id);
    }
}
