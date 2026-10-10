<?php

/**
 * CSS to XPath Converter
 *
 * @package   codealfa\css2xpath
 * @author    Samuel Marshall <samuel@jch-optimize.net>
 * @copyright Copyright (c) 2026 Samuel Marshall / JCH Optimize
 * @license   GNU/GPLv3, or later. See LICENSE file
 *
 * If LICENSE file missing, see <https://www.gnu.org/licenses/>.
 */

declare(strict_types=1);

namespace CodeAlfa\Css2Xpath\Selector;

class AttributeSelector extends \CodeAlfa\Css2Xpath\Selector\AbstractSelector
{
    public function __construct(protected string $name, protected string $value = '', protected string $operator = '', protected ?string $namespace = null)
    {
        $this->value = $this->cssStripSlash($value);
    }
    public function render(): string
    {
        $attrName = $this->getNamespace() !== null ? "{$this->getNamespace()}:{$this->getName()}" : "{$this->getName()}";
        $delim = $this->getDelimiter($this->getValue());
        $attrExpression = match ($this->getOperator()) {
            '=' => "@{$attrName}={$delim}{$this->getValue()}{$delim}",
            '~=' => "contains(concat(\" \",normalize-space(@{$attrName}),\" \"),{$delim} {$this->getValue()} {$delim})",
            '|=' => "@{$attrName}={$delim}{$this->getValue()}{$delim}" . " or starts-with(@{$attrName},concat({$delim}{$this->getValue()}{$delim},\"-\"))",
            '^=' => "starts-with(@{$attrName}, {$delim}{$this->getValue()}{$delim})",
            '$=' => "substring(@{$attrName},string-length(@{$attrName})" . "-(string-length({$delim}{$this->getValue()}{$delim})-1))={$delim}{$this->getValue()}{$delim}",
            '*=' => "contains(@{$attrName}, {$delim}{$this->getValue()}{$delim})",
            default => "@{$attrName}",
        };
        return "{$attrExpression}";
    }
    public function getNamespace(): ?string
    {
        return $this->namespace;
    }
    public function getName(): string
    {
        return $this->name;
    }
    public function getOperator(): string
    {
        return $this->operator;
    }
    public function getValue(): string
    {
        return $this->value;
    }
}
