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

namespace JchOptimize\Core\Admin;

use function defined;

defined('_JCH_EXEC') or die('Restricted access');

/**
 * Links from the admin to pages of the user documentation, which the website imports from the platforms' DocBook book
 * (each chapter is a page named by its id). It is on the website Website::BASE_URL names.
 */
final class Documentation
{
    public const BASE_URL = Website::BASE_URL . 'support/documentation/jch-optimize/';

    /** How to get a PageSpeed Insights API key (the book's `pagespeed-insights-api-key` chapter). */
    public const PAGESPEED_KEY = 'pagespeed-insights-api-key';

    public const GETTING_STARTED = 'getting-started';

    public const TUTORIAL = 'tutorial-optimize-your-site';

    public const TROUBLESHOOTING = 'troubleshooting';

    public static function url(string $chapter, string $section = ''): string
    {
        return self::BASE_URL . $chapter . '.html' . ($section === '' ? '' : '#' . $section);
    }

    /** The book's contents page. */
    public static function bookUrl(): string
    {
        return Website::url('support/documentation/jch-optimize.html');
    }
}
