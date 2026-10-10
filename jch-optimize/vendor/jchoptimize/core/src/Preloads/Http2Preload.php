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

use _JchOptimizeVendor\V91\GuzzleHttp\Psr7\Uri;
use _JchOptimizeVendor\V91\GuzzleHttp\Psr7\UriResolver;
use _JchOptimizeVendor\V91\Joomla\DI\ContainerAwareInterface;
use _JchOptimizeVendor\V91\Joomla\DI\ContainerAwareTrait;
use _JchOptimizeVendor\V91\Psr\Http\Message\UriInterface;
use JchOptimize\Core\Cdn\Cdn;
use JchOptimize\Core\Exception;
use JchOptimize\Core\FeatureHelpers\Http2Excludes;
use JchOptimize\Core\Html\Elements\Script;
use JchOptimize\Core\Html\HtmlElementBuilder;
use JchOptimize\Core\Html\HtmlManager;
use JchOptimize\Core\Html\HtmlProcessor;
use JchOptimize\Core\Platform\CacheInterface;
use JchOptimize\Core\Platform\HooksInterface;
use JchOptimize\Core\Platform\UtilityInterface;
use JchOptimize\Core\Build\EditionInterface;
use JchOptimize\Core\Settings\Settings;
use JchOptimize\Core\Settings\SettingsRegistry;
use JchOptimize\Core\SystemUri\SystemUri;
use JchOptimize\Core\Uri\OriginClassifier;
use JchOptimize\Core\Uri\UriConverter;
use JchOptimize\Core\Uri\UriNormalizer;
use JchOptimize\Core\Uri\Utils;
use SplObjectStorage;

use function defined;
use function in_array;
use function usort;


// No direct access
defined('_JCH_EXEC') or die('Restricted access');

class Http2Preload implements ContainerAwareInterface
{
    use ContainerAwareTrait;

    private ?bool $enable = null;

    private PreloadsCollection $imagePreloads;

    private PreloadsCollection $fontPreloads;

    private PreloadsCollection $stylePreloads;

    private PreloadsCollection $scriptPreloads;

    private PreloadsCollection $otherPreloads;

    private ?SplObjectStorage $preloads = null;

    private int $imgCounter = 0;

    private int $scriptCounter = 0;

    private int $styleCounter = 0;

    private int $fontCounter = 0;

    private bool $includesAdded = false;

    /**
     * @var Preload[]
     */
    private array $sortedPreloads = [];

    public function __construct(
        private SettingsRegistry $params,
        private Cdn $cdn,
        private CacheInterface $cacheUtils,
        private HooksInterface $hooks,
        private UtilityInterface $utility,
        private EditionInterface $edition
    ) {
        $this->imagePreloads = new PreloadsCollection();
        $this->fontPreloads = new PreloadsCollection();
        $this->stylePreloads = new PreloadsCollection();
        $this->scriptPreloads = new PreloadsCollection();
        $this->otherPreloads = new PreloadsCollection();
    }

    public function add(
        UriInterface $uri,
        string $fileType,
        array $attributes = []
    ): void {
        if (!$this->enabled()) {
            return;
        }

        if (!$this->validateUri($uri)) {
            return;
        }

        $fileType = $this->normalizeType($fileType);

        if (!$this->validateType($uri, $fileType)) {
            return;
        }

        $this->internalAdd($uri, $fileType, $attributes);
    }

    public function enabled(): bool
    {
        if ($this->enable === null) {
            $this->enable = $this->params->isEnabled(Settings::HTTP2_PUSH_ENABLE);
        }

        return $this->enable;
    }

    private function validateUri(UriInterface $uri): bool
    {
        if (!$this->isUriValid($uri)) {
            return false;
        }

        if ($this->edition->isPro()) {
            /** @see Http2Excludes::findHttp2Excludes() */
            if ($this->getContainer()->get(Http2Excludes::class)->findHttp2Excludes($uri)) {
                return false;
            }
        }

        return true;
    }

    public function isUriValid(UriInterface $uri): bool
    {
        return (string)$uri !== '' && $uri->getScheme() !== 'data';
    }

    private function normalizeType(string $type): string
    {
        return match (strtolower($type)) {
            'js' => 'script',
            'css' => 'style',
            default => $type
        };
    }

    private function validateType(UriInterface $uri, $type): bool
    {
        if (
            !in_array(
                $type,
                $this->params->get(Settings::HTTP2_FILE_TYPES, [
                    'style',
                    'script',
                    'font',
                    'image'
                ])
            )
        ) {
            return false;
        }

        if ($type == 'font') {
            //Only push fonts of type woff/woff2
            if (!in_array(Utils::fileExtension($uri), ['woff', 'woff2'])) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param string[] $attributes
     */
    private function internalAdd(
        UriInterface $uri,
        string $fileType,
        array $attributes = []
    ): void {
        $RR_uri = $this->prepareUriForPreload($uri);

        $preload = new Preload($RR_uri, $fileType, $attributes);
        $this->attachPreload($preload);
    }

    public function prepareUriForPreload(UriInterface $uri): UriInterface
    {
        $RR_uri = $this->cdn->loadCdnResource(UriNormalizer::normalize($this->resolveRelativeReference($uri)));

        //If resource not on CDN we can remove scheme and host
        $classifier = $this->getContainer()->get(OriginClassifier::class);
        if (!$this->cdn->isOnCdn($RR_uri) && $classifier->isInternal($RR_uri)) {
            $RR_uri = UriConverter::absToNetworkPathReference($RR_uri);
        }

        return $RR_uri;
    }

    /**
     * Link headers resolve against the request URL and ignore <base>, so a reference that the document
     * resolves differently is replaced by the URL the browser resolves it to in the HTML.
     */
    private function resolveRelativeReference(UriInterface $uri): UriInterface
    {
        if (Uri::isAbsolute($uri)) {
            return $uri;
        }

        $resolvedUri = UriResolver::resolve(SystemUri::documentBaseUri(), $uri);

        if ((string)UriResolver::resolve(SystemUri::currentUri(), $uri) === (string)$resolvedUri) {
            return $uri;
        }

        return $resolvedUri;
    }

    public function preload(
        UriInterface $uri,
        string $type,
        array $attributes = []
    ): void {
        if ($this->isUriValid($uri)) {
            $this->internalAdd($uri, $this->normalizeType($type), $attributes);
        }
    }

    public function renderModulePreloads(HtmlManager $htmlManager): string
    {
        $modulePreloads = '';

        if (
            $this->edition->isPro()
            && $this->enabled()
            && $this->params->isEnabled(Settings::HTTP2_PRELOAD_MODULES)
        ) {
            /** @var HtmlProcessor $htmlProcessor */
            $htmlProcessor = $this->getContainer()->get(HtmlProcessor::class);
            $modules = $htmlProcessor->processModulesForPreload();

            foreach ($modules as $module) {
                try {
                    $element = HtmlElementBuilder::load($module[0]);
                } catch (Exception\PregErrorException) {
                    continue;
                }

                if ($element instanceof Script && ($src = $element->getSrc()) instanceof UriInterface) {
                    $modulePreloads .= $htmlManager->getModulePreloadLink($src) . "\n";
                }
            }
        }

        return $modulePreloads;
    }

    public function sendLinkHeaders(): void
    {
        $headers = $this->generateLinkHeaders();

        if (!empty($headers)) {
            $this->utility->sendHeaders($headers);
        }
    }

    public function generateLinkHeaders(): array
    {
        $preloadHeaders = [];

        foreach ($this->getSortedPreloads() as $preload) {
            if ($preload instanceof Preload && $preload->supportsLinkHeaders()) {
                $preloadHeaders[] = $preload->printLinkHeader();
            }
        }

        $headers = [];

        if (!empty($preloadHeaders)) {
            $headers['Link'] = implode(', ', $preloadHeaders);
        }

        return $headers;
    }

    public function renderPreloads(): string
    {
        $output = '';

        foreach ($this->getSortedPreloads() as $preload) {
            $output .= $preload->renderPreloadLink() . "\n";
        }

        return $output;
    }

    private function attachPreload(Preload $preload): void
    {
        switch ($preload->getAs()) {
            case 'font':
                if ($this->fontPreloads->count() < 2) {
                    $this->fontPreloads->offsetSet($preload);
                }
                break;
            case 'image':
                if ($this->imagePreloads->count() < 4 || $preload->getFetchPriority() == 'high') {
                    $this->imagePreloads->offsetSet($preload);
                }
                break;
            case 'style':
                $this->stylePreloads->offsetSet($preload);
                break;
            case 'script':
                $this->scriptPreloads->offsetSet($preload);
                break;
            default:
                $this->otherPreloads->offsetSet($preload);
                break;
        }
    }

    private function getSortedPreloads(): array
    {
        if (empty($this->sortedPreloads)) {
            foreach ($this->getPreloads() as $preload) {
                $this->sortedPreloads[] = $preload;
            }

            usort(
                $this->sortedPreloads,
                fn(Preload $a, Preload $b) => $a->getPriorityTier() <=> $b->getPriorityTier()
            );
        }

        return $this->sortedPreloads;
    }

    private function getPreloads(): SplObjectStorage
    {
        if ($this->preloads instanceof SplObjectStorage) {
            return $this->preloads;
        }

        $preloads = new SplObjectStorage();
        $imagePreloads = $this->imagePreloads;
        $fontPreloads = $this->fontPreloads;
        $stylePreloads = $this->stylePreloads;
        $scriptPreloads = $this->scriptPreloads;
        $otherPreloads = $this->otherPreloads;

        if ($this->edition->isPro()) {
            /** @var Http2Excludes $httpIncludes */
            $httpIncludes = $this->getContainer()->get(Http2Excludes::class);
            $httpIncludes->addHttp2Includes();

            if ($httpIncludes->getImagePreloads()->count() > 0) {
                $imagePreloads = $httpIncludes->getImagePreloads();
            }
            if ($httpIncludes->getFontPreloads()->count() > 0) {
                $fontPreloads = $httpIncludes->getFontPreloads();
            }
            if ($httpIncludes->getStylePreloads()->count() > 0) {
                $stylePreloads = $httpIncludes->getStylePreloads();
            }
            if ($httpIncludes->getScriptPreloads()->count() > 0) {
                $scriptPreloads = $httpIncludes->getScriptPreloads();
            }
        }

        $preloads->addAll($imagePreloads);
        $preloads->addAll($fontPreloads);
        $preloads->addAll($stylePreloads);
        $preloads->addAll($scriptPreloads);
        $preloads->addAll($otherPreloads);

        $this->preloads = $this->hooks->onHttp2GetPreloads($preloads);

        return $this->preloads;
    }
}
