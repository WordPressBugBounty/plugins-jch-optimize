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

declare(strict_types=1);

namespace JchOptimize\Core\Settings;

/**
 * How the combined files are delivered. PhpRewrite and PhpWithoutOptionsSymlink are only read from settings saved
 * before the PHP options became one; they take the same path as PhpQuery, and LegacySettingValues rewrites them.
 */
enum HtaccessMode: string
{
    case PhpQuery = '0';
    case PhpRewrite = '1';
    case StaticFiles = '2';
    case PhpWithoutOptionsSymlink = '3';
}
