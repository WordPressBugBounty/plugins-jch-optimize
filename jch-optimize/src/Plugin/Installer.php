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
use JchOptimize\Core\Activity\ActivityLog;
use JchOptimize\Core\Admin\AdminTasks;
use JchOptimize\Core\Database\Schema;
use JchOptimize\Core\Model\CacheMaintainer;
use JchOptimize\Core\Platform\DatabaseInterface;
use JchOptimize\Core\Settings\LegacySettingValues;
use JchOptimize\Core\Settings\SettingsRegistry;
use JchOptimize\WordPress\Model\ExpiredCache;
use JchOptimize\WordPress\Model\ImageRecordsMigration;
use JchOptimize\WordPress\Model\PageExperience;
use JchOptimize\WordPress\Model\ReCache;
use JchOptimize\WordPress\Model\ScheduledImageOptimization;

use function add_option;
use function current_user_can;
use function defined;
use function delete_option;
use function dirname;
use function file_exists;
use function file_get_contents;
use function get_current_user_id;
use function get_option;
use function is_array;
use function is_dir;
use function is_file;
use function json_decode;
use function md5_file;
use function rmdir;
use function sprintf;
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

    /**
     * @var string[]
     */
    private const IGNORED_QUERY_VALUES = [
        'utm_source',
        'utm_medium',
        'utm_campaign',
        'utm_term',
        'utm_content',
        'fbclid',
        'gclid',
        'msclkid',
    ];

    /** The version whose update was last recorded in the activity log. */
    private const VERSION_OPTION = 'jch-optimize_recorded_version';

    private ?ReCache $recache = null;

    private ?ScheduledImageOptimization $scheduledImages = null;

    public function __construct(
        private SettingsRegistry $params,
        private AdminTasks $tasks,
        private CacheMaintainer $cacheMaintainer,
        Container $container
    ) {
        $this->setContainer($container);

        if ((new \JchOptimize\WordPress\Service\Edition())->isPro()) {
            $this->recache = $this->getContainer()->get(ReCache::class);
            $this->scheduledImages = $this->getContainer()->get(ScheduledImageOptimization::class);
        }
    }

    /**
     * Fires when plugin is activated and create a dir.php file in plugin root containing
     * absolute path of plugin install
     */
    public function activate(): void
    {
        $this->setDefaultIgnoredQueryValues();
        $this->writeDirFile();
        $this->runPrivilegedTasks();
        @unlink(self::postUpdateFlagFile());
    }

    /**
     * Ad and social tracking parameters that don't change the page, so Page Cache ignores them on new installs.
     * They can't be the setting's default: a list emptied on the settings page is saved by leaving it out, which reads
     * as the default, so users couldn't clear it, and it would reach existing sites. A site that has never saved
     * settings has no option yet; reactivating the plugin on any other site keeps its list.
     */
    private function setDefaultIgnoredQueryValues(): void
    {
        if (get_option('jch-optimize_settings') !== false) {
            return;
        }

        $settings = [Settings::PAGE_CACHE_IGNORE_QUERY_VALUES->value => self::IGNORED_QUERY_VALUES];

        if (add_option('jch-optimize_settings', $settings)) {
            $this->params->set(Settings::PAGE_CACHE_IGNORE_QUERY_VALUES, self::IGNORED_QUERY_VALUES);
        }
    }

    /**
     * Rewrites saved values whose format has changed (CDN scheme digits became names, the PHP delivery options became
     * one), so the settings page selects what the site actually uses instead of falling back to the first option.
     */
    private function upgradeLegacySettingValues(): void
    {
        $settings = get_option('jch-optimize_settings');

        if (!is_array($settings) || !LegacySettingValues::needsUpgrade($settings)) {
            return;
        }

        $upgraded = LegacySettingValues::upgrade($settings);

        if (update_option('jch-optimize_settings', $upgraded)) {
            foreach ($upgraded as $key => $value) {
                $setting = Settings::tryFrom((string)$key);

                if ($setting !== null && $value !== ($settings[$key] ?? null)) {
                    $this->params->set($setting, $value);
                }
            }
        }
    }

    /**
     * Nothing reads it any more: a missing dir.php is how the plugin notices that an update replaced its folder, so
     * it's written on any request.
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
     * site's .htaccess file and remove the must-use plugin of earlier versions wait for an administrator who can
     * activate plugins, instead of running on a visitor's request, where a failure isn't noticed.
     */
    public function schedulePostUpdateTasks(): void
    {
        @touch(self::postUpdateFlagFile());
    }

    /**
     * The cache a previous version left can't be read the same way by this one (since 7.1.0, a cached page lists the
     * cache items it uses, and the items no longer list their pages), so it's cleared on the first request after an
     * update, of any kind, before a page is stored. A failure is left for the next cache clear.
     */
    public function cleanCacheAfterUpdate(): void
    {
        try {
            $this->cacheMaintainer->cleanCache();
        } catch (Exception) {
        }
    }

    public function runPostUpdateTasks(): void
    {
        if (!current_user_can('activate_plugins')) {
            return;
        }

        // Remove the flag first so concurrent requests don't repeat the work.
        if (!is_file(self::postUpdateFlagFile()) || !@unlink(self::postUpdateFlagFile())) {
            return;
        }

        $this->runPrivilegedTasks();
    }

    private function runPrivilegedTasks(): void
    {
        $this->upgradeLegacySettingValues();
        $this->tasks->leverageBrowserCaching();

        $this->deleteMUPlugin();
        $this->ensureSchema();
        $this->rescheduleRecacheCron();
    }

    /**
     * Creates or updates the Pro edition's tables (page experience monitoring and the activity log).
     * Activation does not run when the plugin is updated, so this also runs on admin requests.
     */
    public function ensureSchema(): void
    {
        $pageExperience = $this->pageExperience();

        if ($pageExperience === null) {
            return;
        }

        $pageExperience->ensureSchema();
        $this->recordVersionChange();
    }

    /**
     * Records plugin updates in the activity log, which changes in page experience are related to.
     */
    private function recordVersionChange(): void
    {
        $version = (new \JchOptimize\WordPress\Service\Version())->getRelease();
        $previous = (string)get_option(self::VERSION_OPTION, '');

        if ($previous === $version) {
            return;
        }

        if ($previous !== '' && $this->getContainer()->has(ActivityLog::class)) {
            $this->getContainer()->get(ActivityLog::class)->record(
                ActivityLog::VERSION_CHANGED,
                sprintf('JCH Optimize updated from %s to %s', $previous, $version),
                ['from' => $previous, 'to' => $version],
                get_current_user_id() ?: null
            );
        }

        update_option(self::VERSION_OPTION, $version);
    }

    private static function postUpdateFlagFile(): string
    {
        return JCH_PLUGIN_DIR . 'post_update_pending';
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

        try {
            $this->pageExperience()?->dropSchema();
            $this->dropTables();
            delete_option(self::VERSION_OPTION);
        } catch (Exception $e) {
        }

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

    /**
     * The Mode Switcher was a must-use plugin until 2026-11, when it became part of the plugin (ModeSwitcherMenu):
     * the one an earlier version installed is removed, whichever edition this is now.
     */
    public function deleteMUPlugin(): void
    {
        $installed = $this->getMUPluginDir() . '/jch-optimize-mode-switcher.php';

        if (!is_file($installed)) {
            return;
        }

        try {
            File::delete($installed);
        } catch (Exception $e) {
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

    private function rescheduleRecacheCron(): void
    {
        $this->expiredCache()->reSchedule();
        $this->recache?->reSchedule();
        $this->scheduledImages?->reSchedule();
        $this->pageExperience()?->reSchedule();
    }

    private function clearRecacheCron(): void
    {
        $this->expiredCache()->clearSchedule();
        $this->getContainer()->get(ImageRecordsMigration::class)->clearSchedule();
        $this->recache?->clearSchedule();
        $this->scheduledImages?->clearSchedule();
        $this->pageExperience()?->clearSchedule();
    }

    /**
     * Resolved when needed, so ordinary page requests don't build the cache cleaner
     */
    private function expiredCache(): ExpiredCache
    {
        return $this->getContainer()->get(ExpiredCache::class);
    }

    /**
     * Resolved when needed, so ordinary page requests don't build the page experience services.
     */
    /**
     * Every table the plugin creates, which in the free edition are the cache records' (Schema::FREE_TABLES)
     */
    private function dropTables(): void
    {
        $db = $this->getContainer()->get(DatabaseInterface::class);

        if ($db->isMySql()) {
            (new Schema($db))->uninstall();
        }
    }

    private function pageExperience(): ?PageExperience
    {
        return $this->getContainer()->has(PageExperience::class)
            ? $this->getContainer()->get(PageExperience::class)
            : null;
    }
}
