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

namespace JchOptimize\Core\PageCache;

use _JchOptimizeVendor\V91\Joomla\Input\Input;
use JchOptimize\Core\Platform\CookieOptionsInterface;
use JchOptimize\Core\Settings\Settings;
use JchOptimize\Core\Settings\SettingsRegistry;

use function defined;
use function time;

defined('_JCH_EXEC') or die('Restricted access');

/**
 * Sets the page cache's cookies. Platforms call these from their login and logout events, so the cookies change
 * in the same response the login or logout cookies are sent with, and from the listeners of the form activity
 * hooks, which other extensions can also trigger.
 */
class UserSessionCookies
{
    public const USER_STATE = 'jch_optimize_no_cache_user_state';

    public const USER_ACTIVITY = 'jch_optimize_no_cache_user_activity';

    public function __construct(
        private Input $input,
        private CookieOptionsInterface $cookieOptions,
        private SettingsRegistry $params
    ) {
    }

    /**
     * The capture cache is served by the web server before the platform knows the user logged in, so the
     * redirect after a login must already carry this cookie.
     */
    public function loggedIn(): void
    {
        $this->input->cookie->set(self::USER_STATE, 'user_logged_in', $this->cookieOptions->getOptions(0));
    }

    /**
     * Logging out ends the session, so the cookie set by a posted form, such as the login form itself, no
     * longer protects anything and would keep the visitor out of the page cache until it expires.
     */
    public function loggedOut(): void
    {
        foreach ([self::USER_STATE, self::USER_ACTIVITY] as $name) {
            if ($this->input->cookie->get($name) !== null) {
                $this->input->cookie->set($name, '', $this->cookieOptions->getOptions(1));
            }
        }
    }

    /**
     * Pages a visitor sees after posting a form may show what they posted, so they're kept out of the page cache
     * until the cookie expires, one page cache lifetime after the first form they posted.
     */
    public function userPostedForm(): void
    {
        if ($this->input->cookie->get(self::USER_ACTIVITY) !== 'user_posted_form') {
            $this->input->cookie->set(
                self::USER_ACTIVITY,
                'user_posted_form',
                $this->cookieOptions->getOptions(time() + $this->params->getInt(Settings::PAGE_CACHE_LIFETIME))
            );
        }
    }

    /**
     * Serves the visitor from the page cache again, such as when what they posted no longer shows on their pages
     */
    public function deleteUserPostedFormCookie(): void
    {
        if ($this->input->cookie->get(self::USER_ACTIVITY) !== null) {
            $this->input->cookie->set(self::USER_ACTIVITY, '', $this->cookieOptions->getOptions(1));
        }
    }
}
