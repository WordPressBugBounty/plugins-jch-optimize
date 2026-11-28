<?php

/**
 * JCH Optimize - Performs several front-end optimizations for fast downloads
 *
 * @package   jchoptimize/core
 * @author    Samuel Marshall <samuel@jch-optimize.net>
 * @copyright Copyright (c) 2022 Samuel Marshall / JCH Optimize
 * @license   GNU/GPLv3, or later. See LICENSE file
 *
 * If LICENSE file missing, see <http://www.gnu.org/licenses/>.
 */

namespace JchOptimize\Core;

use Exception;
use JchOptimize\Core\FeatureHelpers\AvifWebp;
use JchOptimize\Core\Settings\SettingsRegistry;
use JchOptimize\Core\SystemUri\SystemUriResolverInterface;

use function defined;
defined('_JCH_EXEC') or die('Restricted access');

trait SerializableTrait
{
    /**
     * @return array<string, mixed>
     */
    public function __serialize(): array
    {
        return $this->serializedArray();
    }

    /**
     * @return array<string, mixed>
     */
    private function serializedArray(): array
    {
        try {
            $webpUsage = $this->getContainer()->get(AvifWebp::class)->getCanIUse();
        } catch (Exception $e) {
            $webpUsage = true;
        }

        $currentUri = $this->getContainer()->get(SystemUriResolverInterface::class)->currentUri();

        return [
            'params' => $this->params->toArray(),
            'version' => $this->getContainer()->get(\JchOptimize\Core\Build\VersionInterface::class)->getRelease(),
            'scheme' => $currentUri->getScheme(),
            'authority' => $currentUri->getAuthority(),
            'webpUsage' => $webpUsage
        ];
    }

    /**
     * @param array<string, mixed> $data
     */
    public function __unserialize(array $data): void
    {
        $this->params = new SettingsRegistry(is_array($data['params'] ?? null) ? $data['params'] : []);
    }
}
