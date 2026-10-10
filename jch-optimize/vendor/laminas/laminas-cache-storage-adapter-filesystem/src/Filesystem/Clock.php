<?php

declare(strict_types=1);

namespace _JchOptimizeVendor\V91\Laminas\Cache\Storage\Adapter\Filesystem;

use DateTimeImmutable;
use DateTimeZone;
use _JchOptimizeVendor\V91\Psr\Clock\ClockInterface;

/**
 * @internal Internal clock, used in case no clock instance is passed to the PSR decorators.
 */
final class Clock implements ClockInterface
{
    public function __construct(private readonly DateTimeZone $timeZone)
    {
    }
    public function now(): DateTimeImmutable
    {
        return new DateTimeImmutable(timezone: $this->timeZone);
    }
}
