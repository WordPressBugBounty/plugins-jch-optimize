<?php

namespace _JchOptimizeVendor\V91\Laminas\Cache\Storage;

interface FlushableInterface
{
    /**
     * Flush the whole storage
     */
    public function flush(): bool;
}
