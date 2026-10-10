<?php

declare(strict_types=1);

namespace JchOptimize\Core\Settings;

enum HtaccessMode: string
{
    case PhpQuery = '0';
    case PhpRewrite = '1';
    case StaticFiles = '2';
    case PhpWithoutOptionsSymlink = '3';
}
