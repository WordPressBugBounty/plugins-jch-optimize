<?php

namespace _JchOptimizeVendor\V91\Laminas\Cache\Storage\Plugin;

use _JchOptimizeVendor\V91\Laminas\EventManager\AbstractListenerAggregate;
use _JchOptimizeVendor\V91\Webmozart\Assert\Assert;

abstract class AbstractPlugin extends AbstractListenerAggregate implements PluginInterface
{
    protected ?PluginOptions $options = null;
    /**
     * Set pattern options
     */
    public function setOptions(PluginOptions $options): self
    {
        $this->options = $options;
        return $this;
    }
    /**
     * Get all pattern options
     */
    public function getOptions(): PluginOptions
    {
        if (null === $this->options) {
            $this->setOptions(new PluginOptions());
        }
        Assert::notNull($this->options);
        return $this->options;
    }
}
