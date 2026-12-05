<?php

/**
 * JCH Optimize - Performs several front-end optimizations for fast downloads
 *
 * @package   jchoptimize/wordpress-platform
 * @author    Samuel Marshall <samuel@jch-optimize.net>
 * @copyright Copyright (c) 2022 Samuel Marshall / JCH Optimize
 * @license   GNU/GPLv3, or later. See LICENSE file
 *
 * If LICENSE file missing, see <http://www.gnu.org/licenses/>.
 */

namespace JchOptimize\WordPress\Model;

use _JchOptimizeVendor\V91\Joomla\DI\Container;
use _JchOptimizeVendor\V91\Joomla\Input\Input;
use Exception;
use JchOptimize\Core\Mvc\Model;
use JchOptimize\Core\PageCache\CaptureCacheHtaccessManager;
use JchOptimize\Core\PageCache\CaptureCachePolicy;
use JchOptimize\Core\PageCache\CaptureCacheStore;
use JchOptimize\Core\PageCache\PageCacheInvalidator;
use JchOptimize\Core\PageCache\PageCacheItem;
use JchOptimize\Core\PageCache\PageCacheItemQuery;
use JchOptimize\Core\PageCache\PageCacheRepository;
use JchOptimize\WordPress\Service\Edition;
use _JchOptimizeVendor\V91\Joomla\Registry\Registry;

use function get_transient;
use function is_array;
use function is_null;
use function set_transient;

class PageCache extends Model
{
    public function __construct(
        Input $input,
        private PageCacheItemQuery $itemQuery,
        private PageCacheInvalidator $invalidator,
        private PageCacheRepository $repository,
        Container $container
    ) {
        $this->setContainer($container);

        try {
            $registry = $this->populateRegistryFromRequest($input, ['filter', 'list']);
        } catch (Exception $e) {
            $registry = new Registry();
        }

        $this->setState($registry);
    }

    /**
     * @param Input $input
     * @param string[] $keys
     * @return Registry
     */
    private function populateRegistryFromRequest(Input $input, array $keys): Registry
    {
        $data = new Registry();

        foreach ($keys as $key) {
            //Check for value from input first
            /** @var string[]|null $requestKey */
            $requestKey = $input->get($key);

            if (is_null($requestKey)) {
                //Not found, let's check the transients
                /** @var string[]|null $requestKey */
                $requestKey = get_transient('jch_optimize_state_' . $key);
            }

            //If we've got one by now let's set it in registry
            if (! empty($requestKey) && is_array($requestKey)) {
                foreach ($requestKey as $requestName => $requestValue) {
                    if (! empty($requestValue) || $requestValue == '0') {
                        $data->set($key . '_' . $requestName, $requestValue);
                    }
                }

                //Let's save this one in the transient
                set_transient('jch_optimize_state_' . $key, $requestKey, 300);
            }
        }

        return $data;
    }

    public function updateHtaccess(): void
    {
        if ((new Edition())->isPro()) {
            $this->getContainer()->get(CaptureCacheHtaccessManager::class)->update();
        }
    }

    /**
     * How many pages the list has with its filters, from the cache records
     */
    public function getTotal(): int
    {
        return $this->prepareQuery()->count($this->captureCacheStore());
    }

    /**
     * The rows of a page of the list, from the cache records
     *
     * @return list<PageCacheItem>
     */
    public function getPage(int $offset, int $limit): array
    {
        return $this->prepareQuery()->getPage($offset, $limit, $this->captureCacheStore());
    }

    private function prepareQuery(): PageCacheItemQuery
    {
        $filters = [
            'time-1',
            'time-2',
            'search',
            'device',
            'adapter',
            'http-request'
        ];

        foreach ($filters as $filter) {
            /** @var string|null $filterState */
            $filterState = $this->getState()->get("filter_{$filter}");

            if (! empty($filterState)) {
                $this->itemQuery->setFilter("filter_{$filter}", $filterState);
            }
        }

        /** @var string|null $fullOrderingList */
        $fullOrderingList = $this->getState()->get('list_fullordering');

        if (! empty($fullOrderingList)) {
            $this->itemQuery->setList('list_fullordering', str_replace('_', ' ', $fullOrderingList));
        }

        return $this->itemQuery;
    }

    /**
     * The free build leaves out the capture cache
     */
    private function captureCacheStore(): ?CaptureCacheStore
    {
        return (new Edition())->isPro() ? $this->getContainer()->get(CaptureCacheStore::class) : null;
    }

    public function delete(array $ids): bool
    {
        return $this->invalidator->deleteItemsByIds($ids);
    }

    public function deleteAll(): bool
    {
        return $this->invalidator->deleteAllItems();
    }

    public function getAdapterName(): string
    {
        return $this->repository->getAdapterName();
    }

    public function isCaptureCacheEnabled(): bool
    {
        return (new Edition())->isPro() && $this->getContainer()->get(CaptureCachePolicy::class)->isEnabled();
    }
}
