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
use _JchOptimizeVendor\V91\Psr\Log\LoggerAwareInterface;
use _JchOptimizeVendor\V91\Psr\Log\LoggerAwareTrait;
use JchOptimize\Core\Exception\RuntimeException;
use JchOptimize\Core\Platform\UtilityInterface;

use function date;
use function defined;
use function preg_replace;
use function str_replace;
use function time;

// phpcs:disable PSR1.Files.SideEffects
defined('_JCH_EXEC') or die('Restricted Access');

// phpcs:enable PSR1.Files.SideEffects

class PageCache implements LoggerAwareInterface
{
    use LoggerAwareTrait;

    /**
     * @var non-empty-string|null
     */
    private ?string $cacheId = null;

    public function __construct(
        private Input $input,
        private UtilityInterface $utility,
        private string $adapter,
        private CurrentPageResolver $currentPageResolver,
        private PageCacheKeyFactory $keyFactory,
        private PageCachePolicy $policy,
        private PageCacheRepository $repository,
        private PageAssets $pageAssets,
        private PageLinksPolicy $linksPolicy,
        private CachedResponseEmitter $responseEmitter,
        private ?CaptureCacheStore $captureCacheStore = null,
        private ?CaptureCachePolicy $captureCachePolicy = null
    ) {
    }

    public function store(string $html): string
    {
        // A measurement sample is served from the cache but never stored (CurrentPageResolver::SAMPLE_QUERY)
        if ($this->currentPageResolver->isSample()) {
            $this->captureCachePolicy?->disable();

            return $html;
        }

        if ($this->policy->getCachingEnabled()) {
            $html = $this->tagHtml($html);

            try {
                $page = new CachedPage($html, $this->utility->getHeaders());

                // The page's record lists the cache items it uses, so it's deleted with them (ExpiredCacheCleaner)
                if (
                    $this->repository->save(
                        $this->pageRecord(PageCacheRepository::PAGE_CACHE_TAG),
                        $page,
                        $this->pageAssets->ids()
                    )
                ) {
                    $this->setCaptureCache($page, true);
                }
            } catch (ExceptionInterface $e) {
                $this->logger?->warning('Couldn\'t save {url} in the page cache: {error}', [
                    'url' => (string)$this->currentPageResolver->resolve(),
                    'error' => $e->getMessage(),
                    'adapter' => $this->adapter,
                    'exception' => $e,
                ]);
            }
        } else {
            $this->captureCachePolicy?->disable();
        }

        return $html;
    }

    /**
     * Lists the cache items a page the page cache doesn't store uses, when PageLinksPolicy says something reads the
     * list, so the expired cache cleaner can purge the page at Cloudflare with them. Called once the response is sent,
     * with its status.
     *
     * @throws ExceptionInterface
     */
    public function storeLinks(int $httpStatus): void
    {
        $itemIds = $this->pageAssets->ids();

        if ($itemIds === [] || !$this->linksPolicy->shouldListUncachedPage($httpStatus)) {
            return;
        }

        try {
            $id = $this->cacheId();
        } catch (InvalidPageCacheUriException) {
            return;
        }

        $this->repository->saveLinks($this->pageRecord(PageCacheRepository::PAGE_LINKS_TAG, $id), $itemIds);
    }

    public function hasCachedPage(): bool
    {
        return $this->repository->has($this->cacheId());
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

    /**
     * The record of the page being built
     *
     * @param string $kind PageCacheRepository::PAGE_CACHE_TAG or PAGE_LINKS_TAG
     * @param non-empty-string|null $id
     */
    private function pageRecord(string $kind, ?string $id = null): PageRecord
    {
        return new PageRecord(
            $id ?? $this->cacheId(),
            $kind,
            (string)$this->currentPageResolver->resolve(),
            $this->utility->isMobile() ? 'Mobile' : 'Desktop',
            $this->adapter,
            time()
        );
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

        try {
            $this->cacheId = $this->keyFactory->create($this->currentPageResolver->resolve());
        } catch (InvalidPageCacheUriException) {
            // Bots requesting the site by the server's IP address: the page is served, just not cached
            $this->policy->disable('the request\'s address isn\'t one the page cache keeps pages for');
        }

        $this->policy->handleFormActivity();
    }

    /**
     * @throws ExceptionInterface
     */
    public function outputPageCache(): void
    {
        if (!$this->policy->getCachingEnabled()) {
            return;
        }

        $data = $this->repository->get($this->cacheId());
        if ($data !== null) {
            $data = $this->responseEmitter->prepare($data);
        }

        if (
            $data !== null
            && $this->input->cookie->get(UserSessionCookies::USER_ACTIVITY) != 'user_posted_form'
        ) {
            if ($data->body !== '') {
                $this->setCaptureCache($data);
            }

            $this->policy->disable();
            $this->responseEmitter->emit($data);
        }
    }

    /**
     * @return non-empty-string
     */
    private function cacheId(): string
    {
        return $this->cacheId ??= $this->keyFactory->create($this->currentPageResolver->resolve());
    }

    /**
     * The page and the headers it was sent with: the captured page is served with those that describe it
     * (CaptureCacheStore::REPLAYED_HEADERS)
     */
    private function setCaptureCache(CachedPage $page, bool $recorded = false): void
    {
        if (
            $this->captureCacheStore === null
            || $this->captureCachePolicy === null
            || !$this->captureCachePolicy->isEnabled()
        ) {
            return;
        }

        $uri = $this->currentPageResolver->resolve();

        // Served from the page cache: it's captured already, or it isn't when the page has no record, which couldn't
        // delete the captured file with the page
        if (!$recorded) {
            try {
                if ($this->captureCacheStore->has($uri) || $this->repository->getPage($this->cacheId()) === null) {
                    return;
                }
            } catch (RuntimeException) {
                return;
            }
        }

        if ($this->captureCacheStore->write($page->body, $uri, $page->headers)) {
            $this->repository->markCaptured($this->cacheId(), true, $this->captureCacheStore->size($uri));
        }
    }
}
