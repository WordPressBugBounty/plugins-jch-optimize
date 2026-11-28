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

namespace JchOptimize\Core\Admin;

use function dirname;
use function in_array;
use function rtrim;
use function str_starts_with;
use function strlen;

/**
 * The images and folders selected in the Optimize Images file tree. A folder holds the images directly in it, and
 * the images in its subfolders too when the selection is recursive (the "Recurse in subfolders" setting).
 */
class ImageSelection
{
    /** @var list<string> */
    private array $files;

    /** @var list<string> */
    private array $folders;

    /**
     * @param list<string> $files Resolved absolute paths
     * @param list<string> $folders Resolved absolute paths
     */
    public function __construct(array $files, array $folders, private bool $recursive)
    {
        $this->files = $files;
        $this->folders = array_map(static fn(string $folder): string => rtrim($folder, '/'), $folders);
    }

    public function isEmpty(): bool
    {
        return $this->files === [] && $this->folders === [];
    }

    public function contains(string $path): bool
    {
        return in_array($path, $this->files, true) || $this->folderOf($path) !== null;
    }

    /**
     * The innermost selected folder that holds the image, or null if none does.
     */
    public function folderOf(string $path): ?string
    {
        $match = null;

        foreach ($this->folders as $folder) {
            $holds = $this->recursive
                ? str_starts_with($path, $folder . '/')
                : dirname($path) === $folder;

            if ($holds && ($match === null || strlen($folder) > strlen($match))) {
                $match = $folder;
            }
        }

        return $match;
    }
}
