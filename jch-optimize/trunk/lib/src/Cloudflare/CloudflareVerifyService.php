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

use Throwable;

use function rtrim;
use function sprintf;
use function strtolower;

class CloudflareVerifyService
{
    public function __construct(
        private CloudflareApiClient $api
    ) {
    }

    public function verify(string $token, string $zoneId, string $host): CloudflareVerifyResult
    {
        $result = new CloudflareVerifyResult();

        /*
        Token verification
        */

        $verify = $this->api->verifyToken($token);

        if (!($verify['success'] ?? false)) {
            $result->tokenMessage = '⚠ Token invalid';

            return $result;
        }

        $result->tokenValid = true;
        $result->tokenMessage = '✔ Token valid';

        /*
        Zone access
        */

        $zone = $this->api->getZone($token, $zoneId);

        if (!($zone['success'] ?? false)) {
            $result->zoneMessage =
                "⚠ Zone not accessible. Required permission: Zone → Zone → Read";

            return $result;
        }

        $result->zoneAccessible = true;
        $result->zoneMessage = '✔ Zone accessible';

        /*
         Zone host match
         */

        $zoneName = (string)($zone['result']['name'] ?? '');

        if (!$this->hostMatchesZone($host, $zoneName)) {
            $result->zoneAccessible = false;
            $result->zoneMessage = sprintf(
                "⚠ Incorrect zone: This site is running on '%s' but the provided Zone ID belongs to '%s'",
                $host,
                $zoneName
            );
        }

        /*
        Cache purge capability
        */

        $testUrl = "https://{$host}/__jch_verify__.txt";
        $cachePurgeFailMsg = "⚠ Cache purge permission missing. Required permission: Zone → Cache Purge → Purge";

        try {
            $purge = $this->api->purgeCache($token, $zoneId, [$testUrl]);

            if ($purge['success'] ?? false) {
                $result->purgeAllowed = true;
                $result->purgeMessage = '✔ Cache purge permitted';
            } else {
                $result->purgeMessage = $cachePurgeFailMsg;
            }
        } catch (Throwable $e) {
            $result->purgeMessage = $cachePurgeFailMsg;
        }

        /*
        Zone settings edit capability
        */

        $zoneEditFailMsg = "⚠ Dev mode edit not permitted. Required permission: Zone → Zone Settings → Edit ";

        try {
            $status = $this->api->getDevelopmentModeStatus($token, $zoneId);

            if ($status['success'] ?? false) {
                $current = $status['result']['value'] ?? 'off';

                $patch = $this->api->editDevelopmentMode(
                    $token,
                    $zoneId,
                    $current === 'on'
                );

                if ($patch['success'] ?? false) {
                    $result->zoneEditAllowed = true;
                    $result->zoneEditMessage = '✔ Dev mode settings edit permitted';
                } else {
                    $result->zoneEditMessage = $zoneEditFailMsg;
                }
            } else {
                $result->zoneEditAllowed = false;
                $result->zoneEditMessage = $zoneEditFailMsg;
            }
        } catch (Throwable $e) {
            $result->zoneEditMessage = $zoneEditFailMsg;
        }

        return $result;
    }

    /**
     * Host must equal the zone OR be a subdomain of the zone.
     * Examples:
     *   host=example.com, zone=example.com        ✅
     *   host=www.example.com, zone=example.com    ✅
     *   host=admin.example.com, zone=example.com  ✅
     *   host=example.net, zone=example.com        ❌
     *   host=foo.bar.com, zone=bar.com            ✅
     */
    private function hostMatchesZone(string $host, string $zone): bool
    {
        $host = strtolower(rtrim($host, '.'));
        $zone = strtolower(rtrim((string)$zone, '.'));

        if ($zone === '' || $host === '') {
            return false;
        }

        // Remove port if present
        if (str_contains($host, ':')) {
            $host = explode(':', $host, 2)[0];
        }

        // Normalize trailing dots
        $host = rtrim($host, '.');
        $zone = rtrim($zone, '.');

        if ($host === $zone) {
            return true;
        }

        return str_ends_with($host, '.' . $zone);
    }
}
