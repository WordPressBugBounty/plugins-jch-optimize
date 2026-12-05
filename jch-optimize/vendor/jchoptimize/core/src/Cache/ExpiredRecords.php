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

namespace JchOptimize\Core\Cache;

use JchOptimize\Core\PageCache\PageRecord;

use function defined;

defined('_JCH_EXEC') or die('Restricted access');

/**
 * What the expired cache cleaner deletes (CacheRecordsInterface::findExpired())
 */
final class ExpiredRecords
{
    /**
     * @param list<PageRecord> $pages Cached pages older than the page cache's lifetime
     * @param list<non-empty-string> $items Cache items first used longer ago than the cache's lifetime
     * @param array<string, list<PageRecord>> $pagesByItem The pages, of either kind, that use each expired item
     * @param bool $complete False when the records couldn't all be read in time: the pages and items found so far are
     *                       given, and an item's pages may be missing
     */
    public function __construct(
        public readonly array $pages = [],
        public readonly array $items = [],
        public readonly array $pagesByItem = [],
        public readonly bool $complete = true
    ) {
    }
}
