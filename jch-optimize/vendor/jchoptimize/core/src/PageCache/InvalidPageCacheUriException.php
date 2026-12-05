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

namespace JchOptimize\Core\PageCache;

use InvalidArgumentException;

use function defined;

defined('_JCH_EXEC') or die('Restricted access');

/**
 * The request's address is one the page cache doesn't cache, such as a request by the server's IP address rather
 * than the site's domain (PageCacheKeyFactory::create()). Bots send these; the page is served uncached.
 */
final class InvalidPageCacheUriException extends InvalidArgumentException
{
}
