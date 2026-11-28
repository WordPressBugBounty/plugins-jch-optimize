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

namespace JchOptimize\Core\Html;

use CodeAlfa\RegexTokenizer\Html;
use Exception;
use JchOptimize\Core\Exception\PregErrorException;
use JchOptimize\Core\Html\Callbacks\AbstractCallback;

use function array_map;
use function array_pop;
use function array_slice;
use function defined;
use function implode;
use function is_string;
use function is_array;
use function preg_match_all;
use function preg_replace;
use function preg_replace_callback;

defined('_JCH_EXEC') or die('Restricted access');

class Parser
{
    use Html {
        throwExceptionOnPregError as baseThrowExceptionOnPregError;
    }

    /** @var list<string> Names of the elements whose contents aren't searched */
    protected array $excludes = array();

    /** @var list<ElementObject> The elements to search for */
    protected array $aElementObjects = array();

    public function __construct()
    {
    }

    //language=RegExp
    public static function htmlBodyElementToken(): string
    {
        $bodyStartTag = self::htmlStartTagToken('body');
        $htmlString = self::htmlStringToken(['script', 'style', 'template']);
        $bodyEndTag = self::htmlEndTagToken('body');

        return "{$htmlString}?\K(?:{$bodyStartTag}{$htmlString}?{$bodyEndTag}|$)";
    }

    //language=RegExp
    public static function htmlHeadElementToken(): string
    {
        $headStartTag = self::htmlStartTagToken('head');
        $htmlString = self::htmlStringToken(['script', 'style', 'template']);
        $headEndTag = self::htmlEndTagToken('head');

        return "{$htmlString}?\K(?:{$headStartTag}{$htmlString}?{$headEndTag}|$)";
    }

    //language=RegExp
    public static function htmlClosingHeadTagToken(): string
    {
        $htmlString = self::htmlStringToken(['script', 'style', 'template']);
        $headEndTag = self::htmlEndTagToken('head');

        return "{$htmlString}?\K(?:$headEndTag|$)";
    }

    //language=RegExp
    public static function htmlClosingBodyTagToken(): string
    {
        $bodyEndTag = self::htmlEndTagToken('body');
        $htmlEndTag = self::htmlEndTagToken('html');
        $htmlString = self::htmlStringToken();

        return "(?:.*\K{$bodyEndTag}{$htmlString}?{$htmlEndTag}|.*\K$)";
    }

    public static function htmlTitleOrCriticalMetaToken(): string
    {
        $a = self::htmlAttributesListToken();
        $title = '<title>[^>]*+>';
        $charset = "<meta{$a}?charset\b[^>]*+>";
        $viewport = "<meta{$a}?name\s*+=\s*+[\"']?viewport\b[^>]*+>";

        return "(?:(?:[^<]++|<)*\K(?:{$title}|{$charset}|{$viewport})|.*\K$)";
    }

    public function addElementObject(ElementObject $oElementObject): void
    {
        $this->aElementObjects[] = $oElementObject;
    }

    /**
     * @param list<string> $excludes
     */
    public function addExcludes(array $excludes): void
    {
        foreach ($excludes as $exclude) {
            $this->excludes[] = $exclude;
        }
    }

    /**
     * @throws PregErrorException
     */
    public function processMatchesWithCallback(string $html, CallbackInterface $callbackObject): string
    {
        $regex = $this->getHtmlSearchRegex();

        if ($callbackObject instanceof AbstractCallback) {
            $callbackObject->setRegex($regex);
        }

        $sProcessedHtml = (string)preg_replace_callback(
            '#' . $regex . '#siJ',
            [$callbackObject, 'processMatches'],
            $html
        );

        self::throwExceptionOnPregError();

        return $sProcessedHtml;
    }

    protected function getHtmlSearchRegex(): string
    {
        $htmlString = self::htmlStringToken($this->excludes);
        $criteriaMatches = $this->processCriteriaMatches();

        return "{$htmlString}?\K(?:{$criteriaMatches}|$)";
    }

    protected function compileCriteria(ElementObject $element): string
    {
        $criteria = '';

        $negAttrCriteriaArray = $element->getNegAttrCriteriaArray();

        if (!empty($negAttrCriteriaArray)) {
            foreach ($negAttrCriteriaArray as $negAttrCriteria) {
                $criteria .= $this->processNegCriteria($negAttrCriteria);
            }
        }

        $posAttrCriteriaArray = $element->getPosAttrCriteriaArray();

        if (!empty($posAttrCriteriaArray)) {
            foreach ($posAttrCriteriaArray as $posAttrCriteria) {
                $criteria .= $this->processPosCriteria($posAttrCriteria);
            }
        }

        $negContentCriteriaArray = $element->getNegContentCriteriaRegex();

        if (!empty($negContentCriteriaArray)) {
            foreach ($negContentCriteriaArray as $negContentCriteria) {
                $criteria .= $this->processNegContentCriteria($negContentCriteria);
            }
        }

        $posContentCriteriaArray = $element->getPosContentCriteriaRegex();

        if (!empty($posContentCriteriaArray)) {
            foreach ($posContentCriteriaArray as $posContentCriteria) {
                $criteria .= $this->processPosContentCriteria($posContentCriteria);
            }
        }

        return $criteria;
    }

    //language=RegExp
    protected function processNegCriteria(mixed $criteria): string
    {
        return '(?!' . $this->processCriteria($criteria) . ')';
    }

    /**
     * @param mixed $criteria An attribute criterion, or a list of ['pos' => criteria, 'neg' => criteria] whose
     *                        criteria are either again
     */
    protected function processCriteria(mixed $criteria): string
    {
        if (!is_string($criteria)) {
            $criteriaRegex = [];

            foreach (is_array($criteria) ? $criteria : [] as $criterion) {
                if (!is_array($criterion)) {
                    continue;
                }

                if (isset($criterion['pos'])) {
                    $criteriaRegex[] = $this->processPosCriteria($criterion['pos']);
                }
                if (isset($criterion['neg'])) {
                    $criteriaRegex[] = $this->processNegCriteria($criterion['neg']);
                }
            }

            return implode('', $criteriaRegex);
        }

        $criteriaRegex = $this->translateAttributeCriterion($criteria);
        $attributesList = self::htmlAttributesListToken();
        $genericElement = self::htmlGenericElementNameToken();

        return "<{$genericElement}\b\s++{$attributesList}?$criteriaRegex";
    }

    //language=RegExp
    protected function processPosCriteria(mixed $criteria): string
    {
        return '(?=' . $this->processCriteria($criteria) . ')';
    }

    /**
     * @param int $flags PREG_PATTERN_ORDER or PREG_SET_ORDER
     *
     * @return array<array-key, array<array-key, string>> The matches of each group, or the groups of each match
     * @throws PregErrorException
     */
    public function findMatches(string $sHtml, int $flags = PREG_PATTERN_ORDER): array
    {
        $regex = $this->getHtmlSearchRegex();

        if ($flags == PREG_SET_ORDER) {
            preg_match_all('#' . $regex . '#siJ', $sHtml, $aMatches, PREG_SET_ORDER);
            self::throwExceptionOnPregError();

            //The last match is always an empty string, so it's removed
            array_pop($aMatches);

            return $aMatches;
        }

        preg_match_all('#' . $regex . '#siJ', $sHtml, $aMatches);
        self::throwExceptionOnPregError();

        //Each group's last match is always an empty string, so it's removed
        return array_map(static fn (array $groupMatches): array => array_slice($groupMatches, 0, -1), $aMatches);
    }

    /**
     * @throws PregErrorException
     */
    public function removeMatches(string $html): string
    {
        $regex = $this->getHtmlSearchRegex();
        $result = preg_replace("#{$regex}#siJ", "", $html);

        self::throwExceptionOnPregError();

        return $result ?? $html;
    }

    protected function translateAttributeCriterion(string $attrCriteriaString): string
    {
        $attrCriteria = explode('||', $attrCriteriaString);
        $criterionRegexArray = [];

        foreach ($attrCriteria as $criterion) {
            $criterionRegexArray[] = $this->buildCriterionRegex($criterion);
        }

        $criterionRegexString = implode('|', $criterionRegexArray);

        return "(?:$criterionRegexString)";
    }

    private function buildCriterionRegex(string $criterion): string
    {
        // Find the operator once
        if (!preg_match('#(==|!=|~=|\*=)#', $criterion, $m)) {
            // No operator we care about → return as-is
            return $criterion;
        }

        $op = $m[1];

        // Split on the operator (only once)
        [$name, $value] = explode($op, $criterion, 2);

        return match ($op) {
            '!=' => $this->buildNotEqualsRegex($name, $value),
            '==' => $this->buildEqualsRegex($name, $value),
            '~=' => $this->buildContainsWordRegex($name, $value),
            '*=' => $this->buildContainsSubstringRegex($name, $value),
        };
    }

    private function buildNotEqualsRegex(string $name, string $value): string
    {
        return "{$name}\s*+=\s*+(?!\"{$value}\"|'{$value}'|(?<=[=])(?!['\"]){$value}[\s/> ])";
    }

    private function buildEqualsRegex(string $name, string $value): string
    {
        return "{$name}\s*+=\s*+(?:\"{$value}\"|'{$value}'|(?<=[=])(?!['\"]){$value}[\s/> ])";
    }

    private function buildContainsWordRegex(string $name, string $value): string
    {
        return "{$name}\s*+=\s*+(?:\"[^\"]*?(?<=[\" ]){$value}[\" ]"
               . "|"
               . "'[^']*?(?<=[' ]){$value}[ ']"
               . "|"
               . "(?<==)(?!['\"]){$value}[ />])";
    }

    private function buildContainsSubstringRegex(string $name, string $value): string
    {
        return "{$name}\s*+=\s*+(?:\"[^\"]*?{$value}|'[^']*?{$value}|(?<==)(?!['\"])[^\s]*?{$value})";
    }

    private function processCriteriaMatches(): string
    {
        $criteriaMatchesArray = [];

        foreach ($this->aElementObjects as $elementObject) {
            $names = $elementObject->getNamesArray();
            $namesRegex = implode('|', $names);
            $types = "<(?:{$namesRegex})\b";
            $element = "(?=$types)";
            $criteria = $this->compileCriteria($elementObject);
            $match = $this->getElementMatch($elementObject);
            $criteriaMatchesArray[] = "{$element}{$criteria}{$match}";
        }

        $criteriaMatchesString = implode('|', $criteriaMatchesArray);

        return "(?>$criteriaMatchesString)";
    }

    private function getElementMatch(ElementObject $elementObject): string
    {
        $names = $elementObject->getNamesArray();

        if ($elementObject->isNested) {
            $matches = [];
            foreach ($names as $name) {
                $matches[] = self::htmlNestedElementToken($name);
            }

            return implode('|', $matches);
        }

        return self::htmlElementMatchForBuilder(
            $names,
            $elementObject->voidElementOrStartTagOnly ?? false
        );
    }

    // in Parser
    /**
     * @param list<string> $names
     */
    private static function htmlElementMatchForBuilder(array $names, bool $voidOrStartTagOnly): string
    {
        $nameRegex = '(?:' . implode('|', $names) . ')';
        $attrsToken = self::htmlAttributesListToken();
        $endTagRegex = self::htmlEndTagToken($nameRegex);
        $contentRegex = self::htmlTextContentToken($nameRegex);

        if ($voidOrStartTagOnly) {
            // e.g. <link ...>, <meta ...>, <img ...>
            return "<(?<name>{$nameRegex})\b(?:\s++(?<attributes>{$attrsToken}+))?/?>";
        }

        // Non-void element: capture inner content
        $startTag = "<(?<name>{$nameRegex})\b(?:\s++(?<attributes>{$attrsToken}+))?>";
        $content = "(?<content>{$contentRegex})";
        $endTag = "(?<endTag>{$endTagRegex})";

        return $startTag . $content . $endTag;
    }

    private function processNegContentCriteria(string $negContentCriteria): string
    {
        return '(?!' . $this->processContentCriteria($negContentCriteria) . ')';
    }

    private function processPosContentCriteria(string $posContentCriteria): string
    {
        return '(?=' . $this->processContentCriteria($posContentCriteria) . ')';
    }

    private function processContentCriteria(string $criterion): string
    {
        $startTag = Parser::htmlStartTagToken();
        $endTag = Parser::htmlEndTagToken();

        $textContent = "(?>(?!{$endTag}).)*";

        return "{$startTag}{$textContent}?(?>{$criterion})";
    }

    /**
     * @throws PregErrorException
     */
    public static function throwExceptionOnPregError(): void
    {
        try {
            self::baseThrowExceptionOnPregError();
        } catch (Exception $exception) {
            throw new PregErrorException($exception->getMessage());
        }
    }
}
