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

use function count;
use function defined;
use function explode;
use function is_array;
use function is_string;
use function trim;

defined('_JCH_EXEC') or die('Restricted access');

/**
 * A response header kept with a cached page
 */
final class ResponseHeader
{
    public function __construct(
        public readonly string $name,
        public readonly string $value
    ) {
    }

    /**
     * A header as a page cached by an earlier version holds it: a "Name: value" line, or a name and a value
     */
    public static function fromMixed(mixed $header): ?self
    {
        if (is_string($header)) {
            $parts = explode(':', $header, 2);

            return count($parts) === 2 ? new self(trim($parts[0]), trim($parts[1])) : null;
        }

        if (is_array($header) && is_string($header['name'] ?? null) && is_string($header['value'] ?? null)) {
            return new self($header['name'], $header['value']);
        }

        return null;
    }

    public function toLine(): string
    {
        return "{$this->name}: {$this->value}";
    }
}
