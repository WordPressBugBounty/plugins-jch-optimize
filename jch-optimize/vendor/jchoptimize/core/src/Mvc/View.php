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

use _JchOptimizeVendor\V91\Joomla\View\AbstractView;
use Exception;
use Throwable;

class View extends AbstractView
{
    protected string $layout = 'default';

    private Renderer $renderer;

    public function __construct(Renderer $renderer)
    {
        $this->setRenderer($renderer);
    }

    public function __toString(): string
    {
        try {
            return $this->render();
        } catch (Exception $e) {
            return $e->getMessage();
        }
    }

    public function getLayout(): string
    {
        return $this->layout;
    }

    public function getRenderer(): Renderer
    {
        return $this->renderer;
    }

    /**
     * @throws Throwable
     */
    public function render(): string
    {
        return $this->getRenderer()->render($this->getLayout(), $this->getData());
    }

    /**
     * @return $this
     */
    public function setLayout(string $layout): static
    {
        $this->layout = $layout;

        return $this;
    }

    /**
     * @return $this
     */
    public function setRenderer(Renderer $renderer): static
    {
        $this->renderer = $renderer;

        return $this;
    }
}
