<?php
if (!defined('ABSPATH')) { exit; }

function nkot_defaults() {
	$host = wp_parse_url(home_url(), PHP_URL_HOST);
	return [
		'hosts'              => "nakshanjali.app",
		'auto_utm'           => 1,
		'utm_source'         => $host ? preg_replace('/^www\./', '', $host) : 'website',
		'utm_medium'         => 'website',
		'cta_selectors'      => ".nk-btn-gold, .nk-btn, .nkt-cta, .nkt-btn, .nk-cta-box a, [data-nkot-cta]",
		'rewrite_rules'      => '',
		'group_rules'        => '',
		'exclude_admins'     => 1,
		'respect_dnt'        => 1,
		'track_views'        => 1,
		'retention_days'     => 365,
		'delete_on_uninstall'=> 0,
	];
}

function nkot_opt($key = null) {
	$o = wp_parse_args(get_option('nkot_settings', []), nkot_defaults());
	return $key === null ? $o : (isset($o[$key]) ? $o[$key] : null);
}

function nkot_hosts() {
	$h = preg_split('/[\s,]+/', strtolower((string) nkot_opt('hosts')), -1, PREG_SPLIT_NO_EMPTY);
	return array_values(array_unique(array_map(function ($x) { return preg_replace('#^https?://#', '', trim($x, '/')); }, $h)));
}

function nkot_host_allowed($host) {
	$host = strtolower((string) $host);
	foreach (nkot_hosts() as $h) {
		if ($host === $h || substr($host, -strlen($h) - 1) === '.' . $h) { return true; }
	}
	return false;
}

function nkot_activate() {
	nkot_install_tables();
	if (!get_option('nkot_settings')) { add_option('nkot_settings', nkot_defaults()); }
	if (!wp_next_scheduled('nkot_daily')) { wp_schedule_event(time() + 3600, 'daily', 'nkot_daily'); }
}

function nkot_install_tables() {
	global $wpdb;
	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	$cc = $wpdb->get_charset_collate();
	dbDelta("CREATE TABLE {$wpdb->prefix}nkot_clicks (
		id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
		clicked_at datetime NOT NULL,
		day date NOT NULL,
		dest_url varchar(700) NOT NULL DEFAULT '',
		dest_host varchar(120) NOT NULL DEFAULT '',
		link_text varchar(160) NOT NULL DEFAULT '',
		link_kind varchar(12) NOT NULL DEFAULT 'link',
		page_path varchar(300) NOT NULL DEFAULT '',
		page_id bigint(20) unsigned NOT NULL DEFAULT 0,
		page_title varchar(200) NOT NULL DEFAULT '',
		page_type varchar(16) NOT NULL DEFAULT '',
		page_group varchar(80) NOT NULL DEFAULT '',
		utm_source varchar(100) NOT NULL DEFAULT '',
		utm_medium varchar(100) NOT NULL DEFAULT '',
		utm_campaign varchar(120) NOT NULL DEFAULT '',
		utm_content varchar(160) NOT NULL DEFAULT '',
		utm_term varchar(120) NOT NULL DEFAULT '',
		visitor varchar(32) NOT NULL DEFAULT '',
		ip_hash varchar(16) NOT NULL DEFAULT '',
		device varchar(12) NOT NULL DEFAULT '',
		browser varchar(20) NOT NULL DEFAULT '',
		os varchar(20) NOT NULL DEFAULT '',
		entry_ref varchar(120) NOT NULL DEFAULT '',
		channel varchar(20) NOT NULL DEFAULT '',
		PRIMARY KEY  (id),
		KEY day (day),
		KEY page_path (page_path(100)),
		KEY visitor (visitor),
		KEY channel (channel)
	) $cc;");
	dbDelta("CREATE TABLE {$wpdb->prefix}nkot_views (
		day date NOT NULL,
		page_path varchar(190) NOT NULL,
		page_title varchar(200) NOT NULL DEFAULT '',
		page_group varchar(80) NOT NULL DEFAULT '',
		channel varchar(20) NOT NULL DEFAULT '',
		device varchar(12) NOT NULL DEFAULT '',
		views int(10) unsigned NOT NULL DEFAULT 0,
		PRIMARY KEY  (day,page_path,channel,device)
	) $cc;");
	update_option('nkot_db_version', NKOT_VERSION);
}

add_action('plugins_loaded', function () {
	if (get_option('nkot_db_version') !== NKOT_VERSION) { nkot_install_tables(); }
});

add_action('nkot_daily', function () {
	global $wpdb;
	$days = max(30, (int) nkot_opt('retention_days'));
	$cut = gmdate('Y-m-d', strtotime(current_time('mysql') . " -{$days} days"));
	$wpdb->query($wpdb->prepare("DELETE FROM {$wpdb->prefix}nkot_clicks WHERE day < %s", $cut));
	$wpdb->query($wpdb->prepare("DELETE FROM {$wpdb->prefix}nkot_views WHERE day < %s", $cut));
});

/* ---------- classification helpers ---------- */

function nkot_device($ua) {
	if (preg_match('/ipad|tablet|kindle|silk/i', $ua)) { return 'tablet'; }
	if (preg_match('/mobi|android|iphone|ipod/i', $ua)) { return 'mobile'; }
	return 'desktop';
}
function nkot_browser($ua) {
	foreach (['Edg' => 'Edge', 'OPR' => 'Opera', 'SamsungBrowser' => 'Samsung', 'Firefox' => 'Firefox', 'CriOS' => 'Chrome', 'Chrome' => 'Chrome', 'Safari' => 'Safari'] as $k => $v) {
		if (stripos($ua, $k) !== false) { return $v; }
	}
	return 'Other';
}
function nkot_os($ua) {
	foreach (['Windows' => 'Windows', 'Android' => 'Android', 'iPhone' => 'iOS', 'iPad' => 'iOS', 'Mac OS' => 'macOS', 'Linux' => 'Linux'] as $k => $v) {
		if (stripos($ua, $k) !== false) { return $v; }
	}
	return 'Other';
}
function nkot_is_bot($ua) {
	return $ua === '' || preg_match('/bot|crawl|spider|slurp|headless|lighthouse|pagespeed|gtmetrix|curl|wget|python|monitor|preview|facebookexternalhit/i', $ua);
}
function nkot_channel($ref) {
	$ref = strtolower((string) $ref);
	if ($ref === '' || $ref === '(direct)') { return 'direct'; }
	if (strpos($ref, 'utm:') === 0) {
		$s = substr($ref, 4);
		if (preg_match('/google|bing|yahoo|duck|baidu|yandex|organic/', $s)) { return 'organic'; }
		if (preg_match('/facebook|instagram|twitter|x\.com|linkedin|youtube|whatsapp|telegram|pinterest|reddit|social/', $s)) { return 'social'; }
		if (preg_match('/cpc|ads|paid/', $s)) { return 'paid'; }
		if (preg_match('/mail|newsletter/', $s)) { return 'email'; }
		return 'campaign';
	}
	if (preg_match('/(^|\.)(google|bing|yahoo|duckduckgo|baidu|yandex|ecosia|brave|startpage|qwant)\./', $ref)) { return 'organic'; }
	if (preg_match('/facebook|fb\.|instagram|t\.co$|twitter|x\.com|linkedin|lnkd|youtube|youtu\.be|whatsapp|telegram|t\.me|pinterest|reddit/', $ref)) { return 'social'; }
	$own = wp_parse_url(home_url(), PHP_URL_HOST);
	if ($own && strpos($ref, preg_replace('/^www\./', '', $own)) !== false) { return 'direct'; }
	return 'referral';
}
function nkot_group_for($path, $type) {
	$path = trim($path, '/');
	if ($path === '') { return 'Home'; }
	foreach (preg_split('/\r?\n/', (string) nkot_opt('group_rules')) as $line) {
		$bits = explode('|', $line, 2);
		if (count($bits) === 2 && $bits[0] !== '' && @preg_match('~' . str_replace('~', '\~', trim($bits[0])) . '~', '') !== false && preg_match('~' . str_replace('~', '\~', trim($bits[0])) . '~', $path)) {
			return mb_substr(trim($bits[1]), 0, 80);
		}
	}
	if ($type === 'post') { return 'Blog posts'; }
	$parts = explode('/', $path);
	if (count($parts) >= 2) {
		$w = explode('-', end($parts));
		return mb_substr(ucfirst($parts[0]) . ': ' . ucwords(implode(' ', array_slice($w, 0, 2))), 0, 80);
	}
	return mb_substr(ucwords(str_replace('-', ' ', $parts[0])), 0, 80);
}
function nkot_ip_hash() {
	$ip = isset($_SERVER['REMOTE_ADDR']) ? $_SERVER['REMOTE_ADDR'] : '';
	$ua = isset($_SERVER['HTTP_USER_AGENT']) ? $_SERVER['HTTP_USER_AGENT'] : '';
	return substr(hash_hmac('sha256', $ip . '|' . $ua . '|' . current_time('Y-m-d'), wp_salt('auth')), 0, 16);
}
function nkot_slug($s) {
	return substr(trim(preg_replace('/[^a-z0-9]+/', '-', strtolower(remove_accents((string) $s))), '-'), 0, 80);
}
