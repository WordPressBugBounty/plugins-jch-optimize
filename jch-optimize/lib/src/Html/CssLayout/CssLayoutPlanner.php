<?php

/**
 * JCH Optimize - Performs several front-end optimizations for fast downloads
 *
 * @package   jchoptimize/core
 * @author    Samuel Marshall <samuel@jch-optimize.net>
 * @copyright Copyright (c) 2025 Samuel Marshall / JCH Optimize
 * @license   GNU/GPLv3, or later. See LICENSE file
 *
 *  If LICENSE file missing, see <http://www.gnu.org/licenses/>.
 */

namespace JchOptimize\Core\Html\CssLayout;

final class CssLayoutPlanner
{
    /**
     * @param CssItem[] $items // cssTimeline
     * @param bool $optimizeDelivery // optimizeCssDelivery_enable == '1'
     * @param bool $reduceUnusedCss // pro_reduce_unused_css
     */
    public function plan(array $items, bool $optimizeDelivery, bool $reduceUnusedCss): CssPlacementPlan
    {
        $plan = new CssPlacementPlan();

        // We don't need gates here (for now). Order is purely ordinal.
        usort($items, fn(CssItem $a, CssItem $b) => $a->ordinal <=> $b->ordinal);

        foreach ($items as $item) {
            $placement = new CssPlacementItem(
                isProcessed: $item->isProcessed,
                isMarker: $item->isMarker,
                groupIndex: $item->groupIndex,
                isSensitive: $item->isSensitive,
                item: $item,
            );

            // 1) Head-blocking list
            // IEO / removed CSS is handled by FilesManager and never enters the plan.
            // Excluded (non-processed) CSS still participates in "headBlocking" layout.
            if (!$optimizeDelivery) {
                $plan->headBlocking[] = $placement;

                continue;
            }

            // - critical CSS and excluded files in head
            $plan->headInlineCriticalAndExcluded[] = $placement;

            if ($item->isExcluded) {
                continue;
            }

            if (!$reduceUnusedCss) {
                $plan->bodyAsync[] = $placement;

                continue;
            }

            //Reduce Unused Css
            $plan->asyncDynamicCritical[] = $placement;

            if ($item->isSensitive) {
                $plan->bodySensitiveDynamic[] = $placement;
            }
        }

        // Below-the-fold fonts CSS:
        // Only relevant when optimizeDelivery is ON and reduceUnusedCss is OFF.
        if ($optimizeDelivery && !$reduceUnusedCss) {
            $plan->appendBelowFoldFonts = true;
        }

        // Reduced unused CSS bundle:
        // Only relevant when reduceUnusedCss is ON.
        if ($reduceUnusedCss) {
            $plan->appendReducedUnusedBundle = true;
        }

        return $plan;
    }
}
