<?php

/**
 * JCH Optimize - Performs several front-end optimizations for fast downloads
 *
 *  @package   jchoptimize/core
 *  @author    Samuel Marshall <samuel@jch-optimize.net>
 *  @copyright Copyright (c) 2024 Samuel Marshall / JCH Optimize
 *  @license   GNU/GPLv3, or later. See LICENSE file
 *
 *  If LICENSE file missing, see <http://www.gnu.org/licenses/>.
 */

namespace JchOptimize\Core;

use JchOptimize\Core\Html\HtmlElementBuilder;
use JchOptimize\Core\Html\HtmlManager;
use JchOptimize\Core\Platform\PathsInterface;
use JchOptimize\Core\Build\VersionInterface;
use JchOptimize\Core\Settings\Settings;
use JchOptimize\Core\Settings\SettingsRegistry;
use JchOptimize\Core\Uri\Utils;

use const JCH_DEBUG;

class ConfigureHelper
{
    public function __construct(
        private SettingsRegistry $params,
        private HtmlManager $htmlManager,
        private PathsInterface $pathsUtils,
        private VersionInterface $version
    ) {
    }

    public function loadNumElementsScript(): void
    {
        if (JCH_DEBUG && $this->params->isEnabled(Settings::ELEMENTS_ABOVE_FOLD_MARKER)) {
            $script = HtmlElementBuilder::script();
            $script->src(
                Utils::uriFor(
                    $this->pathsUtils->mediaUrl() . '/configure-helpers/num_elements.js?' . $this->version->getRelease(),
                )
            )->defer();
            $this->htmlManager->appendChildToHTML((string)$script, 'body');
        }
    }

    public function loadDynamicCssElementsScript(): void
    {
        if (JCH_DEBUG && $this->params->isEnabled(Settings::CRITICAL_CSS_CONFIGURE_HELPER)) {
            $script = HtmlElementBuilder::script();
            $script->src(
                Utils::uriFor(
                    $this->pathsUtils->mediaUrl() . '/configure-helpers/dynamic_css_elements.js?' . $this->version->getRelease()
                )
            );
            $this->htmlManager->appendChildToHTML((string)$script, 'body');
        }
    }
}
