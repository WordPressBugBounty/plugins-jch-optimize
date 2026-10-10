<?php

namespace JchOptimize\Core\Build;

interface EditionInterface
{
    public function isPro(): bool;

    public function isDevelopment(): bool;
}
