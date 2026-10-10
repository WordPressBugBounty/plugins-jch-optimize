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

final class CloudflareVerifyResult
{
    public bool $tokenValid = false;
    public bool $zoneAccessible = false;
    public bool $purgeAllowed = false;
    public bool $zoneEditAllowed = false;

    public ?string $tokenMessage = null;
    public ?string $zoneMessage = null;
    public ?string $purgeMessage = null;
    public ?string $zoneEditMessage = null;

    public function toArray(): array
    {
        return [
            'success' => true,
            'token_status' => $this->tokenValid,
            'zone_read' => $this->zoneAccessible,
            'purge_ok' => $this->purgeAllowed,
            'settings_edit_ok' => $this->zoneEditAllowed,
            'messages' => [
                'token' => $this->tokenMessage,
                'zone' => $this->zoneMessage,
                'purge' => $this->purgeMessage,
                'settings' => $this->zoneEditMessage
            ]
        ];
    }
}
