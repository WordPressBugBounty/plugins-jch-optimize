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

namespace JchOptimize\Core\FeatureHelpers;

use _JchOptimizeVendor\V91\Joomla\DI\Container;
use _JchOptimizeVendor\V91\Psr\Http\Message\UriInterface;
use JchOptimize\Core\Helper;
use JchOptimize\Core\Preloads\Http2Preload;
use JchOptimize\Core\Preloads\Preload;
use JchOptimize\Core\Preloads\PreloadsCollection;
use JchOptimize\Core\Settings\Settings;
use JchOptimize\Core\Settings\SettingsRegistry;
use JchOptimize\Core\Uri\Utils;

use function defined;

defined('_JCH_EXEC') or die('Restricted access');

class Http2Excludes extends AbstractFeatureHelper
{
    private PreloadsCollection $imagePreloads;

    private PreloadsCollection $fontPreloads;

    private PreloadsCollection $stylePreloads;

    private PreloadsCollection $scriptPreloads;

    public function __construct(Container $container, SettingsRegistry $params, private Http2Preload $http2Preload)
    {
        parent::__construct($container, $params);

        $this->imagePreloads = new PreloadsCollection();
        $this->fontPreloads = new PreloadsCollection();
        $this->stylePreloads = new PreloadsCollection();
        $this->scriptPreloads = new PreloadsCollection();
    }

    public function addHttp2Includes(): void
    {
        if (!$this->http2Preload->enabled()) {
            return;
        }

        $includeFiles = $this->params->getArray(Settings::HTTP2_INCLUDE);

        if (empty($includeFiles)) {
            return;
        }

        foreach ($includeFiles as $includeFile) {
            if (!is_array($includeFile) || !isset($includeFile['url']) || !is_string($includeFile['url'])) {
                continue;
            }

            $uri = Utils::uriFor($includeFile['url']);

            $type = match (Utils::fileExtension($uri)) {
                'js' => 'script',
                'css' => 'style',
                'woff', 'woff2', 'ttf' => 'font',
                'webp', 'gif', 'jpg', 'jpeg', 'png' => 'image',
                default => '',
            };

            if ($type && $this->http2Preload->isUriValid($uri)) {
                $attributes = [];

                //For backward compatibility
                if (isset($includeFile['anonymous'])) {
                    $attributes['crossorigin'] = 'anonymous';
                } elseif (isset($includeFile['use-credentials'])) {
                    $attributes['crossorigin'] = 'use-credentials';
                }

                if (isset($includeFile['crossorigin']) && is_string($includeFile['crossorigin'])) {
                    $attributes['crossorigin'] = $includeFile['crossorigin'];
                }

                $preparedUri = $this->http2Preload->prepareUriForPreload($uri);
                $preload = new Preload($preparedUri, $type, $attributes);
                $this->preloadsFor($type)->offsetSet($preload);
            }
        }
    }

    private function preloadsFor(string $type): PreloadsCollection
    {
        return match ($type) {
            'script' => $this->scriptPreloads,
            'style' => $this->stylePreloads,
            'font' => $this->fontPreloads,
            default => $this->imagePreloads,
        };
    }

    public function findHttp2Excludes(UriInterface $uri): bool
    {
        if (Helper::findExcludes($this->params->getStringList(Settings::HTTP2_EXCLUDE), (string)$uri)) {
            return true;
        }

        return false;
    }

    public function getImagePreloads(): PreloadsCollection
    {
        return $this->imagePreloads;
    }

    public function getFontPreloads(): PreloadsCollection
    {
        return $this->fontPreloads;
    }

    public function getStylePreloads(): PreloadsCollection
    {
        return $this->stylePreloads;
    }

    public function getScriptPreloads(): PreloadsCollection
    {
        return $this->scriptPreloads;
    }
}
