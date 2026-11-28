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

namespace JchOptimize\Core\Mvc;

use _JchOptimizeVendor\V91\GuzzleHttp\Psr7\Response;
use _JchOptimizeVendor\V91\Slim\Views\PhpRenderer;
use Throwable;

class Renderer
{
    private PhpRenderer $renderer;

    public function __construct(PhpRenderer $renderer)
    {
        $this->renderer = $renderer;
    }

    public function pathExists(string $path): bool
    {
        return $this->getRenderer()->templateExists($path);
    }

    public function getRenderer(): PhpRenderer
    {
        return $this->renderer;
    }

    /**
     * @throws Throwable
     */
    public function render(string $template, array $data = []): string
    {
        $response = $this->getRenderer()->render(new Response(), $template, $data);

        return (string)$response->getBody();
    }
}
