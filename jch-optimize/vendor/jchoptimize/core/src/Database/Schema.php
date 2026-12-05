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

namespace JchOptimize\Core\Database;

use JchOptimize\Core\Platform\DatabaseInterface;

use function array_keys;
use function array_reverse;
use function defined;
use function in_array;

defined('_JCH_EXEC') or die('Restricted access');

/**
 * The extension's own tables, in MySQL syntax. Both platforms create them
 * from here so the tables are the same everywhere; platforms call
 * install() when the extension is installed or updated and uninstall()
 * when it is removed. Every statement is safe to run again.
 *
 * Both editions ship this class. The page cache's records (FREE_TABLES) are
 * created in both; the rest only in Pro, which install(pro: true) adds.
 *
 * Raise VERSION when a table changes and add the change to install() in a
 * way that is safe on sites that already have the previous version.
 */
final class Schema
{
    public const VERSION = 7;

    /**
     * The pages in the page cache, and the pages the page cache doesn't store that are listed for Cloudflare
     * (Cache\DatabaseCacheRecords)
     */
    public const PAGE_CACHE = 'jchoptimize_page_cache';

    /**
     * The cache items each of those pages uses, so the page is deleted with any of them that expires
     */
    public const PAGE_CACHE_ITEMS = 'jchoptimize_page_cache_items';

    /**
     * The cache items (combined files, the content rows behind them, critical CSS) and when each was first used
     */
    public const CACHE_ITEMS = 'jchoptimize_cache_items';

    /**
     * The tables both editions create
     */
    public const FREE_TABLES = [self::PAGE_CACHE, self::PAGE_CACHE_ITEMS, self::CACHE_ITEMS];

    public const ACTIVITY = 'jchoptimize_activity';

    public const RUM_BEACONS = 'jchoptimize_rum_beacons';

    public const RUM_DAILY = 'jchoptimize_rum_daily';

    public const RUM_LCP_IMAGES = 'jchoptimize_rum_lcp_images';

    public const RUM_CACHE_DAILY = 'jchoptimize_rum_cache_daily';

    public const RUM_BASELINES = 'jchoptimize_rum_baselines';

    public const RUM_ALERTS = 'jchoptimize_rum_alerts';

    public const OPTIMIZATION_RUNS = 'jchoptimize_optimization_runs';

    public const IMAGE_RECORDS = 'jchoptimize_image_records';

    private const OPTIONS = 'ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci';

    public function __construct(private DatabaseInterface $db)
    {
    }

    /**
     * @param bool $pro Whether to create the Pro edition's tables too, besides FREE_TABLES
     */
    public function install(bool $pro = true): void
    {
        foreach ($this->definitions() as $table => $columns) {
            if (!$pro && !in_array($table, self::FREE_TABLES, true)) {
                continue;
            }

            $this->db->execute(
                'CREATE TABLE IF NOT EXISTS ' . $this->db->tableName($table) . " (\n" . $columns . "\n) " . self::OPTIONS
            );
        }

        // Version 7: the size of each cached page, and of its static files, for the cache size on the dashboard
        $this->addColumn(self::PAGE_CACHE, 'size', 'INT UNSIGNED NOT NULL DEFAULT 0 AFTER `mtime`');
        $this->addColumn(self::PAGE_CACHE, 'captured_size', 'INT UNSIGNED NOT NULL DEFAULT 0 AFTER `size`');

        if ($pro) {
            // Version 6: whether the page cache served the page view
            $this->addColumn(self::RUM_BEACONS, 'cached', 'TINYINT(1) NULL AFTER `settings_hash`');
        }
    }

    public function uninstall(): void
    {
        foreach (array_reverse(array_keys($this->definitions())) as $table) {
            $this->db->execute('DROP TABLE IF EXISTS ' . $this->db->tableName($table));
        }
    }

    /**
     * Adds a column that a table created by an earlier version lacks. definitions() has it for new tables.
     * SHOW COLUMNS and ALTER TABLE can both be prepared on MySQL, as Joomla's MySQLi driver does with every statement.
     */
    private function addColumn(string $table, string $column, string $definition): void
    {
        $existing = $this->db->fetchAll(
            'SHOW COLUMNS FROM ' . $this->db->tableName($table) . ' LIKE ' . $this->db->quote($column)
        );

        if ($existing === []) {
            $this->db->execute(
                'ALTER TABLE ' . $this->db->tableName($table) . " ADD COLUMN `{$column}` {$definition}"
            );
        }
    }

    /**
     * @return array<string, string> Table => column and key definitions.
     */
    private function definitions(): array
    {
        // Identifiers compare byte for byte. Every column is utf8mb4: WordPress treats a table whose
        // columns mix character sets as ASCII-only and refuses queries with any other text.
        $binary = 'COLLATE utf8mb4_bin';
        $metric = "ENUM ('lcp', 'inp', 'cls', 'fcp', 'ttfb')";
        $device = "ENUM ('mobile', 'desktop')";

        // No foreign keys: constraint names are unique per database, and sites sharing one
        // database with different table prefixes (e.g. multisite) would collide.
        return [
            // Things that happened on the site that explain changes elsewhere, e.g. settings saved or caches cleared.
            self::ACTIVITY => <<<SQL
    `id`         BIGINT UNSIGNED  NOT NULL AUTO_INCREMENT,
    `type`       VARCHAR(48) {$binary} NOT NULL,
    `message`    VARCHAR(500)     NOT NULL,
    `context`    TEXT             NULL,
    `user_id`    INT UNSIGNED     NULL,
    `created_at` DATETIME         NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_activity_created` (`created_at`),
    KEY `idx_activity_type` (`type`, `created_at`)
SQL,
            // Page views reported by visitors' browsers, until they are rolled up into daily counts.
            self::RUM_BEACONS => <<<SQL
    `id`              BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `received_at`     DATETIME        NOT NULL,
    `page_path`       VARCHAR(255) {$binary} NOT NULL,
    `device`          {$device}       NOT NULL,
    `navigation_type` VARCHAR(24) {$binary} NOT NULL,
    `effective_type`  VARCHAR(8) {$binary} NULL,
    `settings_hash`   CHAR(8) {$binary} NULL,
    `cached`          TINYINT(1)      NULL,
    `lcp`             DECIMAL(10, 4)  NULL,
    `inp`             DECIMAL(10, 4)  NULL,
    `cls`             DECIMAL(10, 4)  NULL,
    `fcp`             DECIMAL(10, 4)  NULL,
    `ttfb`            DECIMAL(10, 4)  NULL,
    `attribution`     TEXT            NULL,
    PRIMARY KEY (`id`),
    KEY `idx_rum_beacons_received` (`received_at`)
SQL,
            // One metric's values for a day, device and page; rows with an empty page_path cover the whole site.
            self::RUM_DAILY => <<<SQL
    `id`                BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `day`               DATE            NOT NULL,
    `metric`            {$metric}       NOT NULL,
    `device`            {$device}       NOT NULL,
    `page_hash`         CHAR(40) {$binary} NOT NULL,
    `page_path`         VARCHAR(255) {$binary} NOT NULL,
    `samples`           INT UNSIGNED    NOT NULL DEFAULT 0,
    `good`              INT UNSIGNED    NOT NULL DEFAULT 0,
    `needs_improvement` INT UNSIGNED    NOT NULL DEFAULT 0,
    `poor`              INT UNSIGNED    NOT NULL DEFAULT 0,
    `p75`               DECIMAL(12, 4)  NULL,
    `histogram`         TEXT            NOT NULL,
    `updated_at`        DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uniq_rum_daily` (`day`, `metric`, `device`, `page_hash`),
    KEY `idx_rum_daily_page` (`page_hash`, `day`)
SQL,
            // How often each image was the LCP element of a page, per day and device, so LCP Images can preload
            // the image visitors actually see first. An empty URL counts LCP elements without one, such as text.
            self::RUM_LCP_IMAGES => <<<SQL
    `id`        BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `day`       DATE            NOT NULL,
    `device`    {$device}       NOT NULL,
    `page_hash` CHAR(40) {$binary} NOT NULL,
    `page_path` VARCHAR(255) {$binary} NOT NULL,
    `url_hash`  CHAR(40) {$binary} NOT NULL,
    `url`       VARCHAR(255) {$binary} NOT NULL,
    `samples`   INT UNSIGNED    NOT NULL DEFAULT 0,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uniq_rum_lcp_images` (`day`, `device`, `page_hash`, `url_hash`),
    KEY `idx_rum_lcp_images_page` (`page_hash`, `day`)
SQL,
            // The time to first byte of the page views JCH Optimize's page cache served (cached = 1), and of those it
            // didn't (0), per day, device and page, from the page views whose browser said which (Beacon::$cached).
            self::RUM_CACHE_DAILY => <<<SQL
    `id`        BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `day`       DATE            NOT NULL,
    `device`    {$device}       NOT NULL,
    `page_hash` CHAR(40) {$binary} NOT NULL,
    `page_path` VARCHAR(255) {$binary} NOT NULL,
    `cached`    TINYINT(1)      NOT NULL,
    `samples`   INT UNSIGNED    NOT NULL DEFAULT 0,
    `histogram` TEXT            NOT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uniq_rum_cache_daily` (`day`, `device`, `page_hash`, `cached`),
    KEY `idx_rum_cache_daily_page` (`page_hash`, `day`)
SQL,
            // Frozen measurements of a chosen period that later periods are compared with.
            self::RUM_BASELINES => <<<SQL
    `id`         INT UNSIGNED  NOT NULL AUTO_INCREMENT,
    `start_day`  DATE          NOT NULL,
    `end_day`    DATE          NOT NULL,
    `snapshot`   MEDIUMTEXT    NOT NULL,
    `is_active`  TINYINT(1)    NOT NULL DEFAULT 0,
    `created_by` INT UNSIGNED  NULL,
    `created_at` DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_rum_baselines_active` (`is_active`)
SQL,
            // Regressions against a baseline: pending until seen again on a later day, then open until they recover.
            self::RUM_ALERTS => <<<SQL
    `id`                BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `baseline_id`       INT UNSIGNED    NOT NULL,
    `metric`            {$metric}       NOT NULL,
    `device`            {$device}       NOT NULL,
    `page_hash`         CHAR(40) {$binary} NOT NULL,
    `page_path`         VARCHAR(255) {$binary} NOT NULL,
    `status`            ENUM ('pending', 'open', 'resolved') NOT NULL DEFAULT 'pending',
    `baseline_p75`      DECIMAL(12, 4)  NOT NULL,
    `current_p75`       DECIMAL(12, 4)  NOT NULL,
    `samples`           INT UNSIGNED    NOT NULL DEFAULT 0,
    `first_window_end`  DATE            NOT NULL,
    `first_detected_at` DATETIME        NOT NULL,
    `last_evaluated_at` DATETIME        NOT NULL,
    `notified_at`       DATETIME        NULL,
    `resolved_at`       DATETIME        NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uniq_rum_alert` (`baseline_id`, `metric`, `device`, `page_hash`),
    KEY `idx_rum_alert_status` (`status`)
SQL,
            // Finished AI optimization runs: what each did, its PageSpeed scores before and after, and the AI's
            // write-up of it, for the site's run history (Admin\API\Optimization\Run\RunHistory).
            self::OPTIMIZATION_RUNS => <<<SQL
    `id`             BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `run_id`         VARCHAR(64) {$binary} NOT NULL,
    `page_url`       VARCHAR(2048)   NOT NULL,
    `mode`           VARCHAR(16) {$binary} NULL,
    `state`          VARCHAR(24) {$binary} NOT NULL,
    `outcome`        VARCHAR(48) {$binary} NULL,
    `applied`        TINYINT(1)      NOT NULL DEFAULT 0,
    `mobile_before`  DECIMAL(5, 1)   NULL,
    `mobile_after`   DECIMAL(5, 1)   NULL,
    `desktop_before` DECIMAL(5, 1)   NULL,
    `desktop_after`  DECIMAL(5, 1)   NULL,
    `report`         MEDIUMTEXT      NOT NULL,
    `summary`        MEDIUMTEXT      NULL,
    `started_at`     DATETIME        NULL,
    `finished_at`    DATETIME        NOT NULL,
    `updated_at`     DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uniq_optimization_run` (`run_id`),
    KEY `idx_optimization_runs_finished` (`finished_at`)
SQL,
            // What Optimize Images did to each image (Admin\OptimizedImages\ImageRecord), by its path from the site
            // root ([ROOT]/...); path_hash is that path's SHA-1. A site keeps one row for each image it optimized.
            self::IMAGE_RECORDS => <<<SQL
    `path_hash` CHAR(40) {$binary} NOT NULL,
    `path`      TEXT            NOT NULL,
    `hash`      CHAR(40) {$binary} NOT NULL,
    `original`  TINYINT(1)      NOT NULL DEFAULT 0,
    `made`      TEXT            NOT NULL,
    `size`      VARCHAR(32) {$binary} NULL,
    `at`        VARCHAR(32) {$binary} NOT NULL DEFAULT '',
    PRIMARY KEY (`path_hash`)
SQL,
            // A page in the page cache (kind 'pagecache'), or a page it doesn't store, listed only so the expired
            // cache cleaner purges it at Cloudflare with its items ('pagelinks'). url_hash is the URL's SHA-1. size
            // is what the page takes in the page cache, captured_size what its static files take, in bytes.
            self::PAGE_CACHE => <<<SQL
    `id`       VARCHAR(64) {$binary} NOT NULL,
    `kind`     VARCHAR(16) {$binary} NOT NULL,
    `url`      VARCHAR(2048)   NOT NULL,
    `url_hash` CHAR(40) {$binary} NOT NULL,
    `device`   VARCHAR(16) {$binary} NOT NULL,
    `adapter`  VARCHAR(64) {$binary} NOT NULL,
    `captured` TINYINT(1)      NOT NULL DEFAULT 0,
    `mtime`    INT UNSIGNED    NOT NULL,
    `size`     INT UNSIGNED    NOT NULL DEFAULT 0,
    `captured_size` INT UNSIGNED NOT NULL DEFAULT 0,
    PRIMARY KEY (`id`),
    KEY `idx_page_cache_url` (`url_hash`),
    KEY `idx_page_cache_kind_mtime` (`kind`, `mtime`)
SQL,
            // The cache items each page uses.
            self::PAGE_CACHE_ITEMS => <<<SQL
    `page_id` VARCHAR(64) {$binary} NOT NULL,
    `item_id` VARCHAR(128) {$binary} NOT NULL,
    PRIMARY KEY (`page_id`, `item_id`),
    KEY `idx_page_cache_items_item` (`item_id`)
SQL,
            // The cache items, with when each was first used: an item expires that long after.
            self::CACHE_ITEMS => <<<SQL
    `id`      VARCHAR(128) {$binary} NOT NULL,
    `created` INT UNSIGNED    NOT NULL,
    PRIMARY KEY (`id`),
    KEY `idx_cache_items_created` (`created`)
SQL,
        ];
    }
}
