<?php

/**
 * JCH Optimize - Performs several front-end optimizations for fast downloads
 *
 * @package   jchoptimize/core
 * @author    Samuel Marshall <samuel@jch-optimize.net>
 * @copyright Copyright (c) 2025 Samuel Marshall / JCH Optimize
 * @license   GNU/GPLv3, or later. See LICENSE file
 *
 *  If LICENSE file missing, see <http://www.gnu.org/licenses/>.
 */

namespace JchOptimize\Core\Cloudflare;

use _JchOptimizeVendor\V91\Psr\Log\LoggerAwareInterface;
use _JchOptimizeVendor\V91\Psr\Log\LoggerAwareTrait;
use JchOptimize\Core\Settings\Settings;
use JchOptimize\Core\Settings\SettingsRegistry;
use Throwable;

use function array_chunk;
use function json_encode;
use function sprintf;

class CloudflareManager implements LoggerAwareInterface
{
    use LoggerAwareTrait;

    /**
     * The most URLs one purge request takes on every Cloudflare plan
     */
    private const MAX_URLS_PER_PURGE = 30;

    public function __construct(private SettingsRegistry $params, private CloudflareApiClient $api)
    {
    }

    private function getToken(): string
    {
        return trim((string)$this->params->get(Settings::CF_API_TOKEN));
    }

    private function getZoneId(): string
    {
        return trim((string)$this->params->get(Settings::CF_ZONE_ID));
    }

    private function isEnabled(): bool
    {
        return $this->params->isEnabled(Settings::CF_ENABLE);
    }

    /**
     * @param string[]|null $urls The URLs to purge, or null to purge everything
     */
    public function purge(?array $urls = null): void
    {
        if (!$this->isEnabled()) {
            return;
        }

        $token = $this->getToken();
        $zoneId = $this->getZoneId();

        if (!$token || !$zoneId) {
            return;
        }

        // Cloudflare takes a limited number of URLs in each request
        foreach ($urls ? array_chunk($urls, self::MAX_URLS_PER_PURGE) : [null] as $batch) {
            $this->purgeBatch($token, $zoneId, $batch);
        }
    }

    /**
     * @param string[]|null $urls
     */
    private function purgeBatch(string $token, string $zoneId, ?array $urls): void
    {
        try {
            $data = $this->api->purgeCache($token, $zoneId, $urls);

            if (!empty($data['success'])) {
                $this->logger?->debug('Cloudflare purge OK (' . ($urls ? 'files' : 'everything') . ')');

                return;
            }

            $errors = isset($data['errors']) ? json_encode($data['errors']) : 'unknown';
            $this->logger?->debug(sprintf('Cloudflare purge failed: errors: %s', $errors));
        } catch (Throwable $e) {
            $this->logger?->error($e->getMessage());
        }
    }

    public function setDevelopmentMode(bool $enabled): void
    {
        if (!$this->isEnabled()) {
            return;
        }

        $zoneId = $this->getZoneId();
        $token = $this->getToken();

        if (!$zoneId || !$token) {
            return;
        }

        try {
            $data = $this->api->editDevelopmentMode($token, $zoneId, $enabled);

            if (!empty($data['success'])) {
                $this->logger?->debug('Cloudflare dev mode edit OK');

                return;
            }

            $errors = isset($data['errors']) ? json_encode($data['errors']) : 'unknown';
            $this->logger?->debug(sprintf('Cloudflare dev mode edit failed: errors: %s', $errors));
        } catch (Throwable $e) {
            $this->logger?->error($e->getMessage());
        }
    }

    public function isDevelopmentMode(): ?bool
    {
        if (!$this->isEnabled()) {
            return null;
        }

        $zoneId = $this->getZoneId();
        $token = $this->getToken();
        if (!$zoneId || !$token) {
            return null;
        }

        try {
            $data = $this->api->getDevelopmentModeStatus($token, $zoneId);

            if (!empty($data['result']['value'])) {
                return $data['result']['value'] === 'on';
            }
        } catch (Throwable $e) {
        }

        return null;
    }

    public function detectModeDrift(bool $jchIsProduction): ?bool
    {
        $cfDevMode = $this->isDevelopmentMode();

        if ($cfDevMode === null) {
            return null; // cannot determine
        }

        $expectedDevMode = !$jchIsProduction;

        return $cfDevMode !== $expectedDevMode;
    }

    public function __serialize(): array
    {
        return ['key' => 'jch_cf_dev_mode_check'];
    }
}
