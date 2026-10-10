<?php

/**
 * JCH Optimize - Performs several front-end optimizations for fast downloads
 *
 * @package   jchoptimize/wordpress-platform
 * @author    Samuel Marshall <samuel@jch-optimize.net>
 * @copyright Copyright (c) 2020 Samuel Marshall / JCH Optimize
 * @license   GNU/GPLv3, or later. See LICENSE file
 *
 * If LICENSE file missing, see <http://www.gnu.org/licenses/>.
 */

namespace JchOptimize\WordPress\Plugin;


use JchOptimize\Core\Settings\Settings;
use _JchOptimizeVendor\V91\Joomla\DI\Container;
use _JchOptimizeVendor\V91\Joomla\DI\ContainerAwareInterface;
use _JchOptimizeVendor\V91\Joomla\DI\ContainerAwareTrait;
use _JchOptimizeVendor\V91\Joomla\Filesystem\File;
use _JchOptimizeVendor\V91\Joomla\Filesystem\Folder;
use Exception;
use FilesystemIterator;
use JchOptimize\Core\Admin\AdminHelper;
use JchOptimize\Core\Admin\AdminTasks;
use JchOptimize\Core\Model\CacheMaintainer;
use JchOptimize\Core\Settings\SettingsRegistry;
use JchOptimize\WordPress\Model\ReCache;

use function current_user_can;
use function defined;
use function delete_option;
use function dirname;
use function file_exists;
use function file_get_contents;
use function is_file;
use function is_dir;
use function json_decode;
use function md5_file;
use function rmdir;
use function touch;
use function unlink;
use function update_option;
use function wp_upload_dir;

use const ABSPATH;
use const JCH_CACHE_DIR;
use const JCH_PLUGIN_DIR;
use const WPMU_PLUGIN_DIR;

class Installer implements ContainerAwareInterface
{
    use ContainerAwareTrait;

    private ?ReCache $recache = null;

    public function __construct(
        private SettingsRegistry $params,
        private AdminTasks $tasks,
        private AdminHelper $helper,
        private CacheMaintainer $cacheMaintainer,
        Container $container
    ) {
        $this->setContainer($container);

        if ((new \JchOptimize\WordPress\Service\Edition())->isPro()) {
            $this->recache = $this->getContainer()->get(ReCache::class);
        }
    }

    /**
     * Fires when plugin is activated and create a dir.php file in plugin root containing
     * absolute path of plugin install
     */
    public function activate(): void
    {
        $this->writeDirFile();
        $this->runPrivilegedTasks();
        @unlink(self::postUpdateFlagFile());
    }

    /**
     * media/assets/jscss.php serves files to visitors with it, so it's written on any request.
     */
    public function writeDirFile(): void
    {
        $file = JCH_PLUGIN_DIR . 'dir.php';
        $absPath = ABSPATH;
        $code = <<<PHPCODE
<?php
           
\$DIR = '$absPath';
           
PHPCODE;

        File::write($file, $code);
    }

    /**
     * An update replaces the plugin folder, so dir.php is missing on the next request. The tasks that rewrite the
     * site's .htaccess file and the must-use plugin wait for an administrator who can activate plugins, instead of
     * running on a visitor's request, where a failure isn't noticed.
     */
    public function schedulePostUpdateTasks(): void
    {
        @touch(self::postUpdateFlagFile());
    }

    public function runPostUpdateTasks(): void
    {
        if (!current_user_can('activate_plugins')) {
            return;
        }

        $muPluginMissing = (new \JchOptimize\WordPress\Service\Edition())->isPro()
            && !file_exists($this->getMUPluginDir() . '/jch-optimize-mode-switcher.php');

        // Remove the flag first so concurrent requests don't repeat the work.
        if (is_file(self::postUpdateFlagFile())) {
            if (!@unlink(self::postUpdateFlagFile())) {
                return;
            }
        } elseif (!$muPluginMissing) {
            return;
        }

        $this->runPrivilegedTasks();
    }

    private function runPrivilegedTasks(): void
    {
        $this->tasks->leverageBrowserCaching();

        $this->installMUPlugin();
        $this->rescheduleRecacheCron();
    }

    private static function postUpdateFlagFile(): string
    {
        return JCH_PLUGIN_DIR . 'post_update_pending';
    }

    public function installMUPlugin(): void
    {
        if ((new \JchOptimize\WordPress\Service\Edition())->isPro()) {
            // Copy the mu-plugins in the correct folder

            $mu_folder = $this->getMUPluginDir();

            if (!is_dir($mu_folder)) {
                Folder::create($mu_folder);
            }

            $src = JCH_PLUGIN_DIR . 'mu-plugins/jch-optimize-mode-switcher.php';
            $target = $mu_folder . '/jch-optimize-mode-switcher.php';

            $header = <<<PHP
<?php

/**
 * Plugin Name: JCH Optimize Mode Switcher
 * Plugin URI: https://www.jch-optimize.net/
 * Description: Boost your WordPress site's performance with JCH Optimize as measured on PageSpeed
 * Version: {VERSION}
 * Author: Samuel Marshall
 * License: GNU/GPLv3
 */
PHP;

            $buffer = str_replace(['<?php', '{VERSION}'], [$header, (new \JchOptimize\WordPress\Service\Version())->getRelease()], file_get_contents($src));
            File::write($target, $buffer);
        }
    }

    private function getMUPluginDir(): string
    {
        $mu_folder = ABSPATH . 'wp-content/mu-plugins';
        if (defined('WPMU_PLUGIN_DIR') && WPMU_PLUGIN_DIR) {
            $mu_folder = WPMU_PLUGIN_DIR;
        }

        return $mu_folder;
    }

    public function deactivate(): void
    {
        delete_option('jch-optimize_settings');

        $this->cacheMaintainer->cleanCache();
        $this->tasks->cleanHtaccess();
        $this->deleteMUPlugin();
        $this->clearRecacheCron();
        $this->deleteFolders();
    }

    /**
     * Deletes the folders the plugin creates while it runs: the cache folder, and the next-gen and responsive images
     * in the uploads folder. Backups of optimized images are kept. WordPress doesn't ship with the cache and
     * mu-plugins folders, which other plugins use too, so they're removed only if nothing else is left in them.
     */
    private function deleteFolders(): void
    {
        foreach ([JCH_CACHE_DIR, wp_upload_dir()['basedir'] . '/jch-optimize'] as $folder) {
            try {
                if (is_dir($folder)) {
                    Folder::delete($folder);
                }
            } catch (Exception $e) {
            }
        }

        foreach ([dirname(JCH_CACHE_DIR), $this->getMUPluginDir()] as $folder) {
            if (is_dir($folder) && !(new FilesystemIterator($folder))->valid()) {
                @rmdir($folder);
            }
        }
    }

    public function deleteMUPlugin(): void
    {
        if ((new \JchOptimize\WordPress\Service\Edition())->isPro()) {
            $mu_folder = $this->getMUPluginDir();

            if (defined('WPMU_PLUGIN_DIR') && WPMU_PLUGIN_DIR) {
                $mu_folder = WPMU_PLUGIN_DIR;
            }

            try {
                File::delete($mu_folder . '/jch-optimize-mode-switcher.php');
            } catch (Exception $e) {
            }
        }
    }

    public function updateSettings(): void
    {
        //Update new Load WEBP setting
        /** @var string|null $loadWebp */
        $loadWebp = $this->params->get(Settings::LOAD_WEBP_IMAGES);
        /** @var string|null $nextGenImages */
        $nextGenImages = $this->params->get(Settings::NEXT_GEN_IMAGES);

        if (is_null($loadWebp) && $nextGenImages) {
            $this->params->set(Settings::LOAD_WEBP_IMAGES, '1');
        }

        //Update Exclude JavaScript settings
        $oldJsSettings = [
            'excludeJs_peo',
            'excludeJsComponents_peo',
            'excludeScripts_peo',
            'excludeJs',
            'excludeJsComponents',
            'excludeScripts',
            'dontmoveJs',
            'dontmoveScripts',
        ];

        $updateJsSettings = false;

        foreach ($oldJsSettings as $oldJsSetting) {
            /** @var array $oldJsSettingValue */
            $oldJsSettingValue = json_decode(json_encode($this->params->get(Settings::from($oldJsSetting))), true);

            if ($oldJsSettingValue) {
                $firstValue = array_shift($oldJsSettingValue);
                if (!isset($firstValue['url']) && !isset($firstValue['script'])) {
                    $updateJsSettings = true;
                }

                break;
            }
        }

        if ($updateJsSettings) {
            $dontMoveJs = (array)$this->params->get(Settings::EXCLUDE_JS);
            $dontMoveScripts = (array)$this->params->get(Settings::DONTMOVE_SCRIPTS);
            $this->params->remove(Settings::DONTMOVE_JS);
            $this->params->remove(Settings::DONTMOVE_SCRIPTS);

            /** @var array<string, array{ieo:string, valueType: string, dontmove: array<array-key, string>}> $excludeJsPeoSettingsMap */
            $excludeJsPeoSettingsMap = [
                'excludeJs_peo'           => [
                    'ieo'       => 'excludeJs',
                    'valueType' => 'url',
                    'dontmove'  => $dontMoveJs
                ],
                'excludeJsComponents_peo' => [
                    'ieo'       => 'excludeJsComponents',
                    'valueType' => 'url',
                    'dontmove'  => $dontMoveJs
                ],
                'excludeScripts_peo'      => [
                    'ieo'       => 'excludeScripts',
                    'valueType' => 'script',
                    'dontmove'  => $dontMoveScripts
                ]
            ];

            foreach ($excludeJsPeoSettingsMap as $excludeJsPeoSettingName => $settingsMap) {
                /** @var string[] $excludeJsPeoSetting */
            $excludeJsPeoSetting = (array)$this->params->get(Settings::from($excludeJsPeoSettingName));
            $this->params->remove(Settings::from($excludeJsPeoSettingName));
                $newExcludeJs_peo = [];
                $i = 0;

                foreach ($excludeJsPeoSetting as $excludeJsPeoSettingValue) {
                    $newExcludeJs_peo[$i][$settingsMap['valueType']] = $excludeJsPeoSettingValue;

                    foreach ($settingsMap['dontmove'] as $dontMoveValue) {
                        if (str_contains($excludeJsPeoSettingValue, $dontMoveValue)) {
                            $newExcludeJs_peo[$i]['dontmove'] = 'on';
                        }
                    }
                    $i++;
                }

                /** @var string[] $excludeJsIeoSetting */
            $excludeJsIeoSetting = $this->params->get(Settings::from($settingsMap['ieo']));
            $this->params->remove(Settings::from($settingsMap['ieo']));

                foreach ($excludeJsIeoSetting as $excludeJsIeoSettingValue) {
                    $i++;
                    $newExcludeJs_peo[$i][$settingsMap['valueType']] = $excludeJsIeoSettingValue;
                    $newExcludeJs_peo[$i]['ieo'] = 'on';

                    foreach ($settingsMap['dontmove'] as $dontMoveValue) {
                        if (str_contains($excludeJsIeoSettingValue, $dontMoveValue)) {
                            $newExcludeJs_peo[$i]['dontmove'] = 'on';
                        }
                    }
                }

            $this->params->set(Settings::from($excludeJsPeoSettingName), $newExcludeJs_peo);
            }

            update_option('jch-optimize_settings', $this->params->toArray());
        }
    }

    public function updateMUPlugins(): void
    {
        $mu_folder = $this->getMUPluginDir();

        $installedMU = $mu_folder . '/jch-optimize-mode-switcher.php';


        if (
            file_exists($installedMU)
            && md5_file(
                JCH_PLUGIN_DIR . 'mu-plugins/jch-optimize-mode-switcher.php'
            ) !== md5_file($installedMU)
        ) {
            $this->installMUPlugin();
        }
    }

    public function fixMetaFileSecurity(): void
    {
        $metaFile = $this->helper->getMetaFile();
        $metaFileDir = dirname($metaFile);

        if (
            file_exists($metaFile)
            && (!file_exists($metaFileDir . '/index.html')
                || !file_exists($metaFileDir . '/.htaccess'))
        ) {
            $optimizedFiles = $this->helper->getOptimizedFiles();
            File::delete($metaFile);

            foreach ($optimizedFiles as $files) {
                $this->helper->markOptimized($files);
            }
        }
    }

    private function rescheduleRecacheCron(): void
    {
        $this->recache?->reSchedule();
    }

    private function clearRecacheCron(): void
    {
        $this->recache?->clearSchedule();
    }
}
