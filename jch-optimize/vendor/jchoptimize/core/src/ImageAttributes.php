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
use JchOptimize\Core\Settings\Settings;
use JchOptimize\Core\Settings\SettingsRegistry;

use _JchOptimizeVendor\V91\GuzzleHttp\Psr7\UriResolver;
use _JchOptimizeVendor\V91\Laminas\EventManager\Event;
use _JchOptimizeVendor\V91\Psr\Http\Message\UriInterface;
use JchOptimize\Core\Exception\PregErrorException;
use JchOptimize\Core\Exception\RuntimeException;
use JchOptimize\Core\Html\Elements\Img;
use JchOptimize\Core\Html\HtmlElementBuilder;
use JchOptimize\Core\Html\HtmlManager;
use JchOptimize\Core\Platform\PathsInterface;
use JchOptimize\Core\SystemUri\SystemUriResolverInterface;
use JchOptimize\Core\Uri\AttributeClassifier;
use JchOptimize\Core\Uri\OriginClassifier;
use JchOptimize\Core\Uri\UriConverter;
use JchOptimize\Core\Uri\Utils;

class ImageAttributes
{
    private bool $isImageAttrEnabled;

    public function __construct(
        SettingsRegistry $params,
        private OriginClassifier $classifier,
        private PathsInterface $pathsUtils,
        private SystemUriResolverInterface $systemUri
    ) {
        $this->isImageAttrEnabled = (bool)$params->get(Settings::IMG_ATTRIBUTES_ENABLE, '0');
    }

    /**
     * @param array<array-key, array<array-key, string>> $images The matches of the img elements, as
     *                                                           HtmlProcessor::$images holds them
     *
     * @return list<string> Each img element with its width and height, or as it was when its size isn't known
     */
    public function getImageAttributes(array $images): array
    {
        $imageAttributes = [];

        foreach ($images[0] ?? [] as $image) {
            $imgObj = $this->loadImage($image);
            $imageSize = $imgObj !== null ? $this->getImageSize($imgObj) : null;

            $imageAttributes[] = $imgObj !== null && $imageSize !== null
                ? $this->addWidthHeightAttributes($imgObj, $imageSize[0], $imageSize[1])
                : $image;
        }

        return $imageAttributes;
    }

    private function loadImage(string $image): ?Img
    {
        try {
            $imgObj = HtmlElementBuilder::load($image);
        } catch (PregErrorException) {
            return null;
        }

        return $imgObj instanceof Img ? $imgObj : null;
    }

    /**
     * The width and height of the image file, when it's on the site
     *
     * @return array{int<2, max>, int<2, max>}|null
     */
    private function getImageSize(Img $imgObj): ?array
    {
        $uri = $this->getUriFromImageObj($imgObj);

        if (!$uri instanceof UriInterface) {
            return null;
        }

        $uri = UriResolver::resolve($this->systemUri->documentBaseUri(), $uri);

        if (!$this->classifier->isInternal($uri)) {
            return null;
        }

        $imagePath = UriConverter::uriToFilePath($uri, $this->pathsUtils, $this->systemUri);

        if (!is_file($imagePath)) {
            return null;
        }

        // An empty or truncated image raises a notice and returns false, which means the size is unknown
        $imageSize = @getimagesize($imagePath);

        if (empty($imageSize) || $imageSize[0] <= 1 || $imageSize[1] <= 1) {
            return null;
        }

        return [$imageSize[0], $imageSize[1]];
    }

    private function getUriFromImageObj(Img $imgObj): UriInterface|false
    {
        if ($imgObj->hasAttribute('src') && ($src = $imgObj->getSrc()) instanceof UriInterface) {
            return $src;
        } elseif ($imgObj->hasAttribute('data-src')) {
            $dataSrc = $imgObj->attributeString('data-src');

            if (AttributeClassifier::isUriCandidate($dataSrc)) {
                return Utils::uriFor($dataSrc);
            }
        }

        return false;
    }

    private function addWidthHeightAttributes(Img $imgObj, int $width, int $height): string
    {
        // A valid width or height already set gives the other by the image's aspect ratio
        foreach (['width', 'height'] as $existingAttr) {
            $existingAttrValue = $this->cleanAttrValue($imgObj->attributeString($existingAttr));

            if ($existingAttrValue !== '') {
                return $this->addOtherAttrByAspectRatio($imgObj, $width, $height, $existingAttrValue, $existingAttr);
            }
        }

        $this->setDimension($imgObj, 'width', (string)$width);
        $this->setDimension($imgObj, 'height', (string)$height);

        return $imgObj->render();
    }

    private function cleanAttrValue(string $attrValue): string
    {
        // Dimension attributes must contain only digits. Values such as "100%"
        // are invalid in their entirety; do not silently change their meaning.
        if (preg_match('/\A[0-9]+\z/', $attrValue) !== 1 || $attrValue === '0') {
            return '';
        }

        return $attrValue;
    }

    private function addOtherAttrByAspectRatio(
        Img $imgObj,
        int $width,
        int $height,
        string $existingAttrValue,
        string $existingAttr
    ): string {
        if ($existingAttr == 'width') {
            $this->setDimension($imgObj, 'height', (string)round(($height / $width) * (int)$existingAttrValue));
        } else {
            $this->setDimension($imgObj, 'width', (string)round(($width / $height) * (int)$existingAttrValue));
        }

        return $imgObj->render();
    }

    /**
     * Sets the width or height, or its data attribute when Add Image Attributes is off
     */
    private function setDimension(Img $imgObj, string $name, string $value): void
    {
        if ($this->isImageAttrEnabled) {
            $imgObj->attribute($name, $value);
        } else {
            $imgObj->data($name, $value);
        }
    }

    /**
     * @param Event<HtmlManager, array<array-key, mixed>> $event
     */
    public function loadImageAttributesCss(Event $event): void
    {
        if ($this->isImageAttrEnabled) {
            $style = HtmlElementBuilder::style()
                ->class('jchoptimize-image-attributes')
                ->addChild('img{max-width: 100%; height: auto;}');

            $htmlManager = $event->getTarget();

            if ($htmlManager instanceof HtmlManager) {
                $htmlManager->appendChildToHead($style->render());
            }
        }
    }
}
