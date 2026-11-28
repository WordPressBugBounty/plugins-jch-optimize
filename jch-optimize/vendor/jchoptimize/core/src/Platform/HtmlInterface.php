<?php

/**
 * JCH Optimize - Performs several front-end optimizations for fast downloads
 *
 * @package   jchoptimize/core
 * @author    Samuel Marshall <samuel@jch-optimize.net>
 * @copyright Copyright (c) 2022 Samuel Marshall / JCH Optimize
 * @license   GNU/GPLv3, or later. See LICENSE file
 *
 *  If LICENSE file missing, see <http://www.gnu.org/licenses/>.
 */

namespace JchOptimize\Core\Platform;

use JchOptimize\Core\Html\PageHtml;

use function defined;

defined('_JCH_EXEC') or die('Restricted access');

interface HtmlInterface
{
    /**
     * Returns HTML of the front page
     *
     * @return string
     */
    public function getHomePageHtml(): string;

    /**
     * Returns an array of all the html of the page on the main menu
     *
     * @param int $iLimit
     * @param bool $bIncludeUrls
     * @return list<string>|list<PageHtml> The pages with their URLs when $bIncludeUrls is true
     */
    public function getMainMenuItemsHtmls(int $iLimit = 5, bool $bIncludeUrls = false): array;
}
