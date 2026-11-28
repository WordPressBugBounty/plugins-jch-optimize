=== JCH Optimize ===

Contributors: codealfa
Tags: pagespeed, performance, cache, core web vitals, minify
Tested up to: 7.1.5
Stable tag: 7.0.0
License: GPLv3 or later
Requires at least: 6.7.0
Requires PHP: 8.2
License URI: https://www.gnu.org/licenses/gpl-3.0.html

Faster pages, better PageSpeed scores, Core Web Vitals that pass. Page cache, critical CSS, combine & minify, lazy load. No code needed.

== Description ==

**Make your WordPress site load faster, score higher on PageSpeed Insights, and pass Core Web Vitals, without editing a line of code.**

JCH Optimize optimizes each page as WordPress serves it. It combines and minifies your CSS and JavaScript, inlines the critical CSS so the page paints right away, lazy loads offscreen images, caches whole pages, and more. It targets the metrics Google measures: **Largest Contentful Paint (LCP)**, **Cumulative Layout Shift (CLS)**, **Interaction to Next Paint (INP)**, **First Contentful Paint (FCP)**, **Total Blocking Time (TBT)** and **Time to First Byte (TTFB)**.

It never modifies your theme, your plugins or your files. Deactivate it and your site is exactly as it was.

= Why speed matters =

* **Visitors stay.** Slow pages lose people before they see your content. Fast pages keep them reading, browsing and buying.
* **Better search visibility.** Google uses Core Web Vitals as part of its page experience ranking signals.
* **More conversions.** Each second you save makes it easier for visitors to sign up, check out or get in touch.

= Free features =

**Page caching**

* **Page Cache.** Serves pages from the cache without running WordPress for each visit, so the first byte arrives sooner.
* **Browser caching** for cached pages, following the cache lifetime you set.
* **Campaign-friendly caching.** Ignores ad and social tracking parameters (utm_*, fbclid, gclid, msclkid) so links from campaigns still get the cached page.
* **Leaves personal pages out.** Logged-in users and visitors who just submitted a form, such as a WooCommerce cart, aren't served cached pages.
* **Scheduled cleanup** of expired cache, run by WP-Cron instead of slowing down visitors' page loads.
* **Editors can clear the cache** from Tools > Page Cache, without access to the settings.

**CSS and JavaScript**

* **Automatic Settings.** Six levels from Minimum to Optimum set up file optimization for you. Start at Minimum and move up.
* **Combine and minify** CSS, JavaScript and HTML to cut file sizes and requests.
* **Optimize CSS Delivery.** Extracts the critical CSS for the top of each page, inlines it, and loads the rest without blocking rendering. This addresses PageSpeed's render-blocking resources warning.
* **Dynamic CSS Selectors.** Keeps styles for menus, sliders and other elements that JavaScript adds after the page loads in the critical CSS.
* **Defer JavaScript** or move it to the bottom of the page.
* **Remove CSS and JavaScript files** your pages don't need.
* **Custom, mobile and desktop CSS**, added after your combined CSS so it takes precedence.
* **Exclusions** for files, plugins and pages that need to be left alone.

**Images**

* **Lazy load images** below the first screen, so they load only when the visitor scrolls near them.
* **Add width and height attributes** to images that are missing them, preventing layout shifts (CLS).
* **Sprite Generator.** Combines small background images into one file.

**Delivery**

* **GZip compression and browser caching** rules written to .htaccess for you.
* **CDN / cookieless domain** support to serve static files from another domain.
* **HTTP/2 Preload** for JavaScript modules and the files you choose.

**Built to be safe**

* **Development / Production Mode Switcher** in the admin bar: switch optimization off while you work on your site, then back on, with the settings pages still available.
* **Dashboard** with an optimization snapshot and notifications, including a warning when another page caching plugin is active.
* **Logs** that tell you why a page wasn't optimized or cached.

= Go further with JCH Optimize Pro =

The free version gets you a long way. **[JCH Optimize Pro](https://www.jch-optimize.net/products/jch-optimize.html?platform=wordpress#g-pricing)** adds the features that move the hardest PageSpeed metrics (LCP, unused CSS and JavaScript, image delivery), plus tools that tell you how your site performs for real visitors.

* **AI-Assisted Optimization (beta).** An AI optimizes a page of your site the way an experienced person would. It tries each batch of settings on a private preview your visitors don't see, checks in a browser for anything that broke and fixes it, and measures the result with PageSpeed Insights on mobile and desktop. It keeps the settings that made the page faster and ends with a report of the scores before and after. *Needs an AI Optimization license and your own Anthropic (Claude) or OpenAI API key.*
* **Page Experience (real-user monitoring).** Measures LCP, INP, CLS, FCP and TTFB in your visitors' own browsers and charts them day by day, by device and by page. Set a baseline and get an email when your site gets slower.
* **Optimize Images.** Compresses images and creates **WebP and AVIF** versions and **responsive sizes** for phones and tablets, then serves them automatically. Scheduled optimization works through new images in the background, and your originals are always kept.
* **LCP image preloading.** Finds the image that real visitors' browsers report as each page's largest paint and loads it first, on mobile and desktop.
* **Reduce unused CSS and JavaScript.** Holds back CSS and scripts until the visitor interacts with the page, and loads analytics and ad scripts after the first paint, so they don't count against your LCP or TBT.
* **Optimize Fonts.** Hosts Google Fonts on your own site, preloads the fonts the top of the page needs, and adds size-matched fallback fonts so text doesn't jump when web fonts load.
* **Advanced lazy loading** for iframes, CSS background images, audio and video, plus a lightweight placeholder that stands in for YouTube embeds until clicked.
* **Reduce DOM size** by loading chosen sections of the page after it renders.
* **Faster, smarter caching.** Serve cached pages as static files straight from the web server, store the cache in Redis, Memcached or APCu, warm the cache with the Recache crawler, and purge the right pages automatically when you publish or update content. Other systems can purge pages through the REST API.
* **Cloudflare integration.** Purges Cloudflare's copies of your pages along with JCH Optimize's, and switches Cloudflare's Development Mode with the Mode Switcher.
* **Multiple CDN domains** and **Smart Combine** bundling for HTTP/2 and HTTP/3.
* **Ticket support.** Open a private support ticket for bugs in JCH Optimize and for anything it breaks on your site, such as a menu, a slider or a form, whether the settings came from an AI-assisted run or were set by hand.

| Feature | Free | Pro |
| --- | :---: | :---: |
| Page Cache, combine and minify, critical CSS | ✓ | ✓ |
| Lazy load images, image dimensions, Sprite Generator | ✓ | ✓ |
| GZip, browser caching, CDN (one domain), HTTP/2 Preload | ✓ | ✓ |
| AI-Assisted Optimization (with AI Optimization license) | | ✓ |
| Page Experience real-user monitoring and alerts | | ✓ |
| WebP / AVIF and responsive images | | ✓ |
| LCP image preloading | | ✓ |
| Reduce unused CSS and JavaScript | | ✓ |
| Optimize Fonts and self-hosted Google Fonts | | ✓ |
| Lazy load iframes, background images, video and YouTube | | ✓ |
| Static file page cache, Redis / Memcached / APCu, Recache crawler | | ✓ |
| Cloudflare integration, multiple CDN domains | | ✓ |
| Private ticket support for bugs and regressions | | ✓ |

**[Compare plans and upgrade to Pro »](https://www.jch-optimize.net/products/jch-optimize.html?platform=wordpress#g-pricing)**

= Get started in minutes =

1. Install and activate JCH Optimize.
2. While you configure it, switch off other page caching plugins.
3. Go to **Settings > JCH Optimize** and choose an **Automatic Settings** level. Start at Minimum, check your site, and move up while everything still looks right.
4. Switch on **Optimize CSS Delivery**, **Lazy Load Images** and the **Page Cache**.
5. Test with [PageSpeed Insights](https://pagespeed.web.dev/) or [GTmetrix](https://gtmetrix.com/). If something looks wrong, exclude the file or plugin causing it.

= Documentation =

The [documentation](https://www.jch-optimize.net/support/documentation/jch-optimize.html) explains each setting and walks you through optimizing your site, step by step.


== Installation ==

Install from your WordPress dashboard under **Plugins > Add New** by searching for "JCH Optimize". To install manually:

1. Upload the zip file and unzip it in the /wp-content/plugins/ directory.
2. Activate the plugin through the **Plugins** menu in WordPress.
3. Go to **Settings > JCH Optimize**.
4. Choose an Automatic Settings level (Minimum to Optimum) to configure file optimization, then try the other features, such as Optimize CSS Delivery, Lazy Load Images and the Page Cache. Use the Exclude options for any files, plugins or images that don't work well with the plugin.


== Frequently Asked Questions ==

= How does the plugin speed up my site? =

It changes the HTML that WordPress sends to the browser so that the page and its resources are smaller, there are fewer requests, and what the visitor sees first loads first. With the Page Cache on, pages are also served without running WordPress for each visit. The result is a faster site for your visitors and better Core Web Vitals.

= Will it break my site? =

Every optimization can be switched off, and files, plugins and pages that don't work well with an optimization can be excluded from it. Use the Mode Switcher in the admin bar to switch optimization off while you troubleshoot. JCH Optimize never changes your theme, plugin or content files.

= Can I use it with another caching plugin? =

Use only one page cache. Two page caches interfere with each other, and JCH Optimize's dashboard warns you when another one is active. If you'd rather keep your current page cache, switch off JCH Optimize's Page Cache and use its file, CSS and image optimizations alongside it.

= What's the difference between the free and Pro versions? =

The free version includes page caching, combining and minifying, critical CSS, lazy loading of images and more. Pro adds AI-Assisted Optimization, real-user Core Web Vitals monitoring, WebP/AVIF and responsive images, LCP preloading, unused CSS and JavaScript reduction, font optimization, advanced caching, Cloudflare integration and ticket support. See the comparison table above, or [compare plans](https://www.jch-optimize.net/products/jch-optimize.html?platform=wordpress#g-pricing).

= Where can I get help? =

Start with the [Troubleshooting](https://www.jch-optimize.net/support/documentation/jch-optimize/troubleshooting.html) chapter of the documentation, or ask in the [support forum](https://wordpress.org/support/plugin/jch-optimize/). Pro subscribers can also open a private support ticket on the JCH Optimize website for bugs in the plugin and for problems it causes on their site. We don't configure or optimize sites by hand: to have your site optimized for you, use Pro's AI-Assisted Optimization run. See [Getting Support](https://www.jch-optimize.net/support/documentation/jch-optimize/getting-support.html) for what support covers and what to include in a ticket.

= How do I know if it's working? =

Combining CSS and JavaScript files is on by default, so the plugin starts working as soon as you activate it. If your pages look the same, that's a good sign. To confirm, view the page source in your browser: the links to your CSS and JavaScript files are replaced by links to combined files, such as:
`/wp-content/cache/jch-optimize/assets/css/63fccd8dc82e3f5da947573d8ded3bd4.css`

= There's no CSS formatting after enabling the plugin =

View the source of your page and open the URL of the combined CSS file in your browser. By default the combined files are static files in the `/wp-content/cache/jch-optimize/assets/` folder: if the file can't be loaded, check that this folder and its files have the same permissions as the rest of your site's files (usually 755 for folders and 644 for files). If you set 'Combined files delivery' to PHP, the file is sent by WordPress itself; set it back to 'Static css and js files' to see if that solves it.

= How do I reverse the changes JCH Optimize makes to my website? =

Deactivate or uninstall the plugin. It doesn't modify any existing file or code. It only changes the HTML before it is sent to the browser. If you still see a change after deactivating it, that's caching: clear your WordPress, server, CDN and browser caches.

== Screenshots ==

1. The Dashboard: an optimization snapshot, the Automatic Settings levels, one-click feature switches and notifications about your setup.
2. Automatic Settings: six levels, from Minimum to Optimum, set up CSS and JavaScript optimization for you.
3. Optimize CSS Delivery inlines the critical CSS for the top of each page and loads the rest without blocking rendering.
4. The Page Cache list: see which pages are cached and delete them, from the settings or from Tools > Page Cache.
5. The Mode Switcher in the admin bar switches optimization off while you work on your site and back on when you're done.
6. Logs tell you why a page wasn't optimized or served from the Page Cache.
7. Pro: AI-Assisted Optimization works through your site stage by stage, trying each change on a private preview and checking it in a browser and with PageSpeed Insights before keeping it.
8. Pro: Page Experience charts the Core Web Vitals your real visitors get, by day, device and page, and emails you when your site gets slower.
9. Pro: Optimize Images creates WebP, AVIF and responsive versions of your images, and can work through new images on a schedule.

== Changelog ==
= 6.1.1 =
* [MEDIUM] Fix Cloudflare's whole cache being cleared each time JCH Optimize removed expired files from its cache, with Enable Cloudflare purge on. Only the pages removed from the Page Cache, including pages that used an expired combined file, are cleared at Cloudflare now, sent in batches Cloudflare accepts. Deleting pages on the Page Cache page with none that are still cached no longer clears Cloudflare's whole cache either. [Pro Version]
* [MEDIUM] Fix JCH Optimize Pro 6.1.0 offering 6.1.0 as an update after it was installed. 6.1.0 reported its version to the update check as 6.0.2.1. [Pro Version]
* [MEDIUM] Fix pages showing an error page when the Sprite Generator is on and the combined CSS has background images for a sprite.
* [MEDIUM] Fix visitors who logged in with a login form on a page of the site, such as WooCommerce's My Account page, being kept out of the Page Cache after logging out, until the end of the Page Cache's lifetime, with Exclude form users on. The login form is a posted form, and the cookie it set stayed after logout. It is removed when the user logs out now.
* [MEDIUM] Logging in sets the cookie that keeps logged-in users out of the capture cache right away, so the first pages they visit after logging in on wp-login.php aren't served from it. [Pro Version]
* [MEDIUM] Fix pages whose URL can't be stored in the capture cache, such as a URL with %25 or .. in its query string, showing an error page when served from the Page Cache, and stopping the Page Cache page from listing cached pages. These pages aren't capture-cached now. [Pro Version]
* [LOW] Fix PHP warnings and notices being shown in the responses to the plugin's admin requests on sites that display PHP errors, which could stop the admin pages working.
* [LOW] Fix Stripe's script (js.stripe.com) being combined and moved with the other scripts. It is left where it is again.
* [LOW] Fix the Exclude image from sprite and Include additional images in sprite settings failing to list the sprite's images.
* [LOW] Fix Add Image Attributes showing an error on pages with an image button (`<input type="image">`).
* [LOW] Fix Load responsive images leaving a broken style attribute on an element above the fold with several background images in its style attribute. All of them are moved to the style element now. [Pro Version]
* [LOW] Optimize Images adds each image to its list of optimized images once. An image optimized again was added again, so the list kept growing. [Pro Version]

= 6.1.0 =
* Raised the minimum PHP version to 8.1.
* Updated bundled third-party libraries to current stable releases, including Symfony DomCrawler, Guzzle and Laminas.
* Improved cache storage by deduplicating identical optimized content, reducing cache size on disk.
* Settings exports are now downloaded directly and no longer include the Cloudflare API token, Redis password or Download ID.
* Importing settings keeps the site's current Cloudflare API token, Redis password and Download ID when the file doesn't include them.
* Page Cache only stores pages requested on the host of the site's home URL.
* Redis hosts written as unix:///path, or any absolute path, are recognized as Unix sockets.
* Uninstalling deletes the plugin's cache folder and the next-gen and responsive images it created. Backups of optimized images are kept.
* [HIGH] Fixed a cross-site scripting vulnerability where encoded characters in URLs, such as search query links, were decoded during optimization.
* [HIGH] Required a valid nonce for all administrator tasks that change settings or files.
* [HIGH] Fixed an open redirect through the return parameter of the Clean Cache task.
* [HIGH] Validated image URLs and paths returned by the image optimization service and kept image folders within the site root.
* [HIGH] Fixed CSS and JavaScript files outside the site root being readable through encoded slashes (..%2F) in their URLs when files are combined.
* [HIGH] Removed the jchbackend URL parameter that disabled optimization for any visitor.
* [MEDIUM] Page Cache no longer stores pages left unoptimized for a single request, such as pages loaded in an iframe, requested with jchnooptimize, or where optimization failed.
* [MEDIUM] Combining files no longer fetches files from private network addresses, or follows redirects to them.
* [MEDIUM] Page Cache's cookies follow the COOKIEPATH and COOKIE_DOMAIN settings, are HTTPS only on HTTPS sites, and cover the whole site.
* [MEDIUM] After an update, the .htaccess changes and the Mode Switcher must-use plugin wait for an administrator who can activate plugins, instead of running on a visitor's request.
* [MEDIUM] Only one Recache runs at a time.
* [MEDIUM] Fixed Recache not falling back to the site URL when Recache Base URL is empty.
* [MEDIUM] Fixed Recache failing when the cache storage adapter is unavailable.
* [MEDIUM] Recache from the command line, such as WP-CLI running the cron event, no longer cleans the cache when the selected cache storage can't be reached from the command line, such as APCu. It logs a warning instead.
* [MEDIUM] Ignored malformed Host headers instead of letting them change the detected page URL.
* [MEDIUM] Rejected malformed host names in Page Cache and Capture Cache keys, and unsafe characters and path segments in Capture Cache file paths.
* [MEDIUM] Escaped file and folder names in the Optimize Images file tree.
* [MEDIUM] With Optimize CSS Delivery on, Optimize Fonts keeps the @font-face rules used above the fold in the critical CSS, so fonts are no longer delayed.
* [MEDIUM] Fixed stylesheets listed in Optimize these files being removed from the page while Optimize Fonts is off.
* [MEDIUM] Fixed responsive background CSS being lost on LCP images and excluded files.
* [MEDIUM] Fixed critical CSS from @import chains overwriting each other in the cache.
* [MEDIUM] Fixed garbage collection removing cache files that were still in use.
* [LOW] Fixed browsers autofilling the administrator login password into the Redis password field.
* [LOW] Fixed links being injectable into the error message on the Optimize Images page.
* [LOW] Escaped page URLs and details on the Page Cache list.
* [LOW] Fixed PHP warnings after importing or resetting settings that leave out Page Cache settings.
* [LOW] Validated Page Cache IDs before deleting cached pages.
* [LOW] Fixed the total cache size being under-reported for some cache storage adapters.
* [LOW] Fixed invalid width and height attributes on images.
* [LOW] Fixed HTML minification options and settings serialization.
* [LOW] Fixed a duplicated @import being combined again when Resolve @imports is on.
* [LOW] Removing JCH Optimize's section from .htaccess leaves the rest of the file as it was, instead of collapsing blank lines.
* [LOW] Fixed relative URLs on pages with a `<base>` tag being resolved against the page URL instead of the base, affecting combined files, image dimensions, CDN URLs and preloads.
* [LOW] Composer's list of installed packages no longer includes packages that aren't shipped.

= 6.0.2 =
* Added browser caching controls for Page Cache and Capture Cache, honoring the configured cache lifetime.
* Added mobile client detection support to Capture Cache.
* Improved Capture Cache header generation and configuration guidance for Apache and Nginx.
* Improved automatic LCP image selection and matching, including responsive and background images.
* Improved Dynamic CSS Selectors detection for dynamically added and hidden elements.
* [MEDIUM] Fixed browser caching for logged-in users, POST requests and submitted-form activity.
* [LOW] Fixed the combiner to use the canonical Debug Plugin setting.
* Updated the build and development tooling for Phing 3 and corrected platform path definitions.

= 6.0.1 =
* [HIGH] Fixed an authenticated access-control security issue affecting administrative actions. Reported by Artus KG.
* [HIGH] Hardened settings import validation and processing.
* [MEDIUM] Added direct capability checks to privileged administrative actions.
* [MEDIUM] Improved validation of custom CSS settings output.
* Updated the plugin URI metadata to use HTTPS.
* [LOW] Fixed dashboard icon spacing.

= 6.0.0 =
* Redesigned the Dashboard, Configurations, Page Cache and Optimize Images admin pages for the updated WordPress 7.0 admin UI.
* Updated WordPress compatibility metadata to test up to WordPress 7.0 and require at least WordPress 6.7.
* Added dashboard optimization snapshot.
* Added new Dynamic CSS Selectors setting.
* Added Cloudflare development mode edit support.
* Re-added Smart Combine optimized bundling for Pro.
* Improved Optimize CSS Delivery, including dynamic selector handling, pseudo-element support, dynamic hydration scheduling, cache-key stability and stale cache alias handling.
* Improved image optimization and LCP handling, including responsive image width configuration, auto-LCP lazy-load cleanup, retry diagnostics and websocket disconnect handling.
* Refactored page cache architecture and improved page cache list output, cache adapter error messaging and page URL escaping.
* Improved URI handling and validation, including malformed server values, URI candidate transformations and HTTP_HOST hardening.
* [MEDIUM] Fixed JavaScript Configure Helper issues with Smart Combine and container setup.
* [MEDIUM] Fixed lazy-load CSS empty URL handling, multiline URL attributes, failed external combine assets and scoped Bootstrap source map handling.
* [LOW] Fixed Bootstrap toggle focus styling, dashboard icon CSS, dynamic selector detection and Optimize CSS Delivery excluded CSS handling.

= 5.1.4 =
* [HIGH] Fixed issue with plugin sometimes mutating .htaccess files causing errors on some servers.
* More Bootstrap usage on Configurations page.

= 5.1.3 =
* Improve modeswitcher menu
* Use scoped bootstrap to render form elements
* Use selectors to capture crossorigin value on the Preloads tab.
* Added image/avif to htaccess optimization
* Fix bug with processing scripts containing backslashes

= 5.1.2 =
* @font-face broken in some CSS files

= 5.1.1 =
* Add icons to Admin menu
* Remove unused lazy load settings
* Update WordPress required version to 6.5.0
* Added additional LCP settings
* [HIGH] Fix error on Optimize Image tab
* [MEDIUM] Fix bug with handling invalid image URLs
* Improve Optimize CSS Delivery
* [MEDIUM] Files with integrity attribute were broken
* [LOW] Fix PHP 8.5 deprecations

= 5.1.0 =
* Added support for AVIF images
* Added Cloudflare cache purge integration
* Improved Optimize CSS Delivery to reduce over-inlining and improve FCP and LCP
* Improved Reduce Unused JavaScript feature to reduce the need to exclude files and better optimizations
* Add WP-CRON support for recache feature
* Add option to set sitemap URL for better recache coverage
* Added support for HTTP Request feature in Page Caching to Nginx servers. (Server caching)

= 5.0.1 =
* Fixed a Path Traversal security vulnerability on the Optimize Image page found by Artyom from CleanTalk.
* Improved simplification of dynamic CSS Selectors listed by the Optimize CSS Delivery configure helper.
* [MEDIUM] Some CSS fonts missing when Reduce Unused CSS is enabled.
* [MEDIUM] Remove @charsets from combined dynamic CSS file
* [LOW] JavaScript error when lazy load background image enabled but none found.
* Improve robustness of Critical JavaScript configure helper
* Don't cache 404 or other invalid pages.
* Improved usability and accuracy of 'Above fold marker' in Miscellaneous Settings and 'Configure helper' in Optimize CSS Delivery. These settings are only visible when 'Debug plugin' is enabled. Please read the descriptions for more information.
* CSS files loaded dynamically in 'Reduce Unused CSS' feature are combined to prevent incremental layout shifts when the user interacts with the page.

= 5.0.0 =
* Implemented new design for Dashboard.
* Separate Image features from CSS features on Dashboard
* Settings 'Include files' in the HTTP/2 Preload and 'Preconnect domains' in Preconnect 3rd part Origins no accept crossorigin attribute values.
* Added settings to lazy load selected images above the fold such as hidden slider images and submenu icons.
* Added settings to exclude sections from the Reduce DOM feature and to include selected DIVs above the fold using id or class.
* Modify default HTML sections in Reduce DOM feature.
* Improvements in fht Image Optimization feature and API.
* Limit the amount of font files and images preloaded by the HTTP/2 feature automatically to avoid overloading the critical path.

= 4.2.1 =
* Fixed security vulnerability on path traversal. Unprivileged users could access directory information on the Optimize Image page
* Bug Fix Sort Items on Page Cache tab not working
* Use the loading attribute to lazy load images instead of JavaScript. JavaScript only used for background images and audio/video
* Asynchronously loaded CSS in Optimize CSS Delivery feature placed at bottom of page.

= 4.2.0 =
* Add responsive image feature to further boost LCP
* Add support for resizing WEBP images to create responsive images
* Bug Fix: Backup images were only saved when WEBP images were generated
* Bug Fix: Fix fatal error on servers without mbstring support

= 4.1.1 =
* Removed support for deprecated Wincache storage.
* Improved caching to reduce server resource usage.
* Bug Fix: Couldn't exclude JavaScript with async attributes.

= 4.1.0 =
* Minimum PHP version is now 8.0
* Add feature to preload LCP images with high-fetch priority
* Add setting to easily find the Elements above fold value. Only works if Debug plugin is enabled.
* Improved Optimize image script
* Replaced CDN setting preconnect CDNs and HTTP.2 setting push CDN files with Preconnect section for third-party origins

= 4.0.1 =
* Bug Fix: Recache didn't work on some servers.
* Bug Fix: Full compatibility with Windows broken.
* Fix security vulnerability with broken access control to settings
* Fix security vulnerability with the Optimize Image metafile
* Add setting to ignore query parameter on page cache

= 4.0.0 =
* Minimum PHP version updated to PHP 7.4
* Added Recache feature. [Pro version only]
* Added icon on Dashboard to load WEBP images. [Pro version only]
* Added Bul Settings Operations feature to export, reset, and import settings.
* Modified the JavaScript exclude settings to make them more user-friendly.
* Rearranged some settings on the Configurations tab to make them more intuitive.
* Other minor bug fixes and improvements.

= 3.2.3 =
* Bug Fix: Cross Site Scripting security vulnerability on the Configuration tab.
* Bug Fix: Conflict with XML sitemaps when using the Optimize Fonts feature.
* Other minor bug fixes and improvements.

= 3.2.2 =
* Bug Fix: PHP Error when Clean Cache is accessed from the admin menu on some sites
* Bug Fix: PHP Error with function utf8_strlen on some sites.
* Other minor bug fixes and improvements.

= 3.2.1 =
* Added setting to optionally disable deletion of expired cache.
* Added settings for excluding critical modules in Reduce Unused JavaScript. [Pro version only]
* Bug fix: Some external domains were not being preconnected when Optimize Fonts is enabled. [Pro version only]
* Bug fix: Imported Google fonts were not being handled properly. [Pro version only]
* Bug fix: Reduce Unused JavaScript wasn't working properly on some sites. [Pro version only]

= 3.2.0 =
* Improve method to generate cache key for Optimize CSS Delivery feature to prevent excess generating of cache.
* Bug fix: CDN feature broke processing same images used multiple times in scrset.
* Improve cache management to reduce cache build up on some sites.
* Bug fix: Fix issue with .htaccess codes causing 500 errors on older versions of Apache.
* The Http/2 tab on the Configurations tab was changed to Preload and the Optimize Fonts feature moved to this tab.
* Bug fix: Fixed bug with lazy loading audio/video set o autoplay. [Pro version only]
* The Optimize Google Fonts feature was expanded to optimize all fonts. [Pro version only]
* Modules are now being loaded dynamically in the Reduce Unused Javascript feature. [Pro version only]
* Added setting to preload modules in the Http/2 Preload feature. [Pro version only]
* Added setting o lazy-load background images defined int eh CSS files to the Lazy-load feature. [Pro version only]
* Added setting to change existing font-display policy to swap in the HTTP/2 preload feature. [Pro version only]
* Bug fix: Images in <picture> elements were not converted to WEBP. [Pro version only]

= 3.1.0 =
* Minimum required PHP version is now 7.3
* Added support for Brotli compression in .htaccess optimization.
* Added new tab in admin for Page Cache so individual files can be viewed and deleted.
* Added support for different cache storage types (APCu, Memcached, Redis, WinCache) [Pro version]
* New page cache feature to serve static content via HTTP Request without calling PHP to significantly improve server load time. [Pro Version]
* Added 'Remove Unused Javascript' feature [Pro Version]

= 3.0.1 =
* Bug Fix: Fix PHP error when using Page Cache on some sites

= 3.0.0 =
* Complete redo of Admin Configuration page to be more user-friendly and aesthetic.
* Added Remove javascript/Remove CSS setting.
* Added Utility feature to generate new cache hash.
* Added Smart Combine feature. [Pro version only]
* Added Reduce DOM feature. [Pro version only]
* Using icon images instead of font icons on action buttons on dashboard.

= 2.10.0 =
* New Feature: Added admin menu item to delete cache.
* Improvement: When Lazyload image is enabled, hidden images are also only loaded when they become visible.
* Improvement: Added support for older browsers that don't use WEBP images.
* Improvement: Recursing into subfolders while using the Manual Optimize Image section is now optional.
* Improvement: Urls in srcsets are now being processed when using Automatic Optimize Image option and are also now being converted to WEBP images where necessary.
* Other minor bug fixes and improvements.

= 2.9.0 =
* New Feature: Support for webp images in teh Optimize Image Feature. [Pro version]
* New Feature: Utility options to restore optimized images and to delete folder with backup images.
* Improvements: Improved implementation of http/2.
* Improvements: Improved implementation of Optimize CSS Delivery to determine HTML above the fold particularly with large number of menu items
* Other minor bug fixes and improvements.

= 2.8.0 =
* New Feature: Basic settings for Http2 feature now available in Free version.
* New Feature: Optimize Google Fonts feature to speed up the loading of Google Fonts. [Pro version]
* New Feature: Ability to add files to the Http2 Push if critical files are being loaded dynamically so cannot normally be accessed by the plugin. [Pro Version]
* New Feature: Added preconnect resource hints settings for CDN domains.
* Improvements: Improved method to generate key hash for Optimize CSS Delivery to avoid incorrect critical CSS being loaded on page, so improving Cumulative layout shift across pages.
* Other minor bug fixes and improvements.

= 2.7.0 =
* Improvements: Dynamic CSS Selectors will add CSS to critical CSS even if Remove Unused CSS is disabled.
* Improvements: In the Http/2 push feature, the plugin will now only push woff files or woff2 files instead if present. This avoids pushing font files that are not being used.
* New Feature: Added settings to Lazy-load background images and Audio and Video elements. [Pro Version]
* New Feature: Added settings to add files loaded over CDN to the Link header, and to exclude files in the Http/2 Push feature. [Pro Version]
* New Feature: Added platform specific caching. [Pro Version]
* Other minor bug fixes and improvements.

= 2.6.2 =
* Bug fix. Error in combined CSS files caused by media type in file being different to type in media attribute on the LINK tag.
* Bug Fix: Lazyloading images with srcset attributes broke W3C HTML validation.
* Big Fix: PHP Notice in profiler.php
* Improvements: Organized settings in fieldsets on Settings page
* Improvements: Add Image Attributes will ignore images with both height and width attributes present. If one attribute is present the other will be added based on aspect ratio.
* Improvements: Page cache lifetime setting and handling separated from combined files.

= 2.6.1 =
* Bug fix: Combined files delivery using PHP files were broken

= 2.6.0 =
* New feature: Option to remove unused CSS. This is added as an additional setting in the Optimize CSS Delivery feature. [PRO VERSION]
* New feature: Setting to disable plugin for logged in users in Miscellaneous Settings on Combine CSS/JS tab.
* Improvement: Will now generate different hash for multiple combined files. This will help to reduce build-up of cache.
* Improvement: All excluded and combined javascript files are placed at bottom of page with Premium/Optimum setting.
* Improvement: Add Image Attributes feature now ignores img elements with existing width and height attributes. If one attribute is found the other will be added using aspect ratio of image.

= 2.5.2 =
* Bug fix: Add image attributes will use the same type of delimiter for width/height as that used around the url to avoid potential issues
* Bug Fix: Validate HTML before processing to avoid problems.

= 2.5.1 =
* Bug fix: PHP error in html.php file
* Bug fix: Occasionally shows blank page while using Page Cache

= 2.5.0 =
* Changes to the settings admin page and availability of features
* Bux fixes and code improvements

= 2.4.2 =
* Minor bug fixes and improvements
* Added option to autosize images in Lazyload [PRO VERSION]
* Load CSS file asynchronously using preload attribute instead of javascript in Optimize CSS Delivery [PRO VERSION]
* Fixed bug in Optimize Image not working on Safari [PRO VERSION]

= 2.4.1 =
* Improved compatibility with page caching and third party plugins
* Fixed bug in HTML Minifier library
* Fixed issue with font not showing correctly on some sites
* Fixed bug in Lazy-load feature [PRO VERSION]

= 2.4.0 =
* Minor bug fixes and improvements
* Improved efficiency of caching policy of static assets
* Added Http/2 push feature [PRO VERSION]
* Added support for srcsets and iframe to Lazyload images feature [PRO VERSION] 
* Removed font-face from combined CSS file when Optimize CSS Delivery is enabled [PRO VERSION]

= 2.3.2 =
* Fixed issue with plugin not running on some sites with last version
* Added ability to mark and skip images already optimized in subfolders [PRO VERSION]
* Fixed issue with auto-update of PRO version reverting to FREE version [PRO VERSION]

= 2.3.1 =
* Fixed issue in page cache causing PHP errors

= 2.3.0 =
* Added page cache feature
* Improved support for LiteSpeed Cache
* Other minor bug fixes and improvements.

= 2.2.3 =
* Minor bug fixes and improvement

= 2.2.2 =
* Improved caching to reduce instances of excess cache.
* Fixed issue with xml sitemaps when 'Debug plugin' is enabled.
* Fixed issue with deprecating PHP error using the 'each' function.
* Added minifier for json
* Other bug fixes and improvements.

= 2.2.1 =
* Fixed bug with exclude settings not being saved

= 2.2.0 =
* Expired cache flushed daily
* Codes added to .htaccess file to gzip compress files
* Major improvement to Optimize Image feature handling more images much more efficiently (PRO VERSION)
* Various bug fixes and improvement

= 2.1.0 =
* Ability to exclude files while maintaining original execution order for all Automatic Settings added.
* Ability to select static files for combined css and js files added.
* Cache lifetime hardcoded to 1 day and setting removed.
* 'Exclude javascript dynamically' setting removed.
* Ability to select file type for each CDN domain added.(PRO VERSION)
* CDN feature will use base element to determine the base url for relative urls.(PRO VERSION)
* Automatically exclude images above the fold from Lazy-load feature to avoid css render-blocking issues.(PRO VERSION)
* Improvements in the Optimize CSS Delivery feature.(PRO VERSION)
* Various bug fixes and improvements.

= 2.0.8 =
* Fixed bug creating errors in JchOptimizeSettings
* Removed some exclusion settings
* Fix javascript error in options page
* Other minor bug fixes

= 2.0.7 =
* Fixed conflicts with select plugins that cause JCH Optimize to generate a Fatal Error
* Removed cache lifetime setting. Lifetime hardcoded to 1 day
* Other minor bug fixes and improvement

= 2.0.6 =
* Fix issue with the plugin not running on some sites
* Now Compatible with Google AMP pages
* Added setting to exclude pages from the plugin that don't work well or you don't want optimized
 
= 2.0.5 =
* Couple bug fixes from the last version

= 2.0.4 =
* Improved compatibility with PHP7
* Improved support for Google font files
* Fixed issue with script that flushes expired cache daily
* Other minor fixes and improvements.

= 2.0.3 =
* Fixed bug that was causing some javascript errors in some browsers on some sites.

= 2.0.2 =
* Fixed bug with handling Google font files
* Grouped settings related to the combine CSS/javascript feature together to make it more intuitive to configure and added setting to disable/enable this feature
* Added feature to add missing height and width attributes to img elements
* Fixed bug with lazy-load feature that was affecting other javascript libraries
* Other minor bug fixes and improvements

= 2.0.1 = 
* Fixed issue with CSS Optimize library that caused some pages to load slowly

= 2.0.0 =
* The settings in the backend are rearranged in a more logical and intuitive manner
* Support for up to 3 CDN/Cookieless domains and the ability to select the file type to load over CDN
* Exclude images from Lazy Load based on the folder (useful if you want to exclude all images from an extension), or by the CSS class defined on the image
* Improved compatibility with slideshows and ajax content with the LazyLoad function and also support for non-javascript users (probably some mobile)
* Ability to remove files from loading on the page for eg., if you have more than one jQuery libraries or libraries you're not using like Mootools.
* Psuedo-cron script that flush expired cache daily to reduce the build up of excess cache
* Support for those pesky Google font files that are always blocking on PageSpeed
* Option to 'Leverage Browser Cache' for common resource files.
* Option to correct permissions of files/folders in plugin.
* Added functionality to recursively optimize images in subfolders
* Can scale images during optimization if image dimensions are larger than required.
* Optimized/resized images will be automatically backed up in a folder.
* Developed our own API for optimizing images so we'll no longer be using Kraken.io
* Added language translations for Spanish, French, Russian, German, and Hebrew
* Other improvements to existing features and various bug fixes.

= 1.2.2 =
* Fixed issue in validating HTML that prevented the plugin running on some sites.

= 1.2.1 =
* Fix links to combined file to include scheme and domain for better compatibility with other plugins
* Improved code that manipulates urls in the plugins

= 1.2.0 =
* Fixed bug in Autoloader function that conflicts with other plugins that have classes beginning with 'JCH'
* Fixed bug with HTML Minify removing spaces from inside pre elements when it contains other HTML elements
* Fixed compatibility issue with plugins using PHP internal buffering eg. CDN Linker, cache plugins, etc.
* Will delete plugin options on uninstall
* Multisite supported
* Fixed issue with Optimize Images not working with open_basedir setting (PRO VERSION)
* Now able to automatically update the Pro version when your download id is saved in the plugin (PRO VERSION)

= 1.1.4 =
* Improved method of accessing HTML for optimization considering levels of buffering
* Corrected function used to access home url in backend so that exclude options lists can be populated
* Fixed bug in and improved HTML minification library
* Fixed bug with Sprite Generator
* Fixed bug with CDN/Cookie-less domain feature (PRO VERSION)
* Improved Image Optimization feature (PRO VERSION)

= 1.1.3 =
* Fixed issue with the setting 'Use url rewrite - Yes (Without Options+SynLinks)' not working properly
* Fixed issue with combine javascript options sometimes creates javascript errors
* Now using Kraken.io API to optimize images (PRO VERSION)

= 1.1.2 =
* Fixed compatibility issue with XML sitemaps and feeds.
* Minor bug fixes

= 1.1.1 =
* Improved code running in admin section
* Add Profiler menu item on Admin Bar to review the times taken for the plugin methods to run.
* Keep HTML comments in 'Basic' HTML Minification level. Required for some plugins to work eg. Nextgen gallery.
* Saving cache in non-PHP files to make it compatible with  WP Engine platform.
* Minor bug fixes and improvements.

= 1.1.0 =
* Added visual indicators to show which Automatic setting is enabled
* Added multiselect exclude options so it's easier to find files/plugins to exclude from combining if they cause problems
* Bug fixes and improvements in the HTML, CSS, and javascript minification libraries
* Added levels of HTML minification

= 1.0.2 =
* Fixed bug in HMTL Minify library manifested on XHTML templates
* Fails gracefully on PHP5.2

= 1.0.1 =
* First public release on WordPress plugins repository.
