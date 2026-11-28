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

        $this->cacheUtils->outputData($data);
    }
}
