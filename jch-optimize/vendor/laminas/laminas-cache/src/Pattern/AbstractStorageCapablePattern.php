<?php

declare(strict_types=1);

namespace _JchOptimizeVendor\V91\Laminas\Cache\Pattern;

use _JchOptimizeVendor\V91\Laminas\Cache\Storage\Adapter\AdapterOptions;
use _JchOptimizeVendor\V91\Laminas\Cache\Storage\StorageInterface;

abstract class AbstractStorageCapablePattern extends AbstractPattern implements StorageCapableInterface
{
    /**
     * @param StorageInterface<AdapterOptions> $storage
     */
    public function __construct(protected StorageInterface $storage, ?PatternOptions $options = null)
    {
        parent::__construct($options);
    }
    /**
     * @return StorageInterface<AdapterOptions>
     */
    public function getStorage(): StorageInterface
    {
        return $this->storage;
    }
}
