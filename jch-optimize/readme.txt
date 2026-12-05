=== JCH Optimize ===

Contributors: codealfa
Tags: pagespeed, performance, cache, core web vitals, minify
Tested up to: 7.1.5
Stable tag: 7.1.1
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

**Free vs Pro at a glance**

* **Free and Pro:** Page Cache, combine and minify, critical CSS, lazy load images, image dimensions, Sprite Generator, GZip, browser caching, CDN (one domain) and HTTP/2 Preload.
* **Pro adds:** AI-Assisted Optimization (with an AI Optimization license), Page Experience real-user monitoring and alerts, WebP / AVIF and responsive images, LCP image preloading, unused CSS and JavaScript reduction, Optimize Fonts with self-hosted Google Fonts, lazy loading for iframes, background images, video and YouTube, a static file page cache, Redis / Memcached / APCu, the Recache crawler, Cloudflare integration, multiple CDN domains and private ticket support for bugs and regressions.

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

The free version includes page caching, combining and minifying, critical CSS, lazy loading of images and more. Pro adds AI-Assisted Optimization, real-user Core Web Vitals monitoring, WebP/AVIF and responsive images, LCP preloading, unused CSS and JavaScript reduction, font optimization, advanced caching, Cloudflare integration and ticket support. See the comparison above, or [compare plans](https://www.jch-optimize.net/products/jch-optimize.html?platform=wordpress#g-pricing).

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
= 7.1.1 =
* [HIGH] Fix the free version showing the error "Class "JchOptimize\Core\Fonts\BlankFont" not found" instead of the site's pages to visitors who weren't logged in, since 7.1.0, when Optimize CSS Delivery was on and the page's CSS had a font that the top of the page doesn't use, such as an icon font used only further down. Logged in, the site looked as usual. If you went back to an earlier version because of this, you can update again.

= 7.1.0 =
* [HIGH] Fix every page served by Serve Cached Pages as Static Files failing with "500 Internal Server Error" on Apache 2.2 servers since 7.0.0. The rules that send each saved page with its security headers use a command only Apache 2.4 has, and Apache 2.2 refused every page below them. Apache 2.2 now skips those rules and sends the saved pages without the headers. If you switched the setting off because of this, you can switch it on again after updating. [Pro Version]
* [MEDIUM] Fix large sites rewriting the list of every page that uses each combined file on every page build that wasn't served from the cache, which could saturate the server's disk and slowed down page builds, more so with Reduce DOM on. A cached page now lists the files it uses instead, so building a page that isn't cached writes nothing. The cache is cleared on the first page load after you update.
* [MEDIUM] Fix Tools > Page Cache and the dashboard timing out on sites with thousands of cached pages, and purging a post's cached pages taking longer as the cache grew: each read every entry in the cache. The cache's records are now kept in database tables, so each is a quick query and the Page Cache list loads only the page it shows.
* [MEDIUM] Fix pages at Cloudflare not being purged when the optimized files they link to were deleted as expired, so they could show without their CSS and JavaScript until Cloudflare's copy expired. Pages the Page Cache doesn't store, but would store if it were on, are purged too. [Pro Version]
* [LOW] Fix the AI-assisted optimization run saying the server took too long to answer, or couldn't be reached, when your login had ended or its security check had expired: Continue then did nothing. The window now says your site asked for your login again and offers to reload the page. Reopened after the page is reloaded, it shows a run that is waiting where it stopped, with Continue, instead of the form to start a run. [Pro Version]
* [LOW] Fix the other device's copy of a page losing its static file when the desktop or mobile copy expired, with Serve Cached Pages as Static Files and Platform specific on. Until the page was visited again on that device it was served by PHP instead, and the Page Cache list showed it without a static file, varying from page to page with no pattern. [Pro Version]
* [LOW] Fix Admin Tools warning that your .htaccess file had been edited every time you switched Development mode, the page cache or Serve Cached Pages as Static Files on or off. The rules that serve cached pages as static files are now added with the other .htaccess rules when you install or update JCH Optimize, and they don't change when you switch those. If you move JCH Optimize's rules into Admin Tools' custom rules at the top of the file, updates change them where they are. [Pro Version]
* [LOW] Fix the AI-assisted optimization run's critical CSS leaving out the rule that hides what a script adds to the page, such as a lightbox's closed container, which then showed unstyled until the page's CSS loaded and could make the page wider than a phone's screen. [Pro Version]
* [LOW] Fix Google Tag Manager's container loading before the first paint when its file was listed in Load these files after the first paint: the snippet that writes it into the page now waits for the paint too. [Pro Version]
* [LOW] Fix phones getting no preload for an LCP image that is a background image in an element's style attribute, when Load responsive images was on and the image had no responsive images yet: it was preloaded for screens from 577px wide only. It is now preloaded for every screen until its responsive images are made, and the responsive images Optimize Images makes later are used and preloaded without cleaning the cache first. [Pro Version]
* [LOW] Fix LCP id/class doing nothing for an element whose background image is the LCP image, such as a page header with the image in its style attribute: only images were matched. The background image is now preloaded, with its responsive images. [Pro Version]
* [LOW] Fix the dashboard's cache size reading differently each time, and far less than the cache held, on sites with tens of thousands of cached pages: it read every file's size and stopped after 5 seconds. Each cached page's record now keeps its size, and a count that still stops early is rounded down, such as 100M+, so it reads as at least that much.
* Add a 'Load these only on interaction' setting to the JavaScript tab, for scripts held back by Reduce Unused JavaScript that are only needed once a visitor uses the page, such as a form's captcha. They load on the visitor's first interaction, and never after the 10 seconds that load the other held-back scripts when nobody interacts. [Pro Version]
* Add an Exclude these images setting to Load AVIF/WEBP images: the listed images keep their own format, in the page and in stylesheets, for scripts that need an image's address as written, such as Leaflet maps, which find their marker icons from it. [Pro Version]
* Page Experience's busiest pages show the last day each was seen, and how many of their page views the page cache served, with the time to first byte of each. A Start again card deletes the measurements and keeps the baseline. [Pro Version]
* Bulk Settings files can overwrite: a file with "merge": "overwrite" sets each setting it holds, lists included, and leaves every other setting as it is.
* Add a Delete button beside each of the AI-assisted optimization run's Past runs, to remove a run from the list. The settings it applied stay on your site. [Pro Version]
* Lazy Load Images loads images below the fold with lazysizes, in the free version too, once the visitor scrolls near them. The browser's own lazy loading fetched images up to 1,250 pixels below the screen before the first paint, which PageSpeed could count in the LCP.
* The AI-assisted optimization run measures its previews the way visitors get your pages: on Apache and LiteSpeed the previews are saved and served as static files, as Serve Cached Pages as Static Files serves pages, even while that setting is off. Its own query parameters are hidden from WordPress and other plugins. [Pro Version]
* The AI-assisted optimization run's window names the page being optimized, picks a run up again by itself when a proxy such as Cloudflare cuts a step off, waits for a summary whose answer was cut off, and offers Continue anyway when a run pauses because its previews aren't the page visitors get. Its key field is called AI API key, and Disconnect this site forgets the site's enrollment and keeps your keys. [Pro Version]
* The AI-assisted optimization run offers "Keep my current settings and fine-tune them" only once a run from scratch has optimized the home page, and asks you to update JCH Optimize before a run when the service needs a newer version. [Pro Version]
* The X-Cached-By header is sent only with pages served as static files, so it shows which pages came from them. [Pro Version]

= 7.0.0 =
* Add the AI-assisted optimization run (beta), from the dashboard's AI-Assisted Optimization panel: an AI works through optimizing a page of your site the way an experienced person would, starting with your home page. Each batch of settings is tried on a private preview your visitors don't see, checked in a browser for anything it broke and corrected, and measured with PageSpeed Insights on mobile and desktop. The settings that made the page faster are saved, the live page is checked once more, and the run ends with a report of the scores before and after, the settings it changed and what it couldn't fix. It needs an AI Optimization license and your own Anthropic (Claude) or OpenAI API key. The panel takes the place of the optimizing services link, and the free version shows it as available in Pro. [Pro Version]
* Add Page Experience: real-user monitoring of the Core Web Vitals (LCP, INP and CLS), with FCP and TTFB, measured in your visitors' own browsers on a share of page views and shown day by day, per device and page, on JCH Optimize's new Page Experience tab. Set a baseline and every new day is compared with it, with an email when your site gets slower. The dashboard's Notifications panel shows whether it is on, its regressions and whether measurements are arriving. Turn it on with Measure page experience on the Page Experience tab of Configurations. [Pro Version]
* Add a Logs tab that shows JCH Optimize's logs: general, image optimization, Recache and the AI-assisted optimization run, with a Log level setting on the General tab choosing what is written. With Log level set to Debug, it says why each page isn't optimized, such as an excluded page, a logged-in user with Disable logged-in users on, jchnooptimize in the URL, a page in an iframe, or another plugin switching it off with jch_optimize_no_optimize (with the filter's callbacks), and why each page isn't served from or stored in the Page Cache, such as a submitted form, an excluded page, or another plugin switching it off, and lists the plugins that can switch it off.
* Add Scheduled Optimization to Optimize Images: with Optimize images automatically set to hourly, twice daily or daily, WP-Cron optimizes the images found on the site's pages unattended. Each run continues where the last one stopped, pauses when your plan's rate limits are reached and resumes after the wait, with an email when it pauses if you want one, and the Optimize Images tab shows the latest job under the file tree. [Pro Version]
* Development mode no longer deactivates JCH Optimize, which locked you out of its settings and Optimize Images: it switches optimization off with the plugin left active, and the dashboard's top switch is now Optimization. The Mode Switcher menu in the admin bar is part of the plugin instead of a must-use plugin, which updating removes, and it is in the free version too, with an Upgrade to Pro item.
* Other systems can delete cached pages through WordPress's REST API: DELETE /wp-json/jch-optimize/v1/page-cache deletes every cached page, and POST /wp-json/jch-optimize/v1/page-cache/purge deletes the cached versions of the pages whose addresses it lists, with their static files and Cloudflare's copies. The request needs a user who can clear the page cache, with an application password. [Pro Version]
* Editors and Administrators can clear the page cache without access to the settings, from Tools > Page Cache, in the free version too, where it took a role editor plugin until now. Other users can still be given the jch_clear_page_cache capability with a role editor plugin.
* [MEDIUM] Fix Authors and Contributors being able to delete the whole cache from Tools > Page Cache, which anyone who could delete their own posts was offered. It now takes an Editor, or a user given the jch_clear_page_cache capability. [Pro Version]
* [LOW] Fix Delete Cache in the admin bar's JCH Optimize menu doing nothing for users it was shown to who couldn't delete other users' pages, and the jch_clear_page_cache capability having no effect when a role editor plugin gave it to a user who couldn't delete posts. [Pro Version]
* Add a Defer these font files setting to Optimize Fonts: the listed font files load after the page's first paint, so they don't compete for bandwidth with what visitors see first. Meant for icon fonts such as Font Awesome, whose icons are blank spaces until they load. [Pro Version]
* Add a Load these files after the first paint setting to the JavaScript tab, for analytics and ad pixel script files: each listed file starts only after the page has painted, on every page view and without waiting for an interaction, so PageSpeed doesn't count it in the time to the largest paint. [Pro Version]
* Add a Load these files asynchronously setting next to it, for script files that must run unchanged but nothing else depends on, such as a consent manager: a listed file stays where it is and is given the async attribute, so it no longer blocks the page from rendering. [Pro Version]
* Optimize Images keeps each image's original and always optimizes again from it, never from the optimized file, so changing the image settings (turning on AVIF, another quality) makes the new copies from the full-quality image. Ignore optimized images now skips only images already optimized with the current image settings; the others get their missing WebP, AVIF and responsive copies. Restoring an image treats it as never optimized. The list of optimized images moves to .jch/jch.json when you update. [Pro Version]
* Page Cache's Use Http Requests setting is renamed Serve Cached Pages as Static Files, and the Page Cache page's HTTP Request column, filter and status Static File, so the feature is easier to recognize. [Pro Version]
* The settings that load the images Optimize Images makes moved from the Optimize Images tab to the Media tab: Loads AVIF/WEBP images, Load WEBP images and Load AVIF images are in a new Load AVIF/WEBP Images section, and Load responsive images in a new Load Responsive Images section. The Optimize Images tab keeps the settings for making the images. Saved settings are unchanged.
* Added a Responsive image widths setting to the Optimize Images tab's Responsive Images section, as on Joomla: the widths of the mobile and tablet images Optimize Images makes, 480 and 768 by default. Crop these images resizes the part of an image it keeps to the mobile width. [Pro Version]
* Added the WEBP load policy setting (load WEBP images for all browsers, or only for browsers detected as supporting them) to the Media tab's Load AVIF/WEBP Images section.
* Added a Replace existing srcset setting to Load Responsive Images, on by default: images that WordPress or your theme already gives a srcset now use JCH Optimize's responsive images, where before they were left as they were. Switch it off to keep your theme's own srcset on those images.
* Added a Smallest image on phones setting to Load Responsive Images, on by default. Responsive images give phones the smallest version of an image whatever the screen's pixel density, which loads fastest but can look soft on high-resolution phones. Switch the setting off, instead of switching responsive images off, to let phones choose the version that suits their screen. Background images in CSS follow the setting too.
* Images that your theme's own script loads from data-src, such as UIkit's and lazysizes' images, get the WebP or AVIF copies Optimize Images made and can be preloaded as the page's LCP image. [Pro Version]
* The Mode Switcher menu has a Page Cache item that switches the page cache by itself, and its icon's color shows what is on: green for optimization and the page cache, grey with the page cache off, orange with only the page cache on, red with both off. [Pro Version]
* Added an Integrate mode switcher setting on the Page Cache tab, on by default: the page cache is switched off in Development mode and on in Production mode. Switch it off to switch the page cache and the mode separately.
* [LOW] With Cloudflare's Mode switcher integration off, switching between Production and Development mode no longer switches Cloudflare's Development Mode. [Pro Version]
* Page Cache ignores common ad and social tracking parameters (utm_*, fbclid, gclid, msclkid) on new installs, so links from campaigns and social posts are served from the cache.
* Remove outdated pages from the Page Cache, its static files and Cloudflare when posts or pages are published, updated, unpublished, trashed or deleted, or their comments change, and clear the cache when menus, widgets, categories, tags or the theme change. The new Pages to purge on post changes setting on the Page Cache tab chooses between the affected pages and the whole cache. [Pro Version]
* With Exclude form users on, other plugins can trigger the jch_optimize_user_post_form_delete_cookie action to serve a visitor who submitted a form from the Page Cache again before the end of its lifetime, for example after they empty their cart.
* Restore or delete the backups of only the images and folders selected in Optimize Images, and resize every image in a folder by entering a width and height beside it. [Pro Version]
* Added Delete expired cache to Utility Tasks: deletes only the cached pages and files that have expired, as the Delete expired cache schedule does, keeping the rest.
* Remove the Order plugin setting and the Order Plugin button in Utility Tasks: JCH Optimize's page cache no longer needs to load before other plugins, and a plugin that always loads itself first (such as FluentSMTP) kept the order wrong. The dashboard warns instead when another page caching plugin is active.
* Show the debug mode and configure helper status, the cache storage status, and whether another page caching plugin is active (in red, since two page caches interfere) in the Notifications panel on the dashboard, with a warning when a configure helper is left on, the configured cache storage is unavailable, or JCH Optimize doesn't load first.
* Optimize Fonts can serve Google Fonts from the site: the stylesheets and their font files are saved in the cache folder and combined with the site's CSS, so pages no longer connect to Google's servers. It's on by default while Optimize Fonts is on. [Pro Version]
* Optimize Fonts adds size-matched fallback fonts: until a web font loads, its text is shown in Arial or Times New Roman resized to take up the same space, so the page doesn't shift when the web font swaps in. [Pro Version]
* Add a Font display setting to Optimize Fonts, with Optional next to Swap: the web font gets a very short time to load, so fonts never shift the page or delay the Largest Contentful Paint. Force swap policy is now Override font-display in the CSS. [Pro Version]
* Optimize Fonts preloads the two font files most likely to show the text above the fold, preferring basic Latin, upright fonts in the weights the page uses, whether or not HTTP/2 Preload is on. HTTP/2 Preload chooses the font files it preloads the same way. [Pro Version]
* Stylesheets that load without blocking the page are also linked in a noscript element, so they apply in browsers without JavaScript.
* Expired cache is deleted by a WP-Cron job, jch_optimize_clear_expired, instead of while visitors load pages, which slowed down the page that did it. Delete expired cache now chooses how often it runs: Hourly, Twice Daily, Daily (the default, and what Yes becomes) or Disabled.
* HTTP/2 Preload no longer preloads the images and fonts it found in the critical CSS, and its File types setting is removed: those preloads competed with the LCP image and often went unused. LCP Images and Optimize Fonts preload what the top of the page needs. HTTP/2 Preload preloads JavaScript modules and the files in Include files, which are now added to the other preloads instead of replacing them.
* HTTP/2 Preload's Preload JavaScript modules, Include files and Exclude files settings are available in the free version.
* LCP Images chooses the LCP image of a page without a configured one from Page Experience: the image visitors' browsers most often reported as the page's LCP element over the last two weeks, for phones and desktops separately. It no longer guesses the largest image near the top, so without Page Experience only configured LCP images are preloaded. [Pro Version]
* Saving settings that change what pages hold deletes the cached pages, from the Page Cache, its static files and Cloudflare, so pages served as static files no longer keep the old settings until they expire.
* Combined files delivered with PHP are served through WordPress as soon as the plugin loads, at URLs that follow your permalink settings, compressed by the GZip setting, which moves under Combined files delivery and is no longer an automatic setting.
* Custom CSS is added after the combined CSS, as its own style element at the bottom of the head, so its rules take precedence.
* Lazy load loads an iframe below the first screen when the visitor scrolls near it, with lazysizes, instead of with loading="lazy", which some browsers loaded before the first paint. [Pro Version]
* Reduce Unused JavaScript and Reduce Unused CSS no longer switch themselves off for testing tools such as Lighthouse and PageSpeed Insights, so these measure your pages as visitors get them. [Pro Version]
* A settings export is named after the site and the time it was made.
* The cookies JCH Optimize sets are marked Secure on HTTPS requests.
* Raised the minimum PHP version to 8.2.
* [HIGH] Fix image, link and video addresses that aren't valid URLs being written back to the page with their HTML entities decoded, and JSON rewritten for the CDN with `</script>` left unescaped, which could let HTML in them, such as from a visitor's comment, break out and run script.
* [MEDIUM] Fix a stylesheet that imports several others, with Replace Imports on, keeping only the last import's contents in its cached combined file, so pages served from the cache lost the other imported CSS, such as a Google Font's @font-face rules.
* [MEDIUM] Fix pages served as static files losing the headers the site sent with them, such as security headers (Cross-Origin-Opener-Policy, X-Frame-Options, Referrer-Policy) and Link preloads, on Apache and LiteSpeed. [Pro Version]
* [MEDIUM] Fix Optimize CSS Delivery extracting the critical CSS again for each page built from the same template, such as each product page of a shop, because the links, images and ids on each page were part of its cache key, and for every visitor without a session cookie, such as bots, the Recache crawler and first visits, because form tokens were. On large sites, the cache grew with every page and pages kept loading slowly. Pages now share their critical CSS when the stylesheets can't tell them apart.
* [MEDIUM] Fix an expired cache cleanup that failed partway leaving the Page Cache switched off: no new pages were cached until the cache was cleared.
* [MEDIUM] Fix deleting expired cache leaving pages cached for the other device, or before a settings change, linking to deleted CSS and JavaScript files, so they showed broken until they expired. Those pages are deleted with the files now.
* [MEDIUM] Fix a configured LCP image, HTTP/2 preloads and prefetches having no effect after a settings change that left the page's contents unchanged, because the values from before the change were kept.
* [MEDIUM] Fix inline scripts that Reduce Unused JavaScript deferred without combining them never running. [Pro Version]
* [MEDIUM] Fix a page shown in a frame, such as a video popup of the page itself, loading everything Reduce Unused JavaScript and Reduce Unused CSS held back at once, which slowed the page that framed it. A lazy-loaded iframe of the page itself is left empty. [Pro Version]
* [MEDIUM] With Optimize CSS Delivery on, Optimize Fonts keeps the @font-face rules used above the fold in the critical CSS. It moved them to a separate stylesheet that loaded after the page, which delayed the fonts. [Pro Version]
* [MEDIUM] Fixed stylesheets listed in Optimize Fonts' "Optimize these files" being removed from the page while Optimize Fonts is off. They are combined as usual. [Pro Version]
* [LOW] Fix deleting expired cache on a very large cache running into PHP's time limit before deleting anything, so the cache never shrank and each attempt held a PHP worker. When it can't finish in time, the whole cache is cleaned instead.
* [LOW] Fix a held-back script's jQuery load handlers never running with Reduce Unused JavaScript when jQuery is critical, which could leave a portfolio grid unlaid out. [Pro Version]
* [LOW] Fix Load responsive images wrapping background images in a further set of media queries each time the CSS was processed again with Optimize CSS Delivery, and leaving an element's ::before or ::after with no background image at all. [Pro Version]
* [LOW] Fix Load responsive images adding srcset and sizes to an image in a picture element with sources, and LCP Images preloading such an image, or one the page already gives fetchpriority="high", instead of giving it high priority. [Pro Version]
* [LOW] Fix LCP Images preloading only the desktop image of a background image configured for both viewports, and a configured image that names a file also selecting other sizes of it (photo.jpg selecting photo-300x200.jpg), so a thumbnail could take the hero's preload. [Pro Version]
* [LOW] Fix an off-canvas panel at the start of the page ending the count of elements above the fold, which left the whole visible page below the fold.
* [LOW] Fix font URLs written without quotes and containing @ being broken in @font-face rules.
* [LOW] Fix Optimize Images setting aside 32 MB of memory to save each optimized image, which failed on sites with a low memory limit, and missing background images in all but the page's first CSS group when optimizing by URL. [Pro Version]
* [LOW] Fix the Custom CSS, Mobile CSS and Desktop CSS boxes gaining spaces around their CSS each time the settings were saved, and CSS containing `</textarea>` breaking the settings form. Spaces already added are removed the next time you save.
* [LOW] Fix removing a section from .htaccess leaving blank lines behind and collapsing the file's other blank lines.
* [LOW] Fix Cache Info failing when a cache file was removed while the cache was being counted.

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
