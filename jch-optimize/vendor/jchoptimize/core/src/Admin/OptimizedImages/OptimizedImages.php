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
use JchOptimize\Core\Platform\PathsInterface;
use JchOptimize\Core\Settings\Settings;
use JchOptimize\Core\TypeCast;
use Throwable;

use function abs;
use function array_diff_key;
use function array_flip;
use function array_map;
use function date;
use function defined;
use function dirname;
use function fclose;
use function file;
use function file_exists;
use function file_get_contents;
use function flock;
use function fopen;
use function ftruncate;
use function function_exists;
use function fwrite;
use function getimagesize;
use function imagecolorat;
use function imagecopyresampled;
use function imagecreatefromstring;
use function imagecreatetruecolor;
use function imagesx;
use function imagesy;
use function in_array;
use function is_array;
use function is_dir;
use function is_file;
use function json_decode;
use function json_encode;
use function mkdir;
use function pathinfo;
use function rawurldecode;
use function rewind;
use function scandir;
use function sha1_file;
use function str_replace;
use function stream_get_contents;
use function unlink;

use const DIRECTORY_SEPARATOR;
use const FILE_IGNORE_NEW_LINES;
use const FILE_SKIP_EMPTY_LINES;
use const JSON_PRETTY_PRINT;
use const JSON_UNESCAPED_SLASHES;
use const LOCK_EX;
use const LOCK_UN;
use const PATHINFO_EXTENSION;
use const PATHINFO_FILENAME;

defined('_JCH_EXEC') or die('Restricted access');

/**
 * The record of what Optimize Images did to each image, in `.jch/jch.json` at the site root, and the originals it keeps
 * in the backup folder (the analysis service's docs/decisions/image-metering.md, "Optimizing from the original").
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
 * Replaces the plain list of optimized files (`.jch/jch-api2.txt`), which migrate() turns into records.
 */
class OptimizedImages implements LoggerAwareInterface
{
    use LoggerAwareTrait;

    public const BACKUP_FOLDER_NAME = 'jch_optimize_backup_images';

    private const FILE = 'jch.json';

    private const LEGACY_FILE = 'jch-api2.txt';

    private const VERSION = 1;

    /** Grayscale thumbnails of an original and its optimized image differ by less than this, on average. */
    private const SAME_PICTURE = 16;

    /** Above this many pixels an image isn't decoded to compare it with its backup (the memory it would take). */
    private const COMPARE_MAX_PIXELS = 25_000_000;

    /** @var array<string, ImageRecord>|null By masked path */
    private ?array $records = null;

    public function __construct(private PathsInterface $paths, private AdminHelper $adminHelper)
    {
    }

    public function file(): string
    {
        return $this->folder() . DIRECTORY_SEPARATOR . self::FILE;
    }

    public function get(string $image): ?ImageRecord
    {
        return $this->records()[$this->key($image)] ?? null;
    }

    public function has(string $image): bool
    {
        return $this->get($image) !== null;
    }

    public function count(): int
    {
        return \count($this->records());
    }

    /**
     * Whether the image's outputs give everything the wanted profile asks for, and it is still the file the plugin
     * left in place.
     */
    public function isUpToDate(string $image, ImageProfile $wanted): bool
    {
        $record = $this->get($image);

        return $record !== null && !$this->isReplaced($image, $record) && $record->made->covers($wanted);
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

        $this->update(function (array $stored) use ($records): array {
            foreach ($records as $image => $record) {
                $stored[$this->key($image)] = $record;
            }

            return $stored;
        });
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
            $now = @getimagesize($image);
            $was = @getimagesize($backup);

            if ($now !== false && $was !== false && ($now[0] !== $was[0] || $now[1] !== $was[1])) {
                $size = [$now[0], $now[1]];
            }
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

        $this->update(fn(array $stored): array => array_diff_key($stored, array_flip($keys)));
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

        $this->update(function (array $stored) use ($keys): array {
            foreach ($stored as $key => $record) {
                if ($keys === null || in_array($key, $keys, true)) {
                    $stored[$key] = $record->withOriginal(false);
                }
            }

            return $stored;
        });
    }

    /**
     * Turns the list of optimized files of earlier versions (`.jch/jch-api2.txt`) into records, once, and deletes it.
     * Each listed image gets the hash of its file now, and the copies found for it on disk (WebP, AVIF, responsive
     * widths); how it was compressed is unknown. Its backup is kept as its original only when it still shows the same
     * picture: one that doesn't belongs to an image that was replaced since, which mustn't be optimized from it.
     */
    public function migrate(): bool
    {
        $legacy = $this->folder() . DIRECTORY_SEPARATOR . self::LEGACY_FILE;

        if (!is_file($legacy)) {
            return false;
        }

        $root = $this->paths->rootPath();
        $records = [];

        foreach (file($legacy, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
            $image = str_replace('[ROOT]', $root, $line);

            if (!is_file($image)) {
                continue;
            }

            $backup = $this->backupPath($image);
            $original = is_file($backup) && $this->isSamePicture($backup, $image);

            if (is_file($backup) && !$original) {
                $this->logger?->warning(
                    'Optimize images: the backup of {file} shows another picture, so it isn\'t used as its original',
                    ['file' => $this->adminHelper->maskFileName($image)]
                );
            }

            $record = $this->recordFor($image, $this->copiesOnDisk($image), $original);

            if ($record !== null) {
                $records[$image] = $record;
            }
        }

        // Records already kept (another request migrated first) win over the list.
        $this->update(function (array $stored) use ($records): array {
            foreach ($records as $image => $record) {
                $stored[$this->key($image)] ??= $record;
            }

            return $stored;
        });

        @unlink($legacy);

        return true;
    }

    /**
     * The copies of an image found on disk, where Optimize Images saves them; how it was compressed is unknown.
     */
    private function copiesOnDisk(string $image): ImageProfile
    {
        $name = rawurldecode(pathinfo($this->adminHelper->contractFileName($image), PATHINFO_FILENAME));
        $extension = pathinfo($image, PATHINFO_EXTENSION);
        $nextGen = $this->paths->nextGenImagesPath() . '/' . $name;
        $responsive = $this->paths->responsiveImagePath();
        $breakpoints = [];

        foreach (is_dir($responsive) ? (scandir($responsive) ?: []) : [] as $width) {
            if (TypeCast::toInt($width) < 1) {
                continue;
            }

            foreach ([$extension, 'webp', 'avif'] as $type) {
                if (is_file("$responsive/$width/$name.$type")) {
                    $breakpoints[] = TypeCast::toInt($width);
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
        $was = @getimagesize($backup);
        $now = @getimagesize($image);

        if ($was === false || $now === false || $was[0] < 1 || $was[1] < 1 || $now[0] < 1 || $now[1] < 1) {
            return false;
        }

        if (abs($was[0] / $was[1] - $now[0] / $now[1]) > 0.02 * ($was[0] / $was[1])) {
            return false;
        }

        if (
            !function_exists('imagecreatefromstring')
            || $was[0] * $was[1] > self::COMPARE_MAX_PIXELS
            || $now[0] * $now[1] > self::COMPARE_MAX_PIXELS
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

    /**
     * @return array<string, ImageRecord>
     */
    private function records(): array
    {
        if ($this->records === null) {
            $this->migrate();
            $contents = is_file($this->file()) ? @file_get_contents($this->file()) : false;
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
        $this->protectFolder();
        $handle = @fopen($this->file(), 'c+');

        if ($handle === false) {
            $this->logger?->warning('Optimize images: couldn\'t open the record of optimized images {file}', [
                'file' => $this->file(),
            ]);

            return;
        }

        try {
            flock($handle, LOCK_EX);
            $records = $change($this->decode((string)stream_get_contents($handle)));
            $json = (string)json_encode([
                'version' => self::VERSION,
                'images' => array_map(static fn(ImageRecord $record): array => $record->toArray(), $records),
            ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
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

    /** The folder isn't served: the record lists the site's files. */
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

    private function folder(): string
    {
        return $this->paths->rootPath() . DIRECTORY_SEPARATOR . '.jch';
    }

    private function key(string $image): string
    {
        return $this->adminHelper->maskFileName($this->adminHelper->normalizePath($image));
    }
}
