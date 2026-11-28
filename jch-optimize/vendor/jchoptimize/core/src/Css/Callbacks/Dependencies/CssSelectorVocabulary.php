<?php

/**
 * JCH Optimize - Performs several front-end optimizations for fast downloads
 *
 * @package   jchoptimize/core
 * @author    Samuel Marshall <samuel@jch-optimize.net>
 * @copyright Copyright (c) 2026 Samuel Marshall / JCH Optimize
 * @license   GNU/GPLv3, or later. See LICENSE file
 *
 * If LICENSE file missing, see <http://www.gnu.org/licenses/>.
 */

namespace JchOptimize\Core\Css\Callbacks\Dependencies;

use function array_keys;
use function chr;
use function hexdec;
use function preg_match;
use function preg_match_all;
use function preg_replace_callback;
use function str_contains;
use function strtolower;
use function substr;

use const PREG_SET_ORDER;

/**
 * The names and attribute values a stylesheet's selectors can refer to, used to leave everything else out of the
 * critical CSS cache key.
 *
 * It errs on the side of including too much: every identifier after a "." or "#" anywhere in the stylesheet counts,
 * not only those in selectors, and names or attributes it can't read reliably are kept whole. A name that is wrongly
 * left out would let two pages that the stylesheet styles differently share one critical CSS; a name wrongly kept
 * only costs an extra cache entry.
 */
class CssSelectorVocabulary
{
    private const IDENT_CHARS = '[A-Za-z0-9_\-\x80-\xff]';

    /**
     * @var array<string, true> Identifiers in the stylesheet, escapes resolved
     */
    private array $identifiers = [];

    /**
     * @var array<string, array<string, true>> Values compared in attribute selectors, by lowercase attribute name
     */
    private array $attributeNeedles = [];

    /**
     * @var array<string, true> Attributes whose selectors couldn't be read reliably, whose values are all kept
     */
    private array $opaqueAttributes = [];

    /**
     * An attribute selector whose name couldn't be read, so no attribute value can be left out
     */
    private bool $keepAllAttributeValues = false;

    public function __construct(string $css)
    {
        $this->collectIdentifiers($css);
        $this->collectAttributeSelectors($css);
    }

    /**
     * Whether a class name or id could be selected by the stylesheet
     */
    public function mayReferToName(string $name): bool
    {
        //Names with characters that need escaping in CSS aren't looked up; they are kept
        if (!preg_match('#^' . self::IDENT_CHARS . '+$#', $name)) {
            return true;
        }

        return isset($this->identifiers[$name]);
    }

    public function keepsAllAttributeValues(): bool
    {
        return $this->keepAllAttributeValues;
    }

    public function keepsAllValuesOf(string $attributeName): bool
    {
        return isset($this->opaqueAttributes[strtolower($attributeName)]);
    }

    /**
     * @return list<string> The values the stylesheet's attribute selectors compare this attribute with
     */
    public function getNeedles(string $attributeName): array
    {
        return array_keys($this->attributeNeedles[strtolower($attributeName)] ?? []);
    }

    private function collectIdentifiers(string $css): void
    {
        if (str_contains($css, '\\')) {
            $css = (string)preg_replace_callback(
                '#\\\\(?:([0-9A-Fa-f]{1,6})[ \t\n\r\f]?|(.))#s',
                static fn(array $m): string => $m[1] !== '' ? self::codePointToUtf8((int)hexdec($m[1])) : $m[2],
                $css
            );
        }

        //Class and id selectors; names compared in attribute selectors are collected with those
        if (preg_match_all('~[.#](' . self::IDENT_CHARS . '+)~', $css, $matches)) {
            foreach ($matches[1] as $identifier) {
                $this->identifiers[$identifier] = true;
            }
        }
    }

    private function collectAttributeSelectors(string $css): void
    {
        $name = '(?:[-\w\x80-\xff*]*\|)?[-\w\x80-\xff\\\\]+';
        $value = '"(?:[^"\\\\]|\\\\.)*"|\'(?:[^\'\\\\]|\\\\.)*\'|[^\s\]"\']+';
        $regex = "#\[\s*({$name})\s*(?:([~|^$*]?=)\s*({$value})\s*(?:[iIsS]\s*)?)?\]#s";

        if (!preg_match_all($regex, $css, $matches, PREG_SET_ORDER)) {
            return;
        }

        foreach ($matches as $match) {
            $attributeName = strtolower($match[1]);

            //Namespaced or escaped names can't be matched to the DOM's names
            if (str_contains($attributeName, '|') || str_contains($attributeName, '\\')) {
                $this->keepAllAttributeValues = true;

                return;
            }

            if (!isset($match[3])) {
                continue;
            }

            $needle = $match[3];

            if ($needle[0] === '"' || $needle[0] === "'") {
                $needle = substr($needle, 1, -1);
            }

            if (str_contains($needle, '\\')) {
                $this->opaqueAttributes[$attributeName] = true;

                continue;
            }

            $this->attributeNeedles[$attributeName][$needle] = true;
        }
    }

    private static function codePointToUtf8(int $codePoint): string
    {
        if ($codePoint === 0 || $codePoint > 0x10FFFF || ($codePoint >= 0xD800 && $codePoint <= 0xDFFF)) {
            $codePoint = 0xFFFD;
        }

        if ($codePoint < 0x80) {
            return chr($codePoint);
        }

        if ($codePoint < 0x800) {
            return chr(0xC0 | ($codePoint >> 6)) . chr(0x80 | ($codePoint & 0x3F));
        }

        if ($codePoint < 0x10000) {
            return chr(0xE0 | ($codePoint >> 12))
                . chr(0x80 | (($codePoint >> 6) & 0x3F))
                . chr(0x80 | ($codePoint & 0x3F));
        }

        return chr(0xF0 | ($codePoint >> 18))
            . chr(0x80 | (($codePoint >> 12) & 0x3F))
            . chr(0x80 | (($codePoint >> 6) & 0x3F))
            . chr(0x80 | ($codePoint & 0x3F));
    }
}
