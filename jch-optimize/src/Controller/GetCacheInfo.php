<?php

/**
 * JCH Optimize - Performs several front-end optimizations for fast downloads
 *
 * @package   jchoptimize/wordpress-platform
 * @author    Samuel Marshall <samuel@jch-optimize.net>
 * @copyright Copyright (c) 2023 Samuel Marshall / JCH Optimize
 * @license   GNU/GPLv3, or later. See LICENSE file
 *
 * If LICENSE file missing, see <http://www.gnu.org/licenses/>.
 */

namespace JchOptimize\WordPress\Controller;

use _JchOptimizeVendor\V91\Joomla\Input\Input;
use JchOptimize\Core\Model\CacheMaintainer;
use JchOptimize\Core\Mvc\Controller;
use JchOptimize\WordPress\Plugin\Capabilities;

use function json_encode;

class GetCacheInfo extends Controller
{
    use AuthorizesAdminRequestsTrait;

    public function __construct(private CacheMaintainer $cacheMaintainer, ?Input $input)
    {
        parent::__construct($input);
    }

    public function execute(): bool
    {
        $this->authorizeAnyCapability(['manage_options', Capabilities::CLEAR_PAGE_CACHE]);

        [$size, $numFiles] = $this->cacheMaintainer->getCacheSize();

        $body = json_encode([
                'size'     => $size,
                'numFiles' => $numFiles
        ]);

        echo $body;

        return true;
    }
}
