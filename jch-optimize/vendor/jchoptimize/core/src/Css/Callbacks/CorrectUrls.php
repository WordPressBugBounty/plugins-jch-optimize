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

use _JchOptimizeVendor\V91\GuzzleHttp\Psr7\Uri;
use _JchOptimizeVendor\V91\GuzzleHttp\Psr7\UriResolver;
use _JchOptimizeVendor\V91\Joomla\DI\Container;
use _JchOptimizeVendor\V91\Psr\Http\Message\UriInterface;
use JchOptimize\Core\Cdn\Cdn;
use JchOptimize\Core\Css\Components\CssRule;
use JchOptimize\Core\Css\Components\CssUrl;
use JchOptimize\Core\Css\CssComponents;
use JchOptimize\Core\Css\ModifyCssUrlsProcessor;
use JchOptimize\Core\Css\ModifyCssUrlsTrait;
use JchOptimize\Core\FeatureHelpers\AvifWebp;
use JchOptimize\Core\FeatureHelpers\LazyLoadExtended;
use JchOptimize\Core\FeatureHelpers\LCPImages;
use JchOptimize\Core\FeatureHelpers\ResponsiveImages;
use JchOptimize\Core\Platform\UtilityInterface;
use JchOptimize\Core\Build\EditionInterface;
use JchOptimize\Core\Preloads\Http2Preload;
use JchOptimize\Core\Settings\Settings;
use JchOptimize\Core\Settings\SettingsRegistry;
use JchOptimize\Core\SystemUri\SystemUri;
use JchOptimize\Core\Uri\OriginClassifier;

use function defined;
use function in_array;
use function str_contains;


defined('_JCH_EXEC') or die('Restricted access');

class CorrectUrls extends AbstractCallback implements ModifyCssUrlsProcessor
{
    use ModifyCssUrlsTrait;

    private string $context = 'css-rule';

    private bool $handlingCriticalCss = false;

    public function __construct(
        Container $container,
        SettingsRegistry $params,
        private Cdn $cdn,
        private Http2Preload $http2Preload,
        private UtilityInterface $utility,
        private EditionInterface $edition
    ) {
        parent::__construct($container, $params);
    }

    public function setHandlingCriticalCss(bool $handlingCriticalCss): CorrectUrls
    {
        $this->handlingCriticalCss = $handlingCriticalCss;

        return $this;
    }

    public function setContext(string $context): CorrectUrls
    {
        $this->context = $context;

        return $this;
    }

    protected function internalProcessMatches(CssComponents $cssComponent): string
    {
        if (
            $cssComponent instanceof CssRule
            && str_contains($cssComponent->getDeclarationList(), 'url(')
        ) {
            $this->processCssRule($cssComponent);
        }

        return $cssComponent->render();
    }

    public function processCssRule(CssRule $cssComponent): void
    {
        $cssComponent->modifyCssUrls($this);
        $this->context = 'css-rule';

        $this->postProcessCssRule($cssComponent);
    }

    public function processCssUrls(CssUrl $cssUrl): CssUrl
    {
        $uri = $cssUrl->getUri();

        if ($uri instanceof UriInterface) {
            $cssUrl->setUri($this->processUri($uri));
        }

        return $cssUrl;
    }

    public function processUri(UriInterface $originalUri): UriInterface
    {
        if (
            $originalUri->getScheme() === 'data'
            || trim($originalUri->getPath(), " \n\r\t\v\x00/") === ''
        ) {
            return $originalUri;
        }

        $imageUri = $this->resolveImageToFileUrl($originalUri);
        $classifier = $this->getContainer()->get(OriginClassifier::class);

        if ($classifier->isInternal($imageUri)) {
            $this->cacheImageForAdminUsers($imageUri);
            $imageUri = $this->cdn->loadCdnResource($imageUri);
        } elseif ($this->params->isEnabled(Settings::PRECONNECT_DOMAINS_ENABLE)) {
            $this->prefetchExternalDomains($imageUri);
        }

        if ($this->context == 'css-rule') {
            $imageUri = $this->applyFeatureHelpers($imageUri);
        }

        $this->addHttpPreloadsToCacheObject($imageUri);

        return $imageUri;
    }

    private function resolveImageToFileUrl(UriInterface $originalUri): UriInterface
    {
        //Get the url of the file that contained the CSS
        $cssFileUri = $this->getCssInfo()->hasUri() ? $this->getCssInfo()->getUri() : new Uri();
        $cssFileUri = UriResolver::resolve(SystemUri::documentBaseUri(), $cssFileUri);

        return UriResolver::resolve($cssFileUri, $originalUri);
    }

    private function prefetchExternalDomains(UriInterface $imageUri): void
    {
        $domain = $imageUri->withPath('')->withQuery('')->withFragment('');

        if (!in_array($domain, $this->cacheObject->getPrefetches())) {
            $this->cacheObject->addPrefetches($domain);
        }
    }

    private function cacheImageForAdminUsers(UriInterface $imageUri): void
    {
        //Collect local images if running in admin. Used by Optimize Images and MultiSelect exclude
        if (
            $this->utility->isAdmin()
            && !in_array((string)$imageUri, $this->cacheObject->getImages())
            && $this->context != 'font-face'
        ) {
            $this->cacheObject->addImages($imageUri);
        }
    }

    private function applyFeatureHelpers(UriInterface $imageUri): UriInterface
    {
        if (!$this->edition->isPro()) {
            return $imageUri;
        }

        $originalImageUri = $imageUri;
        $responsiveImages = [];
        $c = $this->getContainer();
        /** @var ResponsiveImages $responsiveObj */
        $responsiveObj = $c->get(ResponsiveImages::class);

        //We need to get responsive images before URI is converted to WEBP
        if ($this->params->isEnabled(Settings::LOAD_RESPONSIVE_IMAGES)) {
            $responsiveImages = $responsiveObj->getResponsiveImages($imageUri);
        }

        if ($this->params->isEnabled(Settings::LOAD_AVIF_WEBP_IMAGES)) {
            /** @see AvifWebp::getAvifWebpImages() */
            $avifWebpImageUri = $c->get(AvifWebp::class)->getAvifWebpImages($imageUri);

            //If Webp were generated, add them to ResponsiveImages, so we can identify them later
            if ($avifWebpImageUri !== $imageUri && !empty($responsiveImages)) {
                $responsiveObj->responsiveImages[(string)$avifWebpImageUri] = $responsiveImages;
            }

            $imageUri = $avifWebpImageUri;
        }

        if ($this->handlingCriticalCss && $this->params->isEnabled(Settings::LCP_IMAGES_ENABLE)) {
            $c->get(LCPImages::class)
                /** @see LCPImages::prepareBackgroundLcpImages() */
                ->prepareBackgroundLcpImages($originalImageUri, $imageUri, $this->cacheObject);
        }

        return $imageUri;
    }

    private function lazyLoadCssRule(CssRule $cssRule, &$lazyLoaded = false): void
    {
        if (
            $this->edition->isPro() && $this->params->isEnabled(Settings::LAZYLOAD_ENABLE)
            && $this->params->isEnabled(Settings::LAZYLOAD_BGIMAGES)
            && !$this->handlingCriticalCss
            && !str_contains($cssRule->render(), '.jch-lazyload')
        ) {
            $this->getContainer()->get(LazyLoadExtended::class)
                /** @see LazyLoadExtended::handleCssBgImages() */
                ->handleCssBgImages(
                    $this,
                    $cssRule,
                    $lazyLoaded
                );
        }
    }

    protected function supportedCssComponents(): array
    {
        return [
            CssRule::class
        ];
    }

    public function addHttpPreloadsToCacheObject(UriInterface $imageUri): void
    {
        if (
            $this->params->isEnabled(Settings::HTTP2_PUSH_ENABLE)
            && $this->handlingCriticalCss
        ) {
            $fileType = match ($this->context) {
                'font-face' => 'font',
                'import' => 'css',
                default => 'image'
            };

            $cacheItems = [
                [
                    'src' => $imageUri,
                    'as' => $fileType
                ]
            ];
            if ($this->edition->isPro() && $this->params->isEnabled(Settings::LOAD_RESPONSIVE_IMAGES) && $fileType == 'image') {
                $cacheItems = $this->getContainer()->get(ResponsiveImages::class)
                    /** @see ResponsiveImages::mergeResponsiveImageCacheItems() */
                    ->mergeResponsiveImageCacheItems($cacheItems);
            }
            foreach ($cacheItems as $cacheItem) {
                $this->cacheObject->addHttp2Preloads($cacheItem);
            }
        }
    }

    public function postProcessCssRule(CssRule $cssComponent): void
    {
        if ($this->edition->isPro() && str_contains($cssComponent->getDeclarationList(), 'url(')) {
            $this->lazyLoadCssRule($cssComponent);
            $this->makeCssRuleResponsive($cssComponent);
        }
    }

    public function postProcessModifiedCssComponent(CssComponents $cssComponent): void
    {
    }

    private function makeCssRuleResponsive(CssRule $cssRule): void
    {
        if ($this->edition->isPro() && $this->params->isEnabled(Settings::LOAD_RESPONSIVE_IMAGES)) {
            $this->getContainer()->get(ResponsiveImages::class)
                /** @see ResponsiveImages::makeCssRuleResponsive() */
                ->makeCssRuleResponsive($cssRule);
        }
    }
}
