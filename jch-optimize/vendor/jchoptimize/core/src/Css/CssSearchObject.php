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

namespace JchOptimize\Core\Css;

use function defined;

defined('_JCH_EXEC') or die('Restricted access');

class CssSearchObject
{
    /**
     * @var list<string|array<string, string>>
     */
    protected array $aCssRuleCriteria = [];

    /**
     * @var list<string|array<string, string>>
     */
    protected array $aCssAtRuleCriteria = [];

    protected string $cssMatch = '';

    /**
     * @var list<string>
     */
    protected array $cssMatchCriteria = [];

    /**
     * @param string|array<string, string> $sCriteria A regex the rule must contain, or one keyed by characters the
     *     regex can't cross
     */
    public function setCssRuleCriteria(string|array $sCriteria): void
    {
        $this->aCssRuleCriteria[] = $sCriteria;
    }

    /**
     * @return list<string|array<string, string>>
     */
    public function getCssRuleCriteria(): array
    {
        return $this->aCssRuleCriteria;
    }

    /**
     * @param string|array<string, string> $sCriteria A regex the at-rule's prelude must contain, or one keyed by
     *     characters the regex can't cross
     */
    public function setCssAtRuleCriteria(string|array $sCriteria): void
    {
        $this->aCssAtRuleCriteria[] = $sCriteria;
    }

    /**
     * @return list<string|array<string, string>>
     */
    public function getCssAtRuleCriteria(): array
    {
        return $this->aCssAtRuleCriteria;
    }

    public function setCssMatch(string $cssMatch): void
    {
        $this->cssMatch = $cssMatch;
    }

    public function getCssMatch(): string
    {
        return $this->cssMatch;
    }

    public function setCssMatchCriteria(string $cssMatchCriteria): void
    {
        $this->cssMatchCriteria[] = $cssMatchCriteria;
    }

    /**
     * @return list<string>
     */
    public function getCssMatchCriteria(): array
    {
        return $this->cssMatchCriteria;
    }
}
