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

namespace JchOptimize\Core;

/**
 * Core's own version, which the run client sends the analysis service with every request (`X-Jch-Core-Version`) so
 * the service can refuse to start or resume a run on a core older than the one it is built with, and ask the owner to
 * update JCH Optimize instead of failing partway (the analysis service's docs/decisions/runs.md, "A run needs the core
 * the service is built with").
 *
 * `master` holds the version it was released as, and `development` the version it will be released as: set it
 * before tagging a release (AGENTS.md, "Releases"), and keep each line's own value when merging.
 *
 * No `_JCH_EXEC` guard, like Settings\Settings: the analysis service reads it outside any CMS.
 */
final class Version
{
    public const CORE = '8.1.2';
}
