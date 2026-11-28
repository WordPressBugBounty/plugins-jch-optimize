<?php

/**
 * JCH Optimize - Performs several front-end optimizations for fast downloads
 *
 *  @package   jchoptimize/core
 *  @author    Samuel Marshall <samuel@jch-optimize.net>
 *  @copyright Copyright (c) 2026 Samuel Marshall / JCH Optimize
 *  @license   GNU/GPLv3, or later. See LICENSE file
 *
 *  If LICENSE file missing, see <http://www.gnu.org/licenses/>.
 */

namespace JchOptimize\Core\SystemUri;

use _JchOptimizeVendor\V91\Psr\Http\Message\UriInterface;

use function defined;

defined('_JCH_EXEC') or die('Restricted access');

interface SystemUriResolverInterface
{
    public function toString(): string;

    public function currentUrl(): string;

    public function currentUri(): UriInterface;

    public function currentBaseFull(): string;

    public function currentBasePath(): string;

    public function homePageAbsolute(): string;

    public function homePagePathReference(): string;

    /**
     * The URI that relative references in the HTML being optimized resolve against, as the browser resolves them:
     * its <base href> if it has one, otherwise the current page
     */
    public function documentBaseUri(): UriInterface;

    public function setDocumentBaseUri(?UriInterface $uri): void;
}
