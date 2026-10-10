<?php

/**
 * JCH Optimize - Performs several front-end optimizations for fast downloads
 *
 * @package   jchoptimize/wordpress-platform
 * @author    Samuel Marshall <samuel@jch-optimize.net>
 * @copyright Copyright (c) 2021 Samuel Marshall / JCH Optimize
 * @license   GNU/GPLv3, or later. See LICENSE file
 *
 * If LICENSE file missing, see <http://www.gnu.org/licenses/>.
 */

namespace JchOptimize\WordPress\Controller;

use _JchOptimizeVendor\V91\Joomla\Input\Input;
use JchOptimize\Core\Model\CacheMaintainer;
use JchOptimize\Core\Mvc\Controller;
use JchOptimize\WordPress\Log\WordpressNoticeLogger;

use function __;
use function admin_url;
use function check_admin_referer;
use function JchOptimize\WordPress\base64_decode_url;
use function time;
use function update_option;
use function wp_safe_redirect;
use function wp_validate_redirect;

class CleanCache extends Controller
{
    use AuthorizesAdminRequestsTrait;

    public function __construct(private CacheMaintainer $cacheMaintainer, ?Input $input)
    {
        parent::__construct($input);
    }

    public function execute(): bool
    {
        $this->authorizeAnyCapability(['manage_options', 'jch_clear_page_cache']);
        check_admin_referer('cleancache');
        /** @var WordpressNoticeLogger $logger */
        $logger = $this->logger;
        /** @var Input $input */
        $input = $this->getInput();

        if ($this->cacheMaintainer->cleanCache()) {
            update_option('jch_optimize_cache_last_cleared', time(), false);
            $logger->success(__('Cache deleted successfully!', 'jch-optimize'));

            $result = true;
        } else {
            $logger->error(__('Error cleaning cache!', 'jch-optimize'));

            $result = false;
        }

        $redirect = admin_url('options-general.php?page=jch_optimize');

        // Only redirect back to this site
        if (($return = (string)$input->get('return')) != '') {
            $redirect = wp_validate_redirect(base64_decode_url($return), $redirect);
        }

        wp_safe_redirect($redirect);

        return $result;
    }
}
