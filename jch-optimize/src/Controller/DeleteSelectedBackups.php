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

use _JchOptimizeVendor\V91\Joomla\Input\Input;
use JchOptimize\Core\Admin\AdminTasks;
use JchOptimize\Core\Mvc\Controller;
use JchOptimize\WordPress\Log\WordpressNoticeLogger;

use function __;
use function check_admin_referer;
use function wp_redirect;

/**
 * Deletes the backups of the images and folders checked in the Optimize Images file list.
 */
class DeleteSelectedBackups extends Controller
{
    use AuthorizesAdminRequestsTrait;
    use PostedImageSelectionTrait;

    public function __construct(private AdminTasks $tasks, ?Input $input = null)
    {
        parent::__construct($input);
    }

    public function execute(): bool
    {
        $this->authorizeManageOptions();
        check_admin_referer('deleteselectedbackups');
        /** @var WordpressNoticeLogger $logger */
        $logger = $this->logger;
        $selection = $this->postedImageSelection($this->tasks);
        $result = false;

        if ($selection->isEmpty()) {
            $logger->warning(__('Please select images or subfolders first.', 'jch-optimize'));
        } else {
            $mResult = $this->tasks->deleteBackupImages($selection);

            if ($mResult === false) {
                $logger->error(
                    __(
                        'Could not delete all the backups of the selected images. Please check the logs for details.',
                        'jch-optimize'
                    )
                );
            } elseif ($mResult === 'BACKUPPATHDOESNTEXIST') {
                $logger->warning(
                    __(
                        'The folder containing backup images wasn\'t created yet. Try optimizing some images first.',
                        'jch-optimize'
                    )
                );
            } elseif ($mResult === 'NOBACKUPSINSELECTION') {
                $logger->warning(
                    __('None of the selected images or subfolders have backed-up images.', 'jch-optimize')
                );
            } else {
                $logger->success(
                    __('Successfully deleted the backups of the selected images and subfolders.', 'jch-optimize')
                );

                $result = true;
            }
        }

        wp_redirect('options-general.php?page=jch_optimize&tab=optimizeimages');

        return $result;
    }
}
