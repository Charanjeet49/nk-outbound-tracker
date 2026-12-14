# NK Outbound Tracker

WordPress plugin that proves how many visitors your website sends to another site or app, for example from a content or SEO website to a mobile app landing page.

## Features
- Automatic UTM tags on links to the hosts you choose
- CTA detection (CSS selectors or `data-nkot-cta`)
- Click and page view tracking, CTR, channel detection (organic, social, direct, referral, paid, email)
- Visits, landing page attribution, visit conversion, SEO impact tab with search landing pages and search engines
- Auto-written key findings, private client report link, weekly/monthly email reports
- Dashboard: KPI cards with previous-period comparison, daily chart, top pages, page groups, buttons, destinations, UTM campaigns, devices, browsers, hour and weekday charts
- Click log with search, CSV export, printable client report
- Server-side link rewrite rules (send every CTA to a chosen landing page)
- Privacy: no IP stored (daily salted hash only), random visitor id cookie, Do Not Track, optional consent mode, bot filter, data retention

## Install
Download the release zip, then WordPress admin > Plugins > Add New > Upload Plugin. Open **Outbound Tracker > Settings** and add your destination host(s).

## How it tracks
`assets/tracker.js` listens for clicks on links to allowed hosts, adds UTM parameters and sends a beacon to `POST /wp-json/nkot/v1/c`. Page views go to `/v`. Data is stored in `wp_nkot_clicks` and `wp_nkot_views`. No third-party service is contacted.

## Consent mode
Enable **Wait for visitor consent** in Settings. Then, after your cookie banner is accepted, run:

```js
document.dispatchEvent( new Event( 'nkot:consent' ) );
```

## Build the release zip
```
./build.sh
```
This creates `nk-outbound-tracker.zip` without development files (see `.distignore`).

## Requirements
WordPress 6.3+, PHP 7.4+.

## License
GPL-2.0-or-later. See LICENSE.
