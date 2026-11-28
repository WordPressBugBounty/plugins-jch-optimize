<?php

/**
 * JCH Optimize - Performs several front-end optimizations for fast downloads
 *
 * @package   jchoptimize/core
 * @author    Samuel Marshall <samuel@jch-optimize.net>
 * @copyright Copyright (c) 2022 Samuel Marshall / JCH Optimize
 * @license   GNU/GPLv3, or later. See LICENSE file
 *
 *  If LICENSE file missing, see <http://www.gnu.org/licenses/>.
 */

declare(strict_types=1);

namespace JchOptimize\Core\Settings;

use JchOptimize\Core\Cache\CacheAdapter;
use JchOptimize\Core\Cdn\CdnScheme;
use JchOptimize\Core\Css\Sprite\SpriteDirection;
use JchOptimize\Core\Settings\Settings as SettingKey;
use JchOptimize\Core\TypeCast;

final class SettingsSchema
{
    /** @return SettingDefinition<CacheAdapter> */
    public static function cacheAdapter(): SettingDefinition
    {
        return new SettingDefinition(
            key: SettingKey::CACHE_STORAGE_ADAPTER,
            default: CacheAdapter::Filesystem,
            decode: static fn(mixed $value): CacheAdapter => $value instanceof CacheAdapter
                ? $value
                : CacheAdapter::tryFrom(TypeCast::toString($value)) ?? CacheAdapter::Filesystem,
            encode: static fn(CacheAdapter $value): string => $value->value,
        );
    }

    /** @return SettingDefinition<CdnScheme> */
    public static function cdnScheme(): SettingDefinition
    {
        return new SettingDefinition(
            key: SettingKey::CDN_SCHEME,
            default: CdnScheme::Relative,
            decode: static fn(mixed $value): CdnScheme => CdnScheme::fromSetting($value),
            encode: static fn(CdnScheme $value): string => $value->value,
        );
    }

    /** @return SettingDefinition<SpriteDirection> */
    public static function spriteDirection(): SettingDefinition
    {
        return new SettingDefinition(
            key: SettingKey::CSG_DIRECTION,
            default: SpriteDirection::Vertical,
            decode: static fn(mixed $value): SpriteDirection => $value instanceof SpriteDirection
                ? $value
                : SpriteDirection::tryFrom(TypeCast::toString($value)) ?? SpriteDirection::Vertical,
            encode: static fn(SpriteDirection $value): string => $value->value,
        );
    }

    /** @return SettingDefinition<HtaccessMode> */
    public static function htaccessMode(): SettingDefinition
    {
        return new SettingDefinition(
            key: SettingKey::HTACCESS,
            default: HtaccessMode::StaticFiles,
            decode: static fn(mixed $value): HtaccessMode => $value instanceof HtaccessMode
                ? $value
                : HtaccessMode::tryFrom(TypeCast::toString($value)) ?? HtaccessMode::StaticFiles,
            encode: static fn(HtaccessMode $value): string => $value->value,
        );
    }

    /** @return SettingDefinition<WebpBrowserPolicy> */
    public static function webpBrowserPolicy(): SettingDefinition
    {
        return new SettingDefinition( key: SettingKey::UNSUPPORTED_BROWSERS_POLICY, default: WebpBrowserPolicy::AllBrowsers,
            decode: static fn(mixed $value): WebpBrowserPolicy => $value instanceof WebpBrowserPolicy
                ? $value
                : WebpBrowserPolicy::tryFrom(TypeCast::toString($value)) ?? WebpBrowserPolicy::AllBrowsers,
            encode: static fn(WebpBrowserPolicy $value): string => $value->value,
        );
    }

    /**
     * Delete expired cache was a yes/no setting before it became a frequency: yes ('1') is daily, as it ran once a day
     *
     * @return SettingDefinition<ExpiredCacheFrequency>
     */
    public static function expiredCacheFrequency(): SettingDefinition
    {
        return new SettingDefinition(
            key: SettingKey::DELETE_EXPIRY,
            default: ExpiredCacheFrequency::Daily,
            decode: static fn(mixed $value): ExpiredCacheFrequency => $value instanceof ExpiredCacheFrequency
                ? $value
                : ExpiredCacheFrequency::tryFrom(TypeCast::toString($value)) ?? ExpiredCacheFrequency::Daily,
            encode: static fn(ExpiredCacheFrequency $value): string => $value->value,
        );
    }

    /** @return SettingDefinition<FontDisplay> */
    public static function fontDisplay(): SettingDefinition
    {
        return new SettingDefinition(
            key: SettingKey::FONT_DISPLAY,
            default: FontDisplay::Swap,
            decode: static fn(mixed $value): FontDisplay => $value instanceof FontDisplay
                ? $value
                : FontDisplay::tryFrom(TypeCast::toString($value)) ?? FontDisplay::Swap,
            encode: static fn(FontDisplay $value): string => $value->value,
        );
    }

    /** @return SettingDefinition<ImageResizeMode> */
    public static function imageResizeMode(): SettingDefinition
    {
        return new SettingDefinition(
            key: SettingKey::API_RESIZE_MODE,
            default: ImageResizeMode::Manual,
            decode: static fn(mixed $value): ImageResizeMode => $value instanceof ImageResizeMode
                ? $value
                : ImageResizeMode::tryFrom(TypeCast::toString($value)) ?? ImageResizeMode::Manual,
            encode: static fn(ImageResizeMode $value): string => $value->value,
        );
    }
}
