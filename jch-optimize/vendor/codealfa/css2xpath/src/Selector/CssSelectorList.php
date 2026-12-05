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

use CodeAlfa\Css2Xpath\Collections\CssSelectorCollection;
use CodeAlfa\Css2Xpath\SelectorFactoryInterface;
use CodeAlfa\RegexTokenizer\Css;

use function implode;
use function preg_match_all;
use function trim;

class CssSelectorList extends \CodeAlfa\Css2Xpath\Selector\AbstractSelector
{
    use Css;

    final public function __construct(protected CssSelectorCollection $selectors)
    {
    }
    public function render(?string $axis = null): string
    {
        $selectors = [];
        foreach ($this->selectors as $selector) {
            $selectors[] = $selector->render($axis);
        }
        return implode('|', $selectors);
    }
    public static function create(SelectorFactoryInterface $selectorFactory, string $css): static
    {
        $selectors = new CssSelectorCollection();
        $selector = self::cssSelectorToken();
        preg_match_all("#{$selector}#s", $css, $matches);
        $selectorStrings = [];
        foreach ($matches[0] as $match) {
            if (($selectorString = trim($match)) !== '') {
                $selectorStrings[] = $selectorString;
            }
        }
        foreach ($selectorStrings as $selectorString) {
            $selectors->add($selectorFactory->createCssSelector($selectorFactory, $selectorString));
        }
        return new static($selectors);
    }
    public function getSelectors(): CssSelectorCollection
    {
        return $this->selectors;
    }
}
