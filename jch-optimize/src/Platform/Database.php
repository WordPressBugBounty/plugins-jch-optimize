<?php

/**
 * JCH Optimize - Performs several front-end optimizations for fast downloads
 *
 * @package   jchoptimize/wordpress-platform
 * @author    Samuel Marshall <samuel@jch-optimize.net>
 * @copyright Copyright (c) 2026 Samuel Marshall / JCH Optimize
 * @license   GNU/GPLv3, or later. See LICENSE file
 *
 * If LICENSE file missing, see <http://www.gnu.org/licenses/>.
 */

namespace JchOptimize\WordPress\Platform;

use JchOptimize\Core\Exception\RuntimeException;
use JchOptimize\Core\Platform\DatabaseInterface;
use wpdb;

use function array_values;
use function is_array;

use const ARRAY_A;

defined('_WP_EXEC') or die('Restricted access');

/**
 * The site's WordPress database connection. Tables take the current site's
 * prefix, so each site of a multisite network has its own.
 */
class Database implements DatabaseInterface
{
    public function __construct(private wpdb $wpdb)
    {
    }

    public function tableName(string $name): string
    {
        return '`' . $this->wpdb->prefix . $name . '`';
    }

    public function quote(string $value): string
    {
        return "'" . $this->wpdb->_real_escape($value) . "'";
    }

    public function execute(string $sql): int
    {
        $result = $this->wpdb->query($sql);

        if ($result === false) {
            throw new RuntimeException($this->wpdb->last_error ?: 'Database query failed');
        }

        return (int)$result;
    }

    public function fetchAll(string $sql): array
    {
        $rows = $this->wpdb->get_results($sql, ARRAY_A);

        if ($this->wpdb->last_error !== '') {
            throw new RuntimeException($this->wpdb->last_error);
        }

        /** @var list<array<string, string|null>> */
        return is_array($rows) ? array_values($rows) : [];
    }

    public function lastInsertId(): int
    {
        return (int)$this->wpdb->insert_id;
    }

    public function isMySql(): bool
    {
        // WordPress only runs on MySQL and MariaDB, except through drop-ins such as SQLite Database Integration.
        return !defined('DB_ENGINE') || DB_ENGINE === 'mysql';
    }
}
