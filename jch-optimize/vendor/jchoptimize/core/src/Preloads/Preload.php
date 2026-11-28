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

namespace JchOptimize\Core\Preloads;

use _JchOptimizeVendor\V91\Psr\Http\Message\UriInterface;
use JchOptimize\Core\Html\HtmlElementBuilder;
use Psr\Http\Message\UriInterface as GlobalUriInterface;

class Preload
{
    private ?string $crossorigin = null;

    private ?string $fetchpriority = null;

    private ?string $imagesizes = null;

    private ?string $imagesrcset = null;

    private ?string $media = null;

    private ?string $type = null;

    private ?string $class = null;

    private ?string $onload = null;

    /**
     * @param array<string, string> $attributes Attributes of the link besides href and as, such as media
     */
    public function __construct(
        private UriInterface|GlobalUriInterface $href,
        private string $as,
        array $attributes = []
    ) {
        $this->assignAttributes($attributes);
        $this->setCrossoriginForFonts();
    }

    /**
     * @param array<string, string> $attributes
     */
    private function assignAttributes(array $attributes): void
    {
        if (isset($attributes['fetchpriority']) && $attributes['fetchpriority'] !== 'auto') {
            $this->fetchpriority = $attributes['fetchpriority'];
        }

        $this->crossorigin = $attributes['crossorigin'] ?? null;
        $this->imagesizes = $attributes['imagesizes'] ?? null;
        $this->imagesrcset = $attributes['imagesrcset'] ?? null;
        $this->media = $attributes['media'] ?? null;
        $this->type = $attributes['type'] ?? null;
        $this->class = $attributes['class'] ?? null;
        $this->onload = $attributes['onload'] ?? null;
    }

    public function getHref(): UriInterface|GlobalUriInterface
    {
        return $this->href;
    }

    public function getAs(): ?string
    {
        return $this->as;
    }

    public function getFetchPriority(): ?string
    {
        return $this->fetchpriority;
    }

    public function supportsLinkHeaders(): bool
    {
        return $this->imagesizes === null
            && $this->imagesrcset === null
            && $this->media === null;
    }

    private function setCrossoriginForFonts(): void
    {
        if ($this->as == 'font' && $this->crossorigin === null) {
            $this->crossorigin = 'anonymous';
        }
    }

    public function printLinkHeader(): string
    {
        $url = (string)$this->href;
        $type = $this->type !== null ? "; type={$this->type}" : '';
        $fetchpriority = !empty($this->fetchpriority) ? "; fetchpriority={$this->fetchpriority}" : '';
        $crossorigin = $this->crossorigin == 'anonymous' ? '; crossorigin' :
            ($this->crossorigin == 'use-credentials' ? '; crossorigin=use-credentials' : '');

        return "<{$url}>; rel=preload; as={$this->as}{$type}{$fetchpriority}{$crossorigin}";
    }

    public function renderPreloadLink(): string
    {
        $link = HtmlElementBuilder::link()->rel('preload')->attributes([
            'href' => $this->href,
            'as' => $this->as,
        ]);

        $attributes = array_filter([
            'imagesrcset' => $this->imagesrcset,
            'imagesizes' => $this->imagesizes,
            'media' => $this->media,
            'type' => $this->type,
            'fetchpriority' => $this->fetchpriority,
            'crossorigin' => $this->crossorigin,
            'class' => $this->class,
            'onload' => $this->onload,
        ]);

        foreach ($attributes as $method => $value) {
            $link->$method($value);
        }

        return $link->render() . $this->renderNoscriptStylesheet();
    }

    /**
     * A stylesheet that its onload handler applies is linked again in <noscript>, for browsers without JavaScript.
     */
    private function renderNoscriptStylesheet(): string
    {
        if (!$this->isExternalFontCss()) {
            return '';
        }

        $link = HtmlElementBuilder::link()->rel('stylesheet')->href($this->href);

        if (!empty($this->media)) {
            $link->media($this->media);
        }

        return '<noscript>' . $link->render() . '</noscript>';
    }

    public function getPriorityTier(): int
    {
        $as = $this->getAs();

        // Tier 0 — Direct font files (woff2 only)
        if ($as === 'font') {
            return 0;
        }

        // Tier 1 — Local critical CSS
        if ($as === 'style' && !$this->isExternalFontCss()) {
            return 1;
        }

        // Tier 2 — LCP image
        if ($as === 'image' && $this->getFetchPriority() === 'high') {
            return 2;
        }

        // Tier 3 — Other images
        if ($as === 'image') {
            return 3;
        }

        // Tier 4 — Fonts CSS
        if ($this->isExternalFontCss()) {
            return 4;
        }

        // Tier 5 — Scripts
        if ($as === 'script') {
            return 5;
        }

        return 6;
    }

    private function isExternalFontCss(): bool
    {
        return $this->as === 'style' && $this->onload !== null;
    }
}
