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

namespace JchOptimize\WordPress\Model;

use JchOptimize\Core\Settings\Settings;
use JchOptimize\Core\Settings\SettingsRegistry;
use JchOptimize\Core\SiteOwnerNotification;

use function array_filter;
use function array_map;
use function array_values;
use function explode;
use function get_option;
use function is_email;
use function wp_mail;

/**
 * Emails a notice from an unattended task (scheduled image optimization,
 * page experience regressions) to the addresses in the task's notification
 * setting, or else to the site's administration email address.
 */
class SiteOwnerNotifier
{
    public function __construct(private SettingsRegistry $params)
    {
    }

    /**
     * @param Settings $recipientsSetting The setting holding comma-separated addresses to notify.
     * @return list<string> The addresses it was sent to.
     */
    public function send(SiteOwnerNotification $notification, Settings $recipientsSetting): array
    {
        $recipients = $this->recipients($recipientsSetting);

        if ($recipients !== []) {
            wp_mail($recipients, $notification->subject, $notification->body);
        }

        return $recipients;
    }

    /**
     * @return list<string>
     */
    private function recipients(Settings $recipientsSetting): array
    {
        $configured = array_values(array_filter(
            array_map('trim', explode(',', $this->params->getString($recipientsSetting))),
            fn(string $email): bool => $email !== '' && is_email($email) !== false
        ));

        if ($configured !== []) {
            return $configured;
        }

        $admin = (string)get_option('admin_email');

        return is_email($admin) !== false ? [$admin] : [];
    }
}
