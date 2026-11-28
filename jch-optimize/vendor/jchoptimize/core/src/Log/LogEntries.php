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

use function defined;

defined('_JCH_EXEC') or die('Restricted access');

/**
 * A page of a log's entries, newest first
 */
final class LogEntries
{
    /**
     * @param list<LogEntry> $entries
     * @param int $total How many entries match, on every page
     */
    public function __construct(
        public readonly array $entries,
        public readonly int $total
    ) {
    }
}
