<?php

/**
 * JCH Optimize - Performs several front-end optimizations for fast downloads
 *
 * @package   jchoptimize/core
 * @author    Samuel Marshall <samuel@jch-optimize.net>
 * @copyright Copyright (c) 2026 Samuel Marshall / JCH Optimize
 * @license   GNU/GPLv3, or later. See LICENSE file
 *
 *  If LICENSE file missing, see <http://www.gnu.org/licenses/>.
 */
declare(strict_types=1);

namespace JchOptimize\Core\Cdn;

enum CdnScheme: string
{
    case Relative = '0';
    case Http = '1';
    case Https = '2';

    public function uriScheme(): string
    {
        return match ($this) {
            self::Relative => '',
            self::Http => 'http',
            self::Https => 'https',
        };
    }
}
