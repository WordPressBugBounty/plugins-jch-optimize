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
 * The Download ID identity check used to authenticate a request to the
 * image-optimization/analysis service (see the analysis service's
 * AGENTS.md, "Auth" - the existing scheme, unrelated to the per-site HMAC
 * signing the optimization-run routes add on top). `secret` is a static
 * per-product identifier, not a real secret - the same value both
 * platforms already send for `/api/optimize-images` - so implementations
 * may hardcode it.
 */
interface DownloadIdInterface
{
    /** @return array{dlid: string, secret: string} */
    public function getCredentials(): array;
}
