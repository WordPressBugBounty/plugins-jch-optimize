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

namespace JchOptimize\WordPress\Model;

use _JchOptimizeVendor\V91\Joomla\Registry\Registry;
use _JchOptimizeVendor\V91\Psr\Http\Message\UploadedFileInterface;
use Exception;
use JchOptimize\Core\Mvc\Model;
use JchOptimize\Core\Settings\SettingsRegistry;
use JchOptimize\Core\Settings\Settings;

use function array_key_exists;
use function array_unique;
use function in_array;
use function pathinfo;
use function strtolower;
use function update_option;

use const PATHINFO_EXTENSION;

class BulkSettings extends Model
{
    /**
     * Left out of exports, so an import must not erase them.
     */
    private const SECRETS = [Settings::CF_API_TOKEN, Settings::REDIS_SERVER_PASSWORD, Settings::PRO_DOWNLOADID];

    public function setDefaultSettings(): bool
    {
        return update_option('jch-optimize_settings', []);
    }

    public function exportSettings(): string
    {
        $params = new SettingsRegistry($this->state->toArray());

        foreach (self::SECRETS as $secret) {
            $params->remove($secret);
        }

        return $params->toString();
    }

    public function importSettings(UploadedFileInterface $uploadedFile): void
    {
        $clientFilename = $uploadedFile->getClientFilename();

        if (
            $clientFilename === null
            || strtolower(pathinfo($clientFilename, PATHINFO_EXTENSION)) !== 'json'
        ) {
            throw new Exception('Only JSON settings files can be imported.');
        }

        $clientMediaType = strtolower((string)$uploadedFile->getClientMediaType());

        $allowedMediaTypes = ['application/json', 'application/octet-stream', 'text/json', 'text/plain'];

        if ($clientMediaType !== '' && !in_array($clientMediaType, $allowedMediaTypes, true)) {
            throw new Exception('Invalid settings file type.');
        }

        $stream = $uploadedFile->getStream();
        $stream->rewind();
        $uploadedSettings = (new SettingsRegistry())->loadString($stream->getContents());

        $uploadedData = $uploadedSettings->toArray();
        $merge = (bool)($uploadedData['merge'] ?? false);
        unset($uploadedData['merge']);
        $uploadedSettings = new SettingsRegistry($uploadedData);

        if ($merge) {
            $this->mergeSettings($uploadedSettings);
        } else {
            foreach (self::SECRETS as $secret) {
                if (!array_key_exists($secret->value, $uploadedData) && $this->state->exists($secret->value)) {
                    $uploadedSettings->set($secret, $this->state->get($secret->value));
                }
            }

            $this->setState(new Registry($uploadedSettings->toArray()));
            update_option('jch-optimize_settings', $uploadedSettings->toArray());
        }
    }

    private function mergeSettings(SettingsRegistry $uploadedSettings): void
    {
        foreach ($uploadedSettings->toArray() as $setting => $value) {
            $setting = Settings::from($setting);
            if (is_array($value)) {
                $mergedSetting = array_unique(array_merge($this->state->get($setting->value, []), $value));
            } else {
                $mergedSetting = $value;
            }

            $this->state->set($setting->value, $mergedSetting);
        }

        update_option('jch-optimize_settings', $this->state->toArray());
    }
}
