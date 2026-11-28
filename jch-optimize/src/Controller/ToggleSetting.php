<?php

/**
 * JCH Optimize - Performs several front-end optimizations for fast downloads
 *
 * @package   jchoptimize/wordpress-platform
 * @author    Samuel Marshall <samuel@jch-optimize.net>
 * @copyright Copyright (c) 2021 Samuel Marshall / JCH Optimize
 * @license   GNU/GPLv3, or later. See LICENSE file
 *
 * If LICENSE file missing, see <http://www.gnu.org/licenses/>.
 */

namespace JchOptimize\WordPress\Controller;

use _JchOptimizeVendor\V91\Joomla\Input\Input;
use JchOptimize\Core\Admin\Icons;
use JchOptimize\Core\Mvc\Controller;
use JchOptimize\Core\Settings\Settings;
use JchOptimize\Core\Settings\SettingsRegistry;
use JchOptimize\WordPress\Model\Configure;
use JchOptimize\WordPress\Platform\ModeSwitcher;

use function __;
use function check_ajax_referer;
use function json_encode;

class ToggleSetting extends Controller
{
    use AuthorizesAdminRequestsTrait;

    public function __construct(
        private Configure $model,
        private ModeSwitcher $mode,
        ?Input $input
    ) {
        parent::__construct($input);
    }

    public function execute(): bool
    {
        $this->authorizeManageOptions();
        /** @var Input $input */
        $input = $this->getInput();
        /** @var string|null $setting */
        $setting = $input->get('setting');

        // The dashboard's Optimization switch is the site's mode, with what goes with switching it: the page cache
        // too, while Integrate mode switcher is on
        if ($setting === Settings::OPTIMIZE_ENABLE->value) {
            if (check_ajax_referer($setting)) {
                $this->mode->isProduction() ? $this->mode->setDevelopment() : $this->mode->setProduction();
            }

            $production = $this->mode->isProduction();

            echo json_encode([
                'class' => $production ? 'enabled' : 'disabled',
                'mode' => $production ? __('Production', 'jch-optimize') : __('Development', 'jch-optimize'),
            ] + $this->modeSwitcherState());

            return true;
        }

        // The dashboard's Page Cache icon is the Mode Switcher's page cache switch
        if ($setting === 'integrated_page_cache_enable') {
            if (check_ajax_referer($setting)) {
                $this->mode->setPageCacheEnabled(!$this->mode->isPageCacheEnabled());
            }

            $state = $this->modeSwitcherState();

            echo json_encode(['class' => $state['pageCache'], 'class2' => '', 'auto' => false] + $state);

            return true;
        }

        if (check_ajax_referer($setting)) {
            $this->model->toggleSetting($setting);
        }

        /** @var string|null $currentSettingValue */
        $currentSettingValue = $this->model->getState()->get($setting);

        $class = $currentSettingValue ? 'enabled' : 'disabled';
        $class2 = '';
        $auto = false;

        if ($setting == 'pro_reduce_unused_css') {
            $class2 = $this->model->getState()->get('optimizeCssDelivery_enable') ? 'enabled' : 'disabled';
        }

        if ($setting == 'optimizeCssDelivery_enable') {
            $class2 = $this->model->getState()->get('pro_reduce_unused_css') ? 'enabled' : 'disabled';
        }

        if ($setting == 'combine_files_enable' && $currentSettingValue) {
            $auto = $this->getEnabledAutoSetting();
        }

        echo json_encode(['class' => $class, 'class2' => $class2, 'auto' => $auto]);

        return true;
    }

    /**
     * What the admin bar's Mode Switcher and the dashboard's Page Cache icon show, for the page to update them
     *
     * @return array{status: string, pageCache: string, pageCacheStatus: string}
     */
    private function modeSwitcherState(): array
    {
        $pageCache = $this->mode->isPageCacheEnabled();

        return [
            'status' => $this->mode->status(),
            'pageCache' => $pageCache ? 'enabled' : 'disabled',
            'pageCacheStatus' => $pageCache ? __('Enabled', 'jch-optimize') : __('Disabled', 'jch-optimize'),
        ];
    }

    private function getEnabledAutoSetting(): ?string
    {
        $level = Icons::currentAutoSetting(new SettingsRegistry($this->model->getState()));
        $autoSettings = ['minimum', 'intermediate', 'average', 'deluxe', 'premium', 'optimum'];

        return $level === null ? null : $autoSettings[$level - 1];
    }
}
