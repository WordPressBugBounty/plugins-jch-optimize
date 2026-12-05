<?php

/**
 * JCH Optimize - Performs several front-end optimizations for fast downloads
 *
 * @package   jchoptimize/core
 * @author    Samuel Marshall <samuel@jch-optimize.net>
 * @copyright Copyright (c) 2022 Samuel Marshall / JCH Optimize
 * @license   GNU/GPLv3, or later. See LICENSE file
 *
 *  If LICENSE file missing, see <http://www.gnu.org/licenses/>.
 */

namespace JchOptimize\Core\PageCache;

use JchOptimize\Core\Platform\CacheInterface;

use function defined;
use function ob_end_clean;

defined('_JCH_EXEC') or die('Restricted access');

class CachedResponseEmitter
{
    /**
     * The Server-Timing entry a page the page cache serves is sent with. Page Experience's collector reads it from
     * the page's navigation timing, so the busiest pages can say which page views the page cache served.
     */
    public const SERVER_TIMING_NAME = 'jch-cache';

    public const SERVER_TIMING = self::SERVER_TIMING_NAME . ';desc=hit';

    public function __construct(private CacheInterface $cacheUtils)
    {
    }

    public function prepare(CachedPage $data): ?CachedPage
    {
        return $this->cacheUtils->prepareDataFromCache($data);
    }

    public function emit(CachedPage $data): void
    {
        while (@ob_end_clean()) {
        }

        $this->cacheUtils->outputData($this->withServerTiming($data));
    }

    /**
     * The page as it is sent: with the Server-Timing entry that says the page cache served it. Not stored with the
     * page, since a captured copy of it (PageCache::setCaptureCache()) gets the entry from its folder's .htaccess.
     */
    public function withServerTiming(CachedPage $data): CachedPage
    {
        return new CachedPage(
            $data->body,
            [...$data->headers, new ResponseHeader('Server-Timing', self::SERVER_TIMING)]
        );
    }
}
