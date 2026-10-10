<?php

declare(strict_types=1);

namespace JchOptimize\Core\Settings;

enum DeleteExpiryMode: string
{
    case Conservative = '0';
    case Aggressive = '1';
}
