<?php

declare(strict_types=1);

/**
 * @package   codealfa/minify
 * @author    Samuel Marshall <sdmarshall73@gmail.com>
 * @copyright Copyright (c) 2026 Samuel Marshall
 * @license   GNU/GPLv3, or later. See LICENSE file
 *
 * If LICENSE file missing, see <http://www.gnu.org/licenses/>.
 */

namespace CodeAlfa\Minify;

use Closure;
use Exception;

class Html extends \CodeAlfa\Minify\Base
{
    use \CodeAlfa\RegexTokenizer\Html;

    public string $html = '';
    protected \CodeAlfa\Minify\HtmlOptions $options;
    /** Clean comments from an inline script or style block. */
    public static function cleanScript(string $content, string $type): string
    {
        $s1 = self::doubleQuoteStringToken();
        $s2 = self::singleQuoteStringToken();
        $b = self::blockCommentToken();
        $l = self::lineCommentToken();
        $c = self::htmlCommentToken();
        if ($type === 'css') {
            // @lang RegExp
            $regex = "(?>[^'\"</]++|{$s1}|{$s2}|{$b}|{$l}|['\"</])*?\\K(?:{$c}|\$)";
            return preg_replace("#{$regex}#i", '', $content) ?? $content;
        } else {
            return \CodeAlfa\Minify\Js::optimize($content, new \CodeAlfa\Minify\JsOptions(\true));
        }
    }
    /** Minify an HTML page. */
    public static function optimize(string $html, ?\CodeAlfa\Minify\HtmlOptions $options = null): string
    {
        $min = new \CodeAlfa\Minify\Html($html, $options ?? new \CodeAlfa\Minify\HtmlOptions());
        try {
            return $min->minifyContent();
        } catch (Exception $e) {
            return $min->html;
        }
    }
    /** Alias of optimize(). */
    public static function minify(string $html, ?\CodeAlfa\Minify\HtmlOptions $options = null): string
    {
        return self::optimize($html, $options);
    }
    protected function __construct(string $html, \CodeAlfa\Minify\HtmlOptions $options)
    {
        $this->html = $html;
        $this->options = $options;
        parent::__construct();
    }
    /** @throws Exception */
    private function minifyContent(): string
    {
        $x = self::htmlCommentToken();
        $s1 = self::doubleQuoteStringToken();
        $s2 = self::singleQuoteStringToken();
        $a = self::htmlAttributeToken();
        $ie = self::htmlIECommentToken();
        //Regex for escape elements
        $pr = self::htmlElementToken('pre');
        $sc = self::htmlElementToken('script');
        $st = self::htmlElementToken('style');
        $tx = self::htmlElementToken('textarea');
        if ($this->options->minifyLevel > 0) {
            //Remove comments (not containing IE conditional comments)
            // language=RegExp
            $rx = "(?>[^<]++|{$ie}|{$sc}|{$st}|{$tx}|<!DOCTYPE[^>]++>|<)*?\\K(?:(?!{$ie}){$x}|\$)";
            $this->html = $this->applyReplacement("#{$rx}#si", '', $this->html, 'html1');
        }
        //Reduce runs of whitespace outside all elements to one
        $rx = "#(?>[^<]*+(?:{$pr}|{$sc}|{$st}|{$tx}|{$x}|<(?>[^>=]*+(?:=\\s*+(?:{$s1}|{$s2}|['\"])?|(?=>)))*?>)?)*?\\K" . '(?:[\t\f ]++(?=[\r\n]\s*+<)|(?>\r?\n|\r)\K\s++(?=<)|[\t\f]++(?=[ ]\s*+<)|[\t\f]\K\s*+(?=<)|[ ]\K\s*+(?=<)|$)#i';
        $this->html = $this->applyReplacement($rx, '', $this->html, 'html2');
        //Minify scripts
        //invalid scripts
        $nsc = "<script\\b(?=(?>\\s*+{$a})*?\\s*+type\\s*+=\\s*+(?![\"']?(?:module|(?:text|application)/(?:javascript|[^'\"\\s>]*?json))))[^<>]*+>(?><?[^<]*+)*?</\\s*+script\\s*+>";
        //invalid styles
        $nst = "<style\\b(?=(?>\\s*+{$a})*?\\s*+type\\s*+=\\s*+(?![\"']?(?:text|(?:css|stylesheet))))[^<>]*+>(?><?[^<]*+)*?</\\s*+style\\s*>";
        $rx = "#(?><?[^<]*+(?:{$x}|{$nsc}|{$nst})?)*?\\K" . "(?:(<script\\b(?!(?>\\s*+{$a})*?\\s*+type\\s*+=\\s*+(?![\"']?(?:module|(?:text|application)/(?:javascript|[^'\"\\s>]*?json))))[^<>]*+>)((?><?[^<]*+)*?)(</\\s*+script\\s*+>)|" . "(<style\\b(?!(?>\\s*+{$a})*?\\s*+type\\s*+=\\s*+(?![\"']?text/(?:css|stylesheet)))[^<>]*+>)((?><?[^<]*+)*?)(</\\s*+style\\s*+>)|\$)#i";
        $this->html = $this->applyReplacement($rx, '', $this->html, 'html3', [$this, 'minifyCallback']);
        if ($this->options->minifyLevel < 1) {
            return trim($this->html);
        }
        //Replace line feed with space (legacy)
        $rx = "#(?>[^<]*+(?:{$pr}|{$sc}|{$st}|{$tx}|{$x}|<(?>[^>=]*+(?:=\\s*+(?:{$s1}|{$s2}|['\"])?|(?=>)))*?>)?)*?\\K" . '(?:[\r\n\t\f]++(?=<)|$)#i';
        $this->html = $this->applyReplacement($rx, ' ', $this->html, 'html4');
        // remove ws around block elements preserving space around inline elements
        //block/undisplayed elements
        $b = 'address|article|aside|audio|body|blockquote|canvas|dd|div|dl' . '|fieldset|figcaption|figure|footer|form|h[1-6]|head|header|hgroup|html|noscript|ol|output|p' . '|pre|section|style|table|title|tfoot|ul|video';
        //self closing block/undisplayed elements
        $b2 = 'base|meta|link|hr';
        //inline elements
        $i = 'b|big|i|small|tt' . '|abbr|acronym|cite|code|dfn|em|kbd|strong|samp|var' . '|a|bdo|br|map|object|q|script|span|sub|sup' . '|button|label|select|textarea';
        //self closing inline elements
        $i2 = 'img|input';
        $rx = "#(?>\\s*+(?:{$pr}|{$sc}|{$st}|{$tx}|{$x}|<(?:(?>{$i})\\b[^>]*+>|(?:/(?>{$i})\\b>|(?>{$i2})\\b[^>]*+>)\\s*+)|<[^>]*+>)|[^<]++)*?\\K" . "(?:\\s++(?=<(?>{$b}|{$b2})\\b)|(?:</(?>{$b})\\b>|<(?>{$b2})\\b[^>]*+>)\\K\\s++(?!<(?>{$i}|{$i2})\\b)|\$)#i";
        $this->html = $this->applyReplacement($rx, '', $this->html, 'html5');
        //Replace runs of whitespace inside elements with single space escaping pre, textarea, scripts and style elements
        //elements to escape
        $e = 'pre|script|style|textarea';
        $rx = "#(?>[^<]*+(?:{$pr}|{$sc}|{$st}|{$tx}|{$x}|<[^>]++>[^<]*+))*?(?:(?:<(?!{$e}|!)[^>]*+>)?(?>\\s?[^\\s<]*+)*?\\K\\s{2,}|\\K\$)#i";
        $this->html = $this->applyReplacement($rx, ' ', $this->html, 'html6');
        //Remove additional ws around attributes
        $rx = "#(?>\\s?(?>[^<>]*+(?:<!(?!DOCTYPE)(?>>?[^>]*+)*?>[^<>]*+)?<|(?=[^<>]++>)[^\\s>'\"]++(?>{$s1}|{$s2})?|[^<]*+))*?\\K" . "(?>\\s\\s++|\$)#i";
        $this->html = $this->applyReplacement($rx, ' ', $this->html, 'html7');
        if ($this->options->minifyLevel < 2) {
            return trim($this->html);
        }
        //remove redundant attributes
        $rx = "#(?:(?=[^<>]++>)|(?><?[^<]*+(?>{$x}|{$nsc}|{$nst}|<(?!(?:script|style|link)|/html>))?)*?" . "<(?:(?:script|style|link)|/html>))(?>[ ]?[^ >]*+)*?\\K" . '(?: (?:type|language)=["\']?(?:(?:text|application)/(?:javascript|css)|javascript)["\']?|[^<]*+\K$)#i';
        $this->html = $this->applyReplacement($rx, '', $this->html, 'html8');
        $j = '<input type="hidden" name="[0-9a-f]{32}" value="1" />';
        //Remove quotes from selected attributes
        if ($this->options->isHtml5) {
            $ns1 = '"[^"\'`=<>\s]*+(?:[\'`=<>\s]|(?<=\\\\)")(?>(?:(?<=\\\\)")?[^"]*+)*?(?<!\\\\)"';
            $ns2 = "'[^'\"`=<>\\s]*+(?:[\"`=<>\\s]|(?<=\\\\)')(?>(?:(?<=\\\\)')?[^']*+)*?(?<!\\\\)'";
            $rx = "#(?:(?=[^>]*+>)|<[a-z0-9]++ )" . "(?>[=]?[^=><]*+(?:=(?:{$ns1}|{$ns2})|>(?>[^<]*+(?:{$j}|{$x}|{$nsc}|{$nst}|<(?![a-z0-9]++ ))?)*?(?:<[a-z0-9]++ |\$))?)*?" . "(?:=\\K([\"'])([^\"'`=<>\\s]++)\\g{1}[ ]?|\\K\$)#i";
            $this->html = $this->applyReplacement($rx, '$2 ', $this->html, 'html9');
        }
        //Remove last whitespace in open tag
        $rx = "#(?>[^<]*+(?:{$j}|{$x}|{$nsc}|{$nst}|<(?![a-z0-9]++))?)*?(?:<[a-z0-9]++(?>\\s*+[^\\s>]++)*?\\K" . "(?:\\s*+(?=>)|(?<=[\"'])\\s++(?=/>))|\$\\K)#i";
        $this->html = $this->applyReplacement($rx, '', $this->html, 'html10');
        return trim($this->html);
    }
    protected function minifyCallback(array $matches): string
    {
        if ($matches[0] === '') {
            return $matches[0];
        }
        if (strpos($matches[0], 'var google_conversion') !== \false) {
            return $matches[0];
        }
        $openTag = isset($matches[1]) && $matches[1] != '' ? $matches[1] : (isset($matches[4]) && $matches[4] != '' ? $matches[4] : '');
        $content = isset($matches[2]) && $matches[2] != '' ? $matches[2] : (isset($matches[5]) && $matches[5] != '' ? $matches[5] : '');
        $closeTag = isset($matches[3]) && $matches[3] != '' ? $matches[3] : (isset($matches[6]) && $matches[6] != '' ? $matches[6] : '');
        if (trim($content) === '') {
            return $matches[0];
        }
        $type = stripos($openTag, 'script') === 1 ? stripos($openTag, 'json') !== \false ? 'json' : 'js' : 'css';
        $minifier = match ($type) {
            'css' => $this->options->cssMinifier,
            'js' => $this->options->jsMinifier,
            'json' => $this->options->jsonMinifier,
        };
        if ($minifier instanceof Closure) {
            // minify
            $content = $this->callMinifier($minifier, $content);
            return $this->needsCdata($content, $type) ? "{$openTag}/*<![CDATA[*/{$content}/*]]>*/{$closeTag}" : "{$openTag}{$content}{$closeTag}";
        } else {
            return $matches[0];
        }
    }
    protected function callMinifier(callable $minifier, string $content): string
    {
        return (string) $minifier($content);
    }
    protected function needsCdata(string $str, string $type): bool
    {
        return $this->options->isXhtml && $type === 'js' && (bool) preg_match('#(?:[<&]|\-\-|\]\]>)#', $str);
    }
}
