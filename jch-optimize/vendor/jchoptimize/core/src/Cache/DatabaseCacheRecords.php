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

use _JchOptimizeVendor\V91\Psr\Log\LoggerAwareInterface;
use _JchOptimizeVendor\V91\Psr\Log\LoggerAwareTrait;
use Closure;
use JchOptimize\Core\Database\Schema;
use JchOptimize\Core\Exception\RuntimeException;
use JchOptimize\Core\PageCache\PageCacheRepository;
use JchOptimize\Core\PageCache\PageListCriteria;
use JchOptimize\Core\PageCache\PageRecord;
use JchOptimize\Core\Platform\DatabaseInterface;
use JchOptimize\Core\Preview\PreviewOverlay;
use JchOptimize\Core\TypeCast;
use Throwable;

use function addcslashes;
use function array_chunk;
use function array_filter;
use function array_map;
use function array_unique;
use function array_values;
use function defined;
use function explode;
use function implode;
use function max;
use function sha1;
use function sort;
use function time;
use function trim;

defined('_JCH_EXEC') or die('Restricted access');

/**
 * The cache records in the site's MySQL database (Schema::FREE_TABLES), so finding the pages that use an item, the
 * pages at a URL, or a page of the Page Cache list is a query.
 *
 * The tables are created the first time they're needed, when an update hasn't created them yet.
 */
final class DatabaseCacheRecords implements CacheRecordsInterface, LoggerAwareInterface
{
    use LoggerAwareTrait;

    /**
     * Rows written, or ids matched, by one statement
     */
    private const CHUNK = 200;

    private const COLUMNS = '`id`, `kind`, `url`, `device`, `adapter`, `captured`, `mtime`, `size`, `captured_size`';

    private ?bool $ready = null;

    public function __construct(private DatabaseInterface $db)
    {
    }

    public function addItems(array $itemIds): void
    {
        $itemIds = $this->nonEmpty($itemIds);

        if ($itemIds === []) {
            return;
        }

        try {
            $this->ensureTables();
            $now = (string)time();

            foreach (array_chunk($itemIds, self::CHUNK) as $chunk) {
                // IGNORE keeps the time each item was first used: it expires that long after
                $this->db->execute(
                    'INSERT IGNORE INTO ' . $this->table(Schema::CACHE_ITEMS) . ' (`id`, `created`) VALUES '
                    . implode(', ', array_map(fn(string $id): string => '(' . $this->db->quote($id) . ", {$now})", $chunk))
                );
            }
        } catch (Throwable $e) {
            $this->logger?->debug('Couldn\'t record the cache items: {error}', ['error' => $e->getMessage()]);
        }
    }

    public function removeItem(string $itemId): bool
    {
        try {
            $this->ensureTables();
            $this->db->execute(
                'DELETE FROM ' . $this->table(Schema::CACHE_ITEMS) . ' WHERE `id` = ' . $this->db->quote($itemId)
            );
            $this->db->execute(
                'DELETE FROM ' . $this->table(Schema::PAGE_CACHE_ITEMS) . ' WHERE `item_id` = ' . $this->db->quote($itemId)
            );

            return true;
        } catch (Throwable $e) {
            $this->logger?->warning('Couldn\'t delete the record of the cache item {item}: {error}', [
                'item' => $itemId,
                'error' => $e->getMessage(),
            ]);

            return false;
        }
    }

    public function itemIds(): iterable
    {
        $this->ensureTables();

        foreach ($this->db->fetchAll('SELECT `id` FROM ' . $this->table(Schema::CACHE_ITEMS)) as $row) {
            $id = TypeCast::toString($row['id'] ?? '');

            if ($id !== '') {
                yield $id;
            }
        }
    }

    public function savePage(PageRecord $page, array $itemIds): bool
    {
        try {
            $this->ensureTables();
            $this->replaceItemsOf($page->id, $itemIds);
            // The page's row is written last, so a page is only found once its items are
            $this->db->execute(
                'INSERT INTO ' . $this->table(Schema::PAGE_CACHE)
                . ' (`id`, `kind`, `url`, `url_hash`, `device`, `adapter`, `captured`, `mtime`, `size`, `captured_size`) VALUES ' . $this->row($page)
                . ' ON DUPLICATE KEY UPDATE ' . implode(', ', array_map(
                    static fn(string $column): string => "`{$column}` = VALUES(`{$column}`)",
                    ['kind', 'url', 'url_hash', 'device', 'adapter', 'captured', 'mtime', 'size', 'captured_size']
                ))
            );

            return true;
        } catch (Throwable $e) {
            $this->logger?->warning('Couldn\'t record the cached page {url}: {error}', [
                'url' => $page->url,
                'error' => $e->getMessage(),
            ]);

            return false;
        }
    }

    public function saveLinks(PageRecord $page, array $itemIds): void
    {
        try {
            $existing = $this->getPage($page->id);

            if ($existing?->isCachedPage()) {
                return;
            }

            $itemIds = $this->nonEmpty($itemIds);

            if (
                $existing !== null
                && $existing->url === $page->url
                && $existing->device === $page->device
                && $existing->adapter === $page->adapter
                && $this->itemsOf($page->id) === $itemIds
            ) {
                return;
            }

            $this->replaceItemsOf($page->id, $itemIds);
            $this->db->execute(
                'REPLACE INTO ' . $this->table(Schema::PAGE_CACHE)
                . ' (`id`, `kind`, `url`, `url_hash`, `device`, `adapter`, `captured`, `mtime`, `size`, `captured_size`) VALUES ' . $this->row($page)
            );
        } catch (Throwable $e) {
            $this->logger?->debug('Couldn\'t list the cache items of {url}: {error}', [
                'url' => $page->url,
                'error' => $e->getMessage(),
            ]);
        }
    }

    public function getPage(string $id): ?PageRecord
    {
        if ($id === '') {
            return null;
        }

        $this->ensureTables();
        $rows = $this->db->fetchAll(
            'SELECT ' . self::COLUMNS . ' FROM ' . $this->table(Schema::PAGE_CACHE) . ' WHERE `id` = ' . $this->db->quote($id)
        );

        return isset($rows[0]) ? $this->toPage($rows[0]) : null;
    }

    public function removePage(string $id): bool
    {
        try {
            $this->ensureTables();
            $this->db->execute(
                'DELETE FROM ' . $this->table(Schema::PAGE_CACHE) . ' WHERE `id` = ' . $this->db->quote($id)
            );
            $this->db->execute(
                'DELETE FROM ' . $this->table(Schema::PAGE_CACHE_ITEMS) . ' WHERE `page_id` = ' . $this->db->quote($id)
            );

            return true;
        } catch (Throwable $e) {
            $this->logger?->warning('Couldn\'t delete the record of the cached page {id}: {error}', [
                'id' => $id,
                'error' => $e->getMessage(),
            ]);

            return false;
        }
    }

    public function setCaptured(string $id, bool $captured, int $size = 0): void
    {
        try {
            $this->ensureTables();
            $this->db->execute(
                'UPDATE ' . $this->table(Schema::PAGE_CACHE) . ' SET `captured` = ' . ($captured ? '1' : '0')
                . ', `captured_size` = ' . ($captured ? max(0, $size) : 0)
                . ' WHERE `id` = ' . $this->db->quote($id)
            );
        } catch (Throwable $e) {
            $this->logger?->debug('Couldn\'t record that {id} is in the capture cache: {error}', [
                'id' => $id,
                'error' => $e->getMessage(),
            ]);
        }
    }

    public function cachedPagesSize(): CacheSize
    {
        $this->ensureTables();
        // A cached page is a file in the page cache, and a captured one has three static files: the page, its
        // gzipped copy and its headers
        $rows = $this->db->fetchAll(
            'SELECT COALESCE(SUM(`size` + `captured_size`), 0) AS `bytes`, COUNT(*) + 3 * COALESCE(SUM(`captured`), 0)'
            . ' AS `files` FROM ' . $this->table(Schema::PAGE_CACHE)
            . ' WHERE `kind` = ' . $this->db->quote(PageCacheRepository::PAGE_CACHE_TAG)
        );

        return new CacheSize(
            max(0, TypeCast::toInt($rows[0]['bytes'] ?? 0)),
            max(0, TypeCast::toInt($rows[0]['files'] ?? 0))
        );
    }

    public function cachedPages(): iterable
    {
        $this->ensureTables();

        foreach (
            $this->db->fetchAll(
                'SELECT ' . self::COLUMNS . ' FROM ' . $this->table(Schema::PAGE_CACHE)
                . ' WHERE `kind` = ' . $this->db->quote(PageCacheRepository::PAGE_CACHE_TAG)
            ) as $row
        ) {
            yield $this->toPage($row);
        }
    }

    public function cachedPagesAt(array $urls): array
    {
        $this->ensureTables();
        $pages = [];

        foreach (array_chunk(array_values(array_unique($urls)), self::CHUNK) as $chunk) {
            $rows = $this->db->fetchAll(
                'SELECT ' . self::COLUMNS . ' FROM ' . $this->table(Schema::PAGE_CACHE)
                . ' WHERE `kind` = ' . $this->db->quote(PageCacheRepository::PAGE_CACHE_TAG)
                . ' AND `url_hash` IN (' . implode(', ', array_map(
                    fn(string $url): string => $this->db->quote(sha1($url)),
                    $chunk
                )) . ')'
            );

            foreach ($rows as $row) {
                $page = $this->toPage($row);

                // The hash finds the rows, the URL itself decides
                foreach ($chunk as $url) {
                    if ($page->url === $url) {
                        $pages[] = $page;
                        break;
                    }
                }
            }
        }

        return $pages;
    }

    public function findCachedPages(PageListCriteria $criteria, int $offset, int $limit): array
    {
        $this->ensureTables();
        $direction = $criteria->direction === 'DESC' ? 'DESC' : 'ASC';
        $column = match ($criteria->orderBy) {
            'id' => '`id`',
            'url' => '`url`',
            'device' => '`device`',
            'adapter' => '`adapter`',
            'http-request' => '`captured`',
            default => '`mtime`',
        };

        $rows = $this->db->fetchAll(
            'SELECT ' . self::COLUMNS . ' FROM ' . $this->table(Schema::PAGE_CACHE) . $this->where($criteria)
            . " ORDER BY {$column} {$direction}, `id` {$direction}"
            . ($limit > 0 ? ' LIMIT ' . (int)$limit . ' OFFSET ' . max(0, $offset) : '')
        );

        return array_map($this->toPage(...), $rows);
    }

    public function countCachedPages(PageListCriteria $criteria): int
    {
        $this->ensureTables();
        $rows = $this->db->fetchAll(
            'SELECT COUNT(*) AS `n` FROM ' . $this->table(Schema::PAGE_CACHE) . $this->where($criteria)
        );

        return max(0, TypeCast::toInt($rows[0]['n'] ?? 0));
    }

    public function findExpired(int $itemsBefore, int $pagesBefore, Closure $timeIsUp): ExpiredRecords
    {
        $this->ensureTables();
        $pages = array_map($this->toPage(...), $this->db->fetchAll(
            'SELECT ' . self::COLUMNS . ' FROM ' . $this->table(Schema::PAGE_CACHE)
            . ' WHERE `kind` = ' . $this->db->quote(PageCacheRepository::PAGE_CACHE_TAG)
            . ' AND `mtime` < ' . $pagesBefore
        ));

        $items = [];

        foreach (
            $this->db->fetchAll(
                'SELECT `id` FROM ' . $this->table(Schema::CACHE_ITEMS) . ' WHERE `created` < ' . $itemsBefore
            ) as $row
        ) {
            $id = TypeCast::toString($row['id'] ?? '');

            if ($id !== '') {
                $items[] = $id;
            }
        }

        $pagesByItem = [];

        foreach ($items as $item) {
            $pagesByItem[$item] = [];
        }

        $columns = implode(', ', array_map(
            static fn(string $column): string => 'p.' . trim($column),
            explode(',', self::COLUMNS)
        ));

        foreach (array_chunk($items, self::CHUNK) as $chunk) {
            $rows = $this->db->fetchAll(
                "SELECT pi.`item_id`, {$columns} FROM " . $this->table(Schema::PAGE_CACHE_ITEMS) . ' pi'
                . ' JOIN ' . $this->table(Schema::PAGE_CACHE) . ' p ON p.`id` = pi.`page_id`'
                . ' WHERE pi.`item_id` IN (' . implode(', ', array_map($this->db->quote(...), $chunk)) . ')'
            );

            foreach ($rows as $row) {
                $pagesByItem[TypeCast::toString($row['item_id'] ?? '')][] = $this->toPage($row);
            }
        }

        return new ExpiredRecords($pages, $items, $pagesByItem);
    }

    public function clear(): bool
    {
        try {
            $this->ensureTables();

            foreach (Schema::FREE_TABLES as $table) {
                $this->db->execute('DELETE FROM ' . $this->table($table));
            }

            return true;
        } catch (Throwable $e) {
            $this->logger?->warning('Couldn\'t delete the cache records: {error}', ['error' => $e->getMessage()]);

            return false;
        }
    }

    /**
     * @throws RuntimeException When the tables don't exist and can't be created
     */
    private function ensureTables(): void
    {
        if ($this->ready === true) {
            return;
        }

        if (!$this->tablesAreCurrent()) {
            // Creates the tables, or adds the columns an earlier version's tables lack
            (new Schema($this->db))->install(false);

            if (!$this->tablesAreCurrent()) {
                throw new RuntimeException('The cache records\' tables couldn\'t be created');
            }
        }

        $this->ready = true;
    }

    /**
     * The tables exist, with the columns this version added (Schema::VERSION 7). An update creates them, but
     * WordPress's free plugin has nothing that runs on an update but the cache clean.
     *
     * @phpstan-impure
     */
    private function tablesAreCurrent(): bool
    {
        if (!$this->tablesExist()) {
            return false;
        }

        return $this->db->fetchAll(
            'SHOW COLUMNS FROM ' . $this->table(Schema::PAGE_CACHE) . ' LIKE ' . $this->db->quote('captured\\_size')
        ) !== [];
    }

    /**
     * Schema::install() creates the tables in order, so the last one exists only when they all do
     *
     * @phpstan-impure
     */
    private function tablesExist(): bool
    {
        // SHOW TABLES doesn't fail when the table is missing, which a SELECT would, logging an error on WordPress
        $name = trim($this->db->tableName(Schema::CACHE_ITEMS), '`"');

        return $this->db->fetchAll('SHOW TABLES LIKE ' . $this->db->quote(addcslashes($name, '\\_%'))) !== [];
    }

    /**
     * @param list<string> $itemIds
     */
    private function replaceItemsOf(string $pageId, array $itemIds): void
    {
        $this->db->execute(
            'DELETE FROM ' . $this->table(Schema::PAGE_CACHE_ITEMS) . ' WHERE `page_id` = ' . $this->db->quote($pageId)
        );

        foreach (array_chunk($this->nonEmpty($itemIds), self::CHUNK) as $chunk) {
            $this->db->execute(
                'INSERT IGNORE INTO ' . $this->table(Schema::PAGE_CACHE_ITEMS) . ' (`page_id`, `item_id`) VALUES '
                . implode(', ', array_map(
                    fn(string $itemId): string => '(' . $this->db->quote($pageId) . ', ' . $this->db->quote($itemId) . ')',
                    $chunk
                ))
            );
        }
    }

    public function pageItemIds(string $pageId): array
    {
        $this->ensureTables();

        return $this->itemsOf($pageId);
    }

    /**
     * @return list<string> Sorted
     */
    private function itemsOf(string $pageId): array
    {
        $ids = [];

        foreach (
            $this->db->fetchAll(
                'SELECT `item_id` FROM ' . $this->table(Schema::PAGE_CACHE_ITEMS)
                . ' WHERE `page_id` = ' . $this->db->quote($pageId)
            ) as $row
        ) {
            $ids[] = TypeCast::toString($row['item_id'] ?? '');
        }

        sort($ids);

        return $ids;
    }

    private function where(PageListCriteria $criteria): string
    {
        $conditions = ['`kind` = ' . $this->db->quote(PageCacheRepository::PAGE_CACHE_TAG)];

        // An optimization run's previews aren't the site's pages (PageRecord::isPreview())
        foreach (['?', '&'] as $separator) {
            $conditions[] = '`url` NOT LIKE ' . $this->db->quote(
                '%' . $separator . $this->like(PreviewOverlay::QUERY_PARAM) . '=%'
            );
        }

        if ($criteria->search !== '') {
            $conditions[] = '`url` LIKE ' . $this->db->quote('%' . $this->like($criteria->search) . '%');
        }

        if ($criteria->device !== '') {
            $conditions[] = '`device` = ' . $this->db->quote($criteria->device);
        }

        if ($criteria->adapter !== '') {
            $conditions[] = '`adapter` = ' . $this->db->quote($criteria->adapter);
        }

        if ($criteria->olderThan > 0) {
            $conditions[] = '`mtime` <= ' . ($criteria->now - $criteria->olderThan);
        }

        if ($criteria->newerThan > 0) {
            $conditions[] = '`mtime` > ' . ($criteria->now - $criteria->newerThan);
        }

        if ($criteria->captured !== null) {
            $conditions[] = '`captured` = ' . ($criteria->captured ? '1' : '0');
        }

        return ' WHERE ' . implode(' AND ', $conditions);
    }

    private function like(string $value): string
    {
        return addcslashes($value, '\\%_');
    }

    private function row(PageRecord $page): string
    {
        return '(' . implode(', ', [
            $this->db->quote($page->id),
            $this->db->quote($page->kind),
            $this->db->quote($page->url),
            $this->db->quote(sha1($page->url)),
            $this->db->quote($page->device),
            $this->db->quote($page->adapter),
            $page->captured ? '1' : '0',
            (string)($page->mtime > 0 ? $page->mtime : time()),
            (string)max(0, $page->size),
            (string)($page->captured ? max(0, $page->capturedSize) : 0),
        ]) . ')';
    }

    /**
     * @param array<string, string|null> $row
     */
    private function toPage(array $row): PageRecord
    {
        return new PageRecord(
            TypeCast::toString($row['id'] ?? ''),
            TypeCast::toString($row['kind'] ?? ''),
            TypeCast::toString($row['url'] ?? ''),
            TypeCast::toString($row['device'] ?? ''),
            TypeCast::toString($row['adapter'] ?? ''),
            TypeCast::toInt($row['mtime'] ?? 0),
            TypeCast::toInt($row['captured'] ?? 0) === 1,
            TypeCast::toInt($row['size'] ?? 0),
            TypeCast::toInt($row['captured_size'] ?? 0)
        );
    }

    private function table(string $name): string
    {
        return $this->db->tableName($name);
    }

    /**
     * @param list<string> $ids
     * @return list<non-empty-string> Sorted, without repeats
     */
    private function nonEmpty(array $ids): array
    {
        $ids = array_values(array_unique(array_filter($ids, static fn(string $id): bool => $id !== '')));
        sort($ids);

        return $ids;
    }
}
