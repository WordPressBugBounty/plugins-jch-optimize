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

namespace JchOptimize\Core\Http;

use _JchOptimizeVendor\V91\Composer\CaBundle\CaBundle;
use _JchOptimizeVendor\V91\GuzzleHttp\Client;
use _JchOptimizeVendor\V91\GuzzleHttp\HandlerStack;
use _JchOptimizeVendor\V91\GuzzleHttp\RequestOptions;
use _JchOptimizeVendor\V91\Psr\Http\Message\UriInterface;

use function defined;
use function is_string;

defined('_JCH_EXEC') or die('Restricted access');

/**
 * Builds the HTTP clients the plugin uses, all with the same options: the container's shared client, and clients
 * that need their own handler stack, such as Optimize Images' retrying one
 */
final class HttpClientFactory
{
    public function __construct(private UriInterface $baseUri)
    {
    }

    public function create(?HandlerStack $handler = null): Client
    {
        $options = [
            'base_uri' => $this->baseUri,
            RequestOptions::HTTP_ERRORS => false,
            RequestOptions::VERIFY => CaBundle::getBundledCaBundlePath(),
            RequestOptions::TIMEOUT => 5,
            RequestOptions::CONNECT_TIMEOUT => 5,
            RequestOptions::READ_TIMEOUT => 5,
            RequestOptions::HEADERS => [
                'Accept-Encoding' => 'identity',
                'User-Agent' => is_string($_SERVER['HTTP_USER_AGENT'] ?? null) ? $_SERVER['HTTP_USER_AGENT'] : '*',
            ],
        ];

        if ($handler !== null) {
            $options['handler'] = $handler;
        }

        return new Client($options);
    }
}
