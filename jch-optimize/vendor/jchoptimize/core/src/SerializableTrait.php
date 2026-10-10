<?php

/**
 * @package     JchOptimize\Core
 * @subpackage
 *
 * @copyright   A copyright
 * @license     A "Slug" license name e.g. GPL2
 */

namespace JchOptimize\Core;

use Exception;
use JchOptimize\Core\FeatureHelpers\AvifWebp;
use JchOptimize\Core\Settings\SettingsRegistry;
use JchOptimize\Core\SystemUri\SystemUri;

use function defined;
defined('_JCH_EXEC') or die('Restricted access');

trait SerializableTrait
{
    public function __serialize(): array
    {
        return $this->serializedArray();
    }

    private function serializedArray(): array
    {
        try {
            $webpUsage = $this->getContainer()->get(AvifWebp::class)->getCanIUse();
        } catch (Exception $e) {
            $webpUsage = true;
        }

        return [
            'params' => $this->params->toArray(),
            'version' => $this->getContainer()->get(\JchOptimize\Core\Build\VersionInterface::class)->getRelease(),
            'scheme' => SystemUri::currentUri()->getScheme(),
            'authority' => SystemUri::currentUri()->getAuthority(),
            'webpUsage' => $webpUsage
        ];
    }

    public function __unserialize(array $data): void
    {
        $this->params = new SettingsRegistry($data['params'] ?? []);
    }
}
