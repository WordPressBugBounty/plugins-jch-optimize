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
 * How Bulk Settings imports a file, from the file's own "merge" value:
 *
 * - Replace (no "merge", or a false one): the file becomes the site's settings; a setting it leaves out goes back to
 *   its default. The site keeps its credentials when the file has none, and always its run-panel settings.
 * - Merge ("merge": true): each setting the file holds is set on top of the site's; a list gets the file's entries
 *   added to the site's own.
 * - Overwrite ("merge": "overwrite", since 2026-11-27): each setting the file holds replaces the site's, lists
 *   included, and every setting the file leaves out stays as the site has it. The optimization service writes its
 *   runs' checkpoints this way, for support to finish an optimization from: the service knows only some of the
 *   settings, so a replace would reset the others, and a merge would keep list entries the checkpoint took out.
 */
enum BulkImportMode
{
    case Replace;
    case Merge;
    case Overwrite;

    public const OVERWRITE_VALUE = 'overwrite';

    public static function fromFile(mixed $merge): self
    {
        if ($merge === self::OVERWRITE_VALUE) {
            return self::Overwrite;
        }

        return (bool)$merge ? self::Merge : self::Replace;
    }
}
