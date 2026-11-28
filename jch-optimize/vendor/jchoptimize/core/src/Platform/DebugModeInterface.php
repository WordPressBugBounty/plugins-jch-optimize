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

namespace JchOptimize\Core\Platform;

defined('_JCH_EXEC') or die('Restricted access');

/**
 * The CMS's debug modes that are on and show output to visitors: a debug bar, or PHP notices printed into the page.
 * That output changes on every load, so an AI-assisted optimization run can't compare one load of a page with
 * another, and a run doesn't start while any is on (see the analysis service's docs/decisions/runs.md, "Debug
 * output"). Which modes there are, and how to turn each off, is the platform's to say: the panel shows the labels
 * as given. Optional: without it the panel can't warn before a run starts, and the service stops the run when its
 * baseline shows debug output.
 */
interface DebugModeInterface
{
    /**
     * @return array<string, string> Each debug mode on: a stable code (for logs), and the label the site owner reads,
     *                               translated, naming the setting and where to turn it off. Empty when none is on.
     */
    public function visitorDebugOutput(): array;
}
