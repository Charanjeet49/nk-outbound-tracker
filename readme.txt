=== NK Outbound Tracker ===
Contributors: nakshanjali
Tags: utm, outbound links, click tracking, analytics, seo reporting
Requires at least: 5.8
Tested up to: 6.8
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Prove how many visitors your website sends to another site or app. UTM tags, click tracking, CTR and a client-ready dashboard.

== Description ==

NK Outbound Tracker records every click from your website to the destinations you choose (for example your app or main shop) and shows the result in a dashboard inside WordPress.

* Automatic UTM tags on outbound links (source, medium, campaign, content, term)
* CTA button detection by CSS selector
* Page views per page, so you get a real click-through rate
* Channel detection: organic search, social, direct, referral, paid, email
* Dashboard: KPI cards with period comparison, daily chart, top pages, page groups, buttons, destinations, UTM campaigns, devices, browsers, hours and weekdays
* Searchable click log and CSV export
* Printable client report for SEO proof
* Server-side link rewrite rules to send CTAs to a better landing page
* Privacy friendly: no plain IP storage (daily salted hash), random visitor ID, Do Not Track respected, bots ignored, automatic data retention limit

== Installation ==

1. Upload the plugin folder to /wp-content/plugins/ or install the zip from Plugins > Add New > Upload.
2. Activate it.
3. Open Outbound Tracker > Settings, enter your destination host(s) and save.

== Frequently Asked Questions ==

= Does it work with page caching? =
Yes. Tracking runs in the browser and sends data to a REST endpoint that is never cached. Link rewrite rules are applied before the page is cached.

= Does it track people who are logged in as editors? =
No, by default. You can change this in Settings.

== Changelog ==

= 1.0.0 =
* First release.
