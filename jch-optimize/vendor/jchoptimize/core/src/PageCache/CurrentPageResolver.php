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

use _JchOptimizeVendor\V91\GuzzleHttp\Psr7\Uri;
use _JchOptimizeVendor\V91\Psr\Http\Message\UriInterface;
use JchOptimize\Core\Settings\Settings;
use JchOptimize\Core\Settings\SettingsRegistry;
use JchOptimize\Core\SystemUri\SystemUriResolverInterface;

use function defined;

defined('_JCH_EXEC') or die('Restricted access');

class CurrentPageResolver
{
    public function __construct(
        private SettingsRegistry $params,
        private SystemUriResolverInterface $systemUriResolver
    ) {
    }

    public function resolve(): UriInterface
    {
        $pageUri = $this->systemUriResolver->currentUri();
        /** @var string[] $ignoredQueries */
        $ignoredQueries = $this->params->getArray(Settings::PAGE_CACHE_IGNORE_QUERY_VALUES);

        foreach ($ignoredQueries as $queryValue) {
            $pageUri = Uri::withoutQueryValue($pageUri, $queryValue);
        }

        return $pageUri;
    }
}
