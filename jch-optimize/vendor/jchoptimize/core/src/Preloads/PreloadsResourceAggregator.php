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

namespace JchOptimize\Core\Preloads;

use _JchOptimizeVendor\V91\Laminas\EventManager\Event;
use JchOptimize\Core\Debug\JchProfilerInterface;
use JchOptimize\Core\Exception\PregErrorException;
use JchOptimize\Core\Html\HtmlManager;

final class PreloadsResourceAggregator
{
    public function __construct(
        private Preconnector $preconnector,
        private Http2Preload $http2Preload,
        private JchProfilerInterface $profiler
    ) {
    }

    /**
     * @param Event<object|string|null, array<array-key, mixed>> $event
     */
    public function injectHeadResources(Event $event): void
    {
        $this->profiler->measure(
            'injectHeadResources',
            fn() => $this->internalInjectHeadResources($event)
        );
    }

    /**
     * @param Event<object|string|null, array<array-key, mixed>> $event
     */
    private function internalInjectHeadResources(Event $event): void
    {
        /** @var HtmlManager $htmlManager */
        $htmlManager = $event->getTarget();
        $this->preconnector->collectPreconnects();

        $output = '';

        // 1. DNS Prefetch
        $output .= $this->preconnector->renderDnsPrefetches();

        // 2. Preconnect
        $output .= $this->preconnector->renderPreconnects();

        // 3. Preload
        $output .= $this->http2Preload->renderPreloads();

        // 4. Module Preload (if separate)
        $output .= $this->http2Preload->renderModulePreloads($htmlManager);

        if ($output !== '') {
            try {
                $this->profiler->measure(
                    'prependPreconnectsToHead',
                    fn() => $htmlManager->prependChildToHead($output)
                );
            } catch (PregErrorException $e) {
            }
        }
    }
}
