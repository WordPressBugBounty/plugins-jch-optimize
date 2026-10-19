<?php

namespace JchOptimize\WordPress\Service;

use _JchOptimizeVendor\V91\Joomla\Input\Input;
use JchOptimize\Core\Build\VersionInterface;

/**
 * Reads build data loaded into $_ENV by autoload.php.
 * Defaults to a dev release when build metadata is unavailable.
 */
final class Version implements VersionInterface
{
    private string $release;

    public function __construct(?Input $env = null)
    {
        $env ??= new Input($_ENV);

        $this->release = $env->getString('JCHOPTIMIZE_VERSION', 'dev');
    }

    public function getRelease(): string
    {
        return $this->release;
    }
}
