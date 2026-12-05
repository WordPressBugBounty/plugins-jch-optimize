<?php

/**
 * JCH Optimize - Performs several front-end optimizations for fast downloads
 *
 * @package   jchoptimize/core
 * @author    Samuel Marshall <samuel@jch-optimize.net>
 * @copyright Copyright (c) 2022 Samuel Marshall / JCH Optimize
 * @license   GNU/GPLv3, or later. See LICENSE file
 *
 *  If LICENSE file missing, see <http://www.gnu.org/licenses/>.
 */

namespace JchOptimize\Core\Admin;

use JchOptimize\Core\Settings\Settings;
use _JchOptimizeVendor\V91\Joomla\DI\ContainerAwareInterface;
use _JchOptimizeVendor\V91\Joomla\DI\ContainerAwareTrait;
use _JchOptimizeVendor\V91\Joomla\Filesystem\Exception\FilesystemException;
use _JchOptimizeVendor\V91\Joomla\Filesystem\File;
use _JchOptimizeVendor\V91\Joomla\Filesystem\Folder;
use _JchOptimizeVendor\V91\Psr\Log\LoggerAwareInterface;
use _JchOptimizeVendor\V91\Psr\Log\LoggerAwareTrait;
use _JchOptimizeVendor\V91\Psr\Log\NullLogger;
use JchOptimize\Core\Admin\AdminHelper as AdminHelper;
use JchOptimize\Core\Admin\Ajax\OptimizeImage;
use JchOptimize\Core\Admin\OptimizedImages\OptimizedImages;
use JchOptimize\Core\Exception;
use JchOptimize\Core\FeatureHelpers\AvifWebp;
use JchOptimize\Core\Helper as CoreHelper;
use JchOptimize\Core\Build\EditionInterface;
use JchOptimize\Core\Htaccess;
use JchOptimize\Core\PageCache\CaptureCacheHtaccessManager;
use JchOptimize\Core\Platform\PathsInterface;
use JchOptimize\Core\Platform\PluginInterface;
use JchOptimize\Core\Settings\SettingsRegistry;
use JchOptimize\Core\SystemUri\SystemUriResolverInterface;
use Throwable;

use function array_filter;
use function array_map;
use function array_merge;
use function array_unique;
use function array_values;
use function clearstatcache;
use function count;
use function defined;
use function file_exists;
use function is_dir;
use function is_null;
use function rand;

defined('_JCH_EXEC') or die('Restricted access');

class AdminTasks implements LoggerAwareInterface, ContainerAwareInterface
{
    use LoggerAwareTrait;
    use ContainerAwareTrait;

    public function __construct(
        private SettingsRegistry $params,
        private AdminHelper $adminHelper,
        private OptimizedImages $optimizedImages,
        private PathsInterface $pathsUtils,
        private PluginInterface $pluginUtils
    ) {
    }

    public static string $startHtaccessLine = '## BEGIN EXPIRES CACHING - JCH OPTIMIZE ##';

    public static string $endHtaccessLine = '## END EXPIRES CACHING - JCH OPTIMIZE ##';

    /**
     * The lines around the capture cache's rules (CaptureCacheHtaccessManager), here since the free WordPress plugin
     * leaves the capture cache's classes out and its deactivation still removes them
     */
    public const CAPTURE_CACHE_LINES = ['## BEGIN CAPTURE CACHE - JCH OPTIMIZE ##', '## END CAPTURE CACHE - JCH OPTIMIZE ##'];

    public function leverageBrowserCaching(?bool &$success = null): ?string
    {
        $expires = <<<APACHECONFIG
<IfModule mod_expires.c>
	ExpiresActive on

	# Your document html
	ExpiresByType text/html "access plus 0 seconds"

	# Data
	ExpiresByType text/xml "access plus 0 seconds"
	ExpiresByType application/xml "access plus 0 seconds"
	ExpiresByType application/json "access plus 0 seconds"

	# Feed
	ExpiresByType application/rss+xml "access plus 1 hour"
	ExpiresByType application/atom+xml "access plus 1 hour"

	# Favicon (cannot be renamed)
	ExpiresByType image/x-icon "access plus 1 week"

	# Media: images, video, audio
	ExpiresByType image/gif "access plus 1 year"
	ExpiresByType image/png "access plus 1 year"
	ExpiresByType image/jpg "access plus 1 year"
	ExpiresByType image/jpeg "access plus 1 year"
	ExpiresByType image/webp "access plus 1 year"
	ExpiresByType image/avif "access plus 1 year"
	ExpiresByType audio/ogg "access plus 1 year"
	ExpiresByType video/ogg "access plus 1 year"
	ExpiresByType video/mp4 "access plus 1 year"
	ExpiresByType video/webm "access plus 1 year"

	# HTC files (css3pie)
	ExpiresByType text/x-component "access plus 1 year"

	# Webfonts
	ExpiresByType image/svg+xml "access plus 1 year"
	ExpiresByType font/* "access plus 1 year"
	ExpiresByType application/x-font-ttf "access plus 1 year"
	ExpiresByType application/x-font-truetype "access plus 1 year"
	ExpiresByType application/x-font-opentype "access plus 1 year"
	ExpiresByType application/font-ttf "access plus 1 year"
	ExpiresByType application/font-woff "access plus 1 year"
	ExpiresByType application/font-woff2 "access plus 1 year"
	ExpiresByType application/vnd.ms-fontobject "access plus 1 year"
	ExpiresByType application/font-sfnt "access plus 1 year"

	# CSS and JavaScript
	ExpiresByType text/css "access plus 1 year"
	ExpiresByType text/javascript "access plus 1 year"
	ExpiresByType application/javascript "access plus 1 year"

	<IfModule mod_headers.c>
		<FilesMatch "\.(js|css|ttf|woff2?|svg|png|jpe?g|webp|webm|mp4|ogg)(\.gz)?$">
			Header set Cache-Control "public"	
			Header set Vary: Accept-Encoding
		</FilesMatch>
		#Some server not properly recognizing WEBPs
		<FilesMatch "\.webp$">
			Header set Content-Type "image/webp"
			ExpiresDefault "access plus 1 year"
		</FilesMatch>	
		#Or font files
		<FilesMatch "\.woff2$">
		    Header set Content-Type "font/woff2"
		    ExpiresDefault "access plus 1 year"
        </FilesMatch>
        <FilesMatch "\.woff$">
            Header set Content-Type "font/woff"
            ExpiresDefault "access plus 1 year"
        </FilesMatch>
	</IfModule>
</IfModule>

<IfModule mod_brotli.c>
	<IfModule mod_filter.c>
		AddOutputFilterByType BROTLI_COMPRESS text/html text/xml text/plain 
		AddOutputFilterByType BROTLI_COMPRESS application/rss+xml application/xml application/xhtml+xml 
		AddOutputFilterByType BROTLI_COMPRESS text/css 
		AddOutputFilterByType BROTLI_COMPRESS text/javascript application/javascript application/x-javascript 
		AddOutputFilterByType BROTLI_COMPRESS image/x-icon image/svg+xml
		AddOutputFilterByType BROTLI_COMPRESS application/rss+xml
		AddOutputFilterByType BROTLI_COMPRESS application/font application/font-truetype application/font-ttf
		AddOutputFilterByType BROTLI_COMPRESS application/font-otf application/font-opentype
		AddOutputFilterByType BROTLI_COMPRESS application/font-woff application/font-woff2
		AddOutputFilterByType BROTLI_COMPRESS application/vnd.ms-fontobject
		AddOutputFilterByType BROTLI_COMPRESS font/ttf font/otf font/opentype font/woff font/woff2
	</IfModule>
</IfModule>

<IfModule mod_deflate.c>
	<IfModule mod_filter.c>
		AddOutputFilterByType DEFLATE text/html text/xml text/plain 
		AddOutputFilterByType DEFLATE application/rss+xml application/xml application/xhtml+xml 
		AddOutputFilterByType DEFLATE text/css 
		AddOutputFilterByType DEFLATE text/javascript application/javascript application/x-javascript 
		AddOutputFilterByType DEFLATE image/x-icon image/svg+xml
		AddOutputFilterByType DEFLATE application/rss+xml
		AddOutputFilterByType DEFLATE application/font application/font-truetype application/font-ttf
		AddOutputFilterByType DEFLATE application/font-otf application/font-opentype
		AddOutputFilterByType DEFLATE application/font-woff application/font-woff2
		AddOutputFilterByType DEFLATE application/vnd.ms-fontobject
		AddOutputFilterByType DEFLATE font/ttf font/otf font/opentype font/woff font/woff2
	</IfModule>
</IfModule>

# Don't compress files with extension .gz or .br
<IfModule mod_rewrite.c>
	RewriteRule "\.(gz|br)$" "-" [E=no-gzip:1,E=no-brotli:1]
</IfModule>

<IfModule !mod_rewrite.c>
	<IfModule mod_setenvif.c>
		SetEnvIfNoCase Request_URI \.(gz|br)$ no-gzip no-brotli
	</IfModule>
</IfModule>
APACHECONFIG;

        $expires = str_replace(array("\r
", "
"), PHP_EOL, $expires);

        try {
            $success = Htaccess::updateHtaccess(
                $this->pathsUtils,
                $expires,
                [self::$startHtaccessLine, self::$endHtaccessLine]
            );
            $this->writeCaptureCacheRules();

            return null;
        } catch (Exception\FileNotFoundException $e) {
            return 'FILEDOESNTEXIST';
        } catch (Throwable) {
            return 'CODEUPDATEDFAIL';
        }
    }

    public function cleanHtaccess(): void
    {
        Htaccess::cleanHtaccess($this->pathsUtils, [self::$startHtaccessLine, self::$endHtaccessLine]);
        Htaccess::cleanHtaccess($this->pathsUtils, self::CAPTURE_CACHE_LINES);
    }

    /**
     * In Pro, the capture cache's rules go in with these whether or not capture cache is on, since they don't change
     * with it (CaptureCacheHtaccessManager::update()), and what they serve is set from the settings.
     */
    private function writeCaptureCacheRules(): void
    {
        try {
            $container = $this->getContainer();

            if ($container->get(EditionInterface::class)->isPro()) {
                $container->get(CaptureCacheHtaccessManager::class)->update();
            }
        } catch (Throwable $e) {
            $this->logger?->warning('Couldn\'t add the capture cache rules to .htaccess: {error}', [
                'error' => $e->getMessage(),
                'exception' => $e,
            ]);
        }
    }


    /**
     * Restores the backed-up original images, or only those in the selection. Restoring everything also deletes the
     * backup folder afterwards; each restored backup is deleted either way.
     */
    public function restoreBackupImages(?ImageSelection $selection = null): bool|string
    {
        if (is_null($this->logger)) {
            $this->logger = new NullLogger();
        }

        $backupPath = $this->getBackupImagesParentDir() . OptimizeImage::BACKUP_FOLDER_NAME;

        if (!is_dir($backupPath)) {
            return 'BACKUPPATHDOESNTEXIST';
        }

        $aFiles = $this->backupFiles($backupPath, $selection);

        if ($selection !== null && $aFiles === []) {
            return 'NOBACKUPSINSELECTION';
        }

        $failure = false;
        $avifWebp = $this->getContainer()->get(AvifWebp::class);

        foreach ($aFiles as $backupContractedFile) {
            $success = false;

            $aPotentialOriginalFilePaths = $this->potentialOriginalPaths($backupContractedFile);

            foreach ($aPotentialOriginalFilePaths as $originalFilePath) {
                if (@file_exists($originalFilePath)) {
                    //Attempt to restore backup images
                    if ($this->adminHelper->copyImage($backupContractedFile, $originalFilePath)) {
                        try {
                            if (file_exists($avifWebp->getWebpPath($originalFilePath))) {
                                File::delete($avifWebp->getWebpPath($originalFilePath));
                            }

                            if (file_exists($avifWebp->getAvifPath($originalFilePath))) {
                                File::delete($avifWebp->getAvifPath($originalFilePath));
                            }

                            if (file_exists($backupContractedFile)) {
                                File::delete($backupContractedFile);
                            }

                            // Back to its original state: it's optimized like a new image from now on.
                            $this->optimizedImages->forget([$originalFilePath]);
                            $success = true;
                            break;
                        } catch (FilesystemException $e) {
                            $this->logger->warning(
                                'Restoring images: couldn\'t delete the optimized copies of {file}: {error}',
                                ['file' => $originalFilePath, 'error' => $e->getMessage()]
                            );
                        }
                    } else {
                        $this->logger->warning(
                            'Restoring images: couldn\'t copy {backup} to {file}',
                            ['backup' => $backupContractedFile, 'file' => $originalFilePath]
                        );
                    }
                }
            }

            if (!$success) {
                $this->logger->warning(
                    'Restoring images: couldn\'t restore {backup}',
                    ['backup' => $backupContractedFile, 'triedPaths' => $aPotentialOriginalFilePaths]
                );
                $failure = true;
            }
        }

        clearstatcache();

        $this->logger->info('Restoring images: {count} backed-up images processed', ['count' => count($aFiles)]);

        if ($failure) {
            return 'SOMEIMAGESDIDNTRESTORE';
        } elseif ($selection === null) {
            $this->deleteBackupImages();
        }

        return true;
    }

    /**
     * Deletes the backup folder, or only the backups of the images in the selection. These are the images'
     * originals: from then on they are optimized again from their optimized files.
     */
    public function deleteBackupImages(?ImageSelection $selection = null): bool|string
    {
        $backupPath = $this->getBackupImagesParentDir() . OptimizeImage::BACKUP_FOLDER_NAME;

        if (!is_dir($backupPath)) {
            return 'BACKUPPATHDOESNTEXIST';
        }

        if ($selection === null) {
            $deleted = Folder::delete($backupPath);
            $this->optimizedImages->originalsDeleted();

            return $deleted;
        }

        $aFiles = $this->backupFiles($backupPath, $selection);

        if ($aFiles === []) {
            return 'NOBACKUPSINSELECTION';
        }

        try {
            $deleted = File::delete($aFiles);
            $this->optimizedImages->originalsDeleted(array_values(array_merge(
                ...array_map($this->potentialOriginalPaths(...), $aFiles)
            )));

            return $deleted;
        } catch (FilesystemException $e) {
            if (is_null($this->logger)) {
                $this->logger = new NullLogger();
            }

            $this->logger->warning('Deleting backup images failed: {error}', ['error' => $e->getMessage()]);

            return false;
        }
    }

    /**
     * Resolves the paths from the Optimize Images file tree, which are relative to the site root, into a selection
     * that recurses into subfolders as the "Recurse in subfolders" setting says. Paths that don't resolve to an
     * existing file or folder inside the site root are left out.
     *
     * @param string[] $files
     * @param string[] $folders
     */
    public function createImageSelection(array $files, array $folders): ImageSelection
    {
        $root = CoreHelper::appendTrailingSlash($this->pathsUtils->rootPath());
        $resolve = function (string $path, callable $exists) use ($root): ?string {
            try {
                $resolved = $this->adminHelper->resolveLocalPath(
                    $this->adminHelper->normalizePath($root . CoreHelper::removeLeadingSlash($path))
                );
            } catch (\InvalidArgumentException) {
                return null;
            }

            return $exists($resolved) ? $resolved : null;
        };

        return new ImageSelection(
            array_values(array_filter(array_map(
                fn(string $file): ?string => $resolve($file, 'is_file'),
                array_filter($files, 'is_string')
            ))),
            array_values(array_filter(array_map(
                fn(string $folder): ?string => $resolve($folder, 'is_dir'),
                array_filter($folders, 'is_string')
            ))),
            $this->params->isEnabled(Settings::RECURSIVE)
        );
    }

    /**
     * @return list<string>
     */
    private function backupFiles(string $backupPath, ?ImageSelection $selection): array
    {
        $files = array_values(array_filter(Folder::files($backupPath, '.', false, true, []), 'is_string'));

        if ($selection === null) {
            return $files;
        }

        return array_values(array_filter($files, function (string $backupFile) use ($selection): bool {
            foreach ($this->potentialOriginalPaths($backupFile) as $originalPath) {
                try {
                    // The original may have been deleted since, but its backup still belongs to the folder.
                    if ($selection->contains($this->adminHelper->resolveLocalPath($originalPath, true))) {
                        return true;
                    }
                } catch (\InvalidArgumentException) {
                }
            }

            return false;
        }));
    }

    /**
     * @return string[]
     */
    private function potentialOriginalPaths(string $backupFile): array
    {
        return array_values(array_unique([
            $this->adminHelper->expandBackupFileName($backupFile),
            $this->adminHelper->expandFileName($backupFile),
            $this->adminHelper->expandFileNameLegacy(
                $backupFile,
                $this->getContainer()->get(SystemUriResolverInterface::class)
            )
        ]));
    }

    public function generateNewCacheKey(): void
    {
        $rand = rand();
        $this->params->set(Settings::CACHE_RANDOM_KEY, $rand);
        $this->pluginUtils->saveSettings($this->params);
    }

    private function getBackupImagesParentDir(): string
    {
        return $this->pathsUtils->backupImagesParentDir();
    }
}
