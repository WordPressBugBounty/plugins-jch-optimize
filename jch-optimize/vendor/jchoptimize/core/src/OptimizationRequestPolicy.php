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

namespace JchOptimize\Core;

use _JchOptimizeVendor\V91\Joomla\Input\Input;

use function defined;
use function strtolower;

defined('_JCH_EXEC') or die('Restricted access');

/**
 * Decides whether this request's page is left unoptimized for reasons that the page cache key doesn't capture. The
 * page cache must not store or serve such a page, or every visitor would get the unoptimized copy.
 *
 * Exclusions that are the same for every request to a URL (excluded menu items or URLs) don't belong here: the page
 * is always unoptimized there, so caching it is correct.
 */
final class OptimizationRequestPolicy
{
    /**
     * Logged at debug, with the page's url and the reason, whenever a page isn't optimized, so the Logs page explains
     * it. The platforms log their own reasons with it, such as an excluded page or a logged-in user.
     */
    public const NOT_OPTIMIZED_MESSAGE = '{url} isn\'t optimized: {reason}';

    private bool $failed = false;

    public function __construct(private Input $input)
    {
    }

    public function isBypassed(): bool
    {
        return $this->isNoOptimizeRequested()
            || $this->isEmbedded()
            || $this->failed;
    }

    /**
     * Why this request's page is left unoptimized, or null when it isn't
     */
    public function bypassReason(): ?string
    {
        return match (true) {
            $this->isNoOptimizeRequested() => 'jchnooptimize is in the request',
            $this->isEmbedded() => 'the page is loaded in an iframe',
            $this->failed => 'optimizing the page failed',
            default => null,
        };
    }

    /**
     * Any value counts, so every check of this parameter agrees.
     */
    public function isNoOptimizeRequested(): bool
    {
        return $this->input->get('jchnooptimize', null, 'raw') !== null;
    }

    /**
     * Pages loaded in an iframe (page builders, template previews) are left alone.
     */
    public function isEmbedded(): bool
    {
        return strtolower((string)$this->input->server->getString('HTTP_SEC_FETCH_DEST')) === 'iframe';
    }

    /**
     * Optimizing the page failed, so the original HTML is served.
     */
    public function markFailed(): void
    {
        $this->failed = true;
    }
}
