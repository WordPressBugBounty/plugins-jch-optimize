<?php

/**
 * JCH Optimize - Performs several front-end optimizations for fast downloads
 *
 * @package   jchoptimize/wordpress-platform
 * @author    Samuel Marshall <samuel@jch-optimize.net>
 * @copyright Copyright (c) 2020 Samuel Marshall / JCH Optimize
 * @license   GNU/GPLv3, or later. See LICENSE file
 *
 * If LICENSE file missing, see <http://www.gnu.org/licenses/>.
 */

namespace JchOptimize\WordPress\Platform;


use JchOptimize\Core\PageCache\ResponseHeader;
use JchOptimize\Core\Settings\Settings;
use JchOptimize\Core\Platform\UtilityInterface;
use JchOptimize\Core\Settings\SettingsRegistry;
use JchOptimize\Core\UserAgent;

use function __;
use function add_action;
use function array_search;
use function count;
use function function_exists;
use function header;
use function headers_list;
use function headers_sent;
use function is_admin;
use function is_user_logged_in;
use function preg_match_all;
use function strripos;
use function wp_create_nonce;
use function wp_is_mobile;

defined('_WP_EXEC') or die('Restricted access');

class Utility implements UtilityInterface
{
    /**
     *
     * @param   string  $text
     *
     * @return string
     */
    public function translate(string $text): string
    {
        return __($text, 'jch-optimize');
    }

    /**
     * Checks if user is not logged in
     *
     */
    public function isGuest(): bool
    {
        if (defined('TEST_SITE_ROOT')) {
            return true;
        }

        if (function_exists('is_user_logged_in')) {
            return !is_user_logged_in();
        }

        return false;
    }

    /**
     * @param   array  $headers
     *
     * @return void
     */
    public function sendHeaders(array $headers): void
    {
        /** @psalm-var array<string, string> $headers */
        if (!empty($headers)) {
            foreach ($headers as $header => $value) {
                add_action('jch_optimize_send_headers', function () use ($header, $value) {
                    header($header . ': ' . $value, false);
                });
            }
        }
    }

    public function userAgent(string $userAgent): UserAgent
    {
        global $is_chrome, $is_IE, $is_edge, $is_safari, $is_opera, $is_gecko, $is_winIE, $is_macIE, $is_iphone;

        $browser = 'Unknown';
        $browserVersion = 'Unknown';
        $os = 'Unknown';

        if ($is_chrome) {
            $browser = 'Chrome';
        } elseif ($is_gecko) {
            $browser = 'Firefox';
        } elseif ($is_safari) {
            $browser = 'Safari';
        } elseif ($is_edge) {
            $browser = 'Edge';
        } elseif ($is_IE) {
            $browser = 'Internet Explorer';
        } elseif ($is_opera) {
            $browser = 'Opera';
        }


        if ($browser != 'Unknown') {
            // Build the REGEX pattern to match the browser version string within the user agent string.
            $pattern = '#(?<browser>Version|' . $browser . ')[/ :]+(?<version>[0-9.|a-zA-Z.]*)#';

            // Attempt to find version strings in the user agent string.
            $matches = array();

            if (preg_match_all($pattern, $userAgent, $matches)) {
                // Do we have both a Version and browser match?
                if (count($matches['browser']) == 2) {
                    // See whether Version or browser came first, and use the number accordingly.
                    if (strripos($userAgent, 'Version') < strripos($userAgent, $browser)) {
                        $browserVersion = $matches['version'][0];
                    } else {
                        $browserVersion = $matches['version'][1];
                    }
                } elseif (count($matches['browser']) > 2) {
                    $key = array_search('Version', $matches['browser']);

                    if ($key) {
                        $browserVersion = $matches['version'][$key];
                    }
                } else {
                    // We only have a Version or a browser so use what we have.
                    $browserVersion = $matches['version'][0];
                }
            }
        }

        if ($is_winIE) {
            $os = 'Windows';
        } elseif ($is_macIE) {
            $os = 'Mac';
        } elseif ($is_iphone) {
            $os = 'iOS';
        }


        return new UserAgent($browser, $browserVersion, $os);
    }

    public function bsTooltipContentAttribute(): string
    {
        return 'data-bs-content';
    }

    public function isMobile(): bool
    {
        return wp_is_mobile();
    }

    public function getMobileUserAgentPattern(): string
    {
        return 'Mobile|Android|Silk/|Kindle|BlackBerry|Opera Mini|Opera Mobi';
    }

    public function usesMobileClientHint(): bool
    {
        return true;
    }

    public function getHeaders(): array
    {
        $headers = [];

        foreach (headers_list() as $header) {
            $responseHeader = ResponseHeader::fromMixed($header);

            if ($responseHeader !== null) {
                $headers[] = $responseHeader;
            }
        }

        return $headers;
    }

    public function publishAdminMessages(string $message, string $messageType): void
    {
        add_action('admin_notices', function () use ($message, $messageType) {
            echo <<<HTML
<div class="notice notice-{$messageType} is-dismissible"><p>{$message}</p></div>
HTML;
        });
    }

    public function getLogsPath(): string
    {
        return JCH_PLUGIN_DIR . 'logs';
    }

    public function isSiteGzipEnabled(): bool
    {
        return false;
    }

    /**
     * @param   array  $data
     *
     * @return void
     * @deprecated  Use Cache::outputData()
     */
    #[NoReturn]
    public function isAdmin(): bool
    {
        return is_admin();
    }

    public function getNonce(string $id): string
    {
        return wp_create_nonce($id);
    }
}
