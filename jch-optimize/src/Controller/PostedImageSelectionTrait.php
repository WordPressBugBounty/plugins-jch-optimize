<?php

/**
 * JCH Optimize - Performs several front-end optimizations for fast downloads
 *
 * @package   jchoptimize/wordpress-platform
 * @author    Samuel Marshall <samuel@jch-optimize.net>
 * @copyright Copyright (c) 2026 Samuel Marshall / JCH Optimize
 * @license   GNU/GPLv3, or later. See LICENSE file
 *
 * If LICENSE file missing, see <http://www.gnu.org/licenses/>.
 */

namespace JchOptimize\WordPress\Controller;

use JchOptimize\Core\Admin\AdminTasks;
use JchOptimize\Core\Admin\ImageSelection;

trait PostedImageSelectionTrait
{
    /**
     * The file list posts paths relative to the site root; AdminTasks drops any that don't resolve inside it.
     */
    private function postedImageSelection(AdminTasks $tasks): ImageSelection
    {
        $post = $this->getInput()->post;

        return $tasks->createImageSelection(
            (array)$post->get('files', [], 'array'),
            (array)$post->get('subdirs', [], 'array')
        );
    }
}
