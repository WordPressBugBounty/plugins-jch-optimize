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

namespace JchOptimize\Core\Preview;

use function hash;
use function substr;

defined('_JCH_EXEC') or die('Restricted access');

/**
 * The value a site echoes in its X-Jch-Preview response header while an
 * overlay is active. The analysis service (a separate repository) computes
 * the same value from the token it issued and compares the two; a mismatch
 * means a page cache, CDN, or redirect dropped the preview query parameter,
 * so the "preview" the service just measured was actually production - see
 * that repository's AGENTS.md ("preview mechanism"). This class and its
 * counterpart there (currently `OptimizationRun::markerFor()`) must compute
 * byte-identical output; there is no shared package between them, so this
 * formula must not change without updating both sides together.
 */
final class PreviewMarker
{
    public static function forToken(string $token): string
    {
        return substr(hash('sha256', 'jch-preview:'.$token), 0, 32);
    }
}
