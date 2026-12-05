<?php

/**
 * JCH Optimize - Performs several front-end optimizations for fast downloads
 *
 * @package   jchoptimize/core
 * @author    Samuel Marshall <samuel@jch-optimize.net>
 * @copyright Copyright (c) 2024 Samuel Marshall / JCH Optimize
 * @license   GNU/GPLv3, or later. See LICENSE file
 *
 *  If LICENSE file missing, see <http://www.gnu.org/licenses/>.
 */

namespace JchOptimize\Core\Css;

use JchOptimize\Core\Css\Components\CssUrl;
use JchOptimize\Core\Exception\InvalidArgumentException;
use JchOptimize\Core\Helper;

use function array_map;
use function max;
use function preg_match;
use function preg_replace_callback;
use function strpos;
use function strrpos;
use function substr;
use function trim;

trait ModifyCssUrlsTrait
{
    protected bool $modified = false;

    protected function internalModifyCssUrls(ModifyCssUrlsProcessor $cssUrlProcessor, string $css): string
    {
        $regex = '(' . self::cssUrlToken() . ')(\s*,)?';

        $css = preg_replace_callback("#{$regex}#i", function (array $captures) use ($cssUrlProcessor, $css): string {
            // With PREG_OFFSET_CAPTURE each group is its text and its offset
            $offset = (int)$captures[0][1];
            $matches = array_map(static fn(array $capture): string => (string)$capture[0], $captures);

            if (empty($matches[0])) {
                return $matches[0];
            }

            try {
                $cssUrl = CssUrl::load($matches[1]);
            } catch (InvalidArgumentException) {
                return $matches[0];
            }

            $cssUrl->setImportantContext($this->evaluateImportantContext($css));
            $cssUrl->setPropertyContext(self::propertyBefore($css, $offset));
            $originalCssUrl = clone $cssUrl;
            $modifiedCssUrl = $cssUrlProcessor->processCssUrls($cssUrl);

            if ($modifiedCssUrl != $originalCssUrl) {
                $this->modified = true;
            }

            if ($modifiedCssUrl === null) {
                return '';
            }

            $trailingComma = $matches[2] ?? '';

            return $modifiedCssUrl->render() . $trailingComma;
        }, $css, -1, $count, PREG_OFFSET_CAPTURE) ?? $css;

        //Remove any empty background declarations, or trailing commas from multiple URLs
        return Helper::removeEmptyBackgroundDeclarations($css);
    }

    protected static function cssUrlStringToken(): string
    {
        $url = Parser::cssUrlToken();
        $bc = Parser::blockCommentToken();
        $esc = Parser::cssEscapedString();
        $dqStr = Parser::doubleQuoteStringToken();
        $sqStr = Parser::singleQuoteStringToken();
        $cssBlock = Parser::cssBlockToken();

        return "(?>[^u/'\"\\\\{}]++|{$bc}|{$esc}|{$dqStr}|{$sqStr}|{$cssBlock}|[/u]++)*?\K(?:{$url}|$)";
    }

    /**
     * The name of the property whose value the url() at this offset is in: what is between the start of the
     * declaration and its colon
     */
    private static function propertyBefore(string $css, int $offset): string
    {
        $before = substr($css, 0, $offset);
        $start = max(strrpos($before, ';'), strrpos($before, '{'), strrpos($before, '}'));
        $declaration = $start === false ? $before : substr($before, $start + 1);
        $colon = strpos($declaration, ':');

        return $colon === false ? '' : trim(substr($declaration, 0, $colon));
    }

    private function evaluateImportantContext(string $cssDeclaration): bool
    {
        $cssUrl = self::cssUrlToken();

        return (bool)preg_match("#background[^;]*?{$cssUrl}[^;]*?!important#i", $cssDeclaration);
    }
}
