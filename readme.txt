=== NK Outbound Tracker ===
Contributors: charanjeet49
Tags: utm, outbound links, click tracking, analytics, seo
Requires at least: 6.3
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.1.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Prove how many visitors your website sends to another site or app. UTM tags, click tracking, CTR and a client-ready report.

== Description ==

NK Outbound Tracker records every click from your website to the destinations you choose (for example your app, shop or main site) and shows the result in a dashboard inside WordPress. It is made for SEO and content websites that need to show a client how much traffic they send onward.

**Features**

* Automatic UTM tags on outbound links: source, medium, campaign, content and term
* CTA button detection with CSS selectors or the `data-nkot-cta` attribute
* Page views per page, so you get a real click-through rate (CTR)
* Channel detection: organic search, social, direct, referral, paid, email
* Dashboard with KPI cards and previous-period comparison, a daily chart, top pages, page groups, buttons, destinations, UTM campaigns, devices, browsers, hours and weekdays
* Searchable click log and CSV export
* Printable client report you can save as PDF
* Server-side link rewrite rules, to send a button to a better landing page
* Works with page caching: tracking runs in the browser and posts to a REST endpoint that is never cached

**Privacy friendly**

* No data is sent to any third party. Everything stays in your own database.
* The IP address is never stored, only a short one-way hash that changes every day.
* Visitors get a random ID in a first-party cookie. Do Not Track is respected.
* Optional "wait for consent" mode for cookie banners.
* Bots are ignored. Old data is deleted automatically after the retention period you choose.

**Source code**

The full, unminified source code is on GitHub: https://github.com/Charanjeet49/nk-outbound-tracker

== Installation ==

1. Upload the plugin folder to `/wp-content/plugins/`, or install the zip from Plugins > Add New > Upload Plugin.
2. Activate the plugin.
3. Open Outbound Tracker > Settings, enter the destination host (for example `example.com`) and save.

== Frequently Asked Questions ==

= Does it work with page caching and CDNs? =
Yes. The tracking script sends data to a REST endpoint that is not cached. Link rewrite rules are applied before a page is cached.

= Does it track me when I am logged in as an editor? =
No, not by default. You can change this in Settings.

= Does it send data to another company or server? =
No. This plugin does not contact any external service. Clicks and views are saved in two tables in your WordPress database.

= Do I need a cookie banner? =
The plugin sets one first-party cookie named `nkot_v` with a random visitor ID. Depending on your country you may need consent. Turn on "Wait for visitor consent" and let your banner trigger `document.dispatchEvent(new Event("nkot:consent"))`.

= How do I mark a button as a CTA? =
Add the attribute `data-nkot-cta` to the link, or add your own CSS selector in Settings.

= How do I delete all data? =
Use "Delete all tracking data" in Settings. You can also tick "Delete data when the plugin is deleted" before removing the plugin.

== Screenshots ==

1. Overview dashboard with KPI cards and the daily chart.
2. Pages and buttons report with click-through rate.
3. Printable client report.

== Changelog ==

= 1.1.1 =
* Tracking endpoints reject requests from other websites and odd page paths.
* Rate limits are now per visitor, so busy sites behind a proxy or CDN are not cut off.

= 1.1.0 =
* Hardened for the WordPress.org directory: escaped output, prepared queries, sanitized input, translation ready.
* New "wait for visitor consent" setting and privacy policy text for the WordPress privacy tool.
* The default destination list is now empty, so nothing is tracked until you set it.
* Request size limit on the tracking endpoint.

= 1.0.0 =
* First release.

== Upgrade Notice ==

= 1.1.1 =
Security hardening of the tracking endpoints.

= 1.1.0 =
Security and privacy hardening. Safe to update, settings are kept.

== Privacy ==

This plugin stores, in your own database: the page visited, the button or link clicked, the destination URL and its UTM tags, the traffic channel and referrer host, device type, browser, operating system, a random visitor ID (cookie `nkot_v`, one year) and a daily changing hash of IP address and user agent. It does not store IP addresses and does not send data to third parties. The plugin adds suggested text to the privacy policy guide under Settings > Privacy.
