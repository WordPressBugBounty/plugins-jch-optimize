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

use _JchOptimizeVendor\V91\Psr\Log\LoggerInterface;

use function array_diff_key;
use function array_flip;
use function array_map;
use function defined;
use function fclose;
use function file_get_contents;
use function flock;
use function fopen;
use function ftruncate;
use function fwrite;
use function in_array;
use function is_array;
use function is_file;
use function json_decode;
use function json_encode;
use function rewind;
use function stream_get_contents;

use const JSON_UNESCAPED_SLASHES;
use const LOCK_EX;
use const LOCK_UN;

defined('_JCH_EXEC') or die('Restricted access');

/**
 * The records in one JSON file, `.jch/jch.json`, for sites whose database isn't MySQL or MariaDB and for the free
 * edition. Every read loads the whole file and every change rewrites it, so it suits sites with up to some tens of
 * thousands of optimized images; the database table has no such limit.
 *
 * @internal
 */
final class JsonImageRecordStore implements ImageRecordStoreInterface
{
    private const VERSION = 1;

    /** @var array<string, ImageRecord>|null By key */
    private ?array $records = null;

    public function __construct(private string $file, private ?LoggerInterface $logger = null)
    {
    }

    public function get(string $key): ?ImageRecord
    {
        return $this->all()[$key] ?? null;
    }

    public function put(array $records, bool $keepExisting = false): void
    {
        if ($records === []) {
            return;
        }

        $this->update(static function (array $stored) use ($records, $keepExisting): array {
            foreach ($records as $key => $record) {
                if ($keepExisting) {
                    $stored[$key] ??= $record;
                } else {
                    $stored[$key] = $record;
                }
            }

            return $stored;
        });
    }

    public function delete(array $keys): void
    {
        if ($keys === []) {
            return;
        }

        $this->update(static fn(array $stored): array => array_diff_key($stored, array_flip($keys)));
    }

    public function originalsDeleted(?array $keys): void
    {
        $this->update(static function (array $stored) use ($keys): array {
            foreach ($stored as $key => $record) {
                if ($keys === null || in_array($key, $keys, true)) {
                    $stored[$key] = $record->withOriginal(false);
                }
            }

            return $stored;
        });
    }

    public function count(): int
    {
        return \count($this->all());
    }

    /**
     * @return array<string, ImageRecord> By key
     */
    public function all(): array
    {
        if ($this->records === null) {
            $contents = is_file($this->file) ? @file_get_contents($this->file) : false;
            $this->records = $this->decode($contents === false ? '' : $contents);
        }

        return $this->records;
    }

    /**
     * Reads, changes and writes the records under a lock, so requests optimizing at the same time don't lose each
     * other's records.
     *
     * @param callable(array<string, ImageRecord>): array<string, ImageRecord> $change
     */
    private function update(callable $change): void
    {
        $handle = @fopen($this->file, 'c+');

        if ($handle === false) {
            $this->logger?->warning('Optimize images: couldn\'t open the record of optimized images {file}', [
                'file' => $this->file,
            ]);

            return;
        }

        try {
            flock($handle, LOCK_EX);
            $records = $change($this->decode((string)stream_get_contents($handle)));
            $json = (string)json_encode([
                'version' => self::VERSION,
                'images' => array_map(static fn(ImageRecord $record): array => $record->toArray(), $records),
            ], JSON_UNESCAPED_SLASHES);
            ftruncate($handle, 0);
            rewind($handle);
            fwrite($handle, $json);
            $this->records = $records;
        } finally {
            flock($handle, LOCK_UN);
            fclose($handle);
        }
    }

    /**
     * @return array<string, ImageRecord>
     */
    private function decode(string $contents): array
    {
        $data = $contents !== '' ? json_decode($contents, true) : null;
        $records = [];

        foreach (is_array($data) && is_array($data['images'] ?? null) ? $data['images'] : [] as $key => $record) {
            $record = is_array($record) ? ImageRecord::fromArray($record) : null;

            if ($record !== null) {
                $records[(string)$key] = $record;
            }
        }

        return $records;
    }
}
