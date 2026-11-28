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

use JsonSerializable;

use function defined;

defined('_JCH_EXEC') or die('Restricted access');

/**
 * One line of a log, as the Logs page shows it
 */
final class LogEntry implements JsonSerializable
{
    /**
     * @param string|null $time Null, as is the level and the context, for a line that isn't a record, such as one
     *     written by hand or by an older version
     * @param array<array-key, mixed>|null $context
     */
    public function __construct(
        public readonly ?string $time,
        public readonly ?string $level,
        public readonly string $message,
        public readonly ?array $context
    ) {
    }

    /**
     * @return array{time: string|null, level: string|null, message: string, context: array<array-key, mixed>|null}
     */
    public function jsonSerialize(): array
    {
        return [
            'time' => $this->time,
            'level' => $this->level,
            'message' => $this->message,
            'context' => $this->context,
        ];
    }
}
