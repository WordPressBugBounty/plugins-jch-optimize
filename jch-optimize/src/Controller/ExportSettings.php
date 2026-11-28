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

namespace JchOptimize\WordPress\Controller;

use JchOptimize\Core\Mvc\Controller;
use JchOptimize\Core\Settings\SettingsExportFilename;
use JchOptimize\WordPress\Model\BulkSettings;

use function check_admin_referer;
use function header;
use function home_url;
use function nocache_headers;
use function ob_end_clean;
use function ob_get_level;
use function strlen;

class ExportSettings extends Controller
{
    use AuthorizesAdminRequestsTrait;

    public function __construct(private BulkSettings $bulkSettings)
    {
        parent::__construct();
    }

    #[NoReturn] public function execute(): bool
    {
        $this->authorizeManageOptions();
        check_admin_referer('jch_bulksettings');

        $json = $this->bulkSettings->exportSettings();

        while (ob_get_level()) {
            ob_end_clean();
        }

        nocache_headers();
        header('Content-Type: application/json');
        header('Content-Disposition: attachment; filename="' . SettingsExportFilename::for(home_url('/')) . '"');
        header('X-Content-Type-Options: nosniff');
        header('Content-Length: ' . strlen($json));

        echo $json;

        die();
    }
}
