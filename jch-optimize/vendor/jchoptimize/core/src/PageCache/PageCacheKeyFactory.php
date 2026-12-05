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
use JchOptimize\Core\Build\EditionInterface;
use JchOptimize\Core\Settings\Settings;
use JchOptimize\Core\Settings\SettingsRegistry;
use JchOptimize\Core\Uri\UriNormalizer;

use function defined;
use function md5;
use function serialize;

defined('_JCH_EXEC') or die('Restricted access');

class PageCacheKeyFactory
{
    public function __construct(
        private SettingsRegistry $params,
        private HooksInterface $hooks,
        private UtilityInterface $utility,
        private string $adapter,
        private EditionInterface $edition
    ) {
    }

    /**
     * @return non-empty-string
     * @throws InvalidPageCacheUriException For a host that isn't a domain name (an IP address), user info, or a
     *                                      scheme other than http(s)
     */
    public function create(UriInterface $currentUri): string
    {
        if (!in_array($currentUri->getScheme(), ['http', 'https'], true)
            || $currentUri->getUserInfo() !== ''
            || !filter_var($currentUri->getHost(), FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME)) {
            throw new InvalidPageCacheUriException('Invalid page cache host');
        }
        $parts = $this->hooks->onPageCacheGetKey([]);
        $parts[] = $this->adapter;
        $parts[] = (string)UriNormalizer::pageCacheIdNormalize($currentUri);
        $parts[] = serialize($this->params);

        if (
            $this->edition->isPro()
            && $this->params->isEnabled(Settings::CACHE_PLATFORM)
            && $this->utility->isMobile()
        ) {
            $parts[] = '__MOBILE__';
        }

        return md5(serialize($parts));
    }
}
