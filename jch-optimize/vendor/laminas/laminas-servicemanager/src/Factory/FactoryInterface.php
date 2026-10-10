<?php

declare(strict_types=1);

namespace _JchOptimizeVendor\V91\Laminas\ServiceManager\Factory;

use _JchOptimizeVendor\V91\Laminas\ServiceManager\Exception\ServiceNotCreatedException;
use _JchOptimizeVendor\V91\Laminas\ServiceManager\Exception\ServiceNotFoundException;
use _JchOptimizeVendor\V91\Psr\Container\ContainerExceptionInterface;
use _JchOptimizeVendor\V91\Psr\Container\ContainerInterface;

/**
 * Interface for a factory
 *
 * A factory is an callable object that is able to create a service. It is
 * given the instance of the service locator, the requested name of the service
 * you want to create, and any additional options that could be used to
 * configure the service state.
 */
interface FactoryInterface
{
    /**
     * @throws ServiceNotFoundException If unable to resolve the service.
     * @throws ServiceNotCreatedException If an exception is raised when creating a service.
     * @throws ContainerExceptionInterface If any other error occurs.
     */
    public function __invoke(ContainerInterface $container, string $requestedName, ?array $options = null): mixed;
}
