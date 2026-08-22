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

namespace JchOptimize\Core\PageCache;

use _JchOptimizeVendor\V91\Joomla\Input\Input;
use _JchOptimizeVendor\V91\Laminas\Cache\Exception\ExceptionInterface;
use _JchOptimizeVendor\V91\Laminas\Cache\Storage\StorageInterface;
use JchOptimize\Core\Helper;
use JchOptimize\Core\Laminas\ClearExpiredByFactor;
use JchOptimize\Core\Platform\CacheInterface;
use JchOptimize\Core\Platform\HooksInterface;
use JchOptimize\Core\Platform\UtilityInterface;
use JchOptimize\Core\Registry;

use function array_merge;
use function defined;
use function time;

defined('_JCH_EXEC') or die('Restricted access');

class PageCachePolicy
{
    private bool $enabled = true;

    private bool $isCachingSet = false;

    public function __construct(
        private Registry $params,
        private Input $input,
        private StorageInterface $pageCacheStorage,
        private CacheInterface $cacheUtils,
        private HooksInterface $hooks,
        private UtilityInterface $utility,
        private CurrentPageResolver $currentPageResolver
    ) {
    }

    /**
     * @throws ExceptionInterface
     */
    public function getCachingEnabled(): bool
    {
        if (!$this->isCachingSet) {
            $this->setCaching();
        }

        return $this->enabled && !$this->pageCacheStorage->hasItem(ClearExpiredByFactor::getFlagId());
    }

    public function shouldDisableBrowserCaching(): bool
    {
        return !$this->utility->isGuest()
            || $this->input->server->get('REQUEST_METHOD') === 'POST'
            || $this->input->cookie->get('jch_optimize_no_cache_user_activity') === 'user_posted_form';
    }

    public function setCaching(): void
    {
        if (!$this->hooks->onPageCacheSetCaching()) {
            $this->disable();

            return;
        }

        if (
            $this->input->server->get('REQUEST_METHOD') == 'POST'
            || $this->input->cookie->get('jch_optimize_no_cache_user_activity') == 'user_posted_form'
        ) {
            $this->disable();

            return;
        }

        $this->enabled = ($this->params->get('page_cache_select', 'jchpagecache')
            && $this->cacheUtils->isPageCacheEnabled($this->params)
            && $this->utility->isGuest()
            && !$this->isExcluded()
            && $this->input->server->get('REQUEST_METHOD') === 'GET');

        $this->isCachingSet = true;
    }

    public function disable(): void
    {
        $this->enabled = false;
        $this->isCachingSet = true;
    }

    public function isEnabled(): bool
    {
        return $this->enabled;
    }

    public function handleFormActivity(): void
    {
        if ($this->input->server->get('REQUEST_METHOD') == 'POST') {
            if ($this->params->get('page_cache_exclude_form_users', '1') && !empty($_POST)) {
                $this->hooks->onUserPostForm();

                if ($this->input->cookie->get('jch_optimize_no_cache_user_activity') != 'user_posted_form') {
                    $options = [
                        'httponly' => true,
                        'expires' => time() + (int)$this->params->get('page_cache_lifetime', '900')
                    ];
                    $this->input->cookie->set('jch_optimize_no_cache_user_activity', 'user_posted_form', $options);
                }
            }

            return;
        }

        if (
            !$this->params->get('page_cache_exclude_form_users', '0')
            && $this->input->cookie->get('jch_optimize_no_cache_user_activity') == 'user_posted_form'
        ) {
            $this->hooks->onUserPostFormDeleteCookie();
            $this->input->cookie->set('jch_optimize_no_cache_user_activity', '', ['expires' => 1]);
        }
    }

    private function isExcluded(): bool
    {
        $cacheExclude = array_merge(['/.'], $this->params->get('cache_exclude', []));

        return Helper::findExcludes($cacheExclude, (string)$this->currentPageResolver->resolve());
    }
}
