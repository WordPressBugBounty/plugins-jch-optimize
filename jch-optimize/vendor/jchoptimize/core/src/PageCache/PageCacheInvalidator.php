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
use JchOptimize\Core\Uri\Utils;

use function defined;
use function in_array;
use function array_map;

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
        $urls = array_map(static fn($url): string => (string)$url, $urls);

        foreach ($this->repository->getIterator() as $item) {
            $tags = $this->repository->getTags($item);

            if (isset($tags[0], $tags[1]) && $tags[0] == 'pagecache' && in_array($tags[1], $urls)) {
                $this->deleteItemById($item);
            }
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

        $tags = $this->repository->getTags($id);
        $url = $tags[1] ?? '';
        //Look for the item's own variant, not the one of the request doing the deleting, or the
        //other variant's file is left behind with nothing pointing to it
        $mobile = ($tags[2] ?? '') === 'Mobile';

        if (
            $this->captureCacheStore !== null
            && $url !== ''
            && $this->captureCacheStore->has(Utils::uriFor($url), $mobile)
            && !$this->captureCacheStore->delete(Utils::uriFor($url))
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

        foreach ($this->repository->getIterator() as $item) {
            $tags = $this->repository->getTags($item);

            if (!empty($tags) && $tags[0] == 'pagecache') {
                $return &= (int)$this->repository->delete($item);
            }
        }

        $this->cloudflarePurger?->purge();

        return (bool)$return;
    }
}
