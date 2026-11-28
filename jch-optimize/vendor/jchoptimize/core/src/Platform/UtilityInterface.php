<?php

/**
 * JCH Optimize - Performs several front-end optimizations for fast downloads
 *
 * @package   jchoptimize/core
 * @author    Samuel Marshall <samuel@jch-optimize.net>
 * @copyright Copyright (c) 2022 Samuel Marshall / JCH Optimize
 * @license   GNU/GPLv3, or later. See LICENSE file
 *
 *  If LICENSE file missing, see <http://www.gnu.org/licenses/>.
 */

namespace JchOptimize\Core\Platform;

use JchOptimize\Core\PageCache\ResponseHeader;
use JchOptimize\Core\Settings\SettingsRegistry;
use JchOptimize\Core\UserAgent;

use function defined;

defined('_JCH_EXEC') or die('Restricted access');

interface UtilityInterface
{
    /**
     *
     * @param string $text
     */
    public function translate(string $text): string;

    /**
     * Returns true if current user is not logged in
     *
     * @return bool
     */
    public function isGuest(): bool;

    /**
     * @param array<string, string> $headers Values by name
     */
    public function sendHeaders(array $headers): void;

    /**
     * Returns the response headers that are set or already sent
     *
     * @return list<ResponseHeader>
     */
    public function getHeaders(): array;

    /**
     * The browser and operating system the user agent string names
     */
    public function userAgent(string $userAgent): UserAgent;

    /**
     * Indicates if current client is mobile
     *
     * @return bool
     */
    public function isMobile(): bool;

    /**
     * Returns a regular expression fragment that web-server rules can use to identify mobile user agents.
     */
    public function getMobileUserAgentPattern(): string;

    /**
     * Indicates whether Sec-CH-UA-Mobile takes precedence over user-agent detection on this platform.
     */
    public function usesMobileClientHint(): bool;

    /**
     * Should return the attribute used to store content values for popover that the version of Bootstrap
     * is using
     *
     * @return string
     */
    public function bsTooltipContentAttribute(): string;

    /**
     * @param string $message
     * @param string $messageType
     */
    public function publishAdminMessages(string $message, string $messageType): void;

    /**
     * Determines if the site is currently configured to compress the HTML using gzip
     *
     * @return bool
     */
    public function isSiteGzipEnabled(): bool;

    /**
     * Determines if request is on the admin site
     *
     * @return bool
     */
    public function isAdmin(): bool;

    public function getNonce(string $id): string;
}
