<?php

/**
 * JCH Optimize - Performs several front-end optimizations for fast downloads
 *
 * @package   jchoptimize/core
 * @author    Samuel Marshall <samuel@jch-optimize.net>
 * @copyright Copyright (c) 2023 Samuel Marshall / JCH Optimize
 * @license   GNU/GPLv3, or later. See LICENSE file
 *
 *  If LICENSE file missing, see <http://www.gnu.org/licenses/>.
 */

namespace JchOptimize\Core\Mvc;

use _JchOptimizeVendor\V91\Joomla\DI\ContainerAwareInterface;
use _JchOptimizeVendor\V91\Joomla\DI\ContainerAwareTrait;
use _JchOptimizeVendor\V91\Joomla\Model\DatabaseModelInterface;
use _JchOptimizeVendor\V91\Joomla\Model\DatabaseModelTrait;
use _JchOptimizeVendor\V91\Joomla\Model\StatefulModelInterface;
use _JchOptimizeVendor\V91\Joomla\Model\StatefulModelTrait;

class Model implements ContainerAwareInterface, DatabaseModelInterface, StatefulModelInterface
{
    use ContainerAwareTrait;
    use DatabaseModelTrait;
    use StatefulModelTrait;
}
