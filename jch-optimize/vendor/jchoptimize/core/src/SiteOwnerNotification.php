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

namespace JchOptimize\Core;

use function defined;

defined('_JCH_EXEC') or die('Restricted access');

/**
 * An email to the site owner, such as about a Page Experience regression or a paused image optimization run
 */
final class SiteOwnerNotification
{
    public function __construct(
        public readonly string $subject,
        public readonly string $body
    ) {
    }
}
