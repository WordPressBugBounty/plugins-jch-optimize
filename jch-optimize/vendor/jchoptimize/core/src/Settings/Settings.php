<?php

/**
 * JCH Optimize - Performs several front-end optimizations for fast downloads
 *
 * @package   jchoptimize/core
 * @author    Samuel Marshall <samuel@jch-optimize.net>
 * @copyright Copyright (c) 2022 Samuel Marshall / JCH Optimize
 * @license   GNU/GPLv3, or later. See LICENSE file
 *
 *  If LICENSE file missing, see <http://www.gnu.org/licenses/>.
 */

declare(strict_types=1);

namespace JchOptimize\Core\Settings;

enum Settings: string
{
    case CACHE_RANDOM_KEY = 'cache_random_key';
    case DEBUG = 'debug';
    case DISABLE_LOGGED_IN_USERS = 'disable_logged_in_users';
    case ELEMENTS_ABOVE_FOLD_HOME = 'elements_above_fold_home';
    case ELEMENTS_ABOVE_FOLD = 'elements_above_fold';
    case ELEMENTS_ABOVE_FOLD_PER_PAGE = 'elements_above_fold_per_page';
    case ELEMENTS_ABOVE_FOLD_MARKER = 'elements_above_fold_marker';
    case MENUEXCLUDEDURL = 'menuexcludedurl';
    case MENUEXCLUDED = 'menuexcluded';
    case CACHE_STORAGE_ADAPTER = 'pro_cache_storage_adapter';
    case MEMCACHED_SERVER_HOST = 'memcached_server_host';
    case MEMCACHED_SERVER_PORT = 'memcached_server_port';
    case REDIS_SERVER_HOST = 'redis_server_host';
    case REDIS_SERVER_PORT = 'redis_server_port';
    case REDIS_SERVER_PASSWORD = 'redis_server_password';
    case REDIS_SERVER_DATABASE = 'redis_server_database';
    case CACHE_LIFETIME = 'cache_lifetime';
    case DELETE_EXPIRY = 'delete_expiry';
    case RECACHE_BASE_URL = 'recache_base_url';
    case RECACHE_CRAWL_LIMIT = 'recache_crawl_limit';
    case RECACHE_CONCURRENCY = 'recache_concurrency';
    case RECACHE_MAX_DEPTH = 'recache_max_depth';
    case COMBINE_FILES_ENABLE = 'combine_files_enable';
    case COMBINE_FILES = 'combine_files';
    case SMART_COMBINE = 'smart_combine';
    case HTML_MINIFY_LEVEL = 'html_minify_level';
    case HTACCESS = 'htaccess';
    case GZIP = 'gzip';
    case HTML_MINIFY = 'html_minify';
    case INCLUDE_ALL_EXTENSIONS = 'includeAllExtensions';
    case PHP_AND_EXTERNAL = 'phpAndExternal';
    case CSS = 'css';
    case CSS_MINIFY = 'css_minify';
    case REPLACE_IMPORTS = 'replaceImports';
    case INLINE_STYLE = 'inlineStyle';
    case EXCLUDE_CSS = 'excludeCss';
    case EXCLUDE_CSS_COMPONENTS = 'excludeCssComponents';
    case EXCLUDE_STYLES = 'excludeStyles';
    case EXCLUDE_ALL_STYLES = 'excludeAllStyles';
    case REMOVE_CSS = 'remove_css';
    case OPTIMIZE_CSS_DELIVERY_ENABLE = 'optimizeCssDelivery_enable';
    case REDUCE_UNUSED_CSS = 'pro_reduce_unused_css';
    case DYNAMIC_SELECTORS = 'pro_dynamic_selectors';
    case DYNAMIC_CSS_SELECTORS = 'dynamic_css_selectors';
    case CRITICAL_CSS_CONFIGURE_HELPER = 'critical_css_configure_helper';
    case CUSTOM_CSS_ENABLE = 'custom_css_enable';
    case CUSTOM_CSS = 'custom_css';
    case MOBILE_CSS = 'mobile_css';
    case DESKTOP_CSS = 'desktop_css';
    case JAVASCRIPT = 'javascript';
    case JS_MINIFY = 'js_minify';
    case INLINE_SCRIPTS = 'inlineScripts';
    case BOTTOM_JS = 'bottom_js';
    case LOAD_ASYNCHRONOUS = 'loadAsynchronous';
    case EXCLUDE_JS_PEO = 'excludeJs_peo';
    case EXCLUDE_JS_COMPONENTS_PEO = 'excludeJsComponents_peo';
    case EXCLUDE_SCRIPTS_PEO = 'excludeScripts_peo';
    case EXCLUDE_ALL_SCRIPTS = 'excludeAllScripts';
    case REMOVE_JS = 'remove_js';
    case REDUCE_UNUSED_JS_ENABLE = 'pro_reduce_unused_js_enable';
    case CRITICAL_JS = 'pro_criticalJs';
    case CRITICAL_SCRIPTS = 'pro_criticalScripts';
    case CRITICAL_MODULES = 'pro_criticalModules';
    case CRITICAL_MODULES_SCRIPTS = 'pro_criticalModulesScripts';
    case PRELOAD_CRITICAL_JS = 'preload_criticalJs';
    case CRITICAL_JS_CONFIGURE_HELPER = 'critical_js_configure_helper';
    case PAGE_CACHE_LIFETIME = 'page_cache_lifetime';
    case PAGE_CACHE_BROWSER_CACHING = 'page_cache_browser_caching';
    case CACHE_PLATFORM = 'pro_cache_platform';
    case PAGE_CACHE_EXCLUDE_FORM_USERS = 'page_cache_exclude_form_users';
    case CACHE_EXCLUDE = 'cache_exclude';
    case CACHE_EXCLUDE_MENU = 'cache_exclude_menu';
    case CACHE_EXCLUDE_COMPONENT = 'cache_exclude_component';
    case PAGE_CACHE_IGNORE_QUERY_VALUES = 'page_cache_ignore_query_values';
    case CAPTURE_CACHE_ENABLE = 'pro_capture_cache_enable';
    case CF_ENABLE = 'cf_enable';
    case CF_API_TOKEN = 'cf_api_token';
    case CF_ZONE_ID = 'cf_zone_id';
    case CF_MODE_SWITCHER_INTEGRATION = 'cf_mode_switcher_integration';
    case PAGE_CACHE_INTEGRATION = 'pro_page_cache_integration';
    case PAGE_CACHE_INTEGRATION_ENABLE = 'pro_page_cache_integration_enable';
    case IMG_ATTRIBUTES_ENABLE = 'img_attributes_enable';
    case CSG_ENABLE = 'csg_enable';
    case CSG_DIRECTION = 'csg_direction';
    case CSG_WRAP_IMAGES = 'csg_wrap_images';
    case CSG_EXCLUDE_IMAGES = 'csg_exclude_images';
    case CSG_INCLUDE_IMAGES = 'csg_include_images';
    case LAZYLOAD_ENABLE = 'lazyload_enable';
    case LAZYLOAD_IFRAME = 'pro_lazyload_iframe';
    case USE_YOUTUBE_FACADE = 'use_youtube_facade';
    case LAZYLOAD_AUDIOVIDEO = 'pro_lazyload_audiovideo';
    case LAZYLOAD_BGIMAGES = 'pro_lazyload_bgimages';
    case EXCLUDE_LAZY_LOAD = 'excludeLazyLoad';
    case EXCLUDE_LAZY_LOAD_FOLDERS = 'pro_excludeLazyLoadFolders';
    case EXCLUDE_LAZY_LOAD_CLASS = 'pro_excludeLazyLoadClass';
    case INCLUDE_LAZY_LOAD = 'includeLazyLoad';
    case INCLUDE_LAZY_LOAD_FOLDERS = 'includeLazyLoadFolders';
    case INCLUDE_LAZY_LOAD_CLASS = 'includeLazyLoadClass';
    case HTTP2_PUSH_ENABLE = 'http2_push_enable';
    case HTTP2_FILE_TYPES = 'pro_http2_file_types';
    case HTTP2_PRELOAD_MODULES = 'pro_http2_preload_modules';
    case HTTP2_INCLUDE = 'pro_http2_include';
    case HTTP2_EXCLUDE = 'pro_http2_exclude';
    case LCP_IMAGES_ENABLE = 'pro_lcp_images_enable';
    case LCP_IMAGES = 'pro_lcp_images';
    case LCP_IDENTIFIERS = 'pro_lcp_identifiers';
    case LCP_IMAGES_MOBILE = 'lcp_images_mobile';
    case LCP_IMAGES_DESKTOP = 'lcp_images_desktop';
    case OPTIMIZE_FONTS_ENABLE = 'pro_optimizeFonts_enable';
    case FORCE_SWAP_POLICY = 'pro_force_swap_policy';
    case OPTIMIZE_FONT_FILES = 'pro_optimize_font_files';
    case PRECONNECT_DOMAINS_ENABLE = 'pro_preconnect_domains_enable';
    case PRECONNECT_DOMAINS = 'pro_preconnect_domains';
    case DNS_PREFETCH_DOMAINS = 'dns_prefetch_domains';
    case COOKIELESSDOMAIN_ENABLE = 'cookielessdomain_enable';
    case CDN_SCHEME = 'cdn_scheme';
    case COOKIELESSDOMAIN = 'cookielessdomain';
    case STATICFILES = 'staticfiles';
    case CUSTOMCDNEXTENSIONS = 'pro_customcdnextensions';
    case COOKIELESSDOMAIN_2 = 'pro_cookielessdomain_2';
    case STATICFILES_2 = 'pro_staticfiles_2';
    case COOKIELESSDOMAIN_3 = 'pro_cookielessdomain_3';
    case STATICFILES_3 = 'pro_staticfiles_3';
    case IGNORE_OPTIMIZED = 'ignore_optimized';
    case NEXT_GEN_IMAGES = 'pro_next_gen_images';
    case GEN_AVIF_IMAGES = 'gen_avif_images';
    case LOAD_AVIF_WEBP_IMAGES = 'load_avif_webp_images';
    case LOAD_WEBP_IMAGES = 'pro_load_webp_images';
    case LOAD_AVIF_IMAGES = 'load_avif_images';
    case UNSUPPORTED_BROWSERS_POLICY = 'unsupported_browsers_policy';
    case GEN_RESPONSIVE_IMAGES = 'pro_gen_responsive_images';
    case LOAD_RESPONSIVE_IMAGES = 'pro_load_responsive_images';
    case RESPONSIVE_IMAGE_WIDTHS = 'responsive_image_widths';
    case REPLACE_SRCSET_RESPONSIVE = 'replace_srcset_responsive';
    case CROPGRAVITY = 'cropgravity';
    case LOSSY = 'lossy';
    case SAVE_METADATA = 'save_metadata';
    case QUALITY = 'quality';
    case API_CONCURRENCY = 'pro_api_concurrency';
    case API_NUM_FILES = 'pro_api_num_files';
    case API_MAX_SIZE = 'pro_api_max_size';
    case API_CONNECTION_TIMEOUT = 'api_connection_timeout';
    case API_BASE_URL = 'pro_api_base_url';
    case API_CRAWL_LIMIT = 'pro_api_crawl_limit';
    case API_RESIZE_MODE = 'pro_api_resize_mode';
    case RECURSIVE = 'recursive';
    case REDUCE_DOM = 'pro_reduce_dom';
    case HTML_SECTIONS = 'pro_html_sections';
    case REDUCE_DOM_IDENTIFIERS = 'reduce_dom_identifiers';
    case REDUCE_DOM_EXCLUDE_IDENTIFIERS = 'reduce_dom_exclude_identifiers';
    case REDUCE_DOM_ABOVE_FOLD_IDENTIFIERS = 'reduce_dom_above_fold_identifiers';
    case CACHE_ENABLE = 'cache_enable';
    case CSG_FILE_OUTPUT = 'csg_file_output';
    case DEFER_JS = 'defer_js';
    case DELETE_EXPIRY_MODE = 'delete_expiry_mode';
    case DONTMOVE_JS = 'dontmoveJs';
    case DONTMOVE_SCRIPTS = 'dontmoveScripts';
    case EXCLUDE_JS = 'excludeJs';
    case EXCLUDE_JS_COMPONENTS = 'excludeJsComponents';
    case EXCLUDE_SCRIPTS = 'excludeScripts';
    case LAZYLOAD_AUTOSIZE = 'lazyload_autosize';
    case ORDER_PLUGIN = 'order_plugin';
    case PAGE_CACHE_SELECT = 'page_cache_select';
    case PRO_DOWNLOADID = 'pro_downloadid';
    case PRO_EXCLUDE_LAZY_LOAD = 'pro_excludeLazyLoad';
    case RECACHE_DELETE_CACHE = 'recache_delete_cache';
    case RECACHE_FREQUENCY = 'recache_frequency';
    case TRY_CATCH = 'try_catch';
    case TEST_RUNNING = 'test_running';
    case CRITICAL_JS_CONFIGURE_HELPER_ITEMS = 'criticalJs_configure_helper';
    case CRITICAL_MODULES_CONFIGURE_HELPER = 'criticalModules_configure_helper';
    case CRITICAL_SCRIPTS_CONFIGURE_HELPER = 'criticalScripts_configure_helper';
    case CRITICAL_MODULES_SCRIPTS_CONFIGURE_HELPER = 'criticalModulesScripts_configure_helper';
    case DEFER_CRITICAL_JS = 'pro_defer_criticalJs';

    public function default(): mixed
    {
        return match ($this) {
            self::CACHE_RANDOM_KEY => '',
            self::DEBUG => '0',
            self::DISABLE_LOGGED_IN_USERS => '1',
            self::ELEMENTS_ABOVE_FOLD_HOME => '',
            self::ELEMENTS_ABOVE_FOLD => '300',
            self::ELEMENTS_ABOVE_FOLD_PER_PAGE => array (
            ),
            self::ELEMENTS_ABOVE_FOLD_MARKER => '0',
            self::MENUEXCLUDEDURL => array (
            ),
            self::MENUEXCLUDED => array (
            ),
            self::CACHE_STORAGE_ADAPTER => 'filesystem',
            self::MEMCACHED_SERVER_HOST => '127.0.0.1',
            self::MEMCACHED_SERVER_PORT => '11211',
            self::REDIS_SERVER_HOST => '127.0.0.1',
            self::REDIS_SERVER_PORT => '6379',
            self::REDIS_SERVER_PASSWORD => '',
            self::REDIS_SERVER_DATABASE => '0',
            self::CACHE_LIFETIME => '900',
            self::DELETE_EXPIRY => '1',
            self::RECACHE_BASE_URL => '',
            self::RECACHE_CRAWL_LIMIT => '100',
            self::RECACHE_CONCURRENCY => '10',
            self::RECACHE_MAX_DEPTH => '3',
            self::COMBINE_FILES_ENABLE => '1',
            self::COMBINE_FILES => '0',
            self::SMART_COMBINE => '0',
            self::HTML_MINIFY_LEVEL => '0',
            self::HTACCESS => '2',
            self::GZIP => '0',
            self::HTML_MINIFY => '0',
            self::INCLUDE_ALL_EXTENSIONS => '0',
            self::PHP_AND_EXTERNAL => '0',
            self::CSS => '1',
            self::CSS_MINIFY => '0',
            self::REPLACE_IMPORTS => '0',
            self::INLINE_STYLE => '0',
            self::EXCLUDE_CSS => array (
            ),
            self::EXCLUDE_CSS_COMPONENTS => array (
            ),
            self::EXCLUDE_STYLES => array (
            ),
            self::EXCLUDE_ALL_STYLES => '0',
            self::REMOVE_CSS => array (
            ),
            self::OPTIMIZE_CSS_DELIVERY_ENABLE => '0',
            self::REDUCE_UNUSED_CSS => '0',
            self::DYNAMIC_SELECTORS => array (
            ),
            self::DYNAMIC_CSS_SELECTORS => array (
            ),
            self::CRITICAL_CSS_CONFIGURE_HELPER => '0',
            self::CUSTOM_CSS_ENABLE => '0',
            self::CUSTOM_CSS => '',
            self::MOBILE_CSS => '',
            self::DESKTOP_CSS => '',
            self::JAVASCRIPT => '1',
            self::JS_MINIFY => '0',
            self::INLINE_SCRIPTS => '0',
            self::BOTTOM_JS => '0',
            self::LOAD_ASYNCHRONOUS => '0',
            self::EXCLUDE_JS_PEO => array (
            ),
            self::EXCLUDE_JS_COMPONENTS_PEO => array (
            ),
            self::EXCLUDE_SCRIPTS_PEO => array (
            ),
            self::EXCLUDE_ALL_SCRIPTS => '0',
            self::REMOVE_JS => array (
            ),
            self::REDUCE_UNUSED_JS_ENABLE => '0',
            self::CRITICAL_JS => array (
            ),
            self::CRITICAL_SCRIPTS => array (
            ),
            self::CRITICAL_MODULES => array (
            ),
            self::CRITICAL_MODULES_SCRIPTS => array (
            ),
            self::PRELOAD_CRITICAL_JS => '0',
            self::CRITICAL_JS_CONFIGURE_HELPER => '',
            self::PAGE_CACHE_LIFETIME => '900',
            self::PAGE_CACHE_BROWSER_CACHING => '0',
            self::CACHE_PLATFORM => '0',
            self::PAGE_CACHE_EXCLUDE_FORM_USERS => '1',
            self::CACHE_EXCLUDE => array (
            ),
            self::CACHE_EXCLUDE_MENU => array (
            ),
            self::CACHE_EXCLUDE_COMPONENT => array (
            0 => 'com_ajax',
            ),
            self::PAGE_CACHE_IGNORE_QUERY_VALUES => array (
            ),
            self::CAPTURE_CACHE_ENABLE => '0',
            self::CF_ENABLE => '0',
            self::CF_API_TOKEN => '',
            self::CF_ZONE_ID => '',
            self::CF_MODE_SWITCHER_INTEGRATION => '1',
            self::PAGE_CACHE_INTEGRATION => 'jchpagecache',
            self::PAGE_CACHE_INTEGRATION_ENABLE => '1',
            self::IMG_ATTRIBUTES_ENABLE => '0',
            self::CSG_ENABLE => '0',
            self::CSG_DIRECTION => 'vertical',
            self::CSG_WRAP_IMAGES => '0',
            self::CSG_EXCLUDE_IMAGES => array (
            ),
            self::CSG_INCLUDE_IMAGES => array (
            ),
            self::LAZYLOAD_ENABLE => '0',
            self::LAZYLOAD_IFRAME => '0',
            self::USE_YOUTUBE_FACADE => '0',
            self::LAZYLOAD_AUDIOVIDEO => '0',
            self::LAZYLOAD_BGIMAGES => '0',
            self::EXCLUDE_LAZY_LOAD => array (
            ),
            self::EXCLUDE_LAZY_LOAD_FOLDERS => array (
            ),
            self::EXCLUDE_LAZY_LOAD_CLASS => array (
            ),
            self::INCLUDE_LAZY_LOAD => array (
            ),
            self::INCLUDE_LAZY_LOAD_FOLDERS => array (
            ),
            self::INCLUDE_LAZY_LOAD_CLASS => array (
            ),
            self::HTTP2_PUSH_ENABLE => '0',
            self::HTTP2_FILE_TYPES => array (
            0 => 'style',
            1 => 'script',
            2 => 'font',
            3 => 'image',
            ),
            self::HTTP2_PRELOAD_MODULES => '1',
            self::HTTP2_INCLUDE => array (
            ),
            self::HTTP2_EXCLUDE => array (
            ),
            self::LCP_IMAGES_ENABLE => '0',
            self::LCP_IMAGES => array (
            ),
            self::LCP_IDENTIFIERS => array (
            ),
            self::LCP_IMAGES_MOBILE => array (
            ),
            self::LCP_IMAGES_DESKTOP => array (
            ),
            self::OPTIMIZE_FONTS_ENABLE => '0',
            self::FORCE_SWAP_POLICY => '1',
            self::OPTIMIZE_FONT_FILES => array (
            ),
            self::PRECONNECT_DOMAINS_ENABLE => '0',
            self::PRECONNECT_DOMAINS => array (
            ),
            self::DNS_PREFETCH_DOMAINS => array (
            ),
            self::COOKIELESSDOMAIN_ENABLE => '0',
            self::CDN_SCHEME => '0',
            self::COOKIELESSDOMAIN => '',
            self::STATICFILES => array (
            0 => 'css',
            1 => 'js',
            2 => 'jpe?g',
            3 => 'gif',
            4 => 'png',
            5 => 'ico',
            6 => 'bmp',
            7 => 'pdf',
            8 => 'webp',
            9 => 'svg',
            ),
            self::CUSTOMCDNEXTENSIONS => array (
            ),
            self::COOKIELESSDOMAIN_2 => '',
            self::STATICFILES_2 => array (
            0 => 'css',
            1 => 'js',
            2 => 'jpe?g',
            3 => 'gif',
            4 => 'png',
            5 => 'ico',
            6 => 'bmp',
            7 => 'pdf',
            8 => 'webp',
            9 => 'svg',
            ),
            self::COOKIELESSDOMAIN_3 => '',
            self::STATICFILES_3 => array (
            0 => 'css',
            1 => 'js',
            2 => 'jpe?g',
            3 => 'gif',
            4 => 'png',
            5 => 'ico',
            6 => 'bmp',
            7 => 'pdf',
            8 => 'webp',
            9 => 'svg',
            ),
            self::IGNORE_OPTIMIZED => '1',
            self::NEXT_GEN_IMAGES => '1',
            self::GEN_AVIF_IMAGES => '1',
            self::LOAD_AVIF_WEBP_IMAGES => '0',
            self::LOAD_WEBP_IMAGES => '1',
            self::LOAD_AVIF_IMAGES => '1',
            self::UNSUPPORTED_BROWSERS_POLICY => '0',
            self::GEN_RESPONSIVE_IMAGES => '1',
            self::LOAD_RESPONSIVE_IMAGES => '0',
            self::RESPONSIVE_IMAGE_WIDTHS => array (
            'mobile' => '480',
            'tablet' => '768',
            ),
            self::REPLACE_SRCSET_RESPONSIVE => '0',
            self::CROPGRAVITY => array (
            ),
            self::LOSSY => '1',
            self::SAVE_METADATA => '0',
            self::QUALITY => '85',
            self::API_CONCURRENCY => '5',
            self::API_NUM_FILES => '',
            self::API_MAX_SIZE => '2M',
            self::API_CONNECTION_TIMEOUT => '30',
            self::API_BASE_URL => '',
            self::API_CRAWL_LIMIT => '15',
            self::API_RESIZE_MODE => 'manual',
            self::RECURSIVE => '1',
            self::REDUCE_DOM => '0',
            self::HTML_SECTIONS => array (
            0 => 'header',
            1 => 'nav',
            2 => 'main',
            3 => 'article',
            4 => 'section',
            5 => 'aside',
            6 => 'footer',
            ),
            self::REDUCE_DOM_IDENTIFIERS => array (
            ),
            self::REDUCE_DOM_EXCLUDE_IDENTIFIERS => array (
            ),
            self::REDUCE_DOM_ABOVE_FOLD_IDENTIFIERS => array (
            ),
            self::CACHE_ENABLE => '0',
            self::CSG_FILE_OUTPUT => 'png',
            self::DEFER_JS => '0',
            self::DELETE_EXPIRY_MODE => '0',
            self::DONTMOVE_JS => array (
            ),
            self::DONTMOVE_SCRIPTS => array (
            ),
            self::EXCLUDE_JS => array (
            ),
            self::EXCLUDE_JS_COMPONENTS => array (
            ),
            self::EXCLUDE_SCRIPTS => array (
            ),
            self::LAZYLOAD_AUTOSIZE => '0',
            self::ORDER_PLUGIN => '1',
            self::PAGE_CACHE_SELECT => 'jchpagecache',
            self::PRO_DOWNLOADID => '',
            self::PRO_EXCLUDE_LAZY_LOAD => array (
            ),
            self::RECACHE_DELETE_CACHE => '1',
            self::RECACHE_FREQUENCY => '1',
            self::TRY_CATCH => '0',
            self::TEST_RUNNING => '0',
            self::CRITICAL_JS_CONFIGURE_HELPER_ITEMS => [],
            self::CRITICAL_MODULES_CONFIGURE_HELPER => [],
            self::CRITICAL_SCRIPTS_CONFIGURE_HELPER => [],
            self::CRITICAL_MODULES_SCRIPTS_CONFIGURE_HELPER => [],
            self::DEFER_CRITICAL_JS => '0',
        };
    }
}
