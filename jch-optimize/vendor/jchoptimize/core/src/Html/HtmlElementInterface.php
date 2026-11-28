<?php

/**
 * JCH Optimize - Performs several front-end optimizations for fast downloads
 *
 * @package   jchoptimize/core
 * @author    Samuel Marshall <samuel@jch-optimize.net>
 * @copyright Copyright (c) 2023 Samuel Marshall / JCH Optimize
 * @license   GNU/GPLv3, or later. See LICENSE file
 *
 *  If LICENSE file missing, see <http://www.gnu.org/licenses/>.
 */

namespace JchOptimize\Core\Html;

use _JchOptimizeVendor\V91\Psr\Http\Message\UriInterface;

/**
 * @method static id(string $value)
 * @method static class(string $value)
 * @method static hidden(string $value)
 * @method static style(string $value)
 * @method static title(string $value)
 * @method string|false getId()
 * @method list<string>|false getClass()
 * @method string|false getHidden()
 * @method string|false getStyle()
 * @method string|false getTitle()
 */
interface HtmlElementInterface
{
    public function attribute(string $name, mixed $value = '', ?string $delimiter = null): static;

    public function hasAttribute(string $name): bool;

    /**
     * @return string|list<string>|UriInterface|bool False when the element doesn't have the attribute
     */
    public function attributeValue(string $name): UriInterface|array|string|bool;

    /**
     * The attribute's value as it's written, or an empty string when the element doesn't have it
     */
    public function attributeString(string $name): string;

    public function remove(string $name): static;

    public function addChild(HtmlElementInterface|string $child): static;

    /**
     * @param list<HtmlElementInterface|string> $children
     */
    public function addChildren(array $children): static;

    public function hasChildren(): bool;

    public function replaceChild(int $index, HtmlElementInterface|string $child): static;

    public function render(): string;

    /**
     * The name of the first boolean attribute in the list that the element has, or the value of the first other
     * attribute whose value is the one in the list
     *
     * @param array<string, string|bool> $attributes Values by attribute name
     */
    public function firstOfAttributes(array $attributes): string|bool;

    /**
     * @param UriInterface|list<string>|string $value
     */
    public function data(string $name, UriInterface|array|string $value = ''): static;

    /**
     * @return list<HtmlElementInterface|string>
     */
    public function getChildren(): array;

    public function setParent(string $name): static;

    public function getParent(): string;

    public function __toString(): string;

    public function getAttributes(): AttributesCollection;
}
