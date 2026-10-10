<?php

declare(strict_types=1);

namespace JchOptimize\Core\Settings;

enum WebpBrowserPolicy: string
{
    case AllBrowsers = '0';
    case SupportedBrowsersOnly = '1';
}
