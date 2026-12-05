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

namespace JchOptimize\Core\Admin\OptimizedImages;

use function defined;

defined('_JCH_EXEC') or die('Restricted access');

/**
 * Where OptimizedImages keeps its records, by each image's masked path ([ROOT]/...): the database table where the
 * site's database is MySQL or MariaDB, otherwise `.jch/jch.json`. Not a platform contract; only OptimizedImages uses it.
 *
 * @internal
 */
interface ImageRecordStoreInterface
{
    public function get(string $key): ?ImageRecord;

    /**
     * @param array<string, ImageRecord> $records By key
     * @param bool $keepExisting Whether a record already kept for an image wins over the given one
     */
    public function put(array $records, bool $keepExisting = false): void;

    /**
     * @param list<string> $keys
     */
    public function delete(array $keys): void;

    /**
     * Marks the originals of these images (all of them, for null) as deleted.
     *
     * @param list<string>|null $keys
     */
    public function originalsDeleted(?array $keys): void;

    public function count(): int;
}
