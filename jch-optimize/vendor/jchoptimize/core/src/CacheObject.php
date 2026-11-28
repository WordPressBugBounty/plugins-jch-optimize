<?php

/**
 * JCH Optimize - Performs several front-end optimizations for fast downloads
 *
 * @package   jchoptimize/joomla-platform
 * @author    Samuel Marshall <samuel@jch-optimize.net>
 * @copyright Copyright (c) 2024 Samuel Marshall / JCH Optimize
 * @license   GNU/GPLv3, or later. See LICENSE file
 *
 * If LICENSE file missing, see <http://www.gnu.org/licenses/>.
 */

namespace JchOptimize\Core;

use _JchOptimizeVendor\V91\Psr\Http\Message\UriInterface;
use JchOptimize\Core\Css\Components\CssSelectorList;
use JchOptimize\Core\FeatureHelpers\FontStylesheet;
use JchOptimize\Core\FeatureHelpers\LcpImage;

use function array_merge;
use function get_object_vars;
use function is_array;
use function is_int;
use function is_string;
use function md5;
use function time;

class CacheObject
{
    private ?CacheObject $importedContents = null;

    private int $filemtime;

    private string $etag;

    private string $contents = '';

    private string $imports = '';

    private string $criticalCss = '';

    private string $dynamicCriticalCss = '';

    private string $potentialCriticalCssAtRules = '';

    private string $belowFoldFontsKeyFrame = '';

    /**
     * @var list<string|UriInterface> The images the CSS uses
     */
    private array $images = [];

    /**
     * @var list<FontStylesheet> Google Fonts stylesheets the CSS imports
     */
    private array $gFonts = [];

    /**
     * @var list<UriInterface> Origins of the files the CSS uses
     */
    private array $prefetches = [];

    /**
     * @var list<CssSelectorList> Selectors of rules with background images
     */
    private array $bgSelectors = [];

    /**
     * @var list<LcpImage> Background images to preload as the LCP image
     */
    private array $lcpImages = [];

    private string $criticalCssId = '';

    /**
     * @var array<UriInterface|string> Font files the critical CSS uses, for Optimize Fonts to preload
     */
    private array $fontPreloads = [];

    /**
     * @var list<string> The @font-face rules of deferred font files (Settings::DEFER_FONT_FILES), for the page to add
     *      after it loads
     */
    private array $deferredFontFaces = [];

    public function getEtag(): string
    {
        return $this->etag;
    }

    public function setFilemtime(?int $filemtime = null): CacheObject
    {
        $this->filemtime = $filemtime ?? time();

        return $this;
    }

    public function getFilemtime(): int
    {
        return $this->filemtime;
    }

    public function setImports(string $imports): static
    {
        $this->imports = $imports;

        return $this;
    }

    public function addImports(string $imports): static
    {
        $this->imports .= $imports;

        return $this;
    }

    /**
     * @param list<string|UriInterface> $images
     */
    public function setImages(array $images): static
    {
        $this->images = $images;

        return $this;
    }

    public function addImages(string|UriInterface $images): static
    {
        $this->images[] = $images;

        return $this;
    }

    /**
     * @param list<FontStylesheet> $gFonts
     */
    public function setGFonts(array $gFonts): static
    {
        $this->gFonts = $gFonts;

        return $this;
    }

    public function addGFonts(FontStylesheet $gFont): static
    {
        $this->gFonts[] = $gFont;

        return $this;
    }

    /**
     * @param list<UriInterface> $prefetches
     */
    public function setPrefetches(array $prefetches): static
    {
        $this->prefetches = $prefetches;

        return $this;
    }

    public function addPrefetches(UriInterface $prefetch): static
    {
        $this->prefetches[] = $prefetch;

        return $this;
    }

    /**
     * @param list<CssSelectorList> $bgSelectors
     */
    public function setBgSelectors(array $bgSelectors): static
    {
        $this->bgSelectors = $bgSelectors;

        return $this;
    }

    public function addBgSelectors(CssSelectorList $bgSelectors): static
    {
        $this->bgSelectors[] = $bgSelectors;

        return $this;
    }

    /**
     * @param list<LcpImage> $lcpImages
     */
    public function setLcpImages(array $lcpImages): static
    {
        $this->lcpImages = $lcpImages;

        return $this;
    }

    public function addLcpImages(LcpImage $lcpImage): static
    {
        $this->lcpImages[] = $lcpImage;

        return $this;
    }

    /**
     * @return list<FontStylesheet>
     */
    public function getGFonts(): array
    {
        return $this->gFonts;
    }

    /**
     * @return list<string|UriInterface>
     */
    public function getImages(): array
    {
        return $this->images;
    }

    /**
     * @return list<UriInterface>
     */
    public function getPrefetches(): array
    {
        return $this->prefetches;
    }

    /**
     * @return list<CssSelectorList>
     */
    public function getBgSelectors(): array
    {
        return $this->bgSelectors;
    }

    /**
     * @return list<LcpImage>
     */
    public function getLcpImages(): array
    {
        return $this->lcpImages;
    }

    public function merge(CacheObject $object): static
    {
        $this->internalMergeImportedContents($object);
        $this->contents .= $object->getContents();
        $this->imports .= $object->getImports();
        $this->criticalCss .= $object->getCriticalCss();
        $this->dynamicCriticalCss .= $object->getDynamicCriticalCss();
        $this->potentialCriticalCssAtRules .= $object->getPotentialCriticalCssAtRules();
        $this->belowFoldFontsKeyFrame .= $object->getBelowFoldFontsKeyFrame();
        $this->images = array_merge($this->images, $object->getImages());
        $this->gFonts = array_merge($this->gFonts, $object->getGFonts());
        $this->prefetches = array_merge($this->prefetches, $object->getPrefetches());
        $this->bgSelectors = array_merge($this->bgSelectors, $object->getBgSelectors());
        $this->lcpImages = array_merge($this->lcpImages, $object->getLcpImages());
        $this->fontPreloads = array_merge($this->fontPreloads, $object->getFontPreloads());
        $this->deferredFontFaces = array_merge($this->deferredFontFaces, $object->getDeferredFontFaces());

        return $this;
    }

    public function getContents(): string
    {
        return $this->contents;
    }

    public function setContents(string $contents): static
    {
        $this->contents = $contents;

        return $this;
    }

    public function appendContents(string $contents): static
    {
        $this->contents .= $contents;

        return $this;
    }

    public function prependContents(string $contents): static
    {
        $this->contents = $contents . $this->contents;

        return $this;
    }

    public function getImports(): string
    {
        return $this->imports;
    }

    public function calculateEtag(): CacheObject
    {
        $this->etag = md5($this->contents);

        return $this;
    }

    public function setCriticalCss(string $criticalCss): CacheObject
    {
        $this->criticalCss = $criticalCss;

        return $this;
    }

    public function setDynamicCriticalCss(string $dynamicCriticalCss): CacheObject
    {
        $this->dynamicCriticalCss = $dynamicCriticalCss;

        return $this;
    }

    public function appendCriticalCss(string $criticalCss): CacheObject
    {
        $this->criticalCss .= $criticalCss;

        return $this;
    }

    public function appendDynamicCriticalCss(string $dynamicCriticalCss): CacheObject
    {
        $this->dynamicCriticalCss .= $dynamicCriticalCss;

        return $this;
    }

    public function setPotentialCriticalCssAtRules(string $potentialCriticalCssAtRules): CacheObject
    {
        $this->potentialCriticalCssAtRules = $potentialCriticalCssAtRules;

        return $this;
    }

    public function getPotentialCriticalCssAtRules(): string
    {
        return $this->potentialCriticalCssAtRules;
    }

    public function getCriticalCss(): string
    {
        return $this->criticalCss;
    }

    public function getDynamicCriticalCss(): string
    {
        return $this->dynamicCriticalCss;
    }

    public function getBelowFoldFontsKeyFrame(): string
    {
        return $this->belowFoldFontsKeyFrame;
    }

    public function setBelowFoldFontsKeyFrame(string $belowFoldFontsKeyFrame): static
    {
        $this->belowFoldFontsKeyFrame = $belowFoldFontsKeyFrame;

        return $this;
    }

    public function prepareForCaching(): void
    {
        $this->calculateEtag();
        $this->setFilemtime();
    }

    /**
     * Fields that are a pure function of the combined input files' bytes: two logical
     * cache entries with identical `contents` will also have identical values for these,
     * so they're stored once alongside `contents` in the content-addressed bundle instead
     * of being duplicated in every per-key wrapper. LCP images, font preloads, deferred fonts and prefetches
     * also depend on settings, which only the per-key wrapper's key includes, so they stay there.
     */
    private const SHARED_FIELDS = [
        'images',
        'gFonts',
        'bgSelectors',
    ];

    /**
     * Return a cache representation with the potentially large, byte-derived payload
     * (contents plus the metadata that's purely a function of those bytes) separated
     * from per-invocation metadata.
     *
     * @param callable(string, array<string, mixed>): string $storeContent
     * @return array<array-key, mixed>
     */
    public function toCacheRepresentation(callable $storeContent): array
    {
        $metadata = get_object_vars($this);
        $sharedMeta = [];

        foreach (self::SHARED_FIELDS as $field) {
            $sharedMeta[$field] = $metadata[$field];
            unset($metadata[$field]);
        }

        unset($metadata['contents'], $metadata['etag'], $metadata['importedContents']);

        $metadata['contentId'] = $storeContent($this->contents, $sharedMeta);

        if ($this->importedContents instanceof self) {
            $metadata['importedContents'] = $this->importedContents->toCacheRepresentation($storeContent);
        }

        return $metadata;
    }

    /**
     * Rebuild a cache object from its separated content and metadata representation. Values of the wrong type,
     * such as those a cache written by an earlier version holds, are left out.
     *
     * @param array<array-key, mixed> $representation
     * @param callable(string): array<array-key, mixed> $getContent
     */
    public static function fromCacheRepresentation(array $representation, callable $getContent): self
    {
        $object = new self();
        $contentId = $representation['contentId'] ?? '';
        $bundle = $getContent(is_string($contentId) ? $contentId : '');
        $object->contents = self::stringOf($bundle['contents'] ?? '');
        $object->etag = md5($object->contents);
        $filemtime = $representation['filemtime'] ?? null;
        $object->filemtime = is_int($filemtime) ? $filemtime : time();

        $object->images = self::urisOrStrings($bundle['images'] ?? []);
        $object->gFonts = self::instancesOf($bundle['gFonts'] ?? [], FontStylesheet::class);
        $object->bgSelectors = self::instancesOf($bundle['bgSelectors'] ?? [], CssSelectorList::class);

        $object->prefetches = self::instancesOf($representation['prefetches'] ?? [], UriInterface::class);
        $object->lcpImages = self::instancesOf($representation['lcpImages'] ?? [], LcpImage::class);
        $object->fontPreloads = self::urisOrStrings($representation['fontPreloads'] ?? []);
        $object->deferredFontFaces = self::strings($representation['deferredFontFaces'] ?? []);
        $object->imports = self::stringOf($representation['imports'] ?? '');
        $object->criticalCss = self::stringOf($representation['criticalCss'] ?? '');
        $object->dynamicCriticalCss = self::stringOf($representation['dynamicCriticalCss'] ?? '');
        $object->potentialCriticalCssAtRules = self::stringOf($representation['potentialCriticalCssAtRules'] ?? '');
        $object->belowFoldFontsKeyFrame = self::stringOf($representation['belowFoldFontsKeyFrame'] ?? '');
        $object->criticalCssId = self::stringOf($representation['criticalCssId'] ?? '');

        $importedContents = $representation['importedContents'] ?? null;

        if (is_array($importedContents)) {
            $object->importedContents = self::fromCacheRepresentation($importedContents, $getContent);
        }

        return $object;
    }

    private static function stringOf(mixed $value): string
    {
        return is_string($value) ? $value : '';
    }

    /**
     * @return list<string>
     */
    private static function strings(mixed $values): array
    {
        $result = [];

        foreach (is_array($values) ? $values : [] as $value) {
            if (is_string($value)) {
                $result[] = $value;
            }
        }

        return $result;
    }

    /**
     * @return list<string|UriInterface>
     */
    private static function urisOrStrings(mixed $values): array
    {
        $result = [];

        foreach (is_array($values) ? $values : [] as $value) {
            if (is_string($value) || $value instanceof UriInterface) {
                $result[] = $value;
            }
        }

        return $result;
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $class
     *
     * @return list<T>
     */
    private static function instancesOf(mixed $values, string $class): array
    {
        $result = [];

        foreach (is_array($values) ? $values : [] as $value) {
            if ($value instanceof $class) {
                $result[] = $value;
            }
        }

        return $result;
    }

    public function setCriticalCssId(string $id): static
    {
        $this->criticalCssId = $id;

        return $this;
    }

    public function getCriticalCssId(): string
    {
        return $this->criticalCssId;
    }

    /**
     * @return array<UriInterface|string>
     */
    public function getFontPreloads(): array
    {
        return $this->fontPreloads;
    }

    public function addFontPreload(UriInterface|string $uri): static
    {
        $this->fontPreloads[] = $uri;

        return $this;
    }

    /**
     * @return list<string>
     */
    public function getDeferredFontFaces(): array
    {
        return $this->deferredFontFaces;
    }

    public function addDeferredFontFace(string $fontFace): static
    {
        $this->deferredFontFaces[] = $fontFace;

        return $this;
    }

    public function setImportedContents(CacheObject $importedContents): CacheObject
    {
        $this->importedContents = $importedContents;

        return $this;
    }

    /**
     * Adds the contents of one more @import after those of the file's earlier ones, in the order they are imported.
     * Setting them instead kept only the file's last @import: a theme stylesheet that imports Lora and then Cormorant
     * Garamond lost Lora's @font-face rules from its combined file. The request that combined the file still had them
     * in its critical CSS, which processing the imported file added as it went, but every request served from the
     * cache had neither the rules nor their preloads (havenofhope, run f9256a05).
     */
    public function addImportedContents(CacheObject $importedContents): static
    {
        if ($this->importedContents instanceof self) {
            $this->importedContents->merge($importedContents);
        } else {
            $this->importedContents = $importedContents;
        }

        return $this;
    }

    public function getMergedImportedContents(): CacheObject
    {
        if ($this->importedContents instanceof CacheObject) {
            $mergedImportObj = $this->importedContents->getMergedImportedContents();
            $mergedImportObj->merge($this);
            $mergedImportObj->importedContents = null;

            return $mergedImportObj;
        }

        return $this;
    }

    private function internalMergeImportedContents(CacheObject $object): void
    {
        if ($object->importedContents instanceof self) {
            if ($this->importedContents instanceof self) {
                $this->importedContents->merge($object->importedContents);
            } elseif ($this->importedContents === null) {
                $this->importedContents = $object->importedContents;
            }
        }
    }
}
