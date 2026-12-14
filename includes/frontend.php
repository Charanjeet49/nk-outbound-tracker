<?php
if (!defined('ABSPATH')) { exit; }

/* ---------- script on the public site ---------- */
add_action('wp_enqueue_scripts', function () {
	if (is_admin() || is_feed() || is_embed()) { return; }
	if (nkot_opt('exclude_admins') && current_user_can('edit_posts')) { return; }
	$path = '/' . trim((string) wp_parse_url(isset($_SERVER['REQUEST_URI']) ? $_SERVER['REQUEST_URI'] : '/', PHP_URL_PATH), '/');
	$path = $path === '/' ? '/' : $path . '/';
	$type = is_front_page() ? 'home' : (is_singular('post') ? 'post' : (is_page() ? 'page' : (is_archive() || is_home() ? 'archive' : (is_search() ? 'search' : 'other'))));
	if (is_404() || is_search()) { return; }
	$title = is_singular() ? get_the_title(get_queried_object_id()) : wp_get_document_title();
	wp_enqueue_script('nkot-tracker', NKOT_URL . 'assets/tracker.js', [], NKOT_VERSION, ['in_footer' => true, 'strategy' => 'defer']);
	wp_localize_script('nkot-tracker', 'NKOT', [
		'rest'    => esc_url_raw(rest_url('nkot/v1/')),
		'hosts'   => nkot_hosts(),
		'auto'    => (bool) nkot_opt('auto_utm'),
		'source'  => nkot_opt('utm_source'),
		'medium'  => nkot_opt('utm_medium'),
		'cta'     => nkot_opt('cta_selectors'),
		'views'   => (bool) nkot_opt('track_views'),
		'dnt'     => (bool) nkot_opt('respect_dnt'),
		'path'    => $path,
		'pid'     => (int) get_queried_object_id(),
		'title'   => wp_strip_all_tags($title),
		'type'    => $type,
		'group'   => nkot_group_for($path, $type),
		'slug'    => nkot_slug(trim($path, '/') === '' ? 'home' : basename(trim($path, '/'))),
	]);
});

/* ---------- link rewrite (server side, so every CTA points to the right landing URL) ---------- */
add_action('template_redirect', function () {
	$rules = nkot_rewrite_rules();
	if (!$rules || is_feed() || is_embed() || is_robots() || is_trackback()) { return; }
	ob_start(function ($html) use ($rules) {
		if (stripos($html, '<html') === false) { return $html; }
		foreach ($rules as $from => $to) {
			$to_attr = esc_attr($to);
			$html = str_replace(['href="' . $from . '"', "href='" . $from . "'", 'href="' . esc_attr($from) . '"'], 'href="' . $to_attr . '"', $html);
		}
		return $html;
	});
}, 1);

function nkot_rewrite_rules() {
	$out = [];
	foreach (preg_split('/\r?\n/', (string) nkot_opt('rewrite_rules')) as $line) {
		$b = array_map('trim', explode('|', $line, 2));
		if (count($b) === 2 && $b[0] !== '' && $b[1] !== '' && $b[0] !== $b[1]) { $out[$b[0]] = $b[1]; }
	}
	return $out;
}

/* ---------- REST endpoints ---------- */
add_action('rest_api_init', function () {
	register_rest_route('nkot/v1', '/c', ['methods' => 'POST', 'callback' => 'nkot_rest_click', 'permission_callback' => '__return_true']);
	register_rest_route('nkot/v1', '/v', ['methods' => 'POST', 'callback' => 'nkot_rest_view', 'permission_callback' => '__return_true']);
});

function nkot_payload($req) {
	$d = json_decode($req->get_body(), true);
	return is_array($d) ? $d : [];
}
function nkot_str($d, $k, $n) {
	return isset($d[$k]) && is_scalar($d[$k]) ? mb_substr(sanitize_text_field((string) $d[$k]), 0, $n) : '';
}
function nkot_ok() { return new WP_REST_Response(['ok' => true], 202); }

function nkot_common($d) {
	$ua = isset($_SERVER['HTTP_USER_AGENT']) ? (string) $_SERVER['HTTP_USER_AGENT'] : '';
	if (nkot_is_bot($ua)) { return null; }
	if (nkot_opt('respect_dnt') && (!empty($_SERVER['HTTP_DNT']) && $_SERVER['HTTP_DNT'] === '1')) { return null; }
	$path = nkot_str($d, 'path', 300);
	if ($path === '' || $path[0] !== '/') { return null; }
	$type = nkot_str($d, 'type', 16);
	$ref = strtolower(nkot_str($d, 'ref', 120));
	return [
		'path' => $path, 'type' => $type,
		'title' => nkot_str($d, 'title', 200),
		'group' => nkot_str($d, 'group', 80) ?: nkot_group_for($path, $type),
		'device' => nkot_device($ua), 'browser' => nkot_browser($ua), 'os' => nkot_os($ua),
		'ref' => $ref, 'channel' => nkot_channel($ref),
		'visitor' => preg_replace('/[^a-f0-9]/', '', nkot_str($d, 'vid', 32)),
	];
}

function nkot_throttle($key, $max) {
	$k = 'nkot_t_' . md5($key);
	$n = (int) get_transient($k);
	if ($n >= $max) { return false; }
	set_transient($k, $n + 1, HOUR_IN_SECONDS);
	return true;
}

function nkot_rest_click($req) {
	global $wpdb;
	$d = nkot_payload($req);
	$c = nkot_common($d);
	if (!$c) { return nkot_ok(); }
	$url = isset($d['url']) && is_string($d['url']) ? esc_url_raw(mb_substr($d['url'], 0, 700)) : '';
	$host = $url ? strtolower((string) wp_parse_url($url, PHP_URL_HOST)) : '';
	if (!$host || !nkot_host_allowed($host)) { return nkot_ok(); }
	if (!nkot_throttle('c|' . nkot_ip_hash(), 120)) { return nkot_ok(); }
	$q = [];
	parse_str((string) wp_parse_url($url, PHP_URL_QUERY), $q);
	$g = function ($k) use ($q) { return isset($q[$k]) && is_string($q[$k]) ? mb_substr(sanitize_text_field($q[$k]), 0, 160) : ''; };
	$kind = nkot_str($d, 'kind', 12);
	$wpdb->insert($wpdb->prefix . 'nkot_clicks', [
		'clicked_at' => current_time('mysql'), 'day' => current_time('Y-m-d'),
		'dest_url' => $url, 'dest_host' => $host,
		'link_text' => nkot_str($d, 'text', 160), 'link_kind' => in_array($kind, ['cta', 'link'], true) ? $kind : 'link',
		'page_path' => $c['path'], 'page_id' => (int) ($d['pid'] ?? 0), 'page_title' => $c['title'], 'page_type' => $c['type'], 'page_group' => $c['group'],
		'utm_source' => $g('utm_source'), 'utm_medium' => $g('utm_medium'), 'utm_campaign' => $g('utm_campaign'), 'utm_content' => $g('utm_content'), 'utm_term' => $g('utm_term'),
		'visitor' => $c['visitor'], 'ip_hash' => nkot_ip_hash(),
		'device' => $c['device'], 'browser' => $c['browser'], 'os' => $c['os'],
		'entry_ref' => $c['ref'], 'channel' => $c['channel'],
	]);
	return nkot_ok();
}

function nkot_rest_view($req) {
	global $wpdb;
	if (!nkot_opt('track_views')) { return nkot_ok(); }
	$c = nkot_common(nkot_payload($req));
	if (!$c) { return nkot_ok(); }
	if (!nkot_throttle('v|' . nkot_ip_hash(), 600)) { return nkot_ok(); }
	$t = $wpdb->prefix . 'nkot_views';
	$wpdb->query($wpdb->prepare(
		"INSERT INTO $t (day,page_path,page_title,page_group,channel,device,views) VALUES (%s,%s,%s,%s,%s,%s,1) ON DUPLICATE KEY UPDATE views=views+1, page_title=VALUES(page_title), page_group=VALUES(page_group)",
		current_time('Y-m-d'), mb_substr($c['path'], 0, 190), $c['title'], $c['group'], $c['channel'], $c['device']
	));
	return nkot_ok();
}
