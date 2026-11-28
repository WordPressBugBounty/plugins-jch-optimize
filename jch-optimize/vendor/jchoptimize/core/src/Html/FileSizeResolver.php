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

use _JchOptimizeVendor\V91\Psr\Http\Message\UriInterface;
use JchOptimize\Core\Html\Elements\Link;
use JchOptimize\Core\Html\Elements\Script;
use JchOptimize\Core\Html\Elements\Style;
use JchOptimize\Core\Platform\PathsInterface;
use JchOptimize\Core\SystemUri\SystemUriResolverInterface;
use JchOptimize\Core\Uri\OriginClassifier;
use JchOptimize\Core\Uri\UriConverter;

use function filesize;
use function strlen;

final class FileSizeResolver implements FileSizeResolverInterface
{
    public function __construct(
        private PathsInterface $paths,
        private OriginClassifier $classifier,
        private SystemUriResolverInterface $systemUri,
    ) {
    }

    public function resolve(Script|Link|Style $element): ?int
    {
        if ($element instanceof Script && $element->hasAttribute('src')) {
            $src = $element->getSrc();

            return $src instanceof UriInterface
                ? $this->getUriFileSize($src)
                : null;
        }

        if ($element instanceof Link) {
            $href = $element->getHref();

            return $href instanceof UriInterface
                ? $this->getUriFileSize($href)
                : null;
        }

        return $this->getContentFileSize($element);
    }

    private function getUriFileSize(UriInterface $uri): ?int
    {
        if ($uri->getScheme() === 'data') {
            return strlen($uri->getPath());
        }

        if ($this->classifier->isInternal($uri)) {
            return $this->getSizeFromFileSystem($uri);
        } else {
            return null;
        }
    }

    private function getSizeFromFileSystem(UriInterface $uri): ?int
    {
        $file = UriConverter::uriToFilePath($uri, $this->paths, $this->systemUri);

        if (!is_file($file)) {
            return null;
        }

        $size = filesize($file);

        return $size !== false ? $size : null;
    }

    private function getContentFileSize(Script|Style $element): int
    {
        $content = implode('', $element->getChildren());

        return strlen(trim($content));
    }
}
