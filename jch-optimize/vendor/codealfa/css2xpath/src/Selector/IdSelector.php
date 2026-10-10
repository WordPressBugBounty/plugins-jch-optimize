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

class IdSelector extends \CodeAlfa\Css2Xpath\Selector\AbstractSelector
{
    public function __construct(protected string $name)
    {
        $this->name = $this->cssStripSlash($name);
    }
    public function render(): string
    {
        $delim = $this->getDelimiter($this->getName());
        return "@id={$delim}{$this->getName()}{$delim}";
    }
    public function getName(): string
    {
        return $this->name;
    }
}
