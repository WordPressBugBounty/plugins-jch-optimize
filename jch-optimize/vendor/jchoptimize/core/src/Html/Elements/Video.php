<?php

/**
 * JCH Optimize - Performs several front-end optimizations for fast downloads
 *
 * @package   jchoptimize/core
 * @author    Samuel Marshall <samuel@jch-optimize.net>
 * @copyright Copyright (c) 2023 Samuel Marshall / JCH Optimize
 * @license   GNU/GPLv3, or later. See LICENSE file
 *
 *  If LICENSE file missing, see <http://www.gnu.org/licenses/>.
 */

namespace JchOptimize\Core\Html\Elements;

use _JchOptimizeVendor\V91\Psr\Http\Message\UriInterface;

/**
 * @method Video autoplay(string $value)
 * @method Video controls(string $value)
 * @method Video crossorigin(?string $value=null)
 * @method Video height(string $value)
 * @method Video loop(string $value)
 * @method Video muted(string $value)
 * @method Video playsinline(string $value)
 * @method Video poster(string|UriInterface $value)
 * @method Video preload(string $value)
 * @method Video src(string $value)
 * @method Video width(string $value)
 * @method string|false getAutoplay()
 * @method string|false getControls()
 * @method string|false getCrossorigin()
 * @method string|false getHeight()
 * @method string|false getLoop()
 * @method string|false getMuted()
 * @method string|false getPlaysinline()
 * @method UriInterface|string|false getPoster()
 * @method string|false getPreload()
 * @method UriInterface|string|false getSrc()
 * @method string|false getWidth()
 */
final class Video extends BaseElement
{
    protected string $name = 'video';
}
