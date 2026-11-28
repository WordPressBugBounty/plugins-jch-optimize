<?php

namespace _JchOptimizeVendor\V91\Laminas\Cache\Storage;

use IteratorAggregate;

/**
 * @template-covariant TKey
 * @template-covariant TValue
 * @template-extends IteratorAggregate<TKey, TValue>
 */
interface IterableInterface extends IteratorAggregate
{
}
