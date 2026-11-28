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

use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;

use function parse_url;
use function preg_replace;
use function rtrim;
use function str_replace;

use const PHP_URL_HOST;
use const PHP_URL_PATH;

/**
 * The name of a Bulk Settings export: the site's host and path and when it was exported, built as the CSS selector
 * configure helper names its file (media/configure-helpers/dynamic_css_elements.js, buildFilename()), so files from
 * several sites, or several exports of one, tell themselves apart.
 */
final class SettingsExportFilename
{
    public static function for(string $siteUrl, ?DateTimeInterface $at = null): string
    {
        $host = (string)parse_url($siteUrl, PHP_URL_HOST);
        $host = (string)preg_replace('#[^a-z0-9.-]#i', '_', (string)preg_replace('#^www\.#i', '', $host));

        $path = rtrim((string)parse_url($siteUrl, PHP_URL_PATH), '/');
        $path = (string)preg_replace('#[^a-z0-9._-]#i', '_', str_replace('/', '_', $path));

        // In UTC, as the helper's toISOString() is, with the colons made safe for file systems
        $at = DateTimeImmutable::createFromInterface($at ?? new DateTimeImmutable())
            ->setTimezone(new DateTimeZone('UTC'));
        $timestamp = $at->format('Y-m-d\TH-i-s');

        return 'jchoptimize_settings__' . $host . ($path !== '' ? '__' . $path : '') . '__' . $timestamp . '.json';
    }
}
