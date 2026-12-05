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

namespace JchOptimize\Core\Admin\OptimizedImages;

use JchOptimize\Core\Database\Schema;
use JchOptimize\Core\Platform\DatabaseInterface;
use JchOptimize\Core\TypeCast;

use function addcslashes;
use function array_chunk;
use function array_key_exists;
use function array_map;
use function defined;
use function implode;
use function is_array;
use function json_decode;
use function json_encode;
use function sha1;
use function trim;

use const JSON_UNESCAPED_SLASHES;

defined('_JCH_EXEC') or die('Restricted access');

/**
 * The records in the `jchoptimize_image_records` table (Schema::IMAGE_RECORDS), one row for each image, so a site
 * with hundreds of thousands of optimized images reads only the rows it looks up. Only on MySQL and MariaDB, and only
 * in the Pro edition, which ships the Schema.
 *
 * @internal
 */
final class DatabaseImageRecordStore implements ImageRecordStoreInterface
{
    /** Rows written, or keys matched, by one statement. */
    private const CHUNK = 200;

    /** @var array<string, ImageRecord|false> Rows read in this request, false for none, by key */
    private array $cache = [];

    private function __construct(private DatabaseInterface $db)
    {
    }

    /**
     * The store, creating the table when an update hasn't yet; null when the database can't hold it.
     */
    public static function open(DatabaseInterface $db): ?self
    {
        if (!$db->isMySql()) {
            return null;
        }

        if (!self::tableExists($db)) {
            (new Schema($db))->install();

            if (!self::tableExists($db)) {
                return null;
            }
        }

        return new self($db);
    }

    public function get(string $key): ?ImageRecord
    {
        if (!array_key_exists($key, $this->cache)) {
            $rows = $this->db->fetchAll(
                'SELECT `hash`, `original`, `made`, `size`, `at` FROM ' . $this->table()
                . ' WHERE `path_hash` = ' . $this->db->quote(sha1($key))
            );
            $this->cache[$key] = isset($rows[0]) ? ($this->fromRow($rows[0]) ?? false) : false;
        }

        return $this->cache[$key] ?: null;
    }

    public function put(array $records, bool $keepExisting = false): void
    {
        $columns = ['hash', 'original', 'made', 'size', 'at'];

        foreach (array_chunk($records, self::CHUNK, true) as $chunk) {
            $values = [];

            foreach ($chunk as $key => $record) {
                $values[] = '(' . implode(', ', [
                    $this->db->quote(sha1((string)$key)),
                    $this->db->quote((string)$key),
                    $this->db->quote($record->hash),
                    $record->original ? '1' : '0',
                    $this->db->quote((string)json_encode($record->made->toArray(), JSON_UNESCAPED_SLASHES)),
                    $record->size === null ? 'NULL' : $this->db->quote((string)json_encode($record->size)),
                    $this->db->quote($record->at),
                ]) . ')';
            }

            // VALUES() rather than a row alias, which MariaDB does not support.
            $this->db->execute(
                ($keepExisting ? 'INSERT IGNORE INTO ' : 'INSERT INTO ') . $this->table()
                . ' (`path_hash`, `path`, `hash`, `original`, `made`, `size`, `at`) VALUES ' . implode(', ', $values)
                . ($keepExisting ? '' : ' ON DUPLICATE KEY UPDATE ' . implode(', ', array_map(
                    static fn(string $column): string => "`{$column}` = VALUES(`{$column}`)",
                    $columns
                )))
            );

            foreach ($chunk as $key => $record) {
                if ($keepExisting) {
                    unset($this->cache[(string)$key]);
                } else {
                    $this->cache[(string)$key] = $record;
                }
            }
        }
    }

    public function delete(array $keys): void
    {
        foreach (array_chunk($keys, self::CHUNK) as $chunk) {
            $this->db->execute('DELETE FROM ' . $this->table() . ' WHERE ' . $this->matching($chunk));

            foreach ($chunk as $key) {
                $this->cache[$key] = false;
            }
        }
    }

    public function originalsDeleted(?array $keys): void
    {
        if ($keys === null) {
            $this->db->execute('UPDATE ' . $this->table() . ' SET `original` = 0');
            $this->cache = [];

            return;
        }

        foreach (array_chunk($keys, self::CHUNK) as $chunk) {
            $this->db->execute('UPDATE ' . $this->table() . ' SET `original` = 0 WHERE ' . $this->matching($chunk));

            foreach ($chunk as $key) {
                unset($this->cache[$key]);
            }
        }
    }

    public function count(): int
    {
        $rows = $this->db->fetchAll('SELECT COUNT(*) AS `n` FROM ' . $this->table());

        return TypeCast::toInt($rows[0]['n'] ?? 0);
    }

    /**
     * @phpstan-impure Schema::install() creates the table between two calls
     */
    private static function tableExists(DatabaseInterface $db): bool
    {
        // SHOW TABLES doesn't fail when the table is missing, which a SELECT would, logging an error on WordPress.
        $name = trim($db->tableName(Schema::IMAGE_RECORDS), '`"');

        return $db->fetchAll('SHOW TABLES LIKE ' . $db->quote(addcslashes($name, '\\_%'))) !== [];
    }

    private function table(): string
    {
        return $this->db->tableName(Schema::IMAGE_RECORDS);
    }

    /**
     * @param list<string> $keys
     */
    private function matching(array $keys): string
    {
        return '`path_hash` IN (' . implode(', ', array_map(
            fn(string $key): string => $this->db->quote(sha1($key)),
            $keys
        )) . ')';
    }

    /**
     * @param array<string, string|null> $row
     */
    private function fromRow(array $row): ?ImageRecord
    {
        $made = json_decode((string)$row['made'], true);
        $size = $row['size'] !== null ? json_decode($row['size'], true) : null;

        return ImageRecord::fromArray([
            'hash' => $row['hash'],
            'original' => TypeCast::toInt($row['original']) === 1,
            'made' => is_array($made) ? $made : [],
            'size' => $size,
            'at' => $row['at'] ?? '',
        ]);
    }
}
