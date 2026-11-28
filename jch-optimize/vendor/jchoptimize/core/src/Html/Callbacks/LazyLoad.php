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

namespace JchOptimize\Core\Html\Callbacks;

use _JchOptimizeVendor\V91\Joomla\DI\Container;
use _JchOptimizeVendor\V91\Psr\Http\Message\UriInterface;
use Exception;
use JchOptimize\Core\CacheObject;
use JchOptimize\Core\Combiner;
use JchOptimize\Core\Css\Components\CssUrl;
use JchOptimize\Core\Css\Parser as CssParser;
use JchOptimize\Core\Exception\InvalidArgumentException;
use JchOptimize\Core\FeatureHelpers\AvifWebp;
use JchOptimize\Core\FeatureHelpers\DataSrcImages;
use JchOptimize\Core\FeatureHelpers\LazyLoadExtended;
use JchOptimize\Core\FeatureHelpers\LCPImages;
use JchOptimize\Core\FeatureHelpers\ResponsiveImages;
use JchOptimize\Core\FeatureHelpers\YouTubeFacade;
use JchOptimize\Core\FileInfo;
use JchOptimize\Core\Helper;
use JchOptimize\Core\Html\Elements\Audio;
use JchOptimize\Core\Html\Elements\Iframe;
use JchOptimize\Core\Html\Elements\Img;
use JchOptimize\Core\Html\Elements\Input;
use JchOptimize\Core\Html\Elements\Picture;
use JchOptimize\Core\Html\Elements\Source;
use JchOptimize\Core\Html\Elements\Style;
use JchOptimize\Core\Html\Elements\Video;
use JchOptimize\Core\Html\HtmlElementInterface;
use JchOptimize\Core\Build\EditionInterface;
use JchOptimize\Core\PageCache\CurrentPageResolver;
use JchOptimize\Core\Settings\Settings;
use JchOptimize\Core\Settings\SettingsRegistry;
use JchOptimize\Core\Uri\Utils;

use function array_merge;
use function defined;
use function implode;
use function in_array;
use function preg_match;
use function trim;

defined('_JCH_EXEC') or die('Restricted access');

class LazyLoad extends AbstractCallback
{
    /**
     * @var array{url: list<string>, class: list<string>} The images, folders and classes not lazy-loaded
     */
    protected array $excludes = ['url' => [], 'class' => []];

    /**
     * @var array{url: list<string>, class: list<string>} The images, folders and classes lazy-loaded above the fold
     */
    protected array $includes = ['url' => [], 'class' => []];

    /**
     * @var string above_fold or below_fold
     */
    protected string $section = 'below_fold';

    protected bool $lazyLoad = false;

    /**
     * @var list<string> The classes added to elements whose background images were moved to a style element
     */
    protected array $classes = [];
    /**
     * @var int Width of <img> element inside <picture>
     */
    public int $width = 1;
    /**
     * @var int Height of <img> element inside <picture>
     */
    public int $height = 1;

    protected ?HtmlElementInterface $preElement = null;

    /**
     * The element as it was sent, given back when an element matched only for its data-src doesn't change
     */
    private string $sent = '';

    public function __construct(
        Container $container,
        SettingsRegistry $params,
        private EditionInterface $edition
    )
    {
        parent::__construct($container, $params);

        $this->getLazyLoadExcludes();
    }

    protected function getLazyLoadExcludes(): void
    {
        $aExcludesFiles = $this->params->getStringList(Settings::EXCLUDE_LAZY_LOAD);
        $aExcludesFolders = $this->params->getStringList(Settings::EXCLUDE_LAZY_LOAD_FOLDERS);
        $aExcludesUrl = array_merge(['data:image'], $aExcludesFiles, $aExcludesFolders);

        $aExcludeClass = $this->params->getStringList(Settings::EXCLUDE_LAZY_LOAD_CLASS);

        $this->excludes = ['url' => $aExcludesUrl, 'class' => $aExcludeClass];

        $includesFiles = $this->params->getStringList(Settings::INCLUDE_LAZY_LOAD);
        $includesFolders = $this->params->getStringList(Settings::INCLUDE_LAZY_LOAD_FOLDERS);
        $includesUrl = array_merge($includesFiles, $includesFolders);

        $includesClass = $this->params->getStringList(Settings::INCLUDE_LAZY_LOAD_CLASS);

        $this->includes = ['url' => $includesUrl, 'class' => $includesClass];
    }

    public function processMatches(array $matches): string
    {
        $this->sent = $matches[0];

        return parent::processMatches($matches);
    }

    protected function internalProcessMatches(HtmlElementInterface $element): string
    {
        $this->preElement = null;

        if ($this->edition->isPro() && $element->hasAttribute('data-src')) {
            /** @see DataSrcImages::convert() */
            $changed = $this->getContainer()->get(DataSrcImages::class)->convert($element, $this->section);

            if ($this->cameForItsDataSrc($element)) {
                return $changed ? $element->render() : $this->sent;
            }
        }

        if ($this->edition->isPro() && $this->params->isEnabled(Settings::LOAD_RESPONSIVE_IMAGES)) {
            $this->loadResponsiveImages($element);
        }

        if ($this->edition->isPro() && $this->params->isEnabled(Settings::LOAD_AVIF_WEBP_IMAGES)) {
            $this->loadAvifWebpImages($element);
        }

        if (
            $this->edition->isPro()
            && $this->section == 'above_fold'
            && $this->params->isEnabled(Settings::LCP_IMAGES_ENABLE)
        ) {
            if ($this->lcpImageProcessed($element)) {
                return $this->preElement?->render() . $element->render();
            }
        }

        //LCP Images in style attributes are also processed here
        if ($this->elementExcluded($element)) {
            return $this->preElement?->render() . $element->render();
        }

        if ($this->lazyLoad || $this->params->isEnabled(Settings::HTTP2_PUSH_ENABLE)) {
            $element = $this->lazyLoadElement($element);
        }

        return $this->preElement?->render() . $element->render();
    }

    /**
     * @param bool $isChild Whether the element is in a picture element, which is lazy-loaded already
     */
    private function lazyLoadElement(HtmlElementInterface $element, bool $isChild = false): HtmlElementInterface
    {
        if (
            $this->lazyLoad
            && ($this->section == 'below_fold') || $this->elementIncluded($element)
        ) {
            if ($element instanceof Img) {
                $element->loading('lazy');
            }

            if ($element instanceof Iframe) {
                $this->emptyIfItFramesThePage($element);
                $this->lazyLoadIframe($element);
            }

            if ($this->edition->isPro() && ($element instanceof Audio || $element instanceof Video)) {
                /** @see LazyLoadExtended::lazyLoadAudioVideo() */
                $this->getContainer()->get(LazyLoadExtended::class)->lazyLoadAudioVideo($element);
            }

            if ($element instanceof Picture && $element->hasChildren()) {
                $this->lazyLoadChildren($element);
            }

            if ($isChild) {
                return $element;
            }

            if ($this->edition->isPro() && $this->params->isEnabled(Settings::LAZYLOAD_BGIMAGES)) {
                /** @see LazyLoadExtended::lazyLoadBgImages() */
                $this->getContainer()->get(LazyLoadExtended::class)->lazyLoadBgImages($element);
            }
        } elseif ($this->section == 'above_fold') {
            if (
                $this->edition->isPro()
                && $element instanceof iFrame
                && $this->params->isEnabled(Settings::USE_YOUTUBE_FACADE)
            ) {
                $facade = $this->getContainer()->get(YouTubeFacade::class)
                    /** @see YouTubeFacade::convert() */
                    ->convert($element);
                if ($facade !== $element) {
                    $element = $facade;
                }
            }

            if ($element instanceof Picture && $element->hasChildren()) {
                $this->lazyLoadChildren($element);
            }

            //If lazy-load enabled, remove loading="lazy" attributes from above the fold
            if ($this->lazyLoad && $element instanceof Img) {
                //Remove any lazy loading
                if ($element->hasAttribute('loading')) {
                    $element->loading('eager');
                }
            }
        }

        return $element;
    }

    /**
     * A lazy-loaded iframe that holds the page it is on is given no page (about:blank). A page inside itself is
     * never meant, and the browser refuses to nest it a second time: it is a placeholder that a script gives an
     * address later, as a video popup does when it opens. Until then every visit loads the whole page again in
     * it, scripts and all. On finesse (2026-11-18) two such iframes far below the fold had src="/", and lazy
     * loading alone didn't keep PageSpeed's Chrome from loading them.
     *
     * Only the page itself (CurrentPageResolver::isCurrentPage()): another page of the site in an iframe can be
     * meant. An empty src already shows about:blank, a srcdoc is shown in place of the src, and an iframe excluded
     * from lazy loading never comes here, which is how a site keeps one as it is.
     */
    private function emptyIfItFramesThePage(Iframe $element): void
    {
        // As written: the element gives a URI only for values it takes for one, and "#" or "?id=5" aren't.
        $src = trim($element->attributeString('src'));

        if ($src === '' || $element->hasAttribute('srcdoc')) {
            return;
        }

        if ($this->getContainer()->get(CurrentPageResolver::class)->isCurrentPage(Utils::uriFor($src))) {
            $element->src('about:blank');
        }
    }

    /**
     * With Lazy Load iframes on (Pro), lazysizes loads the iframe (LazyLoadExtended::lazyLoadIframe()); an iframe
     * lazy-loaded otherwise (included above the fold) is left to the browser's loading="lazy".
     */
    private function lazyLoadIframe(Iframe $element): void
    {
        if ($this->edition->isPro() && $this->params->isEnabled(Settings::LAZYLOAD_IFRAME)) {
            /** @see LazyLoadExtended::lazyLoadIframe() */
            $this->getContainer()->get(LazyLoadExtended::class)->lazyLoadIframe($element);

            return;
        }

        $element->loading('lazy');
    }

    protected function lazyLoadChildren(HtmlElementInterface $element): void
    {
        //Process and add content of element if not self-closing
        foreach ($element->getChildren() as $index => $child) {
            if ($child instanceof Img) {
                $element->replaceChild($index, $this->lazyLoadElement($child, true));
            }
        }
    }

    /**
     * @param string $section above_fold or below_fold
     * @param bool $lazyLoad Whether Lazy Load Images is on
     */
    public function setLazyLoadArgs(string $section, bool $lazyLoad): void
    {
        $this->section = $section;
        $this->lazyLoad = $lazyLoad;
    }

    private function filter(HtmlElementInterface $element, string $filterMethod): bool
    {
        if ($filterMethod == 'exclude') {
            $filter = $this->excludes;
        } else {
            $filter = $this->includes;
        }

        //Exclude based on class
        if ($element->hasAttribute('class') || $element->hasAttribute('id')) {
            if ($this->filterByIdOrClass($element, $filter)) {
                //Remove any lazy loading from excluded images
                if ($filterMethod == 'exclude' && $element->hasAttribute('loading')) {
                    $element->attribute('loading', 'eager');
                }

                return true;
            }
        }

        //If a src attribute is found
        if ($element->hasAttribute('src')) {
            //Abort if this file is excluded
            if (Helper::findExcludes($filter['url'], $element->attributeString('src'))) {
                //Remove any lazy loading from excluded images
                if ($filterMethod == 'exclude' && $element->hasAttribute('loading')) {
                    $element->attribute('loading', 'eager');
                }

                return true;
            }
        }

        //If poster attribute was found we can also exclude using poster value
        if ($this->edition->isPro() && $element instanceof Video && $element->hasAttribute('poster')) {
            if (Helper::findExcludes($filter['url'], $element->attributeString('poster'))) {
                return true;
            }
        }

        if ($this->edition->isPro() && $element->hasAttribute('style')) {
            if (
                preg_match(
                    '#' . CssParser::cssUrlToken() . '#i',
                    $element->attributeString('style'),
                    $match
                )
            ) {
                try {
                    $cssUrl = CssUrl::load($match[0]);
                } catch (InvalidArgumentException) {
                    return false;
                }

                $imageUri = $cssUrl->getUri();
                if ($imageUri instanceof UriInterface) {
                    //We check first for LCP images
                    if (
                        $this->section == 'above_fold'
                        && $this->params->isEnabled(Settings::LCP_IMAGES_ENABLE)
                    ) {
                        $lcpImageObj = $this->getContainer()->get(LCPImages::class);

                        if ($lcpImageObj->preloadLcpImagePerViewPort($imageUri)) {
                            return true;
                        }
                    }
                }

                if (Helper::findExcludes($filter['url'], (string)$imageUri)) {
                    return true;
                }
            }
        }

        if ($element->hasChildren()) {
            foreach ($element->getChildren() as $child) {
                if ($child instanceof HtmlElementInterface && $this->filter($child, $filterMethod)) {
                    return true;
                }
            }
        }

        return false;
    }

    private function elementExcluded(HtmlElementInterface $element): bool
    {
        return $this->filter($element, 'exclude');
    }

    private function elementIncluded(HtmlElementInterface $element): bool
    {
        return $this->filter($element, 'include');
    }

    private function loadAvifWebpImages(HtmlElementInterface $element): void
    {
        if ($element->hasChildren()) {
            foreach ($element->getChildren() as $child) {
                if ($child instanceof HtmlElementInterface) {
                    $this->loadAvifWebpImages($child);
                }
            }
        }

        /** @see AvifWebp::convert() */
        $this->getContainer()->get(AvifWebp::class)->convert($element);
    }

    private function loadResponsiveImages(HtmlElementInterface $element): void
    {
        // A <picture> with <source>s chooses its file itself, by type and media: where a source matches, the browser
        // never reads the <img>'s srcset, so the <img> is left as it is.
        if ($element instanceof Picture && $this->hasSources($element)) {
            return;
        }

        if ($element->hasChildren()) {
            foreach ($element->getChildren() as $child) {
                if ($child instanceof HtmlElementInterface) {
                    $this->loadResponsiveImages($child);
                }
            }
        } elseif (
            $element->hasAttribute('style')
            && $this->section == 'above_fold'
            && preg_match_all('#' . CssParser::cssUrlToken() . '#', $element->attributeString('style'), $matches)
        ) {
            $class = 'jch-' . md5((string)$element);

            $inline = $element->attributeString('style');
            $bgUrls = [];

            foreach ($matches[0] as $url) {
                $bgUrls[] = $url;
                $inline = str_replace($url, '', $inline);
            }

            $bgUrlStr = implode(',', $bgUrls);
            $inline = (string)preg_replace('#background(?:-image)?:[\s,]*+(;|$)#i', '', $inline);

            if (!in_array($class, $this->classes)) {
                $style = new Style($this->getContainer());
                $style->addChild(".{$class}{background-image: {$bgUrlStr} !important;}");
                $fileInfo = new FileInfo($style);
                $fileInfo->setAboveFold(true);
                /** @see Combiner::combineFiles() */
                $cacheObject = $this->getContainer()->get(Combiner::class)->combineFiles([$fileInfo]);

                foreach ($cacheObject->getLcpImages() as $lcpImage) {
                    /** @see LCPImages::processCssLcpImage() */
                    $this->getContainer()->get(LCPImages::class)->processCssLcpImage($lcpImage);
                }

                $style->replaceChild(0, $cacheObject->getContents());
                $this->preElement = $style;
                $this->classes[] = $class;
            }

            $element->class($class);

            if ($inline) {
                $element->style($inline);
            } else {
                $element->remove('style');
            }

            return;
        }

        $this->getContainer()->get(ResponsiveImages::class)->convert($element);
    }

    private function hasSources(Picture $picture): bool
    {
        foreach ($picture->getChildren() as $child) {
            if ($child instanceof Source) {
                return true;
            }
        }

        return false;
    }

    /**
     * Whether the element was matched only for its data-src (HtmlProcessor::setupLazyLoadCriteria()), not by a pattern
     * of its own: its script loads it, so nothing else here is done to it. The other patterns take a background in a
     * style attribute, a whole video, audio or picture element, and an image input; an <img> or <iframe> with a data-src
     * none of them takes.
     */
    private function cameForItsDataSrc(HtmlElementInterface $element): bool
    {
        if (
            $element->hasAttribute('style')
            && preg_match('#' . CssParser::cssUrlToken() . '#i', $element->attributeString('style'))
        ) {
            return false;
        }

        if (
            ($element instanceof Video || $element instanceof Audio || $element instanceof Picture)
            && $element->hasChildren()
        ) {
            return false;
        }

        return !($element instanceof Input && $element->attributeString('type') === 'image');
    }

    private function lcpImageProcessed(HtmlElementInterface $element): bool
    {
        return $this->getContainer()->get(LCPImages::class)
            /** @see LCPImages::process() */
            ->process($element);
    }

    /**
     * @param array{url: list<string>, class: list<string>} $filter
     */
    private function filterByIdOrClass(HtmlElementInterface $element, array $filter): bool
    {
        if (is_array($class = $element->getClass())) {
            $classString = implode(' ', $class);

            if (Helper::findExcludes($filter['class'], $classString)) {
                return true;
            }
        }

        if (is_string($id = $element->getId())) {
            if (Helper::findExcludes($filter['class'], $id)) {
                return true;
            }
        }

        return false;
    }
}
