<?php

declare(strict_types=1);

namespace JchOptimize\Core\Settings;

enum ImageResizeMode: string
{
    case Manual = 'manual';
    case Automatic = 'auto';
}
