<?php

declare(strict_types=1);

namespace _JchOptimizeVendor\V91\Laminas\Paginator;

use _JchOptimizeVendor\V91\Laminas\ServiceManager\FactoryInterface;
use _JchOptimizeVendor\V91\Laminas\ServiceManager\ServiceLocatorInterface;
use _JchOptimizeVendor\V91\Laminas\ServiceManager\ServiceManager;
use _JchOptimizeVendor\V91\Psr\Container\ContainerInterface;

use function is_array;

/**
 * @psalm-import-type ServiceManagerConfiguration from ServiceManager
 * @final
 */
class ScrollingStylePluginManagerFactory implements FactoryInterface
{
    /**
     * laminas-servicemanager v2 support for invocation options.
     *
     * @var ServiceManagerConfiguration|null
     */
    protected $creationOptions;
    /**
     * {@inheritDoc}
     *
     * @param string|null $requestedName
     * @param ServiceManagerConfiguration|null $options
     * @return ScrollingStylePluginManager
     */
    public function __invoke(ContainerInterface $container, $requestedName, ?array $options = null)
    {
        $options = !is_array($options) ? [] : $options;
        return new ScrollingStylePluginManager($container, $options);
    }
    /**
     * {@inheritDoc}
     *
     * @param string|null $name
     * @param string|null $requestedName
     * @return ScrollingStylePluginManager
     */
    public function createService(ServiceLocatorInterface $container, $name = null, $requestedName = null)
    {
        return $this($container, $requestedName ?? ScrollingStylePluginManager::class, $this->creationOptions);
    }
    /**
     * laminas-servicemanager v2 support for invocation options.
     *
     * @param ServiceManagerConfiguration $options
     * @return void
     */
    public function setCreationOptions(array $options)
    {
        $this->creationOptions = $options;
    }
}
