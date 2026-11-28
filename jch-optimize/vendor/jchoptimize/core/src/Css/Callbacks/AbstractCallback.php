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

namespace JchOptimize\Core\Css\Callbacks;

use _JchOptimizeVendor\V91\Joomla\DI\Container;
use _JchOptimizeVendor\V91\Joomla\DI\ContainerAwareInterface;
use _JchOptimizeVendor\V91\Joomla\DI\ContainerAwareTrait;
use JchOptimize\Core\CacheObject;
use JchOptimize\Core\Css\Components\NestingAtRule;
use JchOptimize\Core\Css\CssComponents;
use JchOptimize\Core\Css\LoadableFromMatch;
use JchOptimize\Core\Css\Parser;
use JchOptimize\Core\Debug\JchProfilerInterface;
use JchOptimize\Core\Exception\InvalidArgumentException;
use JchOptimize\Core\Exception\PregErrorException;
use JchOptimize\Core\Exception\PropertyNotFoundException;
use JchOptimize\Core\FileInfo;
use JchOptimize\Core\Settings\SettingsRegistry;

use function defined;
use function is_a;

defined('_JCH_EXEC') or die('Restricted access');

abstract class AbstractCallback implements ContainerAwareInterface
{
    use ContainerAwareTrait;

    /**
     * @var list<string>
     */
    protected array $conditionalAtRules = [
        'media',
        'supports',
        'layer',
        'scope',
        'container',
        'document',
    ];

    private ?Parser $parser = null;

    protected int $recursionLevel = 0;

    /**
     * @var array<int, string> CSS moved out of the file, such as critical CSS, at each level of nesting at-rules
     */
    protected array $secondaryCssByLevels = [0 => ''];

    /**
     * @var array<int, string>
     */
    protected array $tertiaryCssByLevels = [0 => ''];

    protected CacheObject $cacheObject;

    protected JchProfilerInterface $profiler;

    private FileInfo|null $cssInfo = null;

    /**
     * @var list<class-string<CssComponents>>
     */
    private array $supportedComponents;

    private string $conditionalAtRulesRegex;

    public function __construct(Container $container, protected SettingsRegistry $params)
    {
        $this->container = $container;
        $this->profiler = $container->get(JchProfilerInterface::class);
        $this->cacheObject = new CacheObject();
        $this->supportedComponents = $this->supportedCssComponents();
        $this->conditionalAtRulesRegex = '^@(?:' . implode('|', $this->conditionalAtRules) . ')';
    }

    public function setCssInfo(FileInfo $cssInfo): static
    {
        $this->cssInfo = $cssInfo;

        return $this;
    }

    public function getCssInfo(): FileInfo
    {
        if ($this->cssInfo instanceof FileInfo) {
            return $this->cssInfo;
        }

        throw new PropertyNotFoundException('CssInfo not set');
    }

    /**
     * @param array<array-key, string> $matches
     *
     * @throws PregErrorException
     */
    public function processMatches(array $matches): string
    {
        if (empty($matches[0])) {
            return $matches[0] ?? '';
        }

        if (preg_match("#{$this->conditionalAtRulesRegex}#", $matches[0])) {
            $nestingAtRule = NestingAtRule::loadFromMatch($matches);

            $this->incrementRecursion();
            $processedContent = $this->getParser()->processMatchesWithCallback(
                $nestingAtRule->getCssRuleList(),
                $this
            );
            $this->decrementRecursion($nestingAtRule);

            return $nestingAtRule->setCssRuleList($processedContent)->render();
        }

        foreach ($this->supportedComponents as $component) {
            try {
                if (is_a($component, LoadableFromMatch::class, true)) {
                    $cssComponent = $component::loadFromMatch($matches);
                } else {
                    $cssComponent = $component::load($matches[0]);
                }
            } catch (InvalidArgumentException) {
                continue;
            }

            if ($cssComponent instanceof CssComponents) {
                return $this->internalProcessMatches($cssComponent);
            }
        }

        return $matches[0];
    }

    abstract protected function internalProcessMatches(CssComponents $cssComponent): string;

    /**
     * The CSS components the callback processes, the first one a match loads as being used
     *
     * @return list<class-string<CssComponents>>
     */
    abstract protected function supportedCssComponents(): array;

    public function setParser(Parser $parser): void
    {
        $this->parser = $parser;
    }

    protected function getParser(): Parser
    {
        if (!$this->parser) {
            throw new PropertyNotFoundException('Parser not set');
        }

        return $this->parser;
    }

    public function getAndResetSecondaryCss(): string
    {
        $css = $this->secondaryCssByLevels[$this->recursionLevel] ?? '';
        $this->secondaryCssByLevels[$this->recursionLevel] = '';

        return $css;
    }

    public function getAndResetTertiaryCss(): string
    {
        $css = $this->tertiaryCssByLevels[$this->recursionLevel] ?? '';
        $this->tertiaryCssByLevels[$this->recursionLevel] = '';

        return $css;
    }

    public function getCacheObject(): CacheObject
    {
        return $this->cacheObject;
    }

    protected function addToSecondaryCss(CssComponents $cssComponent): void
    {
        $this->secondaryCssByLevels[$this->recursionLevel] = ($this->secondaryCssByLevels[$this->recursionLevel] ?? '')
            . $cssComponent->render();
    }

    protected function addToTertiaryCss(CssComponents $cssComponent): void
    {
        $this->tertiaryCssByLevels[$this->recursionLevel] = ($this->tertiaryCssByLevels[$this->recursionLevel] ?? '')
            . $cssComponent->render();
    }

    private function incrementRecursion(): void
    {
        $this->recursionLevel++;
        $this->secondaryCssByLevels[$this->recursionLevel] = '';
        $this->tertiaryCssByLevels[$this->recursionLevel] = '';
    }

    private function decrementRecursion(NestingAtRule $nestingAtRule): void
    {
        $level = $this->recursionLevel;
        $secondaryCss = $this->secondaryCssByLevels[$level] ?? '';
        $tertiaryCss = $this->tertiaryCssByLevels[$level] ?? '';

        if ($secondaryCss !== '') {
            $this->secondaryCssByLevels[$level - 1] = ($this->secondaryCssByLevels[$level - 1] ?? '')
                . $nestingAtRule->setCssRuleList($secondaryCss)->render();
        }

        if ($tertiaryCss !== '') {
            $this->tertiaryCssByLevels[$level - 1] = ($this->tertiaryCssByLevels[$level - 1] ?? '')
                . $nestingAtRule->setCssRuleList($tertiaryCss)->render();
        }

        unset($this->secondaryCssByLevels[$level]);
        unset($this->tertiaryCssByLevels[$level]);

        $this->recursionLevel--;
    }
}
