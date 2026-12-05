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

use function array_keys;
use function defined;
use function sort;

defined('_JCH_EXEC') or die('Restricted access');

/**
 * The cache items the page being built uses (combined files, the content rows behind them, critical CSS), as
 * CacheManager::tagStorage() hands them out. The page's record lists them (PageCache::store(),
 * PageCache::storeLinks(), Cache\CacheRecordsInterface), so the expired cache cleaner knows which pages to delete with
 * an item, without a list of pages being kept, and rewritten on every page build, for each item.
 */
final class PageAssets
{
    /**
     * @var array<non-empty-string, true>
     */
    private array $ids = [];

    /**
     * @return bool Whether the id is new to this page
     */
    public function add(string $id): bool
    {
        if ($id === '' || isset($this->ids[$id])) {
            return false;
        }

        $this->ids[$id] = true;

        return true;
    }

    /**
     * For a platform that builds the page in a container of its own (WordPress)
     *
     * @param iterable<string> $ids
     */
    public function addAll(iterable $ids): void
    {
        foreach ($ids as $id) {
            $this->add($id);
        }
    }

    /**
     * Sorted, so a page built again from the same items lists them the same and its entry isn't rewritten
     *
     * @return list<non-empty-string>
     */
    public function ids(): array
    {
        $ids = array_keys($this->ids);
        sort($ids);

        return $ids;
    }

    /**
     * A process that builds more than one page (the tests) starts each one empty
     */
    public function clear(): void
    {
        $this->ids = [];
    }
}
