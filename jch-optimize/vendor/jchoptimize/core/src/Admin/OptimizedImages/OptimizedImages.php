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

use _JchOptimizeVendor\V91\Joomla\Filesystem\File;
use _JchOptimizeVendor\V91\Psr\Log\LoggerAwareInterface;
use _JchOptimizeVendor\V91\Psr\Log\LoggerAwareTrait;
use JchOptimize\Core\Admin\AdminHelper;
use JchOptimize\Core\Database\Schema;
use JchOptimize\Core\Platform\DatabaseInterface;
use JchOptimize\Core\Platform\PathsInterface;
use JchOptimize\Core\TypeCast;
use Throwable;

use function abs;
use function array_map;
use function class_exists;
use function date;
use function defined;
use function fclose;
use function fgets;
use function file_exists;
use function file_get_contents;
use function file_put_contents;
use function flock;
use function fopen;
use function function_exists;
use function getimagesize;
use function imagecolorat;
use function imagecopyresampled;
use function imagecreatefromstring;
use function imagecreatetruecolor;
use function imagesx;
use function imagesy;
use function ini_get;
use function is_dir;
use function is_file;
use function is_numeric;
use function microtime;
use function min;
use function mkdir;
use function pathinfo;
use function rawurldecode;
use function rtrim;
use function scandir;
use function sha1_file;
use function str_replace;
use function unlink;

use const DIRECTORY_SEPARATOR;
use const LOCK_EX;
use const LOCK_NB;
use const LOCK_UN;
use const PATHINFO_EXTENSION;
use const PATHINFO_FILENAME;

defined('_JCH_EXEC') or die('Restricted access');

/**
 * The record of what Optimize Images did to each image, and the originals it keeps in the backup folder (the analysis
 * service's docs/decisions/image-metering.md, "Optimizing from the original").
 *
 * - An image is optimized from its original whenever one is kept, never from its optimized file, so compression is
 *   never applied twice, and its copies (WebP, AVIF, responsive widths) are made from the full-quality image.
 * - An image is up to date when its record shows its copies were made with what the settings now ask for; one that
 *   isn't (a copy missing, other compression, another crop) is optimized again, from its original.
 * - The record keeps the hash of the file the plugin left in place: when it no longer matches, the image was replaced,
 *   so the kept original is another image's and is deleted, and the new file becomes the original.
 * - The backup folder still holds the originals, so deleting it stays a matter of deleting one folder; an image whose
 *   original was deleted is then optimized from its optimized file.
 *
 * The records are kept in the table Schema::IMAGE_RECORDS where the site's database is MySQL or MariaDB and the
 * edition is Pro, and otherwise in `.jch/jch.json`, which every read loads whole
 * (JsonImageRecordStore). migrate() moves `.jch/jch.json` into the table, and the plain list of optimized files of
 * earlier versions (`.jch/jch-api2.txt`) into whichever store is used, a batch at a time.
 */
class OptimizedImages implements LoggerAwareInterface
{
    use LoggerAwareTrait;

    public const BACKUP_FOLDER_NAME = 'jch_optimize_backup_images';

    /** How long migrate() works by default: in a background task, or once after an update. */
    public const MIGRATE_SECONDS = 20.0;

    private const FILE = 'jch.json';

    private const LEGACY_FILE = 'jch-api2.txt';

    /** How many lines of the legacy list are migrated, so the next migration goes on from there. */
    private const LEGACY_OFFSET_FILE = 'jch-api2.offset';

    /** Held by the request migrating, so only one does at a time. */
    private const LOCK_FILE = 'migrate.lock';

    /** How long a request that reads the records helps with an unfinished migration, once. */
    private const READ_MIGRATE_SECONDS = 2.0;

    /** Kept free of PHP's time limit, for the image being compared and the last save. */
    private const TIME_LIMIT_MARGIN = 15;

    /** Images migrated between saves, so a request stopped by force loses at most these. */
    private const MIGRATE_BATCH = 200;

    /** Grayscale thumbnails of an original and its optimized image differ by less than this, on average. */
    private const SAME_PICTURE = 16;

    /** Above this many pixels an image isn't decoded to compare it with its backup (the memory it would take). */
    private const COMPARE_MAX_PIXELS = 25_000_000;

    private ?ImageRecordStoreInterface $store = null;

    /** Whether this request has helped with an unfinished migration yet. */
    private bool $helpedMigrate = false;

    /** @var array<string, int>|null The lines of the legacy list not migrated yet */
    private ?array $pending = null;

    public function __construct(
        private PathsInterface $paths,
        private AdminHelper $adminHelper,
        private ?DatabaseInterface $db = null
    ) {
    }

    /** The records file, where the records are kept when they aren't in the database. */
    public function file(): string
    {
        return $this->folder() . DIRECTORY_SEPARATOR . self::FILE;
    }

    public function get(string $image): ?ImageRecord
    {
        $this->helpMigrate();

        return $this->store()->get($this->key($image));
    }

    /**
     * Whether the plugin optimized the image: it has a record, or is on the list of earlier versions not migrated yet.
     */
    public function has(string $image): bool
    {
        return $this->get($image) !== null || $this->isPending($image);
    }

    public function count(): int
    {
        $this->helpMigrate();

        return $this->store()->count() + \count($this->pending());
    }

    /**
     * Whether the image's outputs give everything the wanted profile asks for, and it is still the file the plugin
     * left in place. An image on the list of earlier versions that isn't migrated yet counts as up to date, as it did
     * in those versions, so it isn't optimized again in the meantime.
     */
    public function isUpToDate(string $image, ImageProfile $wanted): bool
    {
        $record = $this->get($image);

        if ($record === null) {
            return $this->isPending($image);
        }

        return !$this->isReplaced($image, $record) && $record->made->covers($wanted);
    }

    /**
     * Whether the file in place is the image's original: the plugin hasn't optimized it, or it was replaced since.
     * Only then is it kept as the original before the optimized file replaces it.
     */
    public function isOriginalInPlace(string $image): bool
    {
        $record = $this->get($image);

        return $record === null || $this->isReplaced($image, $record);
    }

    public function backupPath(string $image): string
    {
        return $this->paths->backupImagesParentDir() . self::BACKUP_FOLDER_NAME
            . '/' . $this->adminHelper->contractFileName($image);
    }

    /**
     * The image's kept original, or null when there is none: never kept, deleted since, or the image was replaced.
     */
    public function originalOf(string $image): ?string
    {
        $record = $this->get($image);
        $backup = $this->backupPath($image);

        return $record !== null && $record->original && !$this->isReplaced($image, $record) && is_file($backup)
            ? $backup
            : null;
    }

    /**
     * The file to send to the API for an image: its original when one is kept, otherwise the file in place. An image
     * replaced since it was optimized loses its record and the original kept for the image it replaced.
     */
    public function sourceOf(string $image): string
    {
        $record = $this->get($image);

        if ($record !== null && $this->isReplaced($image, $record)) {
            $backup = $this->backupPath($image);

            if ($record->original && is_file($backup)) {
                @unlink($backup);
            }

            $this->forget([$image]);
            $this->logger?->info('Optimize images: {file} was replaced since it was optimized; optimizing the new file', [
                'file' => $this->adminHelper->maskFileName($image),
            ]);

            return $image;
        }

        return $this->originalOf($image) ?? $image;
    }

    /**
     * @param array<string, ImageRecord> $records By the images' absolute paths
     */
    public function put(array $records): void
    {
        if ($records === []) {
            return;
        }

        $byKey = [];

        foreach ($records as $image => $record) {
            $byKey[$this->key((string)$image)] = $record;
        }

        $this->write(static fn(ImageRecordStoreInterface $store) => $store->put($byKey));
    }

    /**
     * What the plugin left in place for an image, as a record: its hash now, and its size when it differs from the
     * original's
     */
    public function recordFor(string $image, ImageProfile $made, bool $original): ?ImageRecord
    {
        $hash = @sha1_file($image);

        if ($hash === false) {
            return null;
        }

        $size = null;
        $backup = $this->backupPath($image);

        if ($original && is_file($backup)) {
            $size = $this->resized(@getimagesize($backup), @getimagesize($image));
        }

        return new ImageRecord($hash, $original, $made, $size, date('c'));
    }

    /**
     * Drops the records of images that are back to their original state (restored), so they are optimized like new.
     *
     * @param list<string> $images
     */
    public function forget(array $images): void
    {
        $keys = array_map($this->key(...), $images);

        $this->write(static fn(ImageRecordStoreInterface $store) => $store->delete($keys));
    }

    /**
     * Notes that the originals of these images (all of them, for null) were deleted, so their optimized files are what
     * they are optimized from from now on, and are never kept as their originals.
     *
     * @param list<string>|null $images
     */
    public function originalsDeleted(?array $images = null): void
    {
        $keys = $images === null ? null : array_map($this->key(...), $images);

        $this->write(static fn(ImageRecordStoreInterface $store) => $store->originalsDeleted($keys));
    }

    /**
     * Whether records are still to be moved: the list of earlier versions, or the records file into the database.
     */
    public function isMigrating(): bool
    {
        // The files first, so a site with nothing to move opens no store.
        return is_file($this->legacyFile())
            || (is_file($this->file()) && $this->store() instanceof DatabaseImageRecordStore);
    }

    /**
     * Moves the records into the store they are kept in, working for up to the given seconds (less when PHP's time
     * limit comes first) and saving as it goes, so the next call goes on where this one stopped. Returns whether it
     * worked on anything; false when there was nothing to move or another request is moving them.
     *
     * - The records file (`.jch/jch.json`) of a site whose records are now kept in the database is moved there whole,
     *   and deleted.
     * - The list of optimized files of earlier versions (`.jch/jch-api2.txt`) becomes records, and is deleted once all
     *   of it has. Each listed image gets the hash of its file now, and the copies found for it on disk (WebP, AVIF,
     *   responsive widths); how it was compressed is unknown. Its backup is kept as its original only when it still
     *   shows the same picture: one that doesn't belongs to an image that was replaced since, which mustn't be
     *   optimized from it. Records already kept (the image was optimized since) win over the list.
     */
    public function migrate(float $seconds = self::MIGRATE_SECONDS): bool
    {
        if (!$this->isMigrating()) {
            return false;
        }

        $this->protectFolder();
        $lock = @fopen($this->folder() . DIRECTORY_SEPARATOR . self::LOCK_FILE, 'c');

        if ($lock === false) {
            return false;
        }

        if (!flock($lock, LOCK_EX | LOCK_NB)) {
            fclose($lock);

            return false;
        }

        try {
            $deadline = $this->deadline($seconds);

            if ($this->store() instanceof DatabaseImageRecordStore && is_file($this->file())) {
                $this->moveRecordsFileToDatabase();
            }

            if (is_file($this->legacyFile())) {
                $this->migrateLegacyList($deadline);
            }
        } catch (Throwable $e) {
            $this->logger?->error('Optimize images: moving the records of optimized images failed: {error}', [
                'error' => $e->getMessage(),
            ]);
        } finally {
            $this->pending = null;
            flock($lock, LOCK_UN);
            fclose($lock);
        }

        return true;
    }

    private function moveRecordsFileToDatabase(): void
    {
        $records = (new JsonImageRecordStore($this->file(), $this->logger))->all();
        // Rows written since the update are newer than the file.
        $this->store()->put($records, true);
        @unlink($this->file());
        $this->logger?->info('Optimize images: moved {count} records of optimized images into the database', [
            'count' => \count($records),
        ]);
    }

    private function migrateLegacyList(float $deadline): void
    {
        $handle = @fopen($this->legacyFile(), 'r');

        if ($handle === false) {
            return;
        }

        $done = $this->legacyLinesDone();
        $line = 0;
        $finished = true;
        $root = $this->paths->rootPath();
        $widths = $this->responsiveWidths();
        $records = [];
        $migrated = 0;

        try {
            while (($entry = fgets($handle)) !== false) {
                if (++$line <= $done) {
                    continue;
                }

                if (microtime(true) >= $deadline) {
                    $finished = false;
                    $line--;
                    break;
                }

                $entry = rtrim($entry, "\r\n");
                $image = $entry !== '' ? str_replace('[ROOT]', $root, $entry) : '';
                $record = $image !== '' && is_file($image) ? $this->legacyRecord($image, $widths) : null;

                if ($record !== null) {
                    $records[$this->key($image)] = $record;
                    $migrated++;
                }

                if (\count($records) >= self::MIGRATE_BATCH) {
                    $this->saveLegacyBatch($records, $line);
                    $records = [];
                }
            }
        } finally {
            fclose($handle);
        }

        $this->saveLegacyBatch($records, $line);

        if ($finished) {
            @unlink($this->legacyFile());
            @unlink($this->legacyOffsetFile());
        }

        $this->logger?->info(
            $finished
                ? 'Optimize images: moved {count} images of the list of earlier versions into the records, which finishes the list'
                : 'Optimize images: moved {count} images of the list of earlier versions into the records; {line} lines of it are done',
            ['count' => $migrated, 'line' => $line]
        );
    }

    /**
     * @param array<string, ImageRecord> $records By key
     */
    private function saveLegacyBatch(array $records, int $line): void
    {
        $this->store()->put($records, true);
        // After the records: a request stopped in between migrates these images again, which changes nothing.
        @file_put_contents($this->legacyOffsetFile(), (string)$line, LOCK_EX);
    }

    private function legacyLinesDone(): int
    {
        $done = is_file($this->legacyOffsetFile()) ? @file_get_contents($this->legacyOffsetFile()) : false;

        return $done === false ? 0 : TypeCast::toInt($done);
    }

    /**
     * The record of an image on the list of earlier versions.
     *
     * @param list<int> $widths
     */
    private function legacyRecord(string $image, array $widths): ?ImageRecord
    {
        $hash = @sha1_file($image);

        if ($hash === false) {
            return null;
        }

        $backup = $this->backupPath($image);
        $original = false;
        $size = null;

        if (is_file($backup)) {
            $was = @getimagesize($backup);
            $now = @getimagesize($image);
            $original = $this->showsSamePicture($backup, $was, $image, $now);

            if ($original) {
                $size = $this->resized($was, $now);
            } else {
                $this->logger?->warning(
                    'Optimize images: the backup of {file} shows another picture, so it isn\'t used as its original',
                    ['file' => $this->adminHelper->maskFileName($image)]
                );
            }
        }

        return new ImageRecord($hash, $original, $this->copiesOnDisk($image, $widths), $size, date('c'));
    }

    /**
     * A request that uses the records while a migration is unfinished helps with it for a moment, once, so the
     * migration finishes on every platform even without a background task.
     */
    private function helpMigrate(): void
    {
        if ($this->helpedMigrate) {
            return;
        }

        $this->helpedMigrate = true;

        if ($this->isMigrating()) {
            $this->migrate(self::READ_MIGRATE_SECONDS);
        }
    }

    private function isPending(string $image): bool
    {
        $pending = $this->pending();

        return $pending !== []
            && (isset($pending[$this->key($image)]) || isset($pending[$this->adminHelper->maskFileName($image)]));
    }

    /**
     * @return array<string, int> The lines of the legacy list not migrated yet
     */
    private function pending(): array
    {
        if ($this->pending !== null) {
            return $this->pending;
        }

        $this->pending = [];
        $handle = is_file($this->legacyFile()) ? @fopen($this->legacyFile(), 'r') : false;

        if ($handle === false) {
            return $this->pending;
        }

        $done = $this->legacyLinesDone();
        $line = 0;

        while (($entry = fgets($handle)) !== false) {
            if (++$line > $done && ($entry = rtrim($entry, "\r\n")) !== '') {
                $this->pending[$entry] = 1;
            }
        }

        fclose($handle);

        return $this->pending;
    }

    /**
     * The end of the time given, or before PHP's time limit when that comes first, counted from the request's start.
     */
    private function deadline(float $seconds): float
    {
        $deadline = microtime(true) + $seconds;
        $limit = TypeCast::toInt(ini_get('max_execution_time'));

        if ($limit > 0) {
            $start = $_SERVER['REQUEST_TIME_FLOAT'] ?? null;
            $start = is_numeric($start) ? (float)$start : microtime(true);
            $deadline = min($deadline, $start + $limit - self::TIME_LIMIT_MARGIN);
        }

        return $deadline;
    }

    /**
     * @param callable(ImageRecordStoreInterface): void $change
     */
    private function write(callable $change): void
    {
        $this->helpMigrate();

        if (!$this->store() instanceof DatabaseImageRecordStore) {
            $this->protectFolder();
        }

        $change($this->store());
    }

    private function store(): ImageRecordStoreInterface
    {
        if ($this->store === null) {
            $this->store = $this->databaseStore() ?? new JsonImageRecordStore($this->file(), $this->logger);
        }

        return $this->store;
    }

    private function databaseStore(): ?DatabaseImageRecordStore
    {
        // Without a database, which the free edition isn't given (Service\Provider\Admin)
        if ($this->db === null) {
            return null;
        }

        try {
            return DatabaseImageRecordStore::open($this->db);
        } catch (Throwable $e) {
            $this->logger?->warning(
                'Optimize images: the records of optimized images can\'t be kept in the database, so they are kept in {file}: {error}',
                ['file' => $this->file(), 'error' => $e->getMessage()]
            );

            return null;
        }
    }

    /**
     * The widths Optimize Images saves responsive copies at, from the folders it saves them in.
     *
     * @return list<int>
     */
    private function responsiveWidths(): array
    {
        $responsive = $this->paths->responsiveImagePath();
        $widths = [];

        foreach (is_dir($responsive) ? (scandir($responsive) ?: []) : [] as $width) {
            if (TypeCast::toInt($width) > 0) {
                $widths[] = TypeCast::toInt($width);
            }
        }

        return $widths;
    }

    /**
     * The copies of an image found on disk, where Optimize Images saves them; how it was compressed is unknown.
     *
     * @param list<int> $widths
     */
    private function copiesOnDisk(string $image, array $widths): ImageProfile
    {
        $name = rawurldecode(pathinfo($this->adminHelper->contractFileName($image), PATHINFO_FILENAME));
        $extension = pathinfo($image, PATHINFO_EXTENSION);
        $nextGen = $this->paths->nextGenImagesPath() . '/' . $name;
        $responsive = $this->paths->responsiveImagePath();
        $breakpoints = [];

        foreach ($widths as $width) {
            foreach ([$extension, 'webp', 'avif'] as $type) {
                if (is_file("$responsive/$width/$name.$type")) {
                    $breakpoints[] = $width;
                    break;
                }
            }
        }

        return ImageProfile::fromArray([
            'webp' => is_file("$nextGen.webp"),
            'avif' => is_file("$nextGen.avif"),
            'breakpoints' => $breakpoints,
        ]);
    }

    /**
     * Whether a backup shows the same picture as the image in place, its optimized and maybe resized file: the same
     * aspect ratio and, where they can be decoded, grayscale thumbnails that nearly match.
     */
    public function isSamePicture(string $backup, string $image): bool
    {
        return $this->showsSamePicture($backup, @getimagesize($backup), $image, @getimagesize($image));
    }

    /**
     * @param array<array-key, mixed>|false $was The backup's getimagesize()
     * @param array<array-key, mixed>|false $now The image's getimagesize()
     */
    private function showsSamePicture(string $backup, array|false $was, string $image, array|false $now): bool
    {
        if ($was === false || $now === false) {
            return false;
        }

        $wasWidth = TypeCast::toInt($was[0] ?? 0);
        $wasHeight = TypeCast::toInt($was[1] ?? 0);
        $nowWidth = TypeCast::toInt($now[0] ?? 0);
        $nowHeight = TypeCast::toInt($now[1] ?? 0);

        if ($wasWidth < 1 || $wasHeight < 1 || $nowWidth < 1 || $nowHeight < 1) {
            return false;
        }

        if (abs($wasWidth / $wasHeight - $nowWidth / $nowHeight) > 0.02 * ($wasWidth / $wasHeight)) {
            return false;
        }

        if (
            !function_exists('imagecreatefromstring')
            || $wasWidth * $wasHeight > self::COMPARE_MAX_PIXELS
            || $nowWidth * $nowHeight > self::COMPARE_MAX_PIXELS
        ) {
            return true;
        }

        $a = $this->thumbnail($backup);
        $b = $this->thumbnail($image);

        if ($a === null || $b === null) {
            return true;
        }

        $difference = 0;

        foreach ($a as $i => $value) {
            $difference += abs($value - $b[$i]);
        }

        return $difference / \count($a) < self::SAME_PICTURE;
    }

    /**
     * The image's width and height when they differ from its original's.
     *
     * @param array<array-key, mixed>|false $was
     * @param array<array-key, mixed>|false $now
     * @return array{0: int, 1: int}|null
     */
    private function resized(array|false $was, array|false $now): ?array
    {
        if ($was === false || $now === false) {
            return null;
        }

        $size = [TypeCast::toInt($now[0] ?? 0), TypeCast::toInt($now[1] ?? 0)];

        return $size === [TypeCast::toInt($was[0] ?? 0), TypeCast::toInt($was[1] ?? 0)] ? null : $size;
    }

    /**
     * @return list<int>|null 16 x 16 grayscale values
     */
    private function thumbnail(string $file): ?array
    {
        try {
            $contents = @file_get_contents($file);
            $image = $contents !== false ? @imagecreatefromstring($contents) : false;

            if ($image === false) {
                return null;
            }

            $thumbnail = imagecreatetruecolor(16, 16);
            imagecopyresampled($thumbnail, $image, 0, 0, 0, 0, 16, 16, imagesx($image), imagesy($image));
            $values = [];

            for ($y = 0; $y < 16; $y++) {
                for ($x = 0; $x < 16; $x++) {
                    $rgb = imagecolorat($thumbnail, $x, $y);
                    $values[] = (int)((($rgb >> 16 & 0xFF) * 299 + ($rgb >> 8 & 0xFF) * 587 + ($rgb & 0xFF) * 114) / 1000);
                }
            }

            return $values;
        } catch (Throwable) {
            return null;
        }
    }

    private function isReplaced(string $image, ImageRecord $record): bool
    {
        $hash = @sha1_file($image);

        return $hash !== false && $hash !== $record->hash;
    }

    /** The folder isn't served: the records, the list and the lock name the site's files. */
    private function protectFolder(): void
    {
        $folder = $this->folder();

        try {
            if (!is_dir($folder)) {
                @mkdir($folder, 0755, true);
            }

            if (!file_exists($folder . '/index.html')) {
                File::write($folder . '/index.html', '<html><head><title></title></head><body></body></html>');
            }

            if (!file_exists($folder . '/.htaccess')) {
                File::write($folder . '/.htaccess', <<<APACHECONFIG
order deny,allow
deny from all

<IfModule mod_autoindex.c>
	Options -Indexes
</IfModule>
APACHECONFIG);
            }
        } catch (Throwable $e) {
            $this->logger?->warning('Optimize images: couldn\'t protect the folder {path} of the image records: {error}', [
                'path' => $folder,
                'error' => $e->getMessage(),
            ]);
        }
    }

    private function legacyFile(): string
    {
        return $this->folder() . DIRECTORY_SEPARATOR . self::LEGACY_FILE;
    }

    private function legacyOffsetFile(): string
    {
        return $this->folder() . DIRECTORY_SEPARATOR . self::LEGACY_OFFSET_FILE;
    }

    private function folder(): string
    {
        return $this->paths->rootPath() . DIRECTORY_SEPARATOR . '.jch';
    }

    private function key(string $image): string
    {
        return $this->adminHelper->maskFileName($this->adminHelper->normalizePath($image));
    }
}
