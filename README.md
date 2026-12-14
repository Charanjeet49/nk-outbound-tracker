# NK Outbound Tracker

WordPress plugin that proves how many visitors your website sends to another site or app, for example from a content or SEO website to a mobile app landing page.

## Features
- Automatic UTM tags on links to the hosts you choose
- CTA detection (CSS selectors or `data-nkot-cta`)
- Click and page view tracking, CTR, channel detection (organic, social, direct, referral, paid, email)
- Admin dashboard: KPI cards with previous-period comparison, daily chart, top pages, page groups, buttons, destinations, UTM campaigns, devices, browsers, hour and weekday charts
- Click log with search, CSV export, printable client report
- Server-side link rewrite rules (send every CTA to a chosen landing page)
- Privacy: salted IP hash only, random visitor id cookie, Do Not Track, bot filter, data retention

## Install
Download the zip, then WordPress admin > Plugins > Add New > Upload Plugin. Open **Outbound Tracker > Settings** and add your destination host(s).

## How it tracks
`assets/tracker.js` listens for clicks on links to allowed hosts, adds UTM parameters and sends a beacon to `POST /wp-json/nkot/v1/c`. Page views go to `/v`. Data is stored in `wp_nkot_clicks` and `wp_nkot_views`.

## Requirements
WordPress 5.8+, PHP 7.4+.

## License
GPL-2.0-or-later. See LICENSE.
