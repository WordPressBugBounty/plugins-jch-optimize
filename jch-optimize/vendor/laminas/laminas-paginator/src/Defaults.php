<?php

declare(strict_types=1);

namespace _JchOptimizeVendor\V91\Laminas\Paginator;

use DateInterval;
use _JchOptimizeVendor\V91\Laminas\Paginator\ScrollingStyle\ScrollingStyleInterface;
use _JchOptimizeVendor\V91\Psr\Cache\CacheItemPoolInterface;

/**
 * @internal
 *
 * @psalm-internal Laminas\Paginator
 * @psalm-internal LaminasTest\Paginator
 */
final readonly class Defaults
{
    /**
     * @param int<1, max> $itemCountPerPage
     * @param int<1, max> $pageRange
     */
    public function __construct(public int $itemCountPerPage, public int $pageRange, public ScrollingStyleInterface $scrollingStyle, public CacheItemPoolInterface|null $defaultCache, public DateInterval|null $defaultCacheTtl)
    {
    }
}
