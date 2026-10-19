<?php

namespace JchOptimize\WordPress\Service;

use JchOptimize\Core\Build\EditionInterface;

final class Edition implements EditionInterface
{
    public function isPro(): bool
    {
        return false;
    }
}
