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

namespace JchOptimize\Core\Log;

use function clearstatcache;
use function defined;
use function dirname;
use function file;
use function file_put_contents;
use function filemtime;
use function filesize;
use function is_dir;
use function is_file;
use function max;
use function mkdir;
use function rename;
use function str_ends_with;
use function str_starts_with;
use function substr;
use function unlink;

use const FILE_APPEND;
use const FILE_IGNORE_NEW_LINES;
use const FILE_SKIP_EMPTY_LINES;
use const LOCK_EX;

defined('_JCH_EXEC') or die('Restricted access');

/**
 * One channel's log: a file of JSON lines that starts with a line stopping PHP. When it reaches
 * the size limit it becomes the backup (replacing the previous one) and a new file is started,
 * so a log never takes more than twice the limit.
 */
final class LogFile
{
    public const MAX_BYTES = 2 * 1024 * 1024;

    private const HEADER = "#<?php die('Forbidden.'); ?>\n";

    public function __construct(private string $path, private int $maxBytes = self::MAX_BYTES)
    {
    }

    public function path(): string
    {
        return $this->path;
    }

    /**
     * The previous file, kept after the current one reached the size limit: name.log.php -> name.1.log.php
     */
    public function backupPath(): string
    {
        return str_ends_with($this->path, '.log.php')
            ? substr($this->path, 0, -8) . '.1.log.php'
            : $this->path . '.1';
    }

    public function append(string $line): void
    {
        clearstatcache(true, $this->path);
        $size = is_file($this->path) ? (int)filesize($this->path) : 0;

        if ($size >= $this->maxBytes) {
            @rename($this->path, $this->backupPath());
            $size = 0;
        }

        if ($size === 0) {
            $directory = dirname($this->path);

            if (!is_dir($directory)) {
                @mkdir($directory, 0755, true);
            }

            $line = self::HEADER . $line;
        }

        @file_put_contents($this->path, $line . "\n", FILE_APPEND | LOCK_EX);
    }

    /**
     * The lines written, oldest first, from the backup then the current file.
     *
     * @return list<string>
     */
    public function lines(): array
    {
        $lines = [];

        foreach ([$this->backupPath(), $this->path] as $path) {
            if (!is_file($path)) {
                continue;
            }

            foreach (@file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
                if (!str_starts_with($line, '#')) {
                    $lines[] = $line;
                }
            }
        }

        return $lines;
    }

    /**
     * Bytes on disk, including the backup.
     */
    public function size(): int
    {
        $size = 0;

        foreach ([$this->backupPath(), $this->path] as $path) {
            clearstatcache(true, $path);
            $size += is_file($path) ? (int)filesize($path) : 0;
        }

        return $size;
    }

    /**
     * When it was last written to, as a Unix timestamp, or null if nothing has been.
     */
    public function modified(): ?int
    {
        $modified = 0;

        foreach ([$this->backupPath(), $this->path] as $path) {
            if (is_file($path)) {
                $modified = max($modified, (int)filemtime($path));
            }
        }

        return $modified > 0 ? $modified : null;
    }

    public function clear(): void
    {
        foreach ([$this->backupPath(), $this->path] as $path) {
            if (is_file($path)) {
                @unlink($path);
            }
        }
    }
}
