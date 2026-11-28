<?php

/**
 * JCH Optimize - Performs several front-end optimizations for fast downloads
 *
 * @package   jchoptimize/wordpress-platform
 * @author    Samuel Marshall <samuel@jch-optimize.net>
 * @copyright Copyright (c) 2025 Samuel Marshall / JCH Optimize
 * @license   GNU/GPLv3, or later. See LICENSE file
 *
 * If LICENSE file missing, see <http://www.gnu.org/licenses/>.
 */

namespace JchOptimize\WordPress\Model;

use Exception;
use JchOptimize\Core\Admin\IconButton;
use JchOptimize\Core\Cache\CacheAdapter;
use JchOptimize\Core\Model\CacheMaintainer;
use JchOptimize\Core\Platform\PathsInterface;
use JchOptimize\Core\Rum\Alert;
use JchOptimize\Core\Rum\CollectionState;
use JchOptimize\Core\Rum\DashboardState;
use JchOptimize\Core\Rum\DashboardStatus;
use JchOptimize\Core\Rum\DeviceClass;
use JchOptimize\Core\Rum\RegressionState;
use JchOptimize\Core\Rum\VisitorDataState;
use JchOptimize\Core\Settings\Settings;
use JchOptimize\Core\Settings\SettingsRegistry;
use JchOptimize\Core\Settings\SettingsSchema;
use JchOptimize\WordPress\Plugin\Updater;

use function __;
use function _n;
use function add_query_arg;
use function admin_url;
use function array_map;
use function array_merge;
use function array_slice;
use function count;
use function esc_attr;
use function esc_attr__;
use function implode;
use function sprintf;
use function strlen;

class NotificationIcons
{
    /** How many regressions the Page Experience regressions tile lists when hovered */
    private const REGRESSIONS_SHOWN = 5;

    /**
     * @param \Closure(): CacheMaintainer $cacheMaintainer Built only when the tiles are, since it connects to the
     *                                                   cache storage
     * @param ?\Closure(): DashboardStatus $pageExperience Null in the free edition, which has no Page Experience
     */
    public function __construct(
        private SettingsRegistry $params,
        private Updater $updater,
        private \Closure $cacheMaintainer,
        private OtherPageCaches $otherPageCaches,
        private PathsInterface $paths,
        private ?\Closure $pageExperience = null
    ) {
    }

    /**
     * @return list<IconButton>
     */
    public function getNotificationIcons(): array
    {
        $updateAvailable = $this->updater->updateAvailable();
        $buttons = [
            new IconButton(
                id: 'plugin-status',
                name: $updateAvailable
                    ? __('Plugin update available', 'jch-optimize')
                    : __('Plugin is up to date', 'jch-optimize'),
                icon: 'fa fa-plug',
                link: admin_url('update-core.php'),
                class: [$updateAvailable ? 'danger' : 'success']
            ),
        ];

        $configurationsUrl = add_query_arg(
            ['page' => 'jch_optimize', 'tab' => 'configurations'],
            admin_url('options-general.php')
        );

        if ((new \JchOptimize\WordPress\Service\Edition())->isPro()) {
            $missing = strlen($this->params->getString(Settings::PRO_DOWNLOADID)) < 32;
            $buttons[] = new IconButton(
                id: 'download-id-status',
                name: $missing ? __('Download ID missing', 'jch-optimize') : __('Download ID entered', 'jch-optimize'),
                icon: 'fa fa-id-badge',
                link: "{$configurationsUrl}#general",
                class: [$missing ? 'danger' : 'success']
            );
        }

        $pageCacheEnabled = $this->params->isEnabled(Settings::CACHE_ENABLE);
        $buttons[] = new IconButton(
            id: 'page-cache-status',
            name: $pageCacheEnabled ? __('Page Cache enabled', 'jch-optimize') : __('Page Cache disabled', 'jch-optimize'),
            icon: 'fa fa-archive',
            link: "{$configurationsUrl}#page-cache",
            class: [$pageCacheEnabled ? 'success' : 'danger']
        );

        $buttons[] = $this->configureHelpersButton("{$configurationsUrl}#general");

        try {
            $buttons[] = $this->cacheStorageButton("{$configurationsUrl}#general", ($this->cacheMaintainer)());
        } catch (Exception) {
        }

        $buttons[] = $this->otherPageCachesButton();

        if ($this->pageExperience !== null) {
            try {
                $state = ($this->pageExperience)()->state();
                $buttons = array_merge(
                    $buttons,
                    $this->pageExperienceButtons($state, "{$configurationsUrl}#page-experience")
                );
            } catch (Exception) {
            }
        }

        return $buttons;
    }

    /**
     * Whether Page Experience is on, whether it has found regressions, and whether visitors' measurements arrive
     *
     * @param string $settingsUrl Measure page experience is on the Page Experience tab of Configurations
     *
     * @return list<IconButton>
     */
    private function pageExperienceButtons(DashboardState $state, string $settingsUrl): array
    {
        $reportUrl = admin_url('options-general.php?page=jch_optimize&tab=pageexperience');
        $notCollecting = esc_attr__(
            'Page Experience isn\'t measuring your visitors. Turn on Measure page experience on the Page Experience tab of Configurations.',
            'jch-optimize'
        );

        $id = 'page-experience-status';
        $icon = 'fa fa-heartbeat';
        $buttons = [
            match ($state->collection) {
                CollectionState::On => new IconButton(
                    $id,
                    __('Page Experience on', 'jch-optimize'),
                    $icon,
                    $reportUrl,
                    class: ['success']
                ),
                CollectionState::Off => new IconButton(
                    $id,
                    __('Page Experience off', 'jch-optimize'),
                    $icon,
                    $settingsUrl,
                    class: ['warning'],
                    tooltip: esc_attr__(
                        'Page Experience measures how fast your pages are for real visitors and tells you when they get slower. Turn on Measure page experience on the Page Experience tab of Configurations.',
                        'jch-optimize'
                    )
                ),
                CollectionState::NeedsMySql => new IconButton(
                    $id,
                    __('Page Experience needs MySQL', 'jch-optimize'),
                    $icon,
                    $settingsUrl,
                    class: ['danger'],
                    tooltip: esc_attr__(
                        'Measure page experience is on, but Page Experience keeps its measurements in a MySQL or MariaDB database and your site uses another kind, so nothing is measured. Turn it off on the Page Experience tab of Configurations.',
                        'jch-optimize'
                    )
                ),
            },
        ];

        $id = 'page-experience-regressions-status';
        $icon = 'fa fa-chart-line';
        $buttons[] = match ($state->regressions) {
            RegressionState::NotCollecting => new IconButton(
                $id,
                __('Regressions not checked', 'jch-optimize'),
                $icon,
                $settingsUrl,
                class: ['disabled'],
                tooltip: $notCollecting
            ),
            RegressionState::NoBaseline => new IconButton(
                $id,
                __('No baseline set', 'jch-optimize'),
                $icon,
                $reportUrl,
                class: ['warning'],
                tooltip: esc_attr__(
                    'Page Experience finds regressions by comparing the last seven days with a baseline, a period when your site was fast. Until you set one, it can\'t tell you when your site gets slower. Set it on the Page Experience tab.',
                    'jch-optimize'
                )
            ),
            RegressionState::None => new IconButton(
                $id,
                __('No regressions', 'jch-optimize'),
                $icon,
                $reportUrl,
                class: ['success']
            ),
            RegressionState::Open => new IconButton(
                $id,
                sprintf(
                    /* translators: %d: the number of open regressions */
                    _n('%d regression', '%d regressions', count($state->openRegressions), 'jch-optimize'),
                    count($state->openRegressions)
                ),
                $icon,
                $reportUrl,
                class: ['danger'],
                tooltip: esc_attr(
                    sprintf(
                        /* translators: %s: the regressions, such as "Largest Contentful Paint on mobile, on /shop" */
                        __(
                            'Visitors\' page experience is worse than the baseline: %s. The Page Experience tab shows what changed and when.',
                            'jch-optimize'
                        ),
                        $this->describeRegressions($state)
                    )
                )
            ),
        };

        $id = 'page-experience-data-status';
        $icon = 'fa fa-satellite-dish';
        $buttons[] = match ($state->visitorData) {
            VisitorDataState::NotCollecting => new IconButton(
                $id,
                __('Visitor data not collected', 'jch-optimize'),
                $icon,
                $settingsUrl,
                class: ['disabled'],
                tooltip: $notCollecting
            ),
            VisitorDataState::NoneYet => new IconButton(
                $id,
                __('No visitor data yet', 'jch-optimize'),
                $icon,
                $reportUrl,
                class: ['warning'],
                tooltip: esc_attr__(
                    'No visitor has been measured since Page Experience was turned on. On a site with few visitors this can take a day. If nothing arrives, clear any cache that still serves pages from before it was turned on, such as a CDN\'s or another caching plugin\'s, or raise the share of page views measured on the Page Experience tab of Configurations.',
                    'jch-optimize'
                )
            ),
            VisitorDataState::Stale => new IconButton(
                $id,
                __('No data in 2 days', 'jch-optimize'),
                $icon,
                $reportUrl,
                class: ['danger'],
                tooltip: esc_attr(
                    sprintf(
                        /* translators: %s: the day the last measurement arrived, such as 2026-11-20 */
                        __(
                            'No visitor measurements arrived today or yesterday (UTC); the last came on %s. Pages are only measured while JCH Optimize is in Production mode, so check that it hasn\'t been left in Development mode, and that a cache, such as a CDN\'s or another caching plugin\'s, isn\'t serving pages without the Page Experience script. On a site with few visitors, raise the share of page views measured on the Page Experience tab of Configurations.',
                            'jch-optimize'
                        ),
                        (string)$state->latestDataDay
                    )
                )
            ),
            VisitorDataState::Arriving => new IconButton(
                $id,
                __('Visitor data arriving', 'jch-optimize'),
                $icon,
                $reportUrl,
                class: ['success']
            ),
        };

        return $buttons;
    }

    /**
     * The worst open regressions, such as "Largest Contentful Paint on mobile, on the whole site"
     */
    private function describeRegressions(DashboardState $state): string
    {
        $shown = array_map(
            fn(Alert $alert): string => sprintf(
                /* translators: 1: a metric, 2: on mobile or on desktop, 3: a page, or the whole site */
                __('%1$s %2$s, on %3$s', 'jch-optimize'),
                $alert->metric->label(),
                $alert->device === DeviceClass::Mobile
                    ? __('on mobile', 'jch-optimize')
                    : __('on desktop', 'jch-optimize'),
                $alert->isSite() ? __('the whole site', 'jch-optimize') : $alert->pagePath
            ),
            array_slice($state->openRegressions, 0, self::REGRESSIONS_SHOWN)
        );
        $more = count($state->openRegressions) - count($shown);

        if ($more > 0) {
            /* translators: %d: how many more regressions there are */
            $shown[] = sprintf(_n('and %d more', 'and %d more', $more, 'jch-optimize'), $more);
        }

        return implode('; ', $shown);
    }

    /**
     * The configure helpers load their scripts on every front-end page, but only while Debug is on, so Debug
     * decides whether a helper left switched on is actually running
     *
     * @param string $link Debug and the Elements above the fold marker are on the General tab
     */
    private function configureHelpersButton(string $link): IconButton
    {
        $id = 'configure-helpers-status';
        $icon = 'fa fa-bug';

        if (!$this->params->isEnabled(Settings::DEBUG)) {
            return new IconButton($id, __('Debug mode off', 'jch-optimize'), $icon, $link, class: ['success']);
        }

        if (
            $this->params->isEnabled(Settings::ELEMENTS_ABOVE_FOLD_MARKER)
            || $this->params->isEnabled(Settings::CRITICAL_CSS_CONFIGURE_HELPER)
        ) {
            return new IconButton(
                $id,
                __('Configure helpers on', 'jch-optimize'),
                $icon,
                $link,
                class: ['danger'],
                tooltip: esc_attr__(
                    'The Elements above the fold marker or the Critical CSS Configure helper is loading its script on every page of your site. These helpers are for configuring JCH Optimize and shouldn\'t be left on in production. Turn them off, or turn off Debug Plugin on the General tab of Configurations.',
                    'jch-optimize'
                )
            );
        }

        return new IconButton(
            $id,
            __('Debug mode on', 'jch-optimize'),
            $icon,
            $link,
            class: ['warning'],
            tooltip: esc_attr__(
                'Debug Plugin is meant for troubleshooting and configuring JCH Optimize. Turn it off on the General tab of Configurations when you\'re done.',
                'jch-optimize'
            )
        );
    }

    /**
     * @param string $link Cache storage is on the General tab
     */
    private function cacheStorageButton(string $link, CacheMaintainer $cacheMaintainer): IconButton
    {
        $adapterName = match ($this->params->getEnum(SettingsSchema::cacheAdapter())) {
            CacheAdapter::Filesystem => __('Filesystem', 'jch-optimize'),
            CacheAdapter::Memcached => 'Memcached',
            CacheAdapter::Apcu => 'APCu',
            CacheAdapter::Redis => 'Redis',
        };
        $id = 'cache-storage-status';
        $icon = 'fa fa-database';

        if ($cacheMaintainer->isUsingFallbackStorage()) {
            return new IconButton(
                $id,
                /* translators: %s: the cache storage, such as Redis */
                sprintf(__('%s unavailable', 'jch-optimize'), $adapterName),
                $icon,
                $link,
                class: ['danger'],
                tooltip: esc_attr(
                    sprintf(
                        /* translators: %s: the cache storage, such as Redis */
                        __(
                            'JCH Optimize can\'t connect to the %s cache storage and is using the filesystem instead. Check the Cache storage settings on the General tab of Configurations, and that the server is running.',
                            'jch-optimize'
                        ),
                        $adapterName
                    )
                )
            );
        }

        return new IconButton(
            $id,
            /* translators: %s: the cache storage, such as Redis */
            sprintf(__('Cache storage: %s', 'jch-optimize'), $adapterName),
            $icon,
            $link,
            class: ['success']
        );
    }

    /**
     * Another page cache on the site serves JCH Optimize's pages, or caches them before they are optimized: shown in
     * red, with the plugins named. Replaced the plugin order tile (2026-11-24): JCH Optimize's page cache no longer
     * needs to load before other caching plugins, and a plugin such as FluentSMTP that always puts itself first kept
     * the order "wrong" whatever was clicked.
     */
    private function otherPageCachesButton(): IconButton
    {
        $id = 'other-page-caches-status';
        $icon = 'fa fa-clone';
        $names = $this->otherPageCaches->names();

        if ($names === []) {
            return new IconButton(
                $id,
                __('No other page cache', 'jch-optimize'),
                $icon,
                admin_url('plugins.php'),
                class: ['success']
            );
        }

        return new IconButton(
            $id,
            __('Other page cache active', 'jch-optimize'),
            $icon,
            admin_url('plugins.php'),
            class: ['danger'],
            tooltip: esc_attr(sprintf(
                /* translators: %s: the names of other page caching plugins */
                __('Another page cache is active on this site: %s. Deactivate it: it conflicts with JCH Optimize, and visitors can be served pages cached before JCH Optimize optimized them, or pages that stay out of date after you change its settings.', 'jch-optimize'),
                implode(', ', $names)
            ))
        );
    }
}
