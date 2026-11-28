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

use _JchOptimizeVendor\V91\GuzzleHttp\Psr7\UriResolver;
use _JchOptimizeVendor\V91\Laminas\Cache\Exception\ExceptionInterface;
use _JchOptimizeVendor\V91\Psr\Http\Message\UriInterface;
use JchOptimize\Core\FeatureHelpers\FontStylesheet;
use _JchOptimizeVendor\V91\Psr\Log\LoggerInterface;
use Exception;
use JchOptimize\Core\Build\EditionInterface;
use JchOptimize\Core\Combiner;
use JchOptimize\Core\Css\Components\CharsetAtRule;
use JchOptimize\Core\Css\Components\FontFaceAtRule;
use JchOptimize\Core\Css\Components\ImportAtRule;
use JchOptimize\Core\Css\Components\KeyFrames;
use JchOptimize\Core\Css\CssComponents;
use JchOptimize\Core\Exception\PropertyNotFoundException;
use JchOptimize\Core\FeatureHelpers\Fonts;
use JchOptimize\Core\FileInfo;
use JchOptimize\Core\Helper;
use JchOptimize\Core\Fonts\BlankFont;
use JchOptimize\Core\Fonts\FallbackFonts;
use JchOptimize\Core\Fonts\FontMetrics;
use JchOptimize\Core\Html\FilesManager;
use JchOptimize\Core\Platform\PathsInterface;
use JchOptimize\Core\Settings\FontDisplay;
use JchOptimize\Core\Settings\Settings;
use JchOptimize\Core\Settings\SettingsSchema;
use JchOptimize\Core\SystemUri\SystemUriResolverInterface;
use JchOptimize\Core\Uri\OriginClassifier;
use JchOptimize\Core\Uri\UriConverter;
use JchOptimize\Core\Uri\Utils;

use function array_diff;
use function array_merge;
use function array_unique;
use function array_values;
use function defined;
use function extension_loaded;
use function file_get_contents;
use function filesize;
use function is_file;
use function preg_match;
use function str_contains;
use function str_ends_with;
use function strrpos;
use function strtolower;
use function substr;

defined('_JCH_EXEC') or die('Restricted access');

class HandleAtRules extends AbstractCallback
{
    private const MAX_FONT_FILE_SIZE = 10 * 1024 * 1024;

    /**
     * @var array<string, list<FontFaceAtRule>> The @font-face rules of each family in this file, by lowercase
     *      family, as they were before their URLs were corrected
     */
    private array $fontFaces = [];

    protected function internalProcessMatches(CssComponents $cssComponent): string
    {
        if ($cssComponent instanceof CharsetAtRule) {
            return '';
        }

        if ($cssComponent instanceof FontFaceAtRule) {
            // Before font-display is changed, which isIconFont() reads.
            $isIconFont = $cssComponent->isIconFont();
            // Kept before the URLs are corrected, while they still point at the site's files.
            $this->collectFontFace($cssComponent);
            $this->resolveFontFaceUri($cssComponent);
            $this->implementFontDisplayPolicy($cssComponent);

            if ($this->isDeferredFont($cssComponent)) {
                $this->cacheObject->addDeferredFontFace($cssComponent->render());

                // A text font's text shows in its fallback until then; an icon font's icons are kept blank, as
                // the fallback would draw boxes for characters it doesn't have.
                if (!$isIconFont) {
                    return '';
                }

                $cssComponent = self::blankPlaceholder($cssComponent);
            }

            return $this->preprocessOptimizeCssDelivery($cssComponent);
        }

        if ($cssComponent instanceof KeyFrames) {
            return $this->preprocessOptimizeCssDelivery($cssComponent);
        }

        if ($cssComponent instanceof ImportAtRule) {
            $this->resolveImportUri($cssComponent);

            $importUri = $cssComponent->getUri();

            if ($importUri instanceof UriInterface && str_contains($importUri->getHost(), 'fonts.googleapis.com')) {
                $localUri = $this->getSelfHostedGoogleFonts($importUri);

                if ($localUri === null) {
                    $this->handleGoogleFonts($cssComponent, $importUri);

                    return '';
                }

                // The copy saved on the site is imported like the site's own CSS, in place of the original.
                $cssComponent->setUri($localUri);
            }

            if ($this->params->isEnabled(Settings::REPLACE_IMPORTS)) {
                $this->replaceImports($cssComponent);
            } else {
                $this->cacheObject->addImports($cssComponent->render());
            }

            return '';
        }

        return $cssComponent->render();
    }

    protected function supportedCssComponents(): array
    {
        return [
            FontFaceAtRule::class,
            ImportAtRule::class,
            CharsetAtRule::class,
            KeyFrames::class
        ];
    }

    private function resolveImportUri(ImportAtRule $cssComponent): void
    {
        $correctUrlObj = $this->getContainer()->get(CorrectUrls::class)
        ->setContext('import')
        ->setCssInfo($this->getCssInfo());

        if (!$this->params->isEnabled(Settings::REPLACE_IMPORTS)) {
            $correctUrlObj->setHandlingCriticalCss(true);
        }

        $uri = $cssComponent->getUri();

        if (!$uri instanceof UriInterface) {
            return;
        }

        $cssComponent->setUri($correctUrlObj->processUri($uri));

        $this->cacheObject->merge($correctUrlObj->getCacheObject());
    }

    private function handleGoogleFonts(ImportAtRule $cssComponent, UriInterface $uri): void
    {
        if ($this->params->isEnabled(Settings::OPTIMIZE_FONTS_ENABLE)) {
            //We have to add Gfonts here so this info will be cached
            $this->cacheObject->addGFonts(new FontStylesheet($uri, $cssComponent->getMediaQueriesList()));
        } else {
            $this->cacheObject->addImports($cssComponent->render());
        }
    }

    private function replaceImports(ImportAtRule $cssComponent): void
    {
        // An invalid @import is already kept as is, and a duplicated file's contents are already in the combined file.
        if (!$this->validateImportUri($cssComponent)) {
            return;
        }

        try {
            $combiner = $this->getContainer()->get(Combiner::class);
            $this->cacheObject->addImportedContents($combiner->combineFiles([new FileInfo($cssComponent)]));
        } catch (Exception | ExceptionInterface $e) {
            $this->cacheObject->addImports($cssComponent->render());
            $this->getContainer()->get(LoggerInterface::class)->debug(
                'Couldn\'t combine the @import of {url}, so it was kept: {error}',
                ['url' => (string)$cssComponent->getUri(), 'error' => $e->getMessage()]
            );
        }
    }

    private function validateImportUri(ImportAtRule $cssComponent): bool
    {
        $oFilesManager = $this->getContainer()->get(FilesManager::class);
        $uri = $cssComponent->getUri();

        if (
            !$uri instanceof UriInterface
            || (string)$uri == ''
            || ($uri->getScheme() == 'https' && !extension_loaded('openssl'))
        ) {
            $this->cacheObject->addImports($cssComponent->render());

            return false;
        }

        if ($oFilesManager->isDuplicated($uri)) {
            return false;
        }

        return true;
    }

    private function resolveFontFaceUri(FontFaceAtRule $cssComponent): void
    {
        $correctUrlObj = $this->getContainer()->get(CorrectUrls::class)
            ->setContext('font-face')
            ->setCssInfo($this->getCssInfo())
            ->setHandlingCriticalCss(false);

        $cssComponent->modifyCssUrls($correctUrlObj);
    }

    private function implementFontDisplayPolicy(FontFaceAtRule $cssComponent): void
    {
        $fontDisplay = $this->isPro() ? $this->params->getEnum(SettingsSchema::fontDisplay()) : FontDisplay::Swap;

        // FORCE_SWAP_POLICY overrides the font-display the CSS sets with the chosen one, which may not be swap.
        if (!$cssComponent->hasDescriptor('font-display') || $this->params->isEnabled(Settings::FORCE_SWAP_POLICY)) {
            $cssComponent->setFontDisplay($fontDisplay->value);
        }
    }

    /**
     * Whether one of the rule's font files is to load only after the page has (Settings::DEFER_FONT_FILES): the
     * files PageSpeed counts toward the LCP though the LCP doesn't need them, such as an icon font's.
     */
    private function isDeferredFont(FontFaceAtRule $cssComponent): bool
    {
        if (
            !$this->isPro()
            || !$this->params->isEnabled(Settings::OPTIMIZE_FONTS_ENABLE)
            || ($deferred = $this->params->getStringList(Settings::DEFER_FONT_FILES)) === []
        ) {
            return false;
        }

        foreach ($cssComponent->getFileUrls() as $url) {
            if (Helper::findExcludes($deferred, $url)) {
                return true;
            }
        }

        return false;
    }

    /**
     * The rule with its files replaced by BlankFont, which draws every character as nothing, 1em wide, from the
     * start (font-display: block, so not even for the moment it takes to decode).
     */
    private static function blankPlaceholder(FontFaceAtRule $cssComponent): FontFaceAtRule
    {
        // The same descriptors, so the deferred rule, defined after it, replaces it.
        return (new FontFaceAtRule())
            ->setDeclarationList($cssComponent->getDeclarationList())
            ->addSrc('url(' . BlankFont::dataUri() . ') format("truetype")')
            ->setFontDisplay('block');
    }

    private function getSelfHostedGoogleFonts(UriInterface $uri): ?UriInterface
    {
        if (!$this->isPro() || !$this->params->isEnabled(Settings::OPTIMIZE_FONTS_ENABLE)) {
            return null;
        }

        /** @see Fonts::selfHostedGoogleFonts() */
        return $this->getContainer()->get(Fonts::class)->selfHostedGoogleFonts($uri);
    }

    private function collectFontFace(FontFaceAtRule $cssComponent): void
    {
        $family = $cssComponent->getFontFamily();

        // An icon font gets no fallback: there is no text to match (FontFaceAtRule::isIconFont()).
        if (
            $family === ''
            || !$this->isPro()
            || !$this->params->isEnabled(Settings::OPTIMIZE_FONTS_ENABLE)
            || !$this->params->isEnabled(Settings::FONT_FALLBACKS)
            || $cssComponent->isIconFont()
        ) {
            return;
        }

        $this->fontFaces[strtolower($family)][] = clone $cssComponent;
    }

    /**
     * The fallback font rules of the families whose @font-face rules were in the file, to add once the whole
     * file is processed: a family is measured on its regular style's rule wherever that is in the file (see
     * FallbackFonts::learn()).
     */
    public function getAndResetFallbackFontFaces(): string
    {
        if ($this->fontFaces === []) {
            return '';
        }

        /** @var FallbackFonts $fallbackFonts */
        $fallbackFonts = $this->getContainer()->get(FallbackFonts::class);
        $css = '';

        foreach ($this->fontFaces as $rules) {
            $family = $rules[0]->getFontFamily();
            $regular = [];
            $other = [];

            foreach ($rules as $rule) {
                $weight = $rule->getDescriptor('font-weight');

                if (FallbackFonts::isRegularStyle($weight, $rule->getDescriptor('font-style'))) {
                    $regular[] = $rule;
                } else {
                    $other[] = $rule;
                }
            }

            // The regular style counts as measured only on the file the browser uses: another file of the rule may be
            // another build of the font, so the table, when it has the family, comes before it.
            $fallbackFonts->learn(
                $family,
                fn(): ?FontMetrics => $this->measureFontFiles($this->browserFontFiles($regular)),
                fn(): ?FontMetrics => $this->measureFontFiles($this->otherFontFiles($regular, $other))
            );

            // One rule over each system font a device may have (FallbackFonts::fontFaces()).
            foreach ($fallbackFonts->fontFaces($family) as $fallbackFontFace) {
                $css .= $this->preprocessOptimizeCssDelivery($fallbackFontFace);
            }
        }

        $this->fontFaces = [];

        return $css;
    }

    /**
     * Measures the first of the font files that is on the site and can be read.
     *
     * @param list<string> $urls
     */
    private function measureFontFiles(array $urls): ?FontMetrics
    {
        $systemUri = $this->getContainer()->get(SystemUriResolverInterface::class);
        $paths = $this->getContainer()->get(PathsInterface::class);
        $classifier = $this->getContainer()->get(OriginClassifier::class);
        $baseUri = $systemUri->documentBaseUri();

        try {
            if ($this->getCssInfo()->hasUri()) {
                $baseUri = UriResolver::resolve($baseUri, $this->getCssInfo()->getUri());
            }
        } catch (PropertyNotFoundException) {
        }

        foreach ($urls as $url) {
            $uri = UriResolver::resolve($baseUri, Utils::uriFor($url));

            if (!$classifier->isInternal($uri)) {
                continue;
            }

            $path = UriConverter::uriToFilePath($uri, $paths, $systemUri);

            if ($path === '' || !is_file($path) || filesize($path) > self::MAX_FONT_FILE_SIZE) {
                continue;
            }

            $metrics = FontMetrics::fromFontData((string)file_get_contents($path));

            if ($metrics instanceof FontMetrics) {
                return $metrics;
            }
        }

        return null;
    }

    /**
     * The file of each rule that the browser uses: the first that src lists in a format current browsers support,
     * which is every format but EOT and SVG fonts. A WOFF2 file is only read with brotli (FontMetrics::fromFontData()).
     *
     * @param list<FontFaceAtRule> $rules
     * @return list<string>
     */
    private function browserFontFiles(array $rules): array
    {
        $urls = [];

        foreach ($rules as $rule) {
            foreach ($rule->getFileUrls() as $url) {
                if (!preg_match('#\.(?:eot|svgz?)$#i', Utils::uriFor($url)->getPath())) {
                    $urls[] = $url;

                    break;
                }
            }
        }

        return $urls;
    }

    /**
     * The files measured when the regular style's files the browser uses can't be, after the table: the regular
     * style's other files first, in the order src lists them, then a WOFF or TrueType file with the same name next to
     * a WOFF2 one, then the files of the other styles.
     *
     * The files in a rule aren't always the same font: on zmagazine (2026-11-10) the theme's Roboto-Regular-webfont
     * .woff2 is a current Roboto, its .woff and .ttf an older, wider build, and measuring the .woff first, as core
     * did, sized the fallback at 102.05% for a font that needs 100.49%. Where PHP has no brotli, the table's Roboto
     * (100.56%) is closer than the .woff.
     *
     * @param list<FontFaceAtRule> $regular
     * @param list<FontFaceAtRule> $other
     * @return list<string>
     */
    private function otherFontFiles(array $regular, array $other): array
    {
        $urls = [];

        foreach ([$regular, $other] as $rules) {
            foreach ($rules as $rule) {
                $listed = $rule->getFileUrls();
                $nextToWoff2 = [];

                foreach ($listed as $url) {
                    $path = Utils::uriFor($url)->getPath();

                    if (str_ends_with(strtolower($path), '.woff2')) {
                        $base = substr($url, 0, (int)strrpos($url, '.woff2'));
                        $nextToWoff2[] = $base . '.woff';
                        $nextToWoff2[] = $base . '.ttf';
                    }
                }

                $urls = array_merge($urls, $listed, $nextToWoff2);
            }
        }

        $urls = array_diff($urls, $this->browserFontFiles($regular));

        return array_values(array_unique($urls));
    }

    private function isPro(): bool
    {
        return $this->getContainer()->get(EditionInterface::class)->isPro();
    }

    private function preprocessOptimizeCssDelivery(FontFaceAtRule|KeyFrames $cssComponent): string
    {
        if ($this->params->isEnabled(Settings::OPTIMIZE_CSS_DELIVERY_ENABLE)) {
            $this->addToSecondaryCss($cssComponent);

            return '';
        }

        return $cssComponent->render();
    }
}
