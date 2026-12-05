<?php

/**
 * JCH Optimize - Performs several front-end optimizations for fast downloads
 *
 *  @package   jchoptimize/core
 *  @author    Samuel Marshall <samuel@jch-optimize.net>
 *  @copyright Copyright (c) 2024 Samuel Marshall / JCH Optimize
 *  @license   GNU/GPLv3, or later. See LICENSE file
 *
 *  If LICENSE file missing, see <http://www.gnu.org/licenses/>.
 */

namespace JchOptimize\Core\Css\Components;

use CodeAlfa\RegexTokenizer\Css;
use JchOptimize\Core\Css\CssComponents;
use JchOptimize\Core\Css\ModifyCssUrlsProcessor;
use JchOptimize\Core\Css\ModifyCssUrlsTrait;
use JchOptimize\Core\Exception\InvalidArgumentException;
use JchOptimize\Core\Uri\Utils;

use function array_walk;
use function basename;
use function hexdec;
use function implode;
use function array_values;
use function preg_match;
use function preg_match_all;
use function str_replace;
use function strtolower;
use function trim;

use const PREG_SET_ORDER;

class FontFaceAtRule implements CssComponents
{
    use Css;
    use ModifyCssUrlsTrait;

    /**
     * @var array<string, string> The descriptors other than src, by name
     */
    protected array $descriptors;

    /**
     * @var list<string> The values of the src descriptors
     */
    protected array $src;

    protected string $vendor;

    /**
     * @param list<string> $src
     * @param array<string, string> $descriptors
     */
    final public function __construct(array $src = [], array $descriptors = [], string $vendor = '')
    {
        $this->src = $src;
        $this->descriptors = $descriptors;
        $this->vendor = $vendor;
    }

    public static function load(string $css): static
    {
        $fontFaceRegex = self::cssAtFontFaceWithCaptureValueToken();

        if (!preg_match("#^$fontFaceRegex$#s", $css, $matches)) {
            throw new InvalidArgumentException('Invalid font face rule');
        }

        $declarationList = $matches['descriptors'];
        $vendor = $matches['vendor'];

        [$src, $descriptors] = self::getDescriptorsFromDeclarationList($declarationList);

        return new static($src, $descriptors, $vendor);
    }

    /**
     * @return array{list<string>, array<string, string>} The src values, and the other descriptors by name
     */
    private static function getDescriptorsFromDeclarationList(string $declarationList): array
    {
        $descriptorRegex = self::cssFontFaceDescriptorWithCaptureValueToken();

        $src = [];
        $descriptors = [];

        preg_match_all("#{$descriptorRegex}#", $declarationList, $matches, PREG_SET_ORDER);

        foreach ($matches as $match) {
            if ($match['descriptor'] == 'src') {
                $src[] = trim($match['value']);
            } else {
                $descriptors[$match['descriptor']] = trim($match['value']);
            }
        }

        return [$src, $descriptors];
    }
    public function setDeclarationList(string $declarationList): static
    {
        [$src, $descriptors] = self::getDescriptorsFromDeclarationList($declarationList);

        $this->src = $src;
        $this->descriptors = $descriptors;

        return $this;
    }
    public function render(): string
    {
        $src = '';

        foreach ($this->src as $srcValue) {
            $src .= "src: {$srcValue}; ";
        }

        $declarationList = $this->getDeclarationList();

        return "@{$this->vendor}font-face {{$src}{$declarationList}}";
    }

    private static function cssAtFontFaceWithCaptureValueToken(): string
    {
        return "@(?<vendor>(?:-[^-]++-)?)font-face\s*+{(?<descriptors>.*)}";
    }

    private static function cssFontFaceDescriptorWithCaptureValueToken(): string
    {
        $bc = self::blockCommentToken();
        $dqStr = self::doubleQuoteStringToken();
        $sqStr = self::singleQuoteStringToken();
        $esc = self::cssEscapedString();
        $url = self::cssUrlToken();
        $ws = "(?>\s++|{$bc})*+";

        // An unquoted descriptor value can contain @, for example in a scoped font URL.
        return "{$ws}(?<descriptor>[a-zA-Z-]++){$ws}"
            . ":(?<value>(?>[^;{}/'\"\\\\u]++|{$bc}|{$dqStr}|{$sqStr}|{$esc}|{$url}|[u/])*+)(?:;|$)";
    }

    public function getDeclarationList(): string
    {
        $declarations = $this->descriptors;
        array_walk($declarations, function (&$value, $property) {
            $value = "{$property}: {$value}";
        });

        return implode('; ', $declarations);
    }

    public function setDescriptor(string $descriptor, string $value): static
    {
        $this->descriptors[$descriptor] = $value;

        return $this;
    }

    public function hasDescriptor(string $descriptor): bool
    {
        return isset($this->descriptors[$descriptor]);
    }

    public function getDescriptor(string $descriptor): string
    {
        return $this->descriptors[$descriptor] ?? '';
    }

    public function getFontFamily(): string
    {
        return trim($this->descriptors['font-family'] ?? '', " \t\n\r\0\x0B'\"");
    }

    public function setFontDisplay(string $value): static
    {
        $this->setDescriptor('font-display', $value);

        return $this;
    }

    public function addSrc(string $value): static
    {
        $this->src[] = $value;

        return $this;
    }

    /**
     * @return list<string>
     */
    public function getSrcValues(): array
    {
        return $this->src;
    }

    /**
     * The URLs of the rule's font files, in the order the src descriptors list them, which is the order the browser
     * tries them in.
     *
     * @return list<string>
     */
    public function getFileUrls(): array
    {
        $urls = [];

        foreach ($this->src as $src) {
            preg_match_all('#url\(\s*+([\'"]?)(?<url>[^\'"()\s]++)\1\s*+\)#', $src, $matches);

            foreach ($matches['url'] as $url) {
                $urls[] = $url;
            }
        }

        return $urls;
    }

    /**
     * Whether the rule is an icon font's, which draws icons from the Private Use Area rather than text: known by its
     * family or file name, by font-display: block (which icon fonts declare, so a missing glyph is never shown as a
     * letter, and text fonts almost never do), or by a unicode-range only in the Private Use Area.
     *
     * Optimize Fonts never preloads one: without a unicode-range it scored as basic Latin text, and with weight 400
     * used anywhere it took a preload: on zmagazine (2026-11-09) Font Awesome's regular icons, which no element draws,
     * were preloaded ahead of the Roboto Medium of the hero's titles, 25 KB of the first second taken from the LCP
     * image. Nor does it give one a fallback font: sized to its icons' average width, the fallback only enlarged the
     * text glyphs shown in their place until the font loaded (Font Awesome 6 at 177.63% on zmagazine, 2026-11-10).
     */
    public function isIconFont(): bool
    {
        $names = [$this->getFontFamily()];

        foreach ($this->getFileUrls() as $url) {
            $names[] = basename(Utils::uriFor($url)->getPath());
        }

        foreach ($names as $name) {
            if (
                preg_match(
                    '#awesome|glyph|fontello|icomoon|dashicons|ionicons|themify|eicons|material[\s_-]*(?:icons|symbols)'
                    . '|(?:^|[\s_-])icons?(?:[\s_.-]|$)|^fa-(?:solid|regular|brands|light|thin|duotone)\b#i',
                    $name
                )
            ) {
                return true;
            }
        }

        if (strtolower(trim($this->getDescriptor('font-display'))) === 'block') {
            return true;
        }

        return self::onlyPrivateUse($this->getDescriptor('unicode-range'));
    }

    /**
     * Whether a unicode-range covers only the Private Use Areas (U+E000-F8FF, and planes 15 and 16).
     */
    private static function onlyPrivateUse(string $unicodeRange): bool
    {
        preg_match_all('#U\+([0-9a-f?]++)(?:-([0-9a-f]++))?#i', $unicodeRange, $ranges, PREG_SET_ORDER);

        if ($ranges === []) {
            return false;
        }

        foreach ($ranges as $range) {
            $start = hexdec(str_replace('?', '0', $range[1]));
            $end = isset($range[2]) ? hexdec($range[2]) : hexdec(str_replace('?', 'f', $range[1]));

            if (!(($start >= 0xE000 && $end <= 0xF8FF) || $start >= 0xF0000)) {
                return false;
            }
        }

        return true;
    }

    public function setSrcValue(int $index, string $src): static
    {
        $srcValues = $this->src;
        $srcValues[$index] = $src;
        $this->src = array_values($srcValues);

        return $this;
    }

    public function modifyCssUrls(ModifyCssUrlsProcessor $cssUrlProcessor): void
    {
        foreach ($this->getSrcValues() as $index => $src) {
            $this->setSrcValue(
                $index,
                $this->internalModifyCssUrls($cssUrlProcessor, $src)
            );
        }
    }
}
