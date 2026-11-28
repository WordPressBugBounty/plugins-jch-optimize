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

namespace JchOptimize\Core\Admin;

use _JchOptimizeVendor\V91\Joomla\DI\ContainerAwareInterface;
use _JchOptimizeVendor\V91\Joomla\DI\ContainerAwareTrait;
use _JchOptimizeVendor\V91\Psr\Http\Message\UriInterface;
use CodeAlfa\Minify\Css;
use CodeAlfa\Minify\Html;
use CodeAlfa\Minify\Js;
use JchOptimize\Container\ContainerFactory;
use JchOptimize\Core\Cache\CallbackCacheInterface;
use JchOptimize\Core\Combiner;
use JchOptimize\Core\Css\Sprite\Generator;
use JchOptimize\Core\Debug\Debugger;
use JchOptimize\Core\Exception;
use JchOptimize\Core\FeatureHelpers\LazyLoadExtended;
use JchOptimize\Core\FileInfo;
use JchOptimize\Core\FileUtils;
use JchOptimize\Core\Html\ElementObject;
use JchOptimize\Core\Html\Elements\Iframe;
use JchOptimize\Core\Html\Elements\Img;
use JchOptimize\Core\Html\Elements\Input;
use JchOptimize\Core\Html\Elements\Script;
use JchOptimize\Core\Html\FilesManager;
use JchOptimize\Core\Html\HtmlElementBuilder;
use JchOptimize\Core\Html\HtmlProcessor;
use JchOptimize\Core\Html\JsLayout\JsLayoutPlanner;
use JchOptimize\Core\Html\Parser;
use JchOptimize\Core\Platform\ExcludesInterface;
use JchOptimize\Core\Platform\HtmlInterface;
use JchOptimize\Core\Platform\ProfilerInterface;
use JchOptimize\Core\Build\EditionInterface;
use JchOptimize\Core\SerializableTrait;
use JchOptimize\Core\Settings\Settings;
use JchOptimize\Core\Settings\SettingsRegistry;
use JchOptimize\Core\SystemUri\SystemUriResolverInterface;
use JchOptimize\Core\Uri\Utils;

use function array_diff;
use function array_values;
use function array_filter;
use function array_merge;
use function array_unique;
use function defined;
use function explode;
use function is_array;
use function is_int;
use function is_string;
use function preg_match;
use function preg_replace;
use function preg_split;
use function trim;

use const PREG_SET_ORDER;
use const PREG_SPLIT_NO_EMPTY;

defined('_JCH_EXEC') or die('Restricted access');

class MultiSelectItems implements ContainerAwareInterface
{
    use SerializableTrait;
    use ContainerAwareTrait;

    private ?AdminLinks $links = null;

    public function __construct(
        private SettingsRegistry $params,
        private CallbackCacheInterface $callbackCache,
        private ExcludesInterface $excludes,
        private ProfilerInterface $profiler,
        private EditionInterface $edition
    ) {
    }

    public function prepareStyleValues(string $style): string
    {
        return $this->prepareScriptValues($style);
    }

    public function prepareScriptValues(string $script): string
    {
        return FileUtils::prepareContentForDisplay($script, true, 56);
    }

    public function prepareImagesValues(string $image): string
    {
        return $image;
    }

    public function prepareFolderValues(string $folder): string
    {
        return FileUtils::prepareFileForDisplay(Utils::uriFor($folder), $this->systemUri());
    }

    public function prepareFileValues(string $file): string
    {
        return FileUtils::prepareFileForDisplay(Utils::uriFor($file), $this->systemUri());
    }

    public function prepareClassValues(string $class): string
    {
        return FileUtils::prepareContentForDisplay($class, false);
    }

    public function prepareOriginValues(string $origin): string
    {
        return FileUtils::prepareOriginValue(Utils::uriFor($origin));
    }

    public function getAdminLinks(string $html = '', string $css = '', bool $bCssJsOnly = false): AdminLinks
    {
        if ($this->links === null) {
            $links = $this->callbackCache->call([$this, 'generateAdminLinks'], [$html, $css, $bCssJsOnly]);
            // A cache written by an earlier version may hold something else
            $this->links = $links instanceof AdminLinks ? $links : $this->generateAdminLinks($html, $css, $bCssJsOnly);
        }

        return $this->links;
    }

    public function generateAdminLinks(string $html, string $css, bool $bCssJsOnly): AdminLinks
    {
        !JCH_DEBUG ?: $this->profiler->start('GenerateAdminLinks');

        //We need to get a new instance of the container here as we'll be changing the params,
        // and we don't want to mess things up
        $container = ContainerFactory::resetContainer($this->getContainer());

        $params = $container->get(SettingsRegistry::class);
        $params->set(Settings::COMBINE_FILES_ENABLE, '1');
        $params->set(Settings::COMBINE_FILES, '0');
        $params->set(Settings::SMART_COMBINE, '0');
        $params->set(Settings::JAVASCRIPT, '1');
        $params->set(Settings::CSS, '1');
        $params->set(Settings::GZIP, '0');
        $params->set(Settings::CSS_MINIFY, '0');
        $params->set(Settings::JS_MINIFY, '0');
        $params->set(Settings::HTML_MINIFY, '0');
        $params->set(Settings::DEFER_JS, '0');
        $params->set(Settings::DEBUG, '0');
        $params->set(Settings::BOTTOM_JS, '1');
        $params->set(Settings::INCLUDE_ALL_EXTENSIONS, '1');
        $params->set(Settings::EXCLUDE_CSS, []);
        $params->set(Settings::EXCLUDE_JS, []);
        $params->set(Settings::EXCLUDE_ALL_STYLES, []);
        $params->set(Settings::EXCLUDE_ALL_SCRIPTS, []);
        $params->set(Settings::EXCLUDE_JS_PEO, []);
        $params->set(Settings::EXCLUDE_JS_COMPONENTS_PEO, []);
        $params->set(Settings::EXCLUDE_SCRIPTS_PEO, []);
        $params->set(Settings::EXCLUDE_CSS_COMPONENTS, []);
        $params->set(Settings::EXCLUDE_JS_COMPONENTS, []);
        $params->set(Settings::CSG_EXCLUDE_IMAGES, []);
        $params->set(Settings::CSG_INCLUDE_IMAGES, []);

        $params->set(Settings::PHP_AND_EXTERNAL, '1');
        $params->set(Settings::INLINE_SCRIPTS, '1');
        $params->set(Settings::INLINE_STYLE, '1');
        $params->set(Settings::REPLACE_IMPORTS, '0');
        $params->set(Settings::COOKIELESSDOMAIN_ENABLE, '0');
        $params->set(Settings::LAZYLOAD_ENABLE, '0');
        $params->set(Settings::OPTIMIZE_CSS_DELIVERY_ENABLE, '0');
        $params->set(Settings::PRO_EXCLUDE_LAZY_LOAD, []);
        $params->set(Settings::EXCLUDE_LAZY_LOAD_FOLDERS, []);
        $params->set(Settings::EXCLUDE_LAZY_LOAD_CLASS, []);
        $params->set(Settings::REDUCE_UNUSED_CSS, '0');
        $params->set(Settings::REDUCE_UNUSED_JS_ENABLE, '0');
        $params->set(Settings::REDUCE_DOM, '0');

        try {
            //If we're doing multiselect it's better to fetch the HTML here than send it as an args
            //to prevent different cache keys generating when passed through callback cache
            if ($html == '') {
                $html = $container->get(HtmlInterface::class)->getHomePageHtml();
            }

            $oHtmlProcessor = $container->get(HtmlProcessor::class);
            $oHtmlProcessor->setHtml($html);
            $oHtmlProcessor->processCombineJsCss();

            $oFilesManager = $container->get(FilesManager::class);
            $cssFiles = array_values(array_merge(...$oFilesManager->aCss));
            $jsFiles = array_values(array_merge(...$oFilesManager->aJs));

            //Only need css and js links if we're doing smart combine
            if ($bCssJsOnly) {
                return new AdminLinks($cssFiles, $jsFiles);
            }

            $plan = $container->get(JsLayoutPlanner::class)->plan($oFilesManager->jsTimeLine);

            if ($css == '' && !empty($cssFiles)) {
                $css = $container->get(Combiner::class)->combineFiles($cssFiles)->getContents();
            }

            $modules = [];
            $moduleScripts = [];

            foreach ($plan->bottom as $placement) {
                $node = $placement->item->node;

                if ($node instanceof Script) {
                    if (
                        $placement->item->isDeferred
                        && !$node->hasAttribute('nomodule')
                        && $node->getType() !== 'module'
                        && $node->getSrc() instanceof UriInterface
                    ) {
                        $jsFiles[] = new FileInfo($node);
                    }
                    if ($node->getType() === 'module') {
                        if ($node->getSrc() instanceof UriInterface) {
                            $modules[] = new FileInfo($node);
                        } elseif ($node->hasChildren()) {
                            $moduleScripts[] = new FileInfo($node);
                        }
                    }
                }
            }

            $spriteImages = $container->get(Generator::class)->getSpriteImageChoices($css);

            $oHtmlParser = new Parser();
            $oHtmlParser->addExcludes(['script', 'noscript', 'textarea']);

            $oElement = new ElementObject();
            $oElement->setNamesArray(['img', 'iframe', 'input']);
            $oElement->voidElementOrStartTagOnly = true;
            $oElement->addNegAttrCriteriaRegex('(?:data-(?:src|original))');
            $oElement->addNegAttrCriteriaRegex('type!=image');
            $oElement->addPosAttrCriteriaRegex('src|class');
            $oHtmlParser->addElementObject($oElement);

            $aMatches = $oHtmlParser->findMatches($oHtmlProcessor->getBodyHtml(), PREG_SET_ORDER);
            $lazyLoadClasses = [];
            $lazyLoadImages = [];

            foreach ($aMatches as $match) {
                $element = HtmlElementBuilder::load($match[0]);

                if ($element instanceof Img || $element instanceof Iframe || $element instanceof Input) {
                    if ($this->edition->isPro()) {
                        $lazyLoadClasses = array_merge(
                            $lazyLoadClasses,
                            LazyLoadExtended::getLazyLoadClassOrId($element)
                        );
                    }

                    if ($element->hasAttribute('src') && ($src = $element->getSrc()) instanceof UriInterface) {
                        $lazyLoadImages[] = $src;
                    }
                }
            }

            $links = new AdminLinks(
                css: $cssFiles,
                js: $jsFiles,
                criticalJs: $jsFiles,
                modules: $modules,
                moduleScripts: $moduleScripts,
                spriteImagesIncluded: $spriteImages['include'],
                spriteImagesExcluded: $spriteImages['exclude'],
                lazyLoadClasses: array_values($lazyLoadClasses),
                lazyLoadImages: $lazyLoadImages
            );
        } catch (Exception\ExceptionInterface $e) {
            Debugger::printr((string)$e, 'error');
            $links = new AdminLinks();
        }

        !JCH_DEBUG ?: $this->profiler->stop('GenerateAdminLinks', true);

        return $links;
    }

    /**
     * @return array<string, string> The options' labels by value
     */
    public function prepareFieldOptions(
        string $type,
        string $excludeParams,
        string $group = '',
        bool $bIncludeExcludes = true
    ): array {
        if ($type == 'lazyload') {
            $fieldOptions = $this->getLazyLoad($group);
            $group = 'file';
        } elseif ($type == 'images') {
            $group = 'file';
            $aM = explode('_', $excludeParams);
            $fieldOptions = $this->getImages($aM[1] ?? 'exclude');
        } else {
            $fieldOptions = $this->getOptions($type, $group . 's');
        }

        $options = [];
        $excludes = $this->params->getArray(Settings::from($excludeParams));

        foreach ($excludes as $exclude) {
            if (is_array($exclude)) {
                $url = $exclude['url'] ?? null;

                if (is_string($url)) {
                    $options[$url] = $this->prepareGroupValues($group, $url);
                }
            } elseif (is_string($exclude) || is_int($exclude)) {
                $options[(string)$exclude] = $this->prepareGroupValues($group, (string)$exclude);
            }
        }

        //Should we include saved exclude parameters?
        if ($bIncludeExcludes) {
            return array_merge($fieldOptions, $options);
        } else {
            return array_diff($fieldOptions, $options);
        }
    }

    private function prepareGroupValues(string $group, string $value): string
    {
        return match ($group) {
            'style' => $this->prepareStyleValues($value),
            'script' => $this->prepareScriptValues($value),
            'images' => $this->prepareImagesValues($value),
            'folder' => $this->prepareFolderValues($value),
            'file' => $this->prepareFileValues($value),
            'class' => $this->prepareClassValues($value),
            'origin' => $this->prepareOriginValues($value),
            default => $this->prepareExtensionValues($value),
        };
    }

    /**
     * @return array<string, string>
     */
    public function getLazyLoad(string $group): array
    {
        $links = $this->links ?? new AdminLinks();

        $aFieldOptions = [];

        if ($group == 'file' || $group == 'folder') {
            foreach ($links->lazyLoadImages as $imageUri) {
                if ($group == 'folder') {
                    $regex = '#(?<!/)/[^/
]++$|(?<=^)[^/.
]++$#';
                    $i = 0;

                    $imageUrl = FileUtils::prepareFileForDisplay($imageUri, $this->systemUri(), false);
                    $folder = (string)preg_replace($regex, '', $imageUrl);

                    while (preg_match($regex, $folder)) {
                        $aFieldOptions[$folder] = FileUtils::prepareFileForDisplay(
                            Utils::uriFor($folder),
                            $this->systemUri()
                        );

                        $folder = (string)preg_replace($regex, '', $folder);

                        $i++;

                        if ($i == 12) {
                            break;
                        }
                    }
                } else {
                    $imageUrl = FileUtils::prepareFileForDisplay($imageUri, $this->systemUri(), false);

                    $aFieldOptions[$imageUrl] = FileUtils::prepareFileForDisplay($imageUri, $this->systemUri());
                }
            }
        } elseif ($group == 'class') {
            foreach ($links->lazyLoadClasses as $sClasses) {
                foreach (preg_split('# #', $sClasses, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $sClass) {
                    $aFieldOptions[$sClass] = $sClass;
                }
            }
        }

        return array_filter($aFieldOptions);
    }

    /**
     * @param string $action include or exclude
     *
     * @return array<string, string>
     */
    protected function getImages(string $action = 'exclude'): array
    {
        $links = $this->links ?? new AdminLinks();
        $images = $action == 'include' ? $links->spriteImagesIncluded : $links->spriteImagesExcluded;
        $aOptions = [];

        foreach ($images as $sImage) {
            $imageUri = Utils::uriFor($sImage);
            $aOptions[FileUtils::prepareUrlValue($imageUri, $this->systemUri())]
                = FileUtils::prepareFileForDisplay($imageUri, $this->systemUri());
        }

        return array_unique($aOptions);
    }

    /**
     * @return array<string, string>
     */
    protected function getOptions(string $type, string $group = 'files'): array
    {
        $links = $this->links ?? new AdminLinks();

        $aOptions = [];

        foreach ($links->files($type) as $fileInfo) {
            if ($fileInfo->hasUri()) {
                $uri = $fileInfo->getUri();

                if ($group == 'files') {
                    $file = FileUtils::prepareUrlValue($uri, $this->systemUri());
                    $aOptions[$file] = FileUtils::prepareFileForDisplay($uri, $this->systemUri());
                } elseif ($group == 'extensions') {
                    $extension = $this->extensionOf((string)$uri);

                    if ($extension === null) {
                        continue;
                    }

                    $aOptions[$extension] = $extension;
                }
            } elseif (($content = $fileInfo->getContent()) != '') {
                $script = match ($group) {
                    'scripts' => trim(Js::optimize($content)),
                    'styles' => trim(Css::optimize(Html::cleanScript($content, 'css'))),
                    default => null,
                };

                if ($script !== null) {
                    $aOptions[FileUtils::prepareContentValue($script)] = FileUtils::prepareContentForDisplay($script);
                }
            }
        }

        return $aOptions;
    }

    public function prepareExtensionValues(string $url): string
    {
        return $url;
    }

    /**
     * The extension a file belongs to: the host of a file on another site, or the folder in the site's
     * extensions folder
     */
    private function extensionOf(string $url): ?string
    {
        static $host = '';

        $host = $host == '' ? $this->systemUri()->currentUri()->getHost() : $host;
        $result = preg_match('#^(?:https?:)?//([^/]+)#', $url, $m1);
        $extension = $m1[1] ?? '';

        if ($result === 0 || $extension == $host) {
            if (!preg_match('#' . $this->excludes->extensions() . '([^/]+)#', $url, $m)) {
                return null;
            }

            $extension = $m[1];
        }

        return $extension;
    }

    private function systemUri(): SystemUriResolverInterface
    {
        return $this->getContainer()->get(SystemUriResolverInterface::class);
    }
}
