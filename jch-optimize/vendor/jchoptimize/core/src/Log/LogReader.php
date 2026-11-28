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

use Throwable;

use function count;
use function defined;
use function is_array;
use function is_scalar;
use function is_string;
use function json_decode;
use function json_encode;
use function stripos;
use function trim;

use const JSON_UNESCAPED_SLASHES;
use const JSON_UNESCAPED_UNICODE;

defined('_JCH_EXEC') or die('Restricted access');

/**
 * Reads a log for the Logs page: newest first, filtered by level and text, a page at a time.
 */
final class LogReader
{
    public function __construct(private LogFile $file)
    {
    }

    /**
     * @param LogThreshold $minimum Only entries at this level or more severe. A line that isn't a
     *     record (written by hand, or by an older version) is always included, with a null level.
     * @param string $search Only entries whose message or context contains this, ignoring case.
     *
     */
    public function read(LogThreshold $minimum, string $search = '', int $offset = 0, int $limit = 100): LogEntries
    {
        $search = trim($search);
        $lines = $this->file->lines();
        $entries = [];
        $total = 0;

        for ($i = count($lines) - 1; $i >= 0; $i--) {
            $entry = $this->parse($lines[$i]);

            if ($entry->level !== null && !$this->passes($minimum, $entry->level)) {
                continue;
            }

            if ($search !== '' && !$this->matches($entry, $search)) {
                continue;
            }

            if ($total >= $offset && count($entries) < $limit) {
                $entries[] = $entry;
            }

            $total++;
        }

        return new LogEntries($entries, $total);
    }

    private function parse(string $line): LogEntry
    {
        $record = json_decode($line, true);

        if (
            !is_array($record)
            || !isset($record['level'], $record['message'])
            || !is_string($record['level'])
            || !is_scalar($record['message'])
        ) {
            return new LogEntry(null, null, $line, null);
        }

        return new LogEntry(
            is_string($record['time'] ?? null) ? $record['time'] : null,
            $record['level'],
            (string)$record['message'],
            is_array($record['context'] ?? null) ? $record['context'] : null,
        );
    }

    private function passes(LogThreshold $minimum, string $level): bool
    {
        try {
            return $minimum->allows($level);
        } catch (Throwable) {
            return true;
        }
    }

    private function matches(LogEntry $entry, string $search): bool
    {
        if (stripos($entry->message, $search) !== false) {
            return true;
        }

        return $entry->context !== null
            && stripos(
                (string)json_encode($entry->context, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
                $search
            ) !== false;
    }
}
