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

use function defined;

defined('_JCH_EXEC') or die('Restricted access');

/**
 * A page in the page cache, as the Page Cache list shows it
 */
final class PageCacheItem
{
    /**
     * @param string $httpRequest 'yes' when the capture cache also holds the page, otherwise 'no'
     */
    public function __construct(
        public readonly string $id,
        public readonly string $url,
        public readonly string $device,
        public readonly string $adapter,
        public readonly string $httpRequest,
        public readonly int $mtime
    ) {
    }

    public function withHttpRequest(string $httpRequest): self
    {
        return new self($this->id, $this->url, $this->device, $this->adapter, $httpRequest, $this->mtime);
    }

    /**
     * The value the list is ordered by for a column name of the list's ordering
     */
    public function orderingValue(string $column): int|string
    {
        return match ($column) {
            'id' => $this->id,
            'url' => $this->url,
            'device' => $this->device,
            'adapter' => $this->adapter,
            'http-request' => $this->httpRequest,
            default => $this->mtime,
        };
    }
}
