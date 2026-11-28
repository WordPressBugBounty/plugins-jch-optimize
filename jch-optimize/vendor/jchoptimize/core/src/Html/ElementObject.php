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

use function defined;

defined('_JCH_EXEC') or die('Restricted access');

class ElementObject
{
    /**
     * @var bool|null   True if element is self-closing, if null, then it's optional
     */
    public ?bool $voidElementOrStartTagOnly = false;

    public bool $isNested = false;
    /**
     * @var list<string> Regexes of the names of the elements to search for
     */
    protected array $aNames = [];
    /**
     * @var list<string|array<array-key, mixed>> Criteria the attributes mustn't match; see Parser::processCriteria()
     */
    protected array $aNegAttrCriteria = [];
    /**
     * @var list<string> Criteria the attributes must match
     */
    protected array $aPosAttrCriteria = [];
    /**
     * @var list<string> Regexes the content must match
     */
    protected array $posContentCriteria = [];

    /**
     * @var list<string> Regexes the content mustn't match
     */
    protected array $negContentCriteria = [];

    public function __construct()
    {
        $this->aNames[] = Parser::htmlGenericElementNameToken();
    }

    /**
     * @param list<string> $aNames
     */
    public function setNamesArray(array $aNames): void
    {
        $this->aNames = $aNames;
    }

    /**
     * @return list<string>
     */
    public function getNamesArray(): array
    {
        return $this->aNames;
    }

    /**
     * @param string|array<array-key, mixed> $criteria See Parser::processCriteria()
     */
    public function addNegAttrCriteriaRegex(string|array $criteria): void
    {
        $this->aNegAttrCriteria[] = $criteria;
    }

    /**
     * @return list<string|array<array-key, mixed>>
     */
    public function getNegAttrCriteriaArray(): array
    {
        return $this->aNegAttrCriteria;
    }

    public function addPosAttrCriteriaRegex(string $sCriteria): void
    {
        $this->aPosAttrCriteria[] = $sCriteria;
    }

    /**
     * @return list<string>
     */
    public function getPosAttrCriteriaArray(): array
    {
        return $this->aPosAttrCriteria;
    }

    /**
     * @return list<string>
     */
    public function getPosContentCriteriaRegex(): array
    {
        return $this->posContentCriteria;
    }

    public function addPosContentCriteriaRegex(string $posContentCriteria): void
    {
        $this->posContentCriteria[] = $posContentCriteria;
    }

    /**
     * @return list<string>
     */
    public function getNegContentCriteriaRegex(): array
    {
        return $this->negContentCriteria;
    }

    public function addNegContentCriteriaRegex(string $negContentCriteria): void
    {
        $this->negContentCriteria[] = $negContentCriteria;
    }
}
