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

use _JchOptimizeVendor\V91\Psr\Http\Message\UriInterface;
use JchOptimize\Core\Cloudflare\CloudflareManager;
use JchOptimize\Core\Exception\RuntimeException;
use JchOptimize\Core\Uri\Utils;

use function array_map;
use function array_values;
use function defined;

defined('_JCH_EXEC') or die('Restricted access');

class PageCacheInvalidator
{
    public function __construct(
        private PageCacheRepository $repository,
        private ?CaptureCacheStore $captureCacheStore = null,
        private ?CloudflareManager $cloudflarePurger = null
    ) {
    }

    public function setCaptureCacheStore(?CaptureCacheStore $captureCacheStore): void
    {
        $this->captureCacheStore = $captureCacheStore;
    }

    /**
     * @param UriInterface[] $urls
     */
    public function deleteItemsByUrls(array $urls): void
    {
        $urls = array_values(array_map(static fn($url): string => (string)$url, $urls));

        try {
            $pages = $this->repository->getRecords()->cachedPagesAt($urls);
        } catch (RuntimeException) {
            return;
        }

        foreach ($pages as $page) {
            $this->deleteItemById($page->id);
        }
    }

    /**
     * @param string[] $ids
     */
    public function deleteItemsByIds(array $ids): bool
    {
        $result = 1;
        $urls = [];

        foreach ($ids as $id) {
            $url = $this->repository->getUrlFromId($id);

            if ($url !== '') {
                $urls[] = $url;
            }

            $result &= (int)$this->deleteItemById($id);
        }

        // Only these pages; purging with no URLs would purge the whole zone
        if ($urls !== []) {
            $this->cloudflarePurger?->purge($urls);
        }

        return (bool)$result;
    }

    public function deleteItemById(string $id): bool
    {
        if ($id === '') {
            return false;
        }

        try {
            $page = $this->repository->getPage($id);
        } catch (RuntimeException) {
            return false;
        }

        $url = $page->url ?? '';
        //Only the item's own variant, not the one of the request doing the deleting: the other variant's file is
        //left behind otherwise. The other variant's cached page stays, so its file stays too.
        $mobile = $page?->isMobile() ?? false;

        if (
            $this->captureCacheStore !== null
            && $url !== ''
            && $this->captureCacheStore->has(Utils::uriFor($url), $mobile)
            && !$this->captureCacheStore->delete(Utils::uriFor($url), $mobile)
        ) {
                return false;
        }

        return $this->repository->delete($id);
    }

    public function deleteAllItems(): bool
    {
        $return = 1;

        if ($this->captureCacheStore !== null && !$this->captureCacheStore->deleteAll()) {
            return false;
        }

        try {
            // Collected first: deleting while the records are read could skip some
            $ids = [];

            foreach ($this->repository->cachedPages() as $page) {
                $ids[] = $page->id;
            }
        } catch (RuntimeException) {
            return false;
        }

        foreach ($ids as $id) {
            if ($id !== '') {
                $return &= (int)$this->repository->delete($id);
            }
        }

        $this->cloudflarePurger?->purge();

        return (bool)$return;
    }
}
