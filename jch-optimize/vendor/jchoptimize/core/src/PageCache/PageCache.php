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
use JchOptimize\Core\Platform\UtilityInterface;

use function date;
use function defined;
use function preg_replace;
use function str_replace;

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

                if ($this->repository->save($this->cacheId(), $page, $this->getPageCacheTags())) {
                    $this->setCaptureCache($page);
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
     * @return list<string>
     */
    private function getPageCacheTags(): array
    {
        $device = $this->utility->isMobile() ? 'Mobile' : 'Desktop';

        return ['pagecache', (string)$this->currentPageResolver->resolve(), $device, $this->adapter];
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
    private function setCaptureCache(CachedPage $page): void
    {
        if (
            $this->captureCacheStore === null
            || $this->captureCachePolicy === null
            || !$this->captureCachePolicy->isEnabled()
            || empty($this->repository->getTags($this->cacheId()))
        ) {
            return;
        }

        $this->captureCacheStore->write($page->body, $this->currentPageResolver->resolve(), $page->headers);
    }
}
