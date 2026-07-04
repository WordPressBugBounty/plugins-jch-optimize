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

use _JchOptimizeVendor\V91\Psr\Http\Message\UriInterface;
use JchOptimize\Core\Platform\HooksInterface;
use JchOptimize\Core\Platform\UtilityInterface;
use JchOptimize\Core\Registry;
use JchOptimize\Core\Uri\UriNormalizer;

use function defined;
use function md5;
use function serialize;

defined('_JCH_EXEC') or die('Restricted access');

class PageCacheKeyFactory
{
    public function __construct(
        private Registry $params,
        private HooksInterface $hooks,
        private UtilityInterface $utility,
        private string $adapter
    ) {
    }

    public function create(UriInterface $currentUri): string
    {
        $parts = $this->hooks->onPageCacheGetKey([]);
        $parts[] = $this->adapter;
        $parts[] = (string)UriNormalizer::pageCacheIdNormalize($currentUri);
        $parts[] = serialize($this->params);

        if (
            JCH_PRO === '1'
            && $this->params->get('pro_cache_platform', '0')
            && $this->utility->isMobile()
        ) {
            $parts[] = '__MOBILE__';
        }

        return md5(serialize($parts));
    }
}
