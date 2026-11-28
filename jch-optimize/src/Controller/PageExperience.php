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
use JchOptimize\Core\Mvc\Controller;
use JchOptimize\WordPress\Contracts\WillEnqueueAssets;
use JchOptimize\WordPress\View\PageExperienceHtml;

/**
 * The Page Experience tab. It loads its data from Admin::doAjaxPageExperience().
 */
class PageExperience extends Controller implements WillEnqueueAssets
{
    use AuthorizesAdminRequestsTrait;

    public function __construct(private PageExperienceHtml $view, ?Input $input)
    {
        parent::__construct($input);
    }

    public function execute(): bool
    {
        $this->authorizeManageOptions();
        $this->view->setData(['tab' => 'pageexperience']);

        echo $this->view->render();

        return true;
    }

    public function enqueueAssets(): void
    {
        $this->view->loadResources();
    }
}
