<?php

namespace _JchOptimizeVendor\V91\Laminas\Cache\Storage;

use _JchOptimizeVendor\V91\Laminas\EventManager\EventsCapableInterface;
use SplObjectStorage;

interface PluginCapableInterface extends EventsCapableInterface
{
    /**
     * Check if a plugin is registered
     */
    public function hasPlugin(Plugin\PluginInterface $plugin): bool;
    /**
     * Return registry of plugins
     */
    public function getPluginRegistry(): SplObjectStorage;
}
