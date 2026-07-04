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

namespace JchOptimize\Core\Cloudflare;

use _JchOptimizeVendor\V91\GuzzleHttp\Client;
use _JchOptimizeVendor\V91\GuzzleHttp\RequestOptions;
use _JchOptimizeVendor\V91\Psr\Http\Client\ClientInterface;

use function array_merge;
use function array_values;

class CloudflareApiClient
{
    private string $base = 'https://api.cloudflare.com/client/v4';

    /**
     * @param ClientInterface&Client $http
     */
    public function __construct(private ClientInterface $http)
    {
    }

    public function verifyToken(string $token): array
    {
        return $this->get('/user/tokens/verify', $token);
    }

    public function getZone(string $token, string $zoneId): array
    {
        return $this->get('/zones/' . $zoneId, $token);
    }

    private function request(string $method, string $uri, string $token, array $options = []): array
    {
        $response = $this->http->request(
            $method,
            $this->base . $uri,
            array_merge([
                RequestOptions::HEADERS => [
                    'Authorization' => 'Bearer ' . $token,
                    'Content-Type' => 'application/json'
                ]
            ], $options)
        );

        return json_decode((string)$response->getBody(), true) ?: [];
    }

    public function purgeCache(string $token, string $zoneId, ?array $urls = null): array
    {
        $body = $urls && count($urls) ? ['files' => array_values($urls)] : ['purge_everything' => true];

        return $this->post(
            "/zones/{$zoneId}/purge_cache",
            $token,
            [RequestOptions::BODY => json_encode($body)]
        );
    }

    public function editDevelopmentMode(string $token, string $zoneId, bool $enabled): array
    {
        return $this->patch(
            "/zones/{$zoneId}/settings/development_mode",
            $token,
            [RequestOptions::BODY => json_encode(['value' => $enabled ? 'on' : 'off'])]
        );
    }

    public function getDevelopmentModeStatus(string $token, string $zoneId): array
    {
        return $this->get(
            "/zones/{$zoneId}/settings/development_mode",
            $token
        );
    }

    private function get(string $uri, string $token): array
    {
        return $this->request('GET', $uri, $token);
    }

    private function post(string $uri, string $token, array $options = []): array
    {
        return $this->request('POST', $uri, $token, $options);
    }

    private function patch(string $uri, string $token, array $options = []): array
    {
        return $this->request('PATCH', $uri, $token, $options);
    }
}
