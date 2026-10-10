<?php

namespace JchOptimize\WordPress\Service;

use JchOptimize\Core\Build\VersionInterface;

final class Version implements VersionInterface
{
    public function getRelease(): string
    {
        return 'pro-6.0.2.1';
    }
}
