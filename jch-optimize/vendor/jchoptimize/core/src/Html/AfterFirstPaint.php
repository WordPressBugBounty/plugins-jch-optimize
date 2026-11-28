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

use function defined;

defined('_JCH_EXEC') or die('Restricted access');

/**
 * When the page has painted, for what a page adds only then: deferred font files (Settings::DEFER_FONT_FILES) and
 * scripts loaded after the first paint (Settings::JS_AFTER_FIRST_PAINT). PageSpeed's simulated LCP counts every
 * request that finished before the observed paint, so what the paint doesn't need must start after it.
 *
 * After `load`, the first largest-contentful-paint entry (buffered, so one already made counts), then two animation
 * frames, so the frame is presented. `load` comes first because in PageSpeed's slow loads the paint is late, after
 * `load`, and on `load` alone the files still finished before it. A tab in the background paints nothing, so the
 * function is also called 3 s after `load`; it must run only once.
 */
final class AfterFirstPaint
{
    /**
     * JavaScript that calls the function named $function after the first paint. It declares frames() and
     * afterPaint() in the scope it is written in.
     */
    public static function schedule(string $function): string
    {
        return "function frames(){requestAnimationFrame(function(){requestAnimationFrame({$function});});}\n"
            . "function afterPaint(){setTimeout({$function},3000);var P=window.PerformanceObserver;"
            . "if(P&&P.supportedEntryTypes&&P.supportedEntryTypes.indexOf('largest-contentful-paint')>-1){"
            . "try{new P(function(list,o){if(list.getEntries().length){o.disconnect();frames();}})"
            . ".observe({type:'largest-contentful-paint',buffered:true});return;}catch(e){}}frames();}\n"
            . "document.readyState==='complete'?afterPaint():window.addEventListener('load',afterPaint);";
    }
}
