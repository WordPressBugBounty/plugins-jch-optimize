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

namespace JchOptimize\Core\Css\Sprite;

use _JchOptimizeVendor\V91\Joomla\DI\ContainerAwareInterface;
use _JchOptimizeVendor\V91\Joomla\DI\ContainerAwareTrait;
use _JchOptimizeVendor\V91\Psr\Log\LoggerAwareInterface;
use _JchOptimizeVendor\V91\Psr\Log\LoggerAwareTrait;
use JchOptimize\Core\Cdn\Cdn;
use JchOptimize\Core\Exception;
use JchOptimize\Core\Platform\PathsInterface;
use JchOptimize\Core\Settings\Settings;
use JchOptimize\Core\Settings\SettingsRegistry;
use JchOptimize\Core\Uri\Utils;

use function array_diff;
use function array_values;
use function defined;
use function implode;
use function is_null;
use function is_scalar;
use function preg_match_all;
use function preg_quote;
use function preg_replace;
use function trim;

defined('_JCH_EXEC') or die('Restricted access');

class Generator implements LoggerAwareInterface, ContainerAwareInterface
{
    use ContainerAwareTrait;
    use LoggerAwareTrait;

    public function __construct(
        private SettingsRegistry $params,
        private PathsInterface $paths,
        private ?Controller $spriteController
    ) {
    }

    /**
     * Grabs background images with no-repeat attribute from css and merge them in one file called a sprite.
     * Css is updated with sprite url and correct background positions for affected images.
     *
     * @param string $sCss Aggregated css file before sprite generation
     *
     * @return array{needles?: list<string>, replacements?: list<string>}
     * @throws Exception\RuntimeException
     */
    public function getSprite(string $sCss): array
    {
        $aMatches = $this->processCssUrls($sCss);

        if (empty($aMatches[0])) {
            return [];
        }

        if (is_null($this->spriteController)) {
            return [];
        }

        return $this->generateSprite($aMatches);
    }

    /**
     * Uses regex to find css declarations containing background images to include in sprite
     *
     * @param string $css Aggregated css file
     *
     * @return array<array-key, list<string>> The declarations (0) and image URLs (1) to replace with the sprite
     * @throws Exception\RuntimeException
     */
    public function processCssUrls(string $css): array
    {
        $regex = $this->spriteRegex();

        if (preg_match_all($regex['sprite'], $css, $aMatches) === false) {
            throw new Exception\RuntimeException('Error occurred matching for images to sprite');
        }

        if (isset($aMatches[3])) {
            foreach ($aMatches[1] as $i => $url) {
                $aMatches[1][$i] = trim($url) !== '' ? $url : ($aMatches[3][$i] ?? '');
            }
        }

        return $aMatches;
    }

    /**
     * The background images that could go in the sprite, split by whether the settings include them, for the
     * settings page
     *
     * @return array{include: list<string>, exclude: list<string>}
     * @throws Exception\RuntimeException
     */
    public function getSpriteImageChoices(string $css): array
    {
        if (is_null($this->spriteController)) {
            return [
                'include' => [],
                'exclude' => []
            ];
        }

        $aMatches = $this->processCssUrls($css);

        if (preg_match_all($this->spriteRegex()['images'], $css, $aImagesMatches) === false) {
            throw new Exception\RuntimeException('Error occurred matching for images to include');
        }

        return [
            'include' => $this->spriteController->createSprite(
                array_values(array_diff($aImagesMatches[1], $aMatches[1])),
                true
            ) ?? [],
            'exclude' => $this->spriteController->createSprite($aMatches[1], true) ?? [],
        ];
    }

    /**
     * @return array{sprite: non-empty-string, images: non-empty-string}
     */
    private function spriteRegex(): array
    {
        $aRegexStart = array();
        $aRegexStart[0] = '
                        #(?:{
                                (?=\s*+(?>[^}\s:]++[\s:]++)*?url\(
                                        (?=[^)]+\.(?:png|gif|jpe?g))
                                ([^)]+)\))';
        $aRegexStart[1] = '
                        (?=\s*+(?>[^}\s:]++[\s:]++)*?no-repeat)';
        $aRegexStart[2] = '
                        (?(?=\s*(?>[^};]++[;\s]++)*?background(?:-position)?\s*+:\s*+(?:[^;}\s]++[^}\S]++)*?
                                (?<p>(?:[tblrc](?:op|ottom|eft|ight|enter)|-?[0-9]+(?:%|[c-x]{2})?))(?:\s+(?&p))?)
                                        (?=\s*(?>[^};]++[;\s]++)*?background(?:-position)?\s*+:\s*+(?>[^;}\s]++[\s]++)*?
                                                (?:left|top|0(?:%|[c-x]{2})?)\s+(?:left|top|0(?:%|[c-x]{2})?)
                                        )
                        )';
        $sRegexMiddle = '   
                        [^{}]++} )';
        $sRegexEnd = '#isx';

        $aIncludeImages = $this->params->getArray(Settings::CSG_INCLUDE_IMAGES);
        $aExcludeImages = $this->params->getArray(Settings::CSG_EXCLUDE_IMAGES);
        $sIncImagesRegex = '';

        if (!empty($aIncludeImages[0])) {
            $sIncImagesRegex .= '
                                |(?:{
                                        (?=\s*+(?>[^}\s:]++[\s:]++)*?url';
            $sIncImagesRegex .= ' (?=[^)]* [/(](?:' . $this->quotedAlternatives($aIncludeImages) . ')\))';
            $sIncImagesRegex .= '\(([^)]+)\)
                                        )
                                        [^{}]++ })';
        }

        $sExImagesRegex = '';

        if (!empty($aExcludeImages[0])) {
            $sExImagesRegex .= '(?=\s*+(?>[^}\s:]++[\s:]++)*?url\(
                                                        [^)]++  (?<!';
            $sExImagesRegex .= $this->quotedAlternatives($aExcludeImages) . ')\)
                                                        )';
        }

        return [
            'sprite' => implode('', $aRegexStart) . $sExImagesRegex . $sRegexMiddle . $sIncImagesRegex . $sRegexEnd,
            'images' => $aRegexStart[0] . $aRegexStart[1] . $sRegexMiddle . $sRegexEnd,
        ];
    }

    /**
     * @param array<array-key, mixed> $values
     */
    private function quotedAlternatives(array $values): string
    {
        $quoted = [];

        foreach ($values as $value) {
            $quoted[] = preg_quote(is_scalar($value) ? (string)$value : '', '#');
        }

        return implode('|', $quoted);
    }

    /**
     * Generates sprite image and return background positions for image replaced with sprite
     *
     * @param array<array-key, list<string>> $matches Array of css declarations and image url to be included in sprite
     *
     * @return array{needles?: list<string>, replacements?: list<string>}
     * @throws Exception\RuntimeException
     */
    public function generateSprite(array $matches): array
    {
        if ($this->spriteController === null) {
            return [];
        }

        $aDeclaration = $matches[0] ?? [];
        $aImages = $matches[1] ?? [];

        $this->spriteController->createSprite($aImages);
        $aSpriteCss = $this->spriteController->getCssBackground();

        $aPatterns = array();
        $aPatterns[0] = '#background-position:[^;}]+;?#i'; //Background position declaration regex
        $aPatterns[1] = '#(background:[^;}]*)\b' //Background position regex
            . '((?:top|bottom|left|right|center|-?[0-9]+(?:%|[c-x]{2})?)'
            . '\s(?:top|bottom|left|right|center|-?[0-9]+(?:%|[c-x]{2})?))([^;}]*[;}])#i';
        $aPatterns[2] = '#(background-image:)[^;}]+;?#i'; // Background image declaration regex
        $aPatterns[3] = '#(background:[^;}]*)\b'
            . 'url\((?=[^\)]+\.(?:png|gif|jpe?g))[^\)]+\)'
            . '([^;}]*[;}])#i'; //Background image regex

        $sSpriteName = $this->spriteController->getSpriteFileName();

        $aSearch = array();
        $sRelSpritePath = $this->paths->spritePath(true) . DIRECTORY_SEPARATOR . $sSpriteName;
        $cdn = $this->getContainer()->get(Cdn::class);
        $sRelSpritePath = $cdn->loadCdnResource(Utils::uriFor($sRelSpritePath));

        foreach ($aSpriteCss as $i => $position) {
            if ($position === null || !isset($aDeclaration[$i])) {
                continue;
            }

            $aSearch['needles'][] = $aDeclaration[$i];

            $aReplacements = array();
            $aReplacements[0] = '';
            $aReplacements[1] = '$1$3';
            $aReplacements[2] = '$1 url(' . $sRelSpritePath . '); background-position: ' . $position . ';';
            $aReplacements[3] = '$1url(' . $sRelSpritePath . ') ' . $position . '$2';

            $sReplacement = preg_replace($aPatterns, $aReplacements, $aDeclaration[$i]);

            if (is_null($sReplacement)) {
                throw new Exception\RuntimeException('Error finding replacements for sprite background positions');
            }

            $aSearch['replacements'][] = $sReplacement;
        }

        return $aSearch;
    }
}
