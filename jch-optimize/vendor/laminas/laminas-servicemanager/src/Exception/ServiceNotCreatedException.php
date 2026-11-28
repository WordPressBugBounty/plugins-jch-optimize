<?php

declare(strict_types=1);

namespace _JchOptimizeVendor\V91\Laminas\ServiceManager\Exception;

use RuntimeException as SplRuntimeException;

/**
 * This exception is thrown when the service locator do not manage to create
 * the service (factory that has an error...)
 *
 * @final
 */
class ServiceNotCreatedException extends SplRuntimeException implements ExceptionInterface
{
}
