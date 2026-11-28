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

use _JchOptimizeVendor\V91\Joomla\Registry\Registry as JoomlaRegistry;
use BackedEnum;
use JchOptimize\Core\Helper;
use JchOptimize\Core\TypeCast;
use JchOptimize\Core\Settings\SettingDefinition;

class SettingsRegistry
{
    private JoomlaRegistry $registry;

    /**
     * @param array<array-key, mixed>|object|string|null $data
     */
    public function __construct(array|object|string|null $data = null)
    {
        if ($data instanceof self) {
            $data = $data->toArray();
        } elseif ($data instanceof JoomlaRegistry) {
            $data = $data->toArray();
        }

        $this->registry = new JoomlaRegistry($data);
    }

    public function get(Settings $setting, mixed $default = null): mixed
    {
        return $this->registry->get(
            $setting->value,
            func_num_args() > 1 ? $default : $setting->default()
        );
    }

    public function set(Settings $setting, mixed $value): void
    {
        $this->registry->set($setting->value, $this->toRawValue($value));
    }

    public function remove(Settings $setting): mixed
    {
        return $this->registry->remove($setting->value);
    }

    public function getBool(Settings $setting): bool
    {
        return (bool)$this->get($setting);
    }

    public function getInt(Settings $setting): int
    {
        return TypeCast::toInt($this->get($setting));
    }

    /**
     * @return array<array-key, mixed>
     */
    public function getArray(Settings $setting): array
    {
        return Helper::getArray($this->get($setting));
    }

    /**
     * The setting's values as strings, for a setting that is a list of values such as URLs or class names
     *
     * @return list<string>
     */
    public function getStringList(Settings $setting): array
    {
        return TypeCast::toStringList($this->getArray($setting));
    }

    public function getString(Settings $setting): string
    {
        return TypeCast::toString($this->get($setting));
    }

    /**
     * @template T of BackedEnum
     * @param SettingDefinition<T> $definition
     * @return T
     */
    public function getEnum(SettingDefinition $definition): BackedEnum
    {
        $raw = $this->registry->get(
            $definition->key->value,
            $definition->encode($definition->default)
        );

        return $definition->decode($raw);
    }

    /**
     * @template T of BackedEnum
     * @param SettingDefinition<T> $definition
     * @param T $value
     */
    public function setEnum(SettingDefinition $definition, BackedEnum $value): void
    {
        $this->registry->set($definition->key->value, $definition->encode($value));
    }

    public function isEnabled(Settings $setting): bool
    {
        return $this->getBool($setting);
    }

    public function isEmpty(Settings $setting): bool
    {
        return trim($this->getString($setting)) === '';
    }

    public function loadString(string $data): self
    {
        $this->registry->loadString($data);

        return $this;
    }

    /**
     * @return array<array-key, mixed>
     */
    public function toArray(): array
    {
        return $this->registry->toArray();
    }

    public function toString(): string
    {
        return $this->registry->toString();
    }

    private function toRawValue(mixed $value): mixed
    {
        return $value instanceof BackedEnum ? $value->value : $value;
    }
}
