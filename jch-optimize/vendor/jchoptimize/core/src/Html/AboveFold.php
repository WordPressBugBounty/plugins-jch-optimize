<?php

/**
 * JCH Optimize - Performs several front-end optimizations for fast downloads
 *
 * @package   jchoptimize/core
 * @author    Samuel Marshall <samuel@jch-optimize.net>
 * @copyright Copyright (c) 2026 Samuel Marshall / JCH Optimize
 * @license   GNU/GPLv3, or later. See LICENSE file
 *
 *  If LICENSE file missing, see <http://www.gnu.org/licenses/>.
 */

namespace JchOptimize\Core\Html;

use function defined;
use function preg_match;
use function preg_replace_callback;
use function strlen;

use const PREG_OFFSET_CAPTURE;

defined('_JCH_EXEC') or die('Restricted access');

/**
 * Where the fold falls in the HTML source: the first $count opening tags of
 * the body (the contents of scripts, styles and comments are skipped) are
 * "above the fold". Every feature that treats content above and below the
 * fold differently splits the HTML here.
 *
 * `media/configure-helpers/headless.js` ports this counting to JavaScript so
 * the AI-assisted optimization pipeline can map the fold in a headless
 * browser. The two must count identically: `AboveFoldParityTest` (PHP) and
 * `tests/js/headless.test.mjs` both check against the boundaries in
 * `tests/_data/above-fold/expected.json`, which this class generates
 * (JCH_REGENERATE_FIXTURES=1). Change the regex here, regenerate, and the
 * JavaScript test says whether the port still agrees.
 */
final class AboveFold
{
    /** The first $count matches of the fold regex, concatenated - the above-the-fold part of $html. */
    public static function html(string $html, int $count): string
    {
        $aboveFoldHtml = '';
        $ex = Parser::htmlElementsToken(['script'])
            . '|' . Parser::htmlElementsToken(['style'])
            . '|' . Parser::htmlCommentToken();
        $regex = "#(?>{$ex}|</|[^<]++)*+(?:(?:<[0-9a-z!]++[^>]*+>[^<]*+(?><[^0-9a-z!][^<]*+)*+)|$)#six";
        preg_replace_callback(
            $regex,
            /** @var string[] $m */
            function (array $m) use (&$aboveFoldHtml): string {
                $aboveFoldHtml .= $m[0];

                return $m[0];
            },
            $html,
            $count
        );

        return $aboveFoldHtml;
    }

    /**
     * Where the body element is in a whole document, as HtmlProcessor::getBodyHtml() finds it.
     *
     * @return array{0: int, 1: int}|null [offset, length]
     */
    public static function bodyPosition(string $html): ?array
    {
        if (!preg_match('#' . Parser::htmlBodyElementToken() . '#siJ', $html, $matches, PREG_OFFSET_CAPTURE)) {
            return null;
        }

        return [(int)$matches[0][1], strlen($matches[0][0])];
    }
}
