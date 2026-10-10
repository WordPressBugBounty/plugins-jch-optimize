<?php

namespace JchOptimize\WordPress\Platform;

use JchOptimize\Core\Platform\AdminInterface;

final class Admin implements AdminInterface
{
    public function getPageCacheTooltip(): string
    {
        return '';
    }
}
