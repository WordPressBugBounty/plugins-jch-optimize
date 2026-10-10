<?php

namespace _JchOptimizeVendor\V91\Laminas\Cache\Storage;

use _JchOptimizeVendor\V91\Laminas\ServiceManager\AbstractSingleInstancePluginManager;

/**
 * Plugin manager implementation for cache storage adapters
 *
 * Enforces that adapters retrieved are instances of
 * StorageInterface. Additionally, it registers a number of default
 * adapters available.
 *
 * @extends AbstractSingleInstancePluginManager<StorageInterface>
 */
final class AdapterPluginManager extends AbstractSingleInstancePluginManager
{
    protected bool $sharedByDefault = \false;
    protected string $instanceOf = StorageInterface::class;
}
