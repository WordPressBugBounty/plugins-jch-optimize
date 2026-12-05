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
use JchOptimize\Core\Settings\BulkImportMode;
use JchOptimize\Core\Settings\LegacySettingValues;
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
    public function setDefaultSettings(): bool
    {
        // The run panel's enrollment and keys survive a reset (Settings::siteOwned())
        return update_option('jch-optimize_settings', $this->siteOwned());
    }

    /**
     * The site's own run-panel settings (Settings::siteOwned()) as they are now, to keep through a reset or an import.
     *
     * @return array<string, mixed>
     */
    private function siteOwned(): array
    {
        $kept = [];

        foreach (Settings::siteOwned() as $setting) {
            if ($this->state->exists($setting->value)) {
                $kept[$setting->value] = $this->state->get($setting->value);
            }
        }

        return $kept;
    }

    public function exportSettings(): string
    {
        $params = new SettingsRegistry($this->state->toArray());

        // Credentials (Settings::secrets()) and the run panel's settings (Settings::siteOwned()) stay on the site
        foreach ([...Settings::secrets(), ...Settings::siteOwned()] as $secret) {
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

        // A file exported before a setting's format changed is read in the current format.
        $uploadedData = LegacySettingValues::upgrade($uploadedSettings->toArray());
        $mode = BulkImportMode::fromFile($uploadedData['merge'] ?? false);
        unset($uploadedData['merge']);

        // The run panel's enrollment and keys are this site's, whatever the file holds (Settings::siteOwned())
        foreach (Settings::siteOwned() as $setting) {
            unset($uploadedData[$setting->value]);
        }

        $uploadedSettings = new SettingsRegistry($uploadedData);

        if ($mode === BulkImportMode::Overwrite) {
            $this->overwriteSettings($uploadedSettings);
        } elseif ($mode === BulkImportMode::Merge) {
            $this->mergeSettings($uploadedSettings);
        } else {
            // Exports leave the credentials out (Settings::secrets()), so the site keeps its own.
            foreach (Settings::secrets() as $secret) {
                if (!array_key_exists($secret->value, $uploadedData) && $this->state->exists($secret->value)) {
                    $uploadedSettings->set($secret, $this->state->get($secret->value));
                }
            }

            $settings = $this->siteOwned() + $uploadedSettings->toArray();
            $this->setState(new Registry($settings));
            update_option('jch-optimize_settings', $settings);
        }
    }

    /**
     * Each setting the file holds replaces the site's, lists included; the rest stay as they are (BulkImportMode::
     * Overwrite).
     */
    private function overwriteSettings(SettingsRegistry $uploadedSettings): void
    {
        foreach ($uploadedSettings->toArray() as $setting => $value) {
            $this->state->set(Settings::from($setting)->value, $value);
        }

        update_option('jch-optimize_settings', $this->state->toArray());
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
