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

/**
 * The scheme prepended to CDN domains, persisted as Settings::CDN_SCHEME. Settings saved before 2026-10 hold the
 * digits '0', '1' and '2'; fromSetting() still reads them, and LegacySettingValues rewrites them on update.
 */
enum CdnScheme: string
{
    case Relative = 'relative';
    case Http = 'http';
    case Https = 'https';

    /** The values Settings::CDN_SCHEME had before it held the case names, mapped to the cases. */
    public const LEGACY_VALUES = ['0' => self::Relative, '1' => self::Http, '2' => self::Https];

    public static function fromSetting(mixed $value): self
    {
        if ($value instanceof self) {
            return $value;
        }

        $value = is_scalar($value) ? (string)$value : '';

        return self::tryFrom($value) ?? self::LEGACY_VALUES[$value] ?? self::Relative;
    }

    public function uriScheme(): string
    {
        return match ($this) {
            self::Relative => '',
            self::Http => 'http',
            self::Https => 'https',
        };
    }
}
