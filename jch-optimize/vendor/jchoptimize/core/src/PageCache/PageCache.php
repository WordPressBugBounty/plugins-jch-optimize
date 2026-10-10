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
use _JchOptimizeVendor\V91\Psr\Http\Message\UriInterface;
use Exception;
use JchOptimize\Core\Platform\UtilityInterface;

use function date;
use function defined;
use function preg_replace;
use function str_replace;

// phpcs:disable PSR1.Files.SideEffects
defined('_JCH_EXEC') or die('Restricted Access');

// phpcs:enable PSR1.Files.SideEffects

class PageCache
{
    protected string $cacheId = '';

    public function __construct(
        protected Input $input,
        protected UtilityInterface $utility,
        protected string $adapter,
        private CurrentPageResolver $currentPageResolver,
        private PageCacheKeyFactory $keyFactory,
        private PageCachePolicy $policy,
        protected PageCacheRepository $repository,
        private PageCacheItemQuery $itemQuery,
        private CachedResponseEmitter $responseEmitter,
        private PageCacheInvalidator $invalidator,
        private ?CaptureCacheStore $captureCacheStore = null,
        private ?CaptureCachePolicy $captureCachePolicy = null
    ) {
        if ($this->captureCacheStore !== null) {
            $this->invalidator->setCaptureCacheStore($this->captureCacheStore);
        }
    }

    /**
     * @deprecated Use PageCacheItemQuery::setFilter() instead.
     */
    public function setFilter(string $key, string $filter): void
    {
        $this->itemQuery->setFilter($key, $filter);
    }

    /**
     * @deprecated Use PageCacheItemQuery::setList() instead.
     */
    public function setList(string $key, string $list): void
    {
        $this->itemQuery->setList($key, $list);
    }

    /**
     * @deprecated Use PageCacheItemQuery::getItems() instead.
     * @return list<array{id:string, url:string, device:string, adapter:string, http-request:string, mtime:int}>
     * @throws ExceptionInterface
     */
    public function getItems(): array
    {
        return $this->itemQuery->getItems($this->captureCacheStore);
    }

    public function store(string $html): string
    {
        if ($this->utility->isGuest() && $this->policy->getCachingEnabled()) {
            $html = $this->tagHtml($html);

            try {
                if (
                    $this->repository->save(
                        $this->cacheId,
                        [
                            'body' => $html,
                            'headers' => $this->utility->getHeaders()
                        ],
                        $this->getPageCacheTags()
                    )
                ) {
                    $this->setCaptureCache($html);
                }
            } catch (ExceptionInterface) {
            }
        } else {
            $this->captureCachePolicy?->disable();
        }

        return $html;
    }

    /**
     * @deprecated Use PageCachePolicy::getCachingEnabled() instead.
     * @throws ExceptionInterface
     */
    public function getCachingEnabled(): bool
    {
        return $this->utility->isGuest() && $this->policy->getCachingEnabled();
    }

    public function shouldDisableBrowserCaching(): bool
    {
        return $this->policy->shouldDisableBrowserCaching();
    }

    public function hasCachedPage(): bool
    {
        return $this->repository->has($this->cacheId);
    }

    /**
     * @deprecated Use PageCachePolicy::setCaching() instead.
     */
    public function setCaching(): void
    {
        $this->policy->setCaching();
    }

    /**
     * @deprecated Use PageCachePolicy::disable() instead.
     */
    public function disableCaching(): void
    {
        $this->policy->disable();
    }

    /**
     * @deprecated Use CurrentPageResolver::resolve() instead.
     */
    public function getCurrentPage(): UriInterface
    {
        return $this->currentPageResolver->resolve();
    }

    public function tagHtml(string $html): string
    {
        if (JCH_DEBUG) {
            $now = date('l, F d, Y h:i:s A');
            $tag = "\n<!-- Cached by JCH Optimize on {$now} GMT -->\n</body>";
            $html = str_replace('</body>', $tag, $html);
        }

        return $html;
    }

    protected function getPageCacheTags(): array
    {
        $device = $this->utility->isMobile() ? 'Mobile' : 'Desktop';

        return ['pagecache', (string)$this->getCurrentPage(), $device, $this->adapter];
    }

    /**
     * @deprecated Use CurrentPageResolver::resolve() and PageCacheInvalidator::deleteItemsByUrls() instead.
     * @throws Exception
     */
    public function deleteCurrentPage(): void
    {
        $this->invalidator->deleteItemsByUrls([$this->currentPageResolver->resolve()]);
    }

    /**
     * @deprecated Use PageCacheInvalidator::deleteItemsByUrls() instead.
     * @throws Exception
     */
    public function deleteItemsByUrls(array $urls): void
    {
        $this->invalidator->deleteItemsByUrls($urls);
    }

    /**
     * @deprecated Use PageCacheInvalidator::deleteItemsByIds() instead.
     */
    public function deleteItemsByIds(array $ids): bool
    {
        return $this->invalidator->deleteItemsByIds($ids);
    }

    /**
     * @deprecated Use PageCacheInvalidator::deleteItemById() instead.
     */
    public function deleteItemById(string $id): bool
    {
        return $this->invalidator->deleteItemById($id);
    }

    public function removeHtmlTag(string $html): ?string
    {
        $search = '#<!-- Cached by JCH Optimize on .*? GMT -->\n#';

        return preg_replace($search, '', $html);
    }

    public function initialize(): void
    {
        $this->captureCachePolicy?->handleUserStateCookie();
        $this->policy->setCaching();
        $this->cacheId = $this->keyFactory->create($this->currentPageResolver->resolve());
        $this->policy->handleFormActivity();
    }

    /**
     * @throws ExceptionInterface
     */
    public function outputPageCache(): void
    {
        if (!$this->utility->isGuest() || !$this->policy->getCachingEnabled()) {
            return;
        }

        $data = $this->repository->get($this->cacheId);
        if (is_array($data)) {
            $data = $this->responseEmitter->prepare($data);
        }

        if (
            is_array($data)
            && $this->input->cookie->get('jch_optimize_no_cache_user_activity') != 'user_posted_form'
        ) {
            if (!empty($data['body'])) {
                $this->setCaptureCache($data['body']);
            }

            $this->policy->disable();
            $this->responseEmitter->emit($data);
        }
    }

    /**
     * @deprecated Use PageCacheKeyFactory::create() instead.
     */
    public function getPageCacheId(?UriInterface $currentUri = null): string
    {
        return $this->keyFactory->create($currentUri ?? $this->currentPageResolver->resolve());
    }

    protected function setCaptureCache(string $html): void
    {
        if (
            $this->captureCacheStore === null
            || $this->captureCachePolicy === null
            || !$this->captureCachePolicy->isEnabled()
            || empty($this->repository->getTags($this->cacheId))
        ) {
            return;
        }

        $this->captureCacheStore->write($html, $this->getCurrentPage());
    }

    /**
     * @deprecated Use the page cache adapter name from the PageCache service provider instead.
     */
    public function getAdapterName(): string
    {
        return $this->adapter;
    }

    /**
     * @deprecated Use PageCacheInvalidator::deleteAllItems() instead.
     */
    public function deleteAllItems(): bool
    {
        return $this->invalidator->deleteAllItems();
    }

    /**
     * @deprecated Use CaptureCachePolicy::isEnabled() instead.
     */
    public function isCaptureCacheEnabled(): bool
    {
        return $this->captureCachePolicy?->isEnabled() ?? false;
    }

    /**
     * @deprecated Use CaptureCachePolicy::disable() instead.
     */
    public function disableCaptureCache(): void
    {
        $this->captureCachePolicy?->disable();
    }

    /**
     * @deprecated Use PageCacheRepository::getStorage() instead.
     */
    public function getStorage(): StorageInterface
    {
        return $this->repository->getStorage();
    }

    /**
     * @deprecated Use PageCacheKeyFactory::create() and PageCacheRepository::has() instead.
     */
    public function hasPageCache(UriInterface $uri): bool
    {
        return $this->repository->has($this->keyFactory->create($uri));
    }

    /**
     * @deprecated Use CaptureCacheStore::has() instead.
     */
    public function hasCaptureCache(UriInterface $uri): bool
    {
        return $this->captureCacheStore?->has($uri) ?? false;
    }

    /**
     * @deprecated Use PageCacheRepository::getUrlFromId() instead.
     */
    public function getUrlFromId(string $id): string
    {
        return $this->repository->getUrlFromId($id);
    }
}
