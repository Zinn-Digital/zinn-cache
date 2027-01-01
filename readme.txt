=== Zinn® Cache ===
Contributors: zinndigital
Plugin URI: https://zinndigital.com/wordpress-plugins/zinn-cache
Author: Neil Lock — CEO, Zinn Digital® Ltd
Author URI: https://zinndigital.com
Tags: cache, page cache, nginx, varnish, redis
Requires at least: 6.6
Tested up to: 7.2
Requires PHP: 8.2
Stable tag: 1.20.8
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Page cache, Redis object cache and purging for nginx, Varnish, Apache, LiteSpeed and Cloudflare — updates refresh pages gradually, never all at once.

== Description ==

Zinn® Cache makes a WordPress site faster wherever it is hosted: it drives LiteSpeed's page cache, tells nginx, Varnish or Apache which pages changed, or stores each page as a file served before WordPress loads. It also installs a Redis object cache that proves it is working, and purges only the pages a change affects.

It is installed for you on sites hosted with Zinn Digital® and works the same on any other host. There is one Zinn® cache plugin; Zinn® Cache Pro is an optional add-on that installs on top of it (see Pro features below).

**What it does**

* **Page cache on any server.** On LiteSpeed it stamps `X-LiteSpeed-Cache-Control` and `X-LiteSpeed-Tag` headers so the server serves full pages without PHP or MySQL. Elsewhere it stores each page as a file under `wp-content/cache/zinn-cache/` and serves it from `advanced-cache.php` before WordPress loads (it sets `WP_CACHE` in `wp-config.php` while on). Only signed-out visitors and addresses with no query string get stored pages (`utm_*` tracking parameters are ignored). If the LiteSpeed Cache plugin is active, page caching defers to it.
* **Smart auto-purge.** When content changes — a post or page is saved, trashed or deleted, a comment is added or moderated, a taxonomy term is edited — only the affected pages and the listings they appear on (home, archives, categories, tags, author) are purged, on every cache layer: LiteSpeed by cache tag, the disk cache, nginx, Varnish, Apache and Cloudflare by address. A site-wide change starts the paced refresh described below. Mirroring purges to a control panel is described under External services.
* **Redis object cache.** A one-click toggle installs a self-contained Redis object-cache drop-in (requires phpredis) to offload repeated database reads. It signs in with a password or a Redis 6+ ACL user, honours the usual `WP_REDIS_*` constants, proves itself with a write-and-read round trip (and says why if Redis refuses), never overwrites another plugin's drop-in, and falls back to memory if Redis is unreachable. Serializer: igbinary or PHP's own; switching is safe.
* **Host-managed object cache.** A host that installs this drop-in for its customers (as Zinn Digital® does) defines `ZINN_CACHE_MANAGED_OBJECT_CACHE`; the plugin then never removes it and shows the cache as managed. A host whose Redis users may not run `SCAN` can define `ZINN_CACHE_FLUSH_SOCKET`, the path of a local helper that deletes only the calling site's keys, so "Flush cache" keeps working.
* **Server caches in front of WordPress: nginx, Varnish, Apache.** It detects an nginx `proxy_cache`/`fastcgi_cache`, Varnish, Apache `mod_cache` or LiteSpeed in front of the site, keeps its own disk cache out of the way and purges changed pages there: nginx by purge request (`ngx_cache_purge`), by deleting the cache files or through a folder your host's purger reads; Varnish by `PURGE` or `BAN`; Apache by deleting the entry files. Signed-in visitors, excluded addresses and form posts get `Cache-Control: private, no-store`.
* **Cloudflare purge.** With a zone ID and an API token limited to Cache Purge, changed pages are purged from Cloudflare's edge by address, in batches, from WP-Cron so editors never wait on it. Emptying the whole zone is off unless you allow it.
* **Paced refresh instead of "purge everything".** A site-wide change (an update, a plugin, the theme, a menu or a site setting) no longer empties the cache at once. Zinn® Cache refreshes a batch a minute instead (100 pages by default), newest first, to the end, and pauses while the server is busy. "Empty all now" is still there when you want it.
* **Status screen and per-address purge.** One screen shows what serves your pages, what the last check saw in front of the site, each cache's size where readable, the purge queue, the paced refresh and recent purges with each layer's answer. Purge any address, sample the hit ratio, or start and stop a refresh.
* **Purge from the admin bar, even on a phone.** Purge this page or everything in one click; on phones the menu is an icon.
* **Autosave and an activity log.** Settings save a moment after each change (the Save changes button stays). The Status screen lists the last 100 changes: who changed which setting (by name, never its value), who emptied the whole cache and when a paced refresh started.
* **Set-up and speed score.** One-press presets (Blog, Shop, Membership, Brochure) that keep your exclusions, and a home-page score out of 100 that links each fix.
* **Lighter pages.** Lazy-load images, iframes and videos below the fold (native, no JavaScript; `data-no-lazy` opts out), serve Google Fonts from the site itself, control the WordPress Heartbeat, show text at once while Google Fonts load (`display=swap`), connect early to the servers your pages use, and serve images, CSS, JavaScript and fonts from a pull CDN address.
* **Safe cache exclusions.** Sensible WordPress, WooCommerce and Easy Digital Downloads defaults: cart, checkout, my-account, REST/AJAX, preview, search and logged-in or session-cookie requests are never cached. Extra path, query-key, and cookie-prefix rules can be added per site.

**Remote purging**

A REST endpoint, `POST /wp-json/zinn-cache/v1/purge`, purges everything, specific URLs, or specific tags. It accepts a logged-in administrator, or any caller holding the site's `ZINN_CACHE_PANEL_SECRET` who signs the request body with it (HMAC-SHA256) — so a deploy script or your own tooling can clear the cache. The Zinn® dashboard has no purge button for it yet.

= Pro features =

Everything above is free and stays free. [Zinn® Cache Pro](https://zinndigital.com/wordpress-plugins/zinn-cache-pro) is an add-on that installs on top of this plugin and adds:

* A cache analytics screen: hit ratio, memory, keys and the slowest cache commands.
* A slow-query and uncached-call finder that names the plugin or theme responsible.
* An in-memory APCu tier in front of Redis for the hottest keys, plus prefetching and compression (zstd, lzf or gzip).
* Tag-based purging for posts, terms and WooCommerce products, so only what changed is cleared, with the page and object caches purged together.
* Automatic cache warm-up after a purge and when a paced refresh finishes, WebP and AVIF images, missing image width and height added from the file, unused-CSS removal and delayed JavaScript.
* Cloudflare's own cache-hit ratio for the last 24 hours on the status screen.
* Scheduled database clean-up with a preview, and per-page cache rules.
* Cache health alerts in your Zinn Digital® dashboard when the hit ratio drops or memory fills.

Pro costs $49 a year for one site, $99 for five sites and $199 for unlimited sites, and every plan starts with a 14-day free trial, no card needed. Start it from the Pro tab of the Zinn® Cache screen.

= Compatibility =

* Works with most well-built WordPress themes and plugins.

= Zinn® Pro Membership =

One Zinn® Pro Membership gives you the Pro versions of Page Builder Sandwich, Tranzly™, Zinn® SEO, Zinn® Cache and Zinn® Backups, and every Pro plugin we release next, from $149 a year: https://zinndigital.com/pro-membership

= Free support, 24/7 =

Help is free for everyone, free and Pro alike, around the clock. Ask on this plugin's wordpress.org support forum or at https://zinndigital.com/contact and Zinn Digital® answers.

= Source code =

The complete source is public at https://github.com/Zinn-Digital/zinn-cache

== Installation ==

1. Upload the `zinn-cache` folder to `/wp-content/plugins/` (this is done automatically as part of the Zinn® deploy footprint).
2. Activate the plugin through the **Plugins** screen in WordPress.
3. Go to **Zinn Digital® → Cache** to configure the full-page cache, object cache, auto-purge, and exclusions.

Optionally define these constants in `wp-config.php` (set automatically on Zinn-hosted sites):

* `ZINN_CACHE_PANEL_URL` and `ZINN_CACHE_PANEL_SECRET` — enable signed purge mirroring to the control plane.
* `WP_REDIS_HOST`, `WP_REDIS_PORT`, `WP_REDIS_DATABASE`, `WP_REDIS_PASSWORD`, `WP_REDIS_PREFIX` — override the object-cache connection.

== External services ==

= Cloudflare (only if you switch on Cloudflare purge) =

When **Cloudflare purge** is on and a zone ID and API token are saved (or `ZINN_CACHE_CLOUDFLARE_ZONE` and `ZINN_CACHE_CLOUDFLARE_TOKEN` are defined), the plugin sends the addresses of changed pages on this site to `https://api.cloudflare.com/client/v4/zones/<zone>/purge_cache` so Cloudflare stops serving the old copies. Nothing else about the site or its visitors is sent. Cloudflare: terms https://www.cloudflare.com/terms/, privacy policy https://www.cloudflare.com/privacypolicy/

= Google Fonts (only if you switch on Local fonts) =

When **Local fonts** is on and a page loads a Google Fonts stylesheet, the site downloads that stylesheet from `https://fonts.googleapis.com` and the font files it names from `https://fonts.gstatic.com`, once, in the background, and stores them in its uploads folder. Visitors then load the fonts from this site, so their browsers no longer contact Google. Only the stylesheet address is sent; nothing about the site's visitors. Google: terms https://policies.google.com/terms, privacy policy https://policies.google.com/privacy

= Your own site (cache detection) =

The Status tab's **Check now** button, and a daily check, request a few of this site's own pages as a visitor would, to read which caches answered. These requests go only to this site's own address.

= AI apps you connect (MCP sign-in) =

Only when an AI app such as Claude starts connecting to the site's MCP server does the site fetch that app's public OAuth client metadata from the address the app gives, for example `https://claude.ai/oauth/mcp-oauth-client-metadata` for Claude. Another AI app is reached only at the address that app gives, under its own terms and privacy policy. No site content is sent.

* Claude: terms https://www.anthropic.com/legal/consumer-terms, privacy policy https://www.anthropic.com/legal/privacy

This plugin can connect your site to Zinn Digital® (the hosting platform it is built for) so that
cache purges can be mirrored to it and the Zinn® dashboard can show what changed on the site.

**What is sent, and when**

* **Cache purges (only if `ZINN_CACHE_PANEL_URL` and `ZINN_CACHE_PANEL_SECRET` are defined).**
  When content changes, the plugin posts the affected URLs and cache tags — no post content, no
  visitor data — to the address in `ZINN_CACHE_PANEL_URL`. The request is signed with an HMAC-SHA256
  of the body using your site's own secret. Note: the Zinn Digital® platform does not define
  `ZINN_CACHE_PANEL_URL` on the sites it hosts today, so on those sites nothing is sent.
* **Update checks (only if `ZINN_UPDATE_URL` is defined).** The plugin asks whether a newer release
  exists, sending the plugin slug and installed version. Nothing about your site or its visitors is
  included.
* **Site events (only if `ZINN_SITE_EVENTS_URL` and `ZINN_CACHE_PANEL_SECRET` are defined).** When
  a plugin or theme is activated, deactivated, switched or upgraded, the plugin reports that fact so
  your Zinn® dashboard can show what changed on the site. It sends the site's own address, its PHP
  version, and the name and version of the plugin or theme involved. No post content and no visitor
  data are included.
* **Outbound link index (only if `ZINN_SITE_LINKS_URL` and `ZINN_CACHE_PANEL_SECRET` are defined).**
  When a post is saved or removed, and on a daily pass, the plugin sends that post's **title**, its
  **permalink**, and the **links found in its content** so link placements can be tracked from your
  Zinn® dashboard. This is post-derived data: titles and the URLs a post links to. The post body
  itself is never sent, and no visitor data is included.

* **Hosting-customer Pro discount (only on sites Zinn Digital® hosts).** The settings screen shows
  administrators a card offering hosting customers a personal discount code for Zinn® Cache Pro.
  Nothing is sent when the page loads. Only when an administrator presses the card's button does the
  site send one request to Zinn Digital® at `https://api.zinndigital.com/v1/wp/pro-discount/<site id>`,
  containing the plugin's slug, the word `issue` and the administrator's WordPress language, signed
  with the site's own key. The site's address and key come from constants the platform
  writes into wp-config.php on the sites it hosts; the card reuses only the host and site id of the
  address, which ends in `/v1/wp/plugin-update/<site id>`, and never sends anything to that address
  itself. On any other site they do not exist and the card is never shown. The answer is the
  customer's code and a Freemius checkout link, to which the browser is then sent. The card is not
  shown once Zinn® Cache Pro is active.

* **Freemius (only if you opt in).** The plugin bundles the Freemius SDK, which handles the opt-in,
  the upgrade path to Zinn® Cache Pro and licences. Nothing is sent until you opt in on the screen
  shown after activation. When you do, the SDK sends your site's URL, WordPress, PHP and plugin
  versions, language, and the administrator's name and email address to Freemius, and checks it
  periodically. Before connecting it checks that the service is reachable by requesting
  `https://api.freemius.com/v1/ping.json`, which sends nothing about your site. You can opt out at
  any time. On a site hosted with Zinn Digital® (where the platform defines
  `ZINN_CACHE_MANAGED_OBJECT_CACHE` or `ZINN_SITE_EVENTS_URL`), the SDK runs anonymously and asks nothing. Service: https://freemius.com · Terms:
  https://freemius.com/terms/ · Privacy: https://freemius.com/privacy/

**When nothing is sent.** The constants above are set by the Zinn® platform when it provisions
a site — except `ZINN_CACHE_PANEL_URL`, which it does not set today. On a site that is not hosted with Zinn Digital® none of them exist, and the plugin makes **no
outbound requests whatsoever** unless you opt in to Freemius — caching, exclusions and the object cache all work locally.

Service terms: https://zinndigital.com/legal/terms
Privacy policy: https://zinndigital.com/legal/privacy

* **Support diagnostics (only when you press send).** If you ask us for help, the plugin can send
  a support report to `https://api.zinndigital.com/v1/connector/diagnostics`. **You are shown the
  exact payload first, already redacted, and nothing leaves your site until you press send.**
  Credentials are excluded by declaration rather than by matching key names, and render as
  `[not sent — credential]`. The plugin never sends this on its own initiative.

== Translations ==

**Every string this plugin adds to your admin is translated into 58 languages** — labels, notices,
errors and settings, not a subset. The catalogues are bundled in the plugin, so they work as soon
as you set your site language; there is no separate language pack to install.

Every user-visible string is complete in every one of the 53 languages WordPress can serve
today:

Amharic (am), Arabic (ar), Azerbaijani (az), Bulgarian (bg_BG), Bengali (Bangladesh)
(bn_BD), Czech (cs_CZ), German (de_DE), Greek (el), Spanish (Spain) (es_ES), Persian
(fa_IR), French (France) (fr_FR), Gujarati (gu), Hebrew (he_IL), Hindi (hi_IN), Croatian
(hr), Hungarian (hu_HU), Armenian (hy), Indonesian (id_ID), Italian (it_IT), Japanese
(ja), Georgian (ka_GE), Kazakh (kk), Khmer (km), Kannada (kn), Korean (ko_KR), Lao (lo),
Malayalam (ml_IN), Mongolian (mn), Marathi (mr), Malay (ms_MY), Myanmar (Burmese)
(my_MM), Nepali (ne_NP), Dutch (nl_NL), Panjabi (India) (pa_IN), Polish (pl_PL), Pashto
(ps), Portuguese (Brazil) (pt_BR), Romanian (ro_RO), Russian (ru_RU), Sinhala (si_LK),
Albanian (sq), Serbian (sr_RS), Swahili (sw), Tamil (ta_IN), Telugu (te), Thai (th),
Tagalog (tl), Turkish (tr_TR), Ukrainian (uk), Urdu (ur), Uzbek (uz_UZ), Vietnamese
(vi), Chinese (China) (zh_CN)

A further 4 ship complete in the plugin — Hausa (ha), Somali (so_SO), Tajik (tg), Yoruba (yo) — but
WordPress core does not currently provide a locale for them, so WordPress cannot load them.

The catalogues are bundled rather than left to translate.wordpress.org because that site can only
offer what volunteers have contributed, and a site administrator working in Amharic or Khmer would
otherwise read English indefinitely. They do not compete with community translations: where a
WordPress language pack exists for this plugin, WordPress loads it ahead of the bundled catalogue,
so a community translation always wins.

= Right-to-left =

Arabic, Persian, Hebrew, Pashto and Urdu are right-to-left. Every screen this plugin adds was
rendered in a real WordPress install in each of those languages and checked, not assumed.

= For translators =

`languages/` holds the `.pot` template plus a `.po`, `.mo` and `.l10n.php` for every language, so
corrections and new languages can be contributed directly.

== Screenshots ==

1. The Page cache tab: the full-page cache switch, how long a page stays cached, and whether signed-in visitors are ever served a cached page. The panel above the tabs says plainly when the server cannot cache — here, a server that is not LiteSpeed.
2. The Purging tab: clear only the affected pages when content changes, clear everything after an update, and the tools to purge by hand or export your settings.
3. The Exclusions tab: addresses, query parameters and cookies that are never cached, on top of the WordPress and WooCommerce defaults that always apply.
4. Every screen is translated — here the Page cache tab in Arabic, right to left.

== Frequently Asked Questions ==

= My host runs nginx. How do I set up Zinn® Cache? =

Open **Zinn Digital® → Cache → Status** and press **Check now**. If nginx caches your pages, the screen says so and Zinn® Cache does not install its own page cache behind it. Then open the **Server cache** tab, choose **nginx**, and choose how to purge it: **a purge request per page** if your nginx has the `ngx_cache_purge` module (set "Send purges to" to `http://127.0.0.1` when a CDN is in front); **delete the cache files** if WordPress can read the folder in your `proxy_cache_path` or `fastcgi_cache_path` line (copy the folder, the `levels=` value and your cache key); or **write the addresses to a folder** your host's purger reads. Save, then purge one address from the Status tab and check that its next visit says MISS. If nginx does not cache your pages at all, choose **None** and Zinn® Cache's own page cache does the job.

= Varnish, Apache mod_cache or Cloudflare? =

Varnish: choose **Varnish**, give its address and port, and allow `PURGE` (or `BAN`) from this server in your VCL. Apache: put `mod_cache` in a reverse-proxy virtual host in front of WordPress — inside the same server as WordPress's own rewrite rules, Apache stores every address as `/index.php` and can serve one page for all of them; the status screen warns when it sees that. Cloudflare: switch on **Cloudflare purge** and paste a zone ID and a token limited to Cache Purge.

= Why does an update no longer empty the cache? =

Because emptying it sends every visitor and every crawler to WordPress in the same minute, and on a large site that can take the server down. Updates, plugin activations, theme and menu changes start a paced refresh: every page is refreshed, a batch a minute, newest first, until the whole site is done, and the refresh pauses while the server is busy. **Empty all now** on the settings screen empties everything at once when you want that.

= Why is there no "combine CSS/JS", "minify" or "separate mobile cache" option? =

On purpose. Combining files was a workaround for HTTP/1.1; on HTTP/2 and HTTP/3 it makes pages slower to start and breaks caching of shared files, which is why other cache plugins have been retiring it. Minifying saves a few percent once files are compressed (gzip or Brotli) and is the most common cause of a broken layout after installing a cache plugin. A separate mobile cache doubles every cached page and every server-cache key for themes that are responsive anyway; Zinn® Cache Pro's warm-up can warm a mobile pass for the few sites that do serve phones a different page.

= Does this require LiteSpeed? =

Full-page caching requires a LiteSpeed web server (or the third-party LiteSpeed Cache plugin). On any other server nothing reads the cache headers, so pages are not cached — and the settings screen says so plainly rather than looking as if it works. Everything else (object cache, exclusions, and the signed purge endpoint) still works.

= Does it conflict with the LiteSpeed Cache plugin? =

No. If the LiteSpeed Cache plugin is active, Zinn® Cache defers page caching to it and routes purges through its public actions. The Status card says so: it names LiteSpeed Cache as the cache serving your pages and explains why Zinn® Cache stepped aside.

= What happens if Redis is unavailable? =

The object cache is optional. If the phpredis extension is missing the toggle is disabled with a notice; if Redis becomes unreachable at runtime, the drop-in serves from a per-request in-memory cache so the site never breaks.

= How do I clear the cache from the command line? =

With WP-CLI: `wp zinn-cache purge all` empties every cached page, `wp zinn-cache purge url https://example.com/pricing/` (or just `/pricing/`) empties those pages, and `wp zinn-cache purge post 42` empties a post's page and the lists it appears on. Each prints how many stored pages it removed. On a LiteSpeed server the purge is sent to the server with the next request, which the command makes itself.

== Changelog ==

= 1.20.8 =
* The Zinn® Deploy line in our product list says what is free: your first app.

= 1.20.7 =
* Improved clean-up when the plugin is deleted.

= 1.20.6 =
* Updated licence screen texts.

= 1.20.5 =
* The AI visibility link in the Zinn® panel now goes straight to its page.

= 1.20.4 =
* The Zinn® panel lists our other products (SEO Autopilot, AI visibility, RankLume, Zinn® Campaigns, Zinn® Social, Zinn® Deploy, cloud servers, domains, Best Launch Directories) and the Zinn Hub® offer is named for the page it opens: buy and sell websites.

= 1.20.3 =
* The marketplace offer in the Zinn® panel now opens Zinn Hub®, where the marketplace lives.

= 1.20.2 =
* The Freemius opt-in notice now re-renders in the site's language once its translations arrive, instead of staying in English.

= 1.20.1 =
* Clearer: when the LiteSpeed Cache plugin is active, the Status card now says so: it names the cache serving your pages, explains why Zinn® Cache stepped aside for page caching, and links to LiteSpeed Cache's settings and to the plugins screen. It used to read "Caching is active" (or "Nothing is being cached" with the page cache setting off).

= 1.20.0 =
* New: Cookies that never stop caching (tracking, consent and device-id cookies are always ignored; sign-in, cart and session cookies never are) and cookies that get their own cached copy (one copy per currency; Curcy, WOOCS and Aelia currency cookies built in), in the page cache, on LiteSpeed (X-LiteSpeed-Vary + Cache-Vary) and behind nginx/Varnish.

= 1.19.0 =
* Quick actions on the WordPress dashboard: a Zinn® Cache box in the side column empties the cache, or starts and stops the paced refresh that rebuilds every page, in one press.

= 1.18.1 =
* The MCP abilities registry now lists every input argument the tools accept.

= 1.18.0 =
* Reviews: once the object cache has served at least 80% of database reads from memory for 14 days in a row, administrators see one request for a WordPress.org review on the Dashboard and the plugin screen. One click dismisses it for good, and it makes no remote call.

= 1.17.5 =
* Exclusions: the Cached query parameters help now says where the setting matters. On a LiteSpeed host, LiteSpeed already caches each query string as its own page, so the setting changes nothing there; it is for hosts without LiteSpeed.
* AI assistants: an ability that changes settings now also accepts its input as a JSON body, instead of silently ignoring it.

= 1.17.4 =
* Cloudflare Development Mode: when Cloudflare refuses (no zone or token saved, or the token lacks Zone Settings Edit) the REST route and the MCP ability answer 422 with the reason, instead of a 502 that Cloudflare's edge replaced with its own error page.

= 1.17.3 =
* Cloudflare Development Mode: Settings, Tools has on and off buttons (and `wp zinn-cache cloudflare dev-mode on|off`) that use the Cloudflare token you already saved. Cloudflare switches it off by itself after three hours.
* Exclusions: Cached query parameters. List a parameter such as `currency` and each value is cached as its own page; purging a page purges them all.

= 1.17.2 =
* Exclusions: one search box finds any exclusion (cart, cookie, query parameter, built in or yours) and says when nothing matches.
* The two admin bar strings added in 1.17.1 are now translated in every language.

= 1.17.1 =
* The admin bar now says whether the page you are viewing is cached ("This page is cached" or "This page is not cached yet").

= 1.17.0 =
* Keep one image off the CDN with the class zinn-no-cdn (the Hummingbird class avoid-wphbcdn works too).
* Advanced exclusions: a line starting regex: matches by pattern, in the CDN list and in the never-cache addresses.
* Multisite: subsites use the network Cloudflare token (ZINN_CACHE_CLOUDFLARE_API_TOKEN or the network option), so each only sets its zone.
* WPML: a post change also purges the home page of its own language; new filter zinn_cache_post_change_home_urls.

= 1.16.2 =
* Tested up to WordPress 7.2.

= 1.16.1 =
* Translation template line references refreshed.

= 1.16.0 =
* Set-up presets: a new Set-up tab offers Blog, Shop, Membership and Brochure presets, suggests one from the plugins the site runs, and lists exactly what each would change before you press it. A preset only adds exclusions, never removes yours; the Shop preset keeps the cart, checkout and account pages out of the cache by their real addresses.
* Speed score: a new tab fetches the home page as a visitor would and scores it out of 100 (cache, response time, compression, lazy-loading, fonts, browser cache, page size), with a link to the fix for every check that fails.

= 1.15.0 =
* Local fonts (Lighter pages): Google Fonts stylesheets are copied once, with their font files, to the uploads folder and served from the site, so visitors' browsers no longer contact Google. Switching it off deletes the copies.

= 1.14.0 =
* Lazy-loading (Lighter pages): images further down the page, iframes and embeds load only when the visitor scrolls to them, and videos do not download before they are played. The first images on a page still load at once and the first is fetched first. Native browser lazy-loading, no JavaScript added.

= 1.13.2 =
* The readme states 58 bundled languages (pt_PT, ANS-259; W012).

= 1.13.1 =
* European Portuguese (pt_PT) translation (ANS-259).

= 1.13.0 =
* New developer filter zinn_cache_html_browser_max_age gives cached pages a browser lifetime (off by default, capped at the page's cache lifetime and one day).

= 1.12.6 =
* The WordPress.org copy of the readme keeps the Paced refresh feature line.

= 1.12.5 =
* Readme description trimmed under the WordPress.org word limit.

= 1.12.4 =
* Improved the plugin description: free 24/7 support for everyone, the Zinn® Pro Membership, and clearer English (UK) text.

= 1.12.3 =
* WordPress.org review fixes: nothing is written into or removed from the must-use, plugins or themes folders by free code without your action, add-ons hook in through actions, and translated text is filtered for every role.

= 1.12.2 =
* WordPress.org review fixes and a shared admin kit update (diagnostics and promotions panels).

= 1.12.1 =
* Shared MCP code update: the WordPress.org version no longer carries the MCP sign-in, and the Pro discount check no longer sends the site address in its user agent.

= 1.12.0 =
* New: a Zinn® Cache menu in the admin bar, on desktop and on phones: purge this page or purge everything in one click, with a notice saying what was purged.

= 1.11.8 =
* The readme links the plugin's public source repository.

= 1.11.7 =
* Shows the Zinn® Pro Membership offer in the plugin's Zinn® panel.

= 1.11.6 =
* The AI agents (MCP) panel now says to add the connection address as a custom MCP server in your AI app; developer mode is no longer needed.

= 1.11.5 =
* Improved: visitors from Google Ads app and iOS campaigns (gbraid, wbraid, gad_source, gad_campaignid, gclsrc and dclid in the address) now get the cached page, as visits with gclid or utm_ tags already did. A site already running the page cache picks up the new list by itself. To keep such visits out of the cache instead, add the key to the excluded Query parameters.

= 1.11.4 =
* Fix: no longer crashes on hosts that disable PHP functions such as disk_free_space, getmypid, ignore_user_abort, gzopen or stream_socket_client; each call is checked first and falls back safely.

= 1.11.3 =
* A link carrying an X (Twitter) advert's click id (`twclid`) is now served from the page cache, like Google's, Meta's and Microsoft's click ids already were.

= 1.11.2 =
* New: settings save as you change them (the Save changes button stays), and the Status screen has an Activity table: who changed which setting (by name, never its value), who emptied the whole cache and when a paced refresh started.

= 1.11.1 =
* Security: the AI-app sign-in's "Disconnect" action now checks the signed-in user's capability as well as the nonce (WordPress.org review standards).

= 1.11.0 =
* **Updates no longer empty the cache.** For every site: a WordPress, plugin or theme update, a plugin activation or deactivation, a theme switch, a menu save and a site-wide setting now start a paced refresh (100 pages a minute by default, paused while the server is busy) instead of purging everything at once. **Empty all now** (formerly "Purge everything now") still empties the cache at once.
* New: server caches in front of WordPress. nginx (purge request, cache files, or a spool folder for the host's purger), Varnish (PURGE or BAN) and Apache mod_cache are purged when content changes, and Zinn® Cache no longer installs its own page cache behind one. Sites with no server cache keep the disk page cache exactly as before.
* New: Cloudflare purge by address (batched, from WP-Cron), with emptying the zone off unless allowed.
* New: Status tab — what serves your pages, what is in front of the site, cache sizes, the purge queue and log, a hit-ratio check, per-address purge and the paced refresh.
* New: serializer setting for the Redis object cache (igbinary or PHP). The drop-in (revision 4) reads each value in the format it was written in, so a server that gains or loses igbinary no longer misreads stored values.
* New: Heartbeat control, Google Fonts `display=swap`, early connections (preconnect) and a CDN address for static files.
* New: WP-CLI `wp zinn-cache server detect`, `wp zinn-cache server drain` and `wp zinn-cache refresh start|stop|status|tick`; `purge url` reports what each cache layer answered. REST routes and AI-agent (MCP) tools for the status, per-address purge, detection and the refresh.
* A purge by address now reaches a LiteSpeed server too (it used to purge only by tag there).

= 1.10.10 =
* WordPress MCP adapter updated to 0.7.1 (MCP protocol 2026-07-28, session-storage security fix); no deprecation notice from the bundled copy.

= 1.10.9 =
* Plural forms in every language now follow that language's own plural rules (Russian, Polish, Czech, Croatian, Serbian, Arabic, Hebrew, French and others), re-filled by the translator with a human check on the forms it could not tell apart.

= 1.10.8 =
* AI agents (MCP): this plugin's tools now always appear to your AI app, even when another Zinn® plugin on the same site is an older version.

= 1.10.7 =
* More dependable AI app sign-in (MCP): Claude and other AI apps connect to your site the same way whether a visitor, a scheduled task or a WP-CLI command started WordPress.

= 1.10.6 =
* Faster and lighter on servers: WP-CLI commands, scheduled tasks and AI agents (MCP) on your site now start with less memory, so they keep working beside large plugins such as WooCommerce.

= 1.10.5 =
* Translation template refreshed so every language stays complete.

= 1.10.4 =
* AI agent (MCP) tools load faster and use less memory.

= 1.10.3 =
* The MCP connection's sign-in response no longer switches off JSON escaping.

= 1.10.2 =
* Lighter start for WP-CLI commands: works within a 128 MB memory limit beside WooCommerce and other large plugins.

= 1.10.1 =
* Fixes a site build failure: Zinn® Cache no longer stops WordPress from loading if one of its files is missing.

= 1.10.0 =
* New: a title, description, redirect or site-wide setting changed in Zinn® SEO reaches visitors straight away: exactly the pages it changed leave the cache, and a bulk change is one purge.

= 1.9.15 =
* Packaging only, no behaviour change: the licensing icon is now shipped as assets/images/sdk-icon.png instead of a file named like a WordPress.org directory asset (WordPress.org review guidance).

= 1.9.14 =
* The Zinn® panel now appears only on this plugin's own screens, never on the WordPress dashboard (WordPress.org guideline 11).

= 1.9.13 =
* Updated Freemius SDK to the latest version.

= 1.9.12 =
* The readme's External services section now lists the request made when an AI app signs in to the site's MCP server (its public OAuth client metadata); no behaviour change.

= 1.9.11 =
* Security-scan annotation on the AI agents (MCP) sign-in screen (no behaviour change): every value on its Allow button is escaped.

= 1.9.10 =
* New: `wp zinn-cache purge all|url|post`, so a stale page can be cleared from the command line. Fixed: "Purge everything now" and the zinn_cache_purge_all action did nothing; a purge from WP-CLI on a LiteSpeed server is now sent with the next request instead of being dropped.

= 1.9.9 =
* Saving a draft, pending or scheduled post no longer empties the cache of your home page and archives; unpublishing a post still clears its pages.

= 1.9.8 =
* AI apps such as Claude can now sign in with OAuth on a site where this is the only Zinn® plugin with an AI-agent server; the sign-in did not start there.

= 1.9.7 =
* MCP tools for AI connector directories: tool descriptions state only what each tool does (no references to other tools); every tool that takes input declares it; list results reach MCP clients as objects.

= 1.9.6 =
* Serbian: quotation marks are now „…“ throughout, as the Serbian WordPress translation team writes them.

= 1.9.5 =
* Translations follow each language's WordPress.org translation team style guide: its quotation marks, spacing before punctuation, apostrophes and ellipsis, and the forms of address it uses.

= 1.9.4 =
* Ukrainian: a site's visitors are now «відвідувачі» everywhere; some screens called them «користувачі» (users).

= 1.9.3 =
* Japanese follows the WordPress.org Japanese team's style guide: a half-width space around Latin text, half-width colons and question marks.

= 1.9.2 =
* New: two wp-config.php switches for the Zinn Digital® panel. define( 'ZINN_CACHE_PROMO', false ); removes the panel (dashboard widget, settings block and footer), and define( 'ZINN_CACHE_PROMO_HOSTING_URL', 'https://…' ); points its hosting offer at another https address.

= 1.9.1 =
* Security: the AI-app sign-in (MCP OAuth) checks a client's metadata address more strictly before fetching it (a public web address only, a limit per address, and a refused address remembered).

= 1.9.0 =
* AI apps such as Claude can connect by signing in (OAuth 2.1) — no application password needed; every MCP tool declares whether it is read-only or destructive.

= 1.8.4 =
* Every bundled translation is redone with the current Google model: each locale in its own script (Serbian in Cyrillic), in the register its WordPress translation team uses, with the original spacing, placeholders and entities preserved.

= 1.8.3 =
* New: Zinn® Cache has its own icon on WordPress.org, on the licensing screens and on zinndigital.com, in place of the generic Zinn® letter.

= 1.8.2 =
* On sites hosted by Zinn Digital®, this plugin is now installed from WordPress.org, so it updates from WordPress.org like any directory plugin. No change to what it does.

= 1.8.1 =
* Fix: with WooCommerce active, every WP-CLI command (for example `wp option get`) used about 6 MB more memory than before the AI agents (MCP) release, which could push a site over a 128M limit. The site's MCP server now starts only for `wp mcp-adapter` and on web requests; define `ZINN_MCP_DISABLED` in wp-config.php to turn every Zinn® MCP server off.

= 1.8.0 =
* AI agents (MCP) and REST: read the cache status, purge, change every setting and read the diagnostics from AI apps, with your WordPress permissions (administrators). On by default; switch under Cache → AI agents (MCP).

= 1.7.7 =
* Hardened: the page cache refuses a request whose Host header is only dots, so a stored page is only ever read from, or written to, that host's own folder. No stored page could be reached this way before; the request is now refused on its shape.

= 1.7.6 =
* Readme: the WordPress.org edition keeps its disclosure of the hosting-customer discount request, and says plainly that the card never contacts the platform's update address.

= 1.7.5 =
* New: on a site hosted by Zinn Digital®, the settings screen offers hosting customers a personal discount code for their first payment of Zinn® Cache Pro. It is not shown once Pro is active, or on any site Zinn Digital® does not host.

= 1.7.4 =
* Fixed: this plugin's .htaccess rules are written above WordPress's own rewrite rules, where they take effect on every page (before, a block could land below WordPress's catch-all and only apply to the home page); a block written below them earlier is moved on the next admin page load.

= 1.7.3 =
* Freemius's own packages now match ours byte for byte: the upload that failed on 2026-09-29 is fixed, and nothing else changes.

= 1.7.2 =
* Never stops the site if the bundled Freemius SDK is missing: the cache keeps working without it, and `wp zinn-cache status` reports freemius=false.

= 1.7.1 =
* The Freemius SDK the plugin loads is now part of every build; 1.7.0 / 2.0.0 were never released because a build without it had no update channel.

= 1.7.0 =
* New: a page cache for servers that are not LiteSpeed. Each page is stored as a file and served before WordPress loads; purges clear exactly the pages a change affects.
* New: Freemius opt-in and the upgrade path to Zinn® Cache Pro, an add-on with cache analytics, a slow-query finder, an APCu tier, warm-up and image optimisation. A "Pro" tab on the settings screen and a "Go Pro" link on the Plugins screen show what it adds; neither is a notice, and both disappear once Pro is installed.
* The object-cache drop-in (revision 3) lets Zinn® Cache Pro add its features without replacing it.

= 1.6.0 =
* Smaller download: the editable translation sources (.po) are no longer shipped; WordPress only ever loads the compiled .mo and .l10n.php files, which are unchanged.

= 1.5.0 =
* Updates install whenever you click Update, even months later: the download link is fetched fresh at install time instead of expiring in WordPress's saved update data.

= 1.4.0 =
* The Redis object cache signs in with a Redis 6+ ACL username and password (WP_REDIS_USERNAME, or WP_REDIS_PASSWORD as array( user, password )), honours WP_REDIS_PATH and WP_REDIS_MAXTTL, and can flush through a host helper (ZINN_CACHE_FLUSH_SOCKET) where SCAN is not allowed. It now proves itself with a write-and-read round trip and the settings screen says why when Redis refuses the login or the data, instead of a cache that silently stores nothing. Hosts can mark the object cache as managed (ZINN_CACHE_MANAGED_OBJECT_CACHE) so the plugin never removes their drop-in, and an older copy of the plugin's own drop-in is refreshed after an update. New filters for add-ons: zinn_cache_request_cacheable, zinn_cache_ttl, zinn_cache_control_header, and the zinn_cache_purged_all action.
* New `wp zinn-cache status --format=json` reports whether the object cache is really storing data (`connected`), or has silently fallen back to memory (`fallback`) and why (`last_error`), with the Redis server's hit ratio; the last result is kept in the `zinn_cache_object_cache_status` transient.
* With the page cache switched off, the plugin no longer writes an empty block into .htaccess, and removes one left by an earlier version.
* The object-cache drop-in is loaded by WordPress on whatever PHP the site runs, so it no longer uses any PHP 8-only function: it runs on PHP 7.4 and later. The plugin itself still requires PHP 8.2.

= 1.3.7 =
* Security hardening: the design-token stylesheet validates every component id and strips anything that could close the inline style.

= 1.3.6 =
* The Translations section no longer says the plugin has 56 user-visible strings. The plugin has grown to nearly three times that many, and every one of them is translated; the count was typed by hand and stopped being true as strings were added, so it is gone rather than corrected.

= 1.3.5 =
* The plugin's description in your Plugins list no longer offers remote purge from your Zinn® dashboard or one-click admin login. Neither is part of this plugin: one-click login moved out in 1.3.2, and the dashboard does not send purges to it. It now names what the plugin does — smart auto-purge, a signed purge endpoint for your own tools, a Redis object-cache toggle and safe exclusions — in every language it ships.

= 1.3.4 =
* The readme no longer describes one-click admin login, which moved out of this plugin in 1.3.2, and the settings are found under Zinn Digital® → Cache. Screenshots added for the WordPress.org listing. Tested up to: 7.1 — the major version, as WordPress.org requires.

= 1.3.3 =
* Tested up to WordPress 7.1.1.

= 1.3.1 =
* In a right-to-left admin language, the Zinn Digital® menu entry showed its trademark symbol on the wrong side of the name. The name is now isolated so it reads correctly in Arabic, Hebrew, Persian, Pashto and Urdu.
* Number fields on the settings screen are now wide enough to show the whole value. A long value — a page-cache lifetime of 604800 seconds, say — was cut off to its first few digits, so the setting looked wrong even when it was right.
* This readme no longer says cache purges are driven from your Zinn® dashboard. The purge endpoint in the plugin is real and works for an administrator or a caller holding the site's secret, but the platform does not yet send purges to it or receive purge mirrors from it, so the description said more than the product does.

= 1.3.0 =
* When somebody's access to a site is revoked in your Zinn® dashboard, the WordPress admin session they already had open now ends on their very next click. Before this release a one-click login that was already open kept working until WordPress ended it on its own — up to 48 hours — so removing a developer, an agency or a former member of staff did not take effect straight away for whoever still had a tab open.
* Only sessions that were opened from your Zinn® dashboard are ended. Your own WordPress logins, and anyone else's, are untouched.

= 1.2.3 =
* The admin screens' styles and scripts are now enqueued through WordPress rather than printed into the page, so they can be dequeued, deferred or optimised by your site like any other asset — and they still work on a site whose security policy forbids inline code.
* The page-cache decision no longer leaves an output buffer open for WordPress to unwind at the end of the request; the plugin closes its own and never touches anybody else's.
* One-click login from your Zinn® dashboard now claims its single-use token atomically, so the same token can never be accepted twice even on a site with no object cache.

= 1.2.2 =
* Translations: every string this plugin's admin shows is now translated in every bundled language. A few strings the machine translator refused were shipping in English; they are now translated by hand.

= 1.2.1 =
* Hardening: a settings rule can no longer be mistaken for a PHP function with the same name. The same shared settings code is what stopped Zinn® Translate saving its settings. Nothing about how this plugin behaves changes.

= 1.2.0 =
Settings moved under the one Zinn Digital® menu, with per-post-type cache lifetimes, a browser-cache lifetime, a signed-in-visitor rule, a purge-on-comment switch, a Redis password field, and a status panel that tells you when the server is not LiteSpeed and the cache is therefore doing nothing.

= 1.1.2 =
* Fixed: the plugin told the update service it was version 1.0.0, so a site already on the latest version was offered the same version again on every check and re-installed it.

= 1.1.1 =
* Fixed: changing the Site Title, tagline, front-page, permalink, posts-per-page, widget or theme settings, or saving a menu, now purges the whole page cache. Previously every cached page kept the old value until it expired.

= 1.1.0 =
* Added the Zinn® panel: links to Zinn Digital® hosting, the Zinn® marketplace, Zinn Hub® and this plugin's user guide, from inside the WordPress admin.

= 1.0.0 =
* Initial release: LSCache control, smart tag-based auto-purge, Redis object-cache toggle, safe cache exclusions, and a signed remote-purge REST endpoint.

== Upgrade Notice ==

= 1.1.2 =
Stops the plugin re-downloading and re-installing itself on every update check. No settings change.

= 1.1.1 =
Site-wide settings changes now purge the page cache. No settings change.

= 1.1.0 =
Adds the Zinn® panel to the WordPress admin. No settings change.

= 1.0.0 =
Initial release.
