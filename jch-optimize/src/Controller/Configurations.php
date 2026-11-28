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

namespace JchOptimize\WordPress\Controller;

use _JchOptimizeVendor\V91\Joomla\Input\Input;
use JchOptimize\Core\Mvc\Controller;
use JchOptimize\Core\Platform\PathsInterface;
use JchOptimize\Core\SystemUri\SystemUriResolverInterface;
use JchOptimize\WordPress\Contracts\WillEnqueueAssets;
use JchOptimize\WordPress\View\ConfigurationsHtml;

class Configurations extends Controller implements WillEnqueueAssets
{
    use AuthorizesAdminRequestsTrait;

    public function __construct(
        private ConfigurationsHtml $view,
        private PathsInterface $paths,
        private SystemUriResolverInterface $systemUri,
        ?Input $input = null
    ) {
        parent::__construct($input);
    }

    public function execute(): bool
    {
        $this->authorizeManageOptions();
        $this->view->addData('tab', 'configurations');
        $this->view->addData('pathsUtils', $this->paths);
        $this->view->addData('homePageUrl', $this->systemUri->homePageAbsolute());

        echo $this->view->render();

        return true;
    }

    public function enqueueAssets(): void
    {
        $this->view->loadResources();
    }
}
