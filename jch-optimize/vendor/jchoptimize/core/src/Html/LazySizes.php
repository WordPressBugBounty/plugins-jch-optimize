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

use _JchOptimizeVendor\V91\Laminas\EventManager\Event;
use JchOptimize\Core\Build\EditionInterface;
use JchOptimize\Core\Build\VersionInterface;
use JchOptimize\Core\FileInfo;
use JchOptimize\Core\Html\Elements\Img;
use JchOptimize\Core\Html\Elements\Source;
use JchOptimize\Core\Platform\PathsInterface;
use JchOptimize\Core\Settings\Settings;
use JchOptimize\Core\Settings\SettingsRegistry;

use function base64_encode;
use function defined;
use function preg_match;
use function trim;

defined('_JCH_EXEC') or die('Restricted access');

/**
 * Images below the fold are lazy-loaded by lazysizes, in both editions: their files move to data-src and
 * data-srcset, and lazysizes gives them back when the image is near the screen. The browser's loading="lazy"
 * fetches an image at once that is within its own distance of the screen, 1,250 px or more, decided at the first
 * layout, before the first paint: on seenearme (2026-12-02) the home page's company cards, a 210 KB screenshot and
 * the category images (about 570 KB) finished before the paint in two of five PageSpeed runs, which counted them in
 * the LCP (4.2 s against 2.3 s). With core's lazysizes settings (loadMode 1) an image is loaded once the visitor
 * scrolls to within about 370 px of it.
 *
 * Iframes, video, audio and backgrounds are lazy-loaded with lazysizes by Pro's settings (LazyLoadExtended).
 */
class LazySizes
{
    /**
     * Whether an image on this page is lazy-loaded by lazysizes
     */
    private bool $used = false;

    public function __construct(
        private SettingsRegistry $params,
        private EditionInterface $edition,
        private CacheManager $cacheManager,
        private PathsInterface $pathsUtils,
        private VersionInterface $version
    ) {
    }

    /**
     * The image's src and srcset move to data-src and data-srcset, and its src becomes a placeholder of its size, so
     * the space it takes stays reserved. An image a script of the site lazy-loads already (a data-src or data-srcset
     * of its own) is left to it, with loading="lazy". Without JavaScript the placeholder stays, as a lazy-loaded
     * iframe stays empty.
     *
     * @return bool Whether lazysizes loads the image
     */
    public function lazyLoadImage(Img $element): bool
    {
        $src = trim($element->attributeString('src'));
        $srcset = trim($element->attributeString('srcset'));

        if (
            ($src === '' && $srcset === '')
            || $element->hasAttribute('data-src')
            || $element->hasAttribute('data-srcset')
        ) {
            $element->loading('lazy');

            return false;
        }

        if ($src !== '') {
            $element->data('src', $src);
        }

        if ($srcset !== '') {
            $element->data('srcset', $srcset);
            $element->remove('srcset');
        }

        $element->src(self::placeholder($element));
        $element->remove('loading');
        $element->class('jch-lazyload');
        $this->used = true;

        return true;
    }

    /**
     * A source of a lazy-loaded image's picture: the browser would load its srcset whatever the image's src is.
     * lazysizes gives it back with the image's.
     */
    public function lazyLoadSource(Source $element): void
    {
        $srcset = trim($element->attributeString('srcset'));

        if ($srcset === '' || $element->hasAttribute('data-srcset')) {
            return;
        }

        $element->data('srcset', $srcset);
        $element->remove('srcset');
    }

    /**
     * An empty SVG of the image's width and height, when they are known, which gives the image their aspect ratio
     * until it loads
     */
    private static function placeholder(Img $element): string
    {
        return self::svgPlaceholder(self::dimension($element, 'width'), self::dimension($element, 'height'));
    }

    public static function svgPlaceholder(string $width, string $height): string
    {
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" width="' . $width . '" height="' . $height . '"></svg>';

        return 'data:image/svg+xml;base64,' . base64_encode($svg);
    }

    private static function dimension(Img $element, string $name): string
    {
        foreach ([$name, 'data-' . $name] as $attribute) {
            $value = trim($element->attributeString($attribute));

            if (preg_match('#^[1-9][0-9]*$#', $value) === 1) {
                return $value;
            }
        }

        return '1';
    }

    /**
     * Adds lazysizes to the page when an image is lazy-loaded with it, or Pro's iframes, video and audio, or
     * backgrounds are. Pro adds the plugin its lazy-loaded backgrounds, video and audio need, and the script that
     * marks the elements its CSS backgrounds are on.
     *
     * @param Event<object|string|null, array<array-key, mixed>> $event
     */
    public function loadAssets(Event $event): void
    {
        $htmlManager = $event->getTarget();

        if (!$this->isNeeded() || !$htmlManager instanceof HtmlManager) {
            return;
        }

        $cacheObj = $this->cacheManager->getCombinedFiles($this->assets(), $cacheId, 'js');
        $uri = $htmlManager->buildUrl($cacheId, 'js', $cacheObj);
        $htmlManager->appendChildToHTML($htmlManager->getNewJsLink((string)$uri, false, true)->render(), 'body');
    }

    private function isNeeded(): bool
    {
        if (!$this->params->isEnabled(Settings::LAZYLOAD_ENABLE)) {
            return false;
        }

        return $this->used
            || (
                $this->edition->isPro()
                && ($this->params->isEnabled(Settings::LAZYLOAD_BGIMAGES)
                    || $this->params->isEnabled(Settings::LAZYLOAD_AUDIOVIDEO)
                    || $this->params->isEnabled(Settings::LAZYLOAD_IFRAME))
            );
    }

    /**
     * The scripts combined into the one lazysizes file, in the media folder, in their order: the configuration first
     *
     * @return non-empty-list<string>
     */
    public function scripts(): array
    {
        $files = ['/lazysizes-config/ls.loader.js'];

        if ($this->edition->isPro()) {
            $files[] = '/lazysizes/plugins/unveilhooks/ls.unveilhooks.min.js';
        }

        $files[] = '/lazysizes/lazysizes.min.js';

        if ($this->edition->isPro() && $this->params->isEnabled(Settings::LAZYLOAD_BGIMAGES)) {
            $files[] = '/js/core/bg-images.lazysizes.js';
        }

        return $files;
    }

    /**
     * @return list<FileInfo>
     */
    private function assets(): array
    {
        $assets = [];

        foreach ($this->scripts() as $file) {
            $assets[] = new FileInfo(
                HtmlElementBuilder::script()->src(
                    $this->pathsUtils->mediaUrl() . $file . '?' . $this->version->getRelease()
                )
            );
        }

        return $assets;
    }
}
