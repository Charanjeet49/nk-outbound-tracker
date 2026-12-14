<?php
if (!defined('ABSPATH')) { exit; }

add_action('admin_menu', function () {
	add_menu_page('Outbound Tracker', 'Outbound Tracker', 'manage_options', 'nkot', 'nkot_page', 'dashicons-chart-area', 58);
});

add_action('admin_enqueue_scripts', function ($hook) {
	if ($hook === 'toplevel_page_nkot' || $hook === 'index.php') {
		wp_enqueue_style('nkot-admin', NKOT_URL . 'assets/admin.css', [], NKOT_VERSION);
	}
});

add_action('admin_init', function () {
	register_setting('nkot_group', 'nkot_settings', ['sanitize_callback' => 'nkot_sanitize']);
});

function nkot_sanitize($in) {
	$d = nkot_defaults();
	$o = [];
	$o['hosts'] = sanitize_textarea_field($in['hosts'] ?? $d['hosts']);
	$o['utm_source'] = sanitize_text_field($in['utm_source'] ?? $d['utm_source']);
	$o['utm_medium'] = sanitize_text_field($in['utm_medium'] ?? $d['utm_medium']);
	$o['cta_selectors'] = sanitize_text_field($in['cta_selectors'] ?? '');
	$o['rewrite_rules'] = sanitize_textarea_field($in['rewrite_rules'] ?? '');
	$o['group_rules'] = sanitize_textarea_field($in['group_rules'] ?? '');
	$o['retention_days'] = max(30, min(1825, (int) ($in['retention_days'] ?? 365)));
	foreach (['auto_utm', 'exclude_admins', 'respect_dnt', 'track_views', 'delete_on_uninstall'] as $k) { $o[$k] = empty($in[$k]) ? 0 : 1; }
	return $o;
}

/* ---------- date range ---------- */
function nkot_range() {
	$r = isset($_GET['range']) ? sanitize_key($_GET['range']) : '30';
	$today = current_time('Y-m-d');
	if ($r === 'custom' && !empty($_GET['from']) && !empty($_GET['to'])) {
		$from = preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['from']) ? $_GET['from'] : $today;
		$to = preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['to']) ? $_GET['to'] : $today;
		if ($from > $to) { list($from, $to) = [$to, $from]; }
	} else {
		$n = $r === 'today' ? 1 : (in_array($r, ['7', '30', '90', '365'], true) ? (int) $r : 30);
		$from = gmdate('Y-m-d', strtotime("$today -" . ($n - 1) . ' days'));
		$to = $today; $r = $r === 'today' ? 'today' : (string) $n;
	}
	$days = (int) round((strtotime($to) - strtotime($from)) / 86400) + 1;
	$pt = gmdate('Y-m-d', strtotime("$from -1 day"));
	$pf = gmdate('Y-m-d', strtotime("$pt -" . ($days - 1) . ' days'));
	return ['r' => $r, 'from' => $from, 'to' => $to, 'days' => $days, 'pf' => $pf, 'pt' => $pt];
}

function nkot_q_totals($from, $to) {
	global $wpdb; $c = $wpdb->prefix . 'nkot_clicks'; $v = $wpdb->prefix . 'nkot_views';
	$row = $wpdb->get_row($wpdb->prepare("SELECT COUNT(*) clicks, COUNT(DISTINCT NULLIF(visitor,'')) visitors, SUM(link_kind='cta') ctas, SUM(channel='organic') organic FROM $c WHERE day BETWEEN %s AND %s", $from, $to), ARRAY_A);
	$views = (int) $wpdb->get_var($wpdb->prepare("SELECT COALESCE(SUM(views),0) FROM $v WHERE day BETWEEN %s AND %s", $from, $to));
	$row = array_map('intval', $row ?: ['clicks' => 0, 'visitors' => 0, 'ctas' => 0, 'organic' => 0]);
	$row['views'] = $views;
	$row['ctr'] = $views > 0 ? round($row['clicks'] / $views * 100, 2) : 0;
	return $row;
}

function nkot_delta($now, $prev) {
	if ($prev <= 0) { return $now > 0 ? '<span class="nkot-up">new</span>' : '<span class="nkot-flat">0%</span>'; }
	$p = round(($now - $prev) / $prev * 100);
	$cls = $p > 0 ? 'nkot-up' : ($p < 0 ? 'nkot-down' : 'nkot-flat');
	return '<span class="' . $cls . '">' . ($p > 0 ? '+' : '') . $p . '%</span>';
}

function nkot_card($label, $val, $delta = '', $sub = '') {
	return '<div class="nkot-card"><span class="nkot-lbl">' . esc_html($label) . '</span><b>' . esc_html($val) . '</b><span class="nkot-sub">' . $delta . ($sub ? ' ' . esc_html($sub) : '') . '</span></div>';
}

/* ---------- charts ---------- */
function nkot_daily($from, $to) {
	global $wpdb; $c = $wpdb->prefix . 'nkot_clicks'; $v = $wpdb->prefix . 'nkot_views';
	$cl = $wpdb->get_results($wpdb->prepare("SELECT day, COUNT(*) n FROM $c WHERE day BETWEEN %s AND %s GROUP BY day", $from, $to), OBJECT_K);
	$vw = $wpdb->get_results($wpdb->prepare("SELECT day, SUM(views) n FROM $v WHERE day BETWEEN %s AND %s GROUP BY day", $from, $to), OBJECT_K);
	$out = [];
	for ($t = strtotime($from); $t <= strtotime($to); $t += 86400) {
		$d = gmdate('Y-m-d', $t);
		$out[] = ['d' => $d, 'c' => isset($cl[$d]) ? (int) $cl[$d]->n : 0, 'v' => isset($vw[$d]) ? (int) $vw[$d]->n : 0];
	}
	return $out;
}

function nkot_chart($rows) {
	$W = 920; $H = 270; $L = 44; $R = 44; $T = 16; $B = 34;
	$n = count($rows); if (!$n) { return ''; }
	$mc = max(1, max(array_column($rows, 'c'))); $mv = max(1, max(array_column($rows, 'v')));
	$iw = $W - $L - $R; $ih = $H - $T - $B; $bw = max(2, $iw / $n * 0.62);
	$s = '<svg class="nkot-chart" viewBox="0 0 ' . $W . ' ' . $H . '" role="img" aria-label="Daily clicks and page views">';
	for ($i = 0; $i <= 4; $i++) {
		$y = $T + $ih - $ih * $i / 4;
		$s .= '<line x1="' . $L . '" x2="' . ($W - $R) . '" y1="' . $y . '" y2="' . $y . '" class="g"/>';
		$s .= '<text x="' . ($L - 6) . '" y="' . ($y + 4) . '" text-anchor="end" class="a">' . round($mc * $i / 4) . '</text>';
		$s .= '<text x="' . ($W - $R + 6) . '" y="' . ($y + 4) . '" class="a2">' . round($mv * $i / 4) . '</text>';
	}
	$pts = [];
	foreach ($rows as $i => $r) {
		$x = $L + $iw * ($i + 0.5) / $n;
		$h = $ih * $r['c'] / $mc;
		$s .= '<rect x="' . round($x - $bw / 2, 1) . '" y="' . round($T + $ih - $h, 1) . '" width="' . round($bw, 1) . '" height="' . round($h, 1) . '" rx="2" class="bar"><title>' . esc_html($r['d'] . ': ' . $r['c'] . ' clicks, ' . $r['v'] . ' views') . '</title></rect>';
		$pts[] = round($x, 1) . ',' . round($T + $ih - $ih * $r['v'] / $mv, 1);
		if ($n <= 14 || $i % (int) ceil($n / 8) === 0) {
			$s .= '<text x="' . round($x, 1) . '" y="' . ($H - 12) . '" text-anchor="middle" class="a">' . esc_html(gmdate('d M', strtotime($r['d']))) . '</text>';
		}
	}
	$s .= '<polyline points="' . implode(' ', $pts) . '" class="ln"/></svg>';
	$s .= '<p class="nkot-legend"><i class="b"></i> Clicks to app (left axis) <i class="l"></i> Page views (right axis)</p>';
	return $s;
}

function nkot_table($title, $rows, $cols, $hint = '') {
	$s = '<div class="nkot-box"><h3>' . esc_html($title) . '</h3>' . ($hint ? '<p class="nkot-hint">' . esc_html($hint) . '</p>' : '');
	if (!$rows) { return $s . '<p class="nkot-empty">No data yet for this period.</p></div>'; }
	$max = 1; foreach ($rows as $r) { $max = max($max, (float) $r[$cols[0][2]]); }
	$s .= '<table class="widefat striped"><thead><tr>';
	foreach ($cols as $c) { $s .= '<th>' . esc_html($c[0]) . '</th>'; }
	$s .= '</tr></thead><tbody>';
	foreach ($rows as $r) {
		$s .= '<tr>';
		foreach ($cols as $i => $c) {
			$val = isset($r[$c[1]]) ? $r[$c[1]] : '';
			if ($i === 0) { $s .= '<td class="nkot-name">' . esc_html($val === '' ? '(none)' : $val) . '</td>'; }
			elseif ($c[3] ?? '') { $s .= '<td>' . esc_html($val) . $c[3] . '</td>'; }
			else { $s .= '<td>' . esc_html(is_numeric($val) ? number_format_i18n($val, $c[2] === 'ctr' ? 2 : 0) : $val) . '</td>'; }
		}
		$s .= '</tr>';
	}
	return $s . '</tbody></table></div>';
}

function nkot_groupby($col, $from, $to, $limit = 12, $table = 'clicks') {
	global $wpdb; $t = $wpdb->prefix . 'nkot_' . $table;
	$col = preg_replace('/[^a-z_]/', '', $col);
	if ($table === 'clicks') {
		return $wpdb->get_results($wpdb->prepare("SELECT $col AS k, COUNT(*) clicks, COUNT(DISTINCT NULLIF(visitor,'')) visitors FROM $t WHERE day BETWEEN %s AND %s GROUP BY $col ORDER BY clicks DESC LIMIT %d", $from, $to, $limit), ARRAY_A);
	}
	return $wpdb->get_results($wpdb->prepare("SELECT $col AS k, SUM(views) views FROM $t WHERE day BETWEEN %s AND %s GROUP BY $col ORDER BY views DESC LIMIT %d", $from, $to, $limit), ARRAY_A);
}

/* clicks and views merged on a key (page_path or page_group or channel or device) */
function nkot_joined($col, $from, $to, $limit = 15) {
	global $wpdb; $c = $wpdb->prefix . 'nkot_clicks'; $v = $wpdb->prefix . 'nkot_views';
	$vc = $col === 'page_path' ? 'page_path' : $col;
	$cc = $col;
	$cl = $wpdb->get_results($wpdb->prepare("SELECT $cc k, MAX(page_title) t, COUNT(*) clicks, COUNT(DISTINCT NULLIF(visitor,'')) visitors FROM $c WHERE day BETWEEN %s AND %s GROUP BY $cc", $from, $to), OBJECT_K);
	$vw = $wpdb->get_results($wpdb->prepare("SELECT $vc k, MAX(page_title) t, SUM(views) views FROM $v WHERE day BETWEEN %s AND %s GROUP BY $vc", $from, $to), OBJECT_K);
	$keys = array_unique(array_merge(array_keys($cl), array_keys($vw)));
	$rows = [];
	foreach ($keys as $k) {
		$cn = isset($cl[$k]) ? (int) $cl[$k]->clicks : 0; $vn = isset($vw[$k]) ? (int) $vw[$k]->views : 0;
		$title = isset($cl[$k]) && $cl[$k]->t ? $cl[$k]->t : (isset($vw[$k]) ? $vw[$k]->t : '');
		$rows[] = ['k' => $col === 'page_path' ? ($title ? $title : $k) : $k, 'path' => $k, 'views' => $vn, 'clicks' => $cn, 'visitors' => isset($cl[$k]) ? (int) $cl[$k]->visitors : 0, 'ctr' => $vn > 0 ? round($cn / $vn * 100, 2) : 0];
	}
	usort($rows, function ($a, $b) { return [$b['clicks'], $b['views']] <=> [$a['clicks'], $a['views']]; });
	return array_slice($rows, 0, $limit);
}

/* ---------- pages ---------- */
function nkot_page() {
	if (!current_user_can('manage_options')) { return; }
	$tab = isset($_GET['tab']) ? sanitize_key($_GET['tab']) : 'overview';
	$tabs = ['overview' => 'Overview', 'pages' => 'Pages and CTAs', 'sources' => 'Sources and devices', 'log' => 'Click log', 'report' => 'Client report', 'settings' => 'Settings'];
	echo '<div class="wrap nkot"><h1 class="nkot-h1"><span class="dashicons dashicons-chart-area"></span> Outbound Tracker <small>v' . esc_html(NKOT_VERSION) . '</small></h1><nav class="nav-tab-wrapper">';
	foreach ($tabs as $k => $l) {
		echo '<a class="nav-tab' . ($tab === $k ? ' nav-tab-active' : '') . '" href="' . esc_url(add_query_arg(['page' => 'nkot', 'tab' => $k], admin_url('admin.php'))) . '">' . esc_html($l) . '</a>';
	}
	echo '</nav>';
	if (!isset($tabs[$tab])) { $tab = 'overview'; }
	if ($tab === 'settings') { nkot_tab_settings(); }
	else {
		$rg = nkot_range();
		nkot_range_bar($tab, $rg);
		$fn = 'nkot_tab_' . $tab; $fn($rg);
	}
	echo '</div>';
}

function nkot_range_bar($tab, $rg) {
	echo '<form class="nkot-range" method="get"><input type="hidden" name="page" value="nkot"><input type="hidden" name="tab" value="' . esc_attr($tab) . '">';
	foreach (['today' => 'Today', '7' => '7 days', '30' => '30 days', '90' => '90 days', '365' => '1 year'] as $k => $l) {
		echo '<a class="button' . ($rg['r'] === (string) $k ? ' button-primary' : '') . '" href="' . esc_url(add_query_arg(['page' => 'nkot', 'tab' => $tab, 'range' => $k], admin_url('admin.php'))) . '">' . esc_html($l) . '</a> ';
	}
	echo '<span class="nkot-cust"><input type="hidden" name="range" value="custom"><input type="date" name="from" value="' . esc_attr($rg['from']) . '"> to <input type="date" name="to" value="' . esc_attr($rg['to']) . '"> <button class="button">Apply</button></span>';
	$ex = wp_nonce_url(add_query_arg(['action' => 'nkot_export', 'from' => $rg['from'], 'to' => $rg['to']], admin_url('admin-post.php')), 'nkot_export');
	echo ' <a class="button" href="' . esc_url($ex) . '">Export CSV</a>';
	echo '<span class="nkot-period">' . esc_html($rg['from'] . ' to ' . $rg['to']) . '</span></form>';
}

function nkot_tab_overview($rg) {
	$t = nkot_q_totals($rg['from'], $rg['to']); $p = nkot_q_totals($rg['pf'], $rg['pt']);
	echo '<div class="nkot-cards">';
	echo nkot_card('Clicks to the app', number_format_i18n($t['clicks']), nkot_delta($t['clicks'], $p['clicks']), 'vs previous period');
	echo nkot_card('Unique visitors sent', number_format_i18n($t['visitors']), nkot_delta($t['visitors'], $p['visitors']));
	echo nkot_card('Click-through rate', $t['ctr'] . '%', nkot_delta($t['ctr'], $p['ctr']), 'clicks per page view');
	echo nkot_card('Page views', number_format_i18n($t['views']), nkot_delta($t['views'], $p['views']));
	echo nkot_card('From organic search', number_format_i18n($t['organic']), nkot_delta($t['organic'], $p['organic']), $t['clicks'] ? round($t['organic'] / $t['clicks'] * 100) . '% of clicks' : '');
	echo nkot_card('CTA button clicks', number_format_i18n($t['ctas']), nkot_delta($t['ctas'], $p['ctas']));
	echo '</div><div class="nkot-box"><h3>Clicks and page views per day</h3>' . nkot_chart(nkot_daily($rg['from'], $rg['to'])) . '</div>';
	echo '<div class="nkot-grid">';
	echo nkot_table('Top pages sending visitors', nkot_joined('page_path', $rg['from'], $rg['to'], 10), [['Page', 'k', 'clicks'], ['Views', 'views', 'views'], ['Clicks', 'clicks', 'clicks'], ['CTR %', 'ctr', 'ctr']]);
	echo nkot_table('Page groups', nkot_joined('page_group', $rg['from'], $rg['to'], 10), [['Group', 'k', 'clicks'], ['Views', 'views', 'views'], ['Clicks', 'clicks', 'clicks'], ['CTR %', 'ctr', 'ctr']], 'Tool families and blog posts, so you can see which part of the site works.');
	echo '</div>';
	global $wpdb; $c = $wpdb->prefix . 'nkot_clicks';
	$h = $wpdb->get_results($wpdb->prepare("SELECT HOUR(clicked_at) h, COUNT(*) n FROM $c WHERE day BETWEEN %s AND %s GROUP BY h", $rg['from'], $rg['to']), OBJECT_K);
	$w = $wpdb->get_results($wpdb->prepare("SELECT DAYOFWEEK(day) d, COUNT(*) n FROM $c WHERE day BETWEEN %s AND %s GROUP BY d", $rg['from'], $rg['to']), OBJECT_K);
	$hm = max(1, $h ? max(array_map(function ($o) { return (int) $o->n; }, $h)) : 1);
	echo '<div class="nkot-grid"><div class="nkot-box"><h3>Clicks by hour of day</h3><div class="nkot-hours">';
	for ($i = 0; $i < 24; $i++) { $n = isset($h[$i]) ? (int) $h[$i]->n : 0; echo '<div title="' . esc_attr(sprintf('%02d:00 = %d clicks', $i, $n)) . '"><i style="height:' . round($n / $hm * 100) . '%"></i><span>' . $i . '</span></div>'; }
	echo '</div></div><div class="nkot-box"><h3>Clicks by weekday</h3>';
	$wm = max(1, $w ? max(array_map(function ($o) { return (int) $o->n; }, $w)) : 1);
	foreach (['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'] as $i => $n) {
		$v = isset($w[$i + 1]) ? (int) $w[$i + 1]->n : 0;
		echo '<div class="nkot-row"><span>' . $n . '</span><div class="nkot-bar"><i style="width:' . round($v / $wm * 100) . '%"></i></div><b>' . $v . '</b></div>';
	}
	echo '</div></div>';
}

function nkot_tab_pages($rg) {
	global $wpdb; $c = $wpdb->prefix . 'nkot_clicks';
	echo '<div class="nkot-grid">';
	echo nkot_table('All pages (clicks, views, CTR)', nkot_joined('page_path', $rg['from'], $rg['to'], 50), [['Page', 'k', 'clicks'], ['Path', 'path', 'clicks'], ['Views', 'views', 'views'], ['Clicks', 'clicks', 'clicks'], ['Visitors', 'visitors', 'visitors'], ['CTR %', 'ctr', 'ctr']]);
	$cta = $wpdb->get_results($wpdb->prepare("SELECT link_text k, link_kind kind, COUNT(*) clicks, COUNT(DISTINCT NULLIF(visitor,'')) visitors FROM $c WHERE day BETWEEN %s AND %s GROUP BY link_text, link_kind ORDER BY clicks DESC LIMIT 25", $rg['from'], $rg['to']), ARRAY_A);
	echo nkot_table('Buttons and links clicked', $cta, [['Link text', 'k', 'clicks'], ['Type', 'kind', 'clicks'], ['Clicks', 'clicks', 'clicks'], ['Visitors', 'visitors', 'visitors']]);
	echo '</div><div class="nkot-grid">';
	echo nkot_table('Destination URLs', $wpdb->get_results($wpdb->prepare("SELECT SUBSTRING_INDEX(dest_url,'?',1) k, COUNT(*) clicks FROM $c WHERE day BETWEEN %s AND %s GROUP BY k ORDER BY clicks DESC LIMIT 15", $rg['from'], $rg['to']), ARRAY_A), [['Destination', 'k', 'clicks'], ['Clicks', 'clicks', 'clicks']], 'Where the clicks land, without tracking parameters.');
	echo nkot_table('UTM campaigns', $wpdb->get_results($wpdb->prepare("SELECT CONCAT(utm_source,' / ',utm_medium,' / ',utm_campaign) k, COUNT(*) clicks, COUNT(DISTINCT NULLIF(visitor,'')) visitors FROM $c WHERE day BETWEEN %s AND %s GROUP BY k ORDER BY clicks DESC LIMIT 20", $rg['from'], $rg['to']), ARRAY_A), [['source / medium / campaign', 'k', 'clicks'], ['Clicks', 'clicks', 'clicks'], ['Visitors', 'visitors', 'visitors']], 'These are the tags the app side sees in its analytics.');
	echo '</div>';
}

function nkot_tab_sources($rg) {
	echo '<div class="nkot-grid">';
	echo nkot_table('How visitors reached the website (channel)', nkot_groupby('channel', $rg['from'], $rg['to']), [['Channel', 'k', 'clicks'], ['Clicks', 'clicks', 'clicks'], ['Visitors', 'visitors', 'visitors']], 'Organic means they came from a search engine such as Google or Bing.');
	echo nkot_table('Entry source (first referrer of the visit)', nkot_groupby('entry_ref', $rg['from'], $rg['to'], 15), [['Referrer', 'k', 'clicks'], ['Clicks', 'clicks', 'clicks'], ['Visitors', 'visitors', 'visitors']]);
	echo '</div><div class="nkot-grid">';
	echo nkot_table('Devices', nkot_groupby('device', $rg['from'], $rg['to']), [['Device', 'k', 'clicks'], ['Clicks', 'clicks', 'clicks']]);
	echo nkot_table('Browsers', nkot_groupby('browser', $rg['from'], $rg['to']), [['Browser', 'k', 'clicks'], ['Clicks', 'clicks', 'clicks']]);
	echo nkot_table('Operating systems', nkot_groupby('os', $rg['from'], $rg['to']), [['OS', 'k', 'clicks'], ['Clicks', 'clicks', 'clicks']]);
	echo '</div><div class="nkot-grid">';
	echo nkot_table('Page views by channel', nkot_groupby('channel', $rg['from'], $rg['to'], 12, 'views'), [['Channel', 'k', 'views'], ['Views', 'views', 'views']]);
	echo nkot_table('Page views by device', nkot_groupby('device', $rg['from'], $rg['to'], 12, 'views'), [['Device', 'k', 'views'], ['Views', 'views', 'views']]);
	echo '</div>';
}

function nkot_tab_log($rg) {
	global $wpdb; $c = $wpdb->prefix . 'nkot_clicks';
	$pg = max(1, (int) ($_GET['paged'] ?? 1)); $per = 50;
	$s = isset($_GET['s']) ? sanitize_text_field(wp_unslash($_GET['s'])) : '';
	$like = '%' . $wpdb->esc_like($s) . '%';
	$where = $wpdb->prepare("day BETWEEN %s AND %s", $rg['from'], $rg['to']);
	if ($s !== '') { $where .= $wpdb->prepare(" AND (page_path LIKE %s OR link_text LIKE %s OR dest_url LIKE %s OR utm_campaign LIKE %s)", $like, $like, $like, $like); }
	$total = (int) $wpdb->get_var("SELECT COUNT(*) FROM $c WHERE $where");
	$rows = $wpdb->get_results($wpdb->prepare("SELECT * FROM $c WHERE $where ORDER BY id DESC LIMIT %d OFFSET %d", $per, ($pg - 1) * $per), ARRAY_A);
	echo '<form method="get" class="nkot-search"><input type="hidden" name="page" value="nkot"><input type="hidden" name="tab" value="log"><input type="hidden" name="range" value="' . esc_attr($rg['r']) . '"><input type="hidden" name="from" value="' . esc_attr($rg['from']) . '"><input type="hidden" name="to" value="' . esc_attr($rg['to']) . '"><input type="search" name="s" value="' . esc_attr($s) . '" placeholder="Search page, button, URL or campaign"> <button class="button">Search</button></form>';
	echo '<div class="nkot-box"><h3>Click log <small>(' . number_format_i18n($total) . ' clicks)</small></h3>';
	if (!$rows) { echo '<p class="nkot-empty">No clicks recorded in this period yet.</p></div>'; return; }
	echo '<div class="nkot-scroll"><table class="widefat striped"><thead><tr><th>Time</th><th>Page</th><th>Button / link</th><th>Type</th><th>Channel</th><th>Device</th><th>UTM campaign</th><th>Destination</th></tr></thead><tbody>';
	foreach ($rows as $r) {
		echo '<tr><td>' . esc_html($r['clicked_at']) . '</td><td title="' . esc_attr($r['page_path']) . '">' . esc_html($r['page_title'] ?: $r['page_path']) . '</td><td>' . esc_html($r['link_text']) . '</td><td>' . esc_html($r['link_kind']) . '</td><td>' . esc_html($r['channel']) . '</td><td>' . esc_html($r['device'] . ' / ' . $r['browser']) . '</td><td>' . esc_html($r['utm_campaign']) . '</td><td><code>' . esc_html(mb_substr($r['dest_url'], 0, 90)) . '</code></td></tr>';
	}
	echo '</tbody></table></div>';
	$pages = (int) ceil($total / $per);
	if ($pages > 1) {
		echo '<div class="tablenav"><div class="tablenav-pages">' . wp_kses_post(paginate_links(['base' => add_query_arg('paged', '%#%'), 'format' => '', 'current' => $pg, 'total' => $pages])) . '</div></div>';
	}
	echo '</div>';
}

function nkot_tab_report($rg) {
	$t = nkot_q_totals($rg['from'], $rg['to']); $p = nkot_q_totals($rg['pf'], $rg['pt']);
	$site = wp_parse_url(home_url(), PHP_URL_HOST); $dest = nkot_hosts() ? nkot_hosts()[0] : 'the app';
	$top = nkot_joined('page_path', $rg['from'], $rg['to'], 5);
	$groups = nkot_joined('page_group', $rg['from'], $rg['to'], 5);
	echo '<div class="nkot-report"><p class="nkot-noprint"><button class="button button-primary" onclick="window.print()">Print or save as PDF</button></p>';
	echo '<h2>Traffic sent from ' . esc_html($site) . ' to ' . esc_html($dest) . '</h2><p class="nkot-period">' . esc_html(date_i18n('j M Y', strtotime($rg['from'])) . ' to ' . date_i18n('j M Y', strtotime($rg['to']))) . ' (' . (int) $rg['days'] . ' days)</p>';
	echo '<p class="nkot-lead"><b>' . number_format_i18n($t['visitors']) . ' visitors</b> clicked through to ' . esc_html($dest) . ' in this period, in <b>' . number_format_i18n($t['clicks']) . ' clicks</b>. ' . ($t['clicks'] ? '<b>' . number_format_i18n($t['organic']) . '</b> of these clicks (' . round($t['organic'] / $t['clicks'] * 100) . '%) came from visitors who found the website through a search engine.' : 'No clicks have been recorded yet.') . '</p>';
	echo '<div class="nkot-cards">' . nkot_card('Clicks to the app', number_format_i18n($t['clicks']), nkot_delta($t['clicks'], $p['clicks']), 'vs previous period') . nkot_card('Unique visitors', number_format_i18n($t['visitors']), nkot_delta($t['visitors'], $p['visitors'])) . nkot_card('Website page views', number_format_i18n($t['views']), nkot_delta($t['views'], $p['views'])) . nkot_card('Click-through rate', $t['ctr'] . '%') . '</div>';
	echo '<div class="nkot-box"><h3>Daily trend</h3>' . nkot_chart(nkot_daily($rg['from'], $rg['to'])) . '</div>';
	echo '<div class="nkot-grid">' . nkot_table('Best pages', $top, [['Page', 'k', 'clicks'], ['Views', 'views', 'views'], ['Clicks', 'clicks', 'clicks'], ['CTR %', 'ctr', 'ctr']]) . nkot_table('Best sections', $groups, [['Section', 'k', 'clicks'], ['Views', 'views', 'views'], ['Clicks', 'clicks', 'clicks'], ['CTR %', 'ctr', 'ctr']]) . '</div>';
	echo '<p class="nkot-hint">How this is measured: every click on a link to ' . esc_html($dest) . ' is counted once and tagged with UTM parameters (utm_source=' . esc_html(nkot_opt('utm_source')) . '), so the same visits can be matched in the analytics of ' . esc_html($dest) . '. Bots are excluded and visitors are identified only by a random ID.</p></div>';
}

function nkot_tab_settings() {
	$o = nkot_opt();
	if (isset($_POST['nkot_purge']) && check_admin_referer('nkot_purge')) {
		global $wpdb; $wpdb->query("TRUNCATE TABLE {$wpdb->prefix}nkot_clicks"); $wpdb->query("TRUNCATE TABLE {$wpdb->prefix}nkot_views");
		echo '<div class="notice notice-success"><p>All tracking data deleted.</p></div>';
	}
	echo '<form method="post" action="options.php" class="nkot-set">'; settings_fields('nkot_group');
	$f = function ($k, $label, $help = '', $type = 'text') use ($o) {
		echo '<tr><th><label>' . esc_html($label) . '</label></th><td>';
		if ($type === 'textarea') { echo '<textarea name="nkot_settings[' . esc_attr($k) . ']" rows="4" class="large-text code">' . esc_textarea($o[$k]) . '</textarea>'; }
		elseif ($type === 'check') { echo '<label><input type="checkbox" name="nkot_settings[' . esc_attr($k) . ']" value="1"' . checked(!empty($o[$k]), true, false) . '> Enabled</label>'; }
		else { echo '<input type="' . esc_attr($type) . '" name="nkot_settings[' . esc_attr($k) . ']" value="' . esc_attr($o[$k]) . '" class="regular-text">'; }
		if ($help) { echo '<p class="description">' . wp_kses_post($help) . '</p>'; }
		echo '</td></tr>';
	};
	echo '<h2>Tracked destinations</h2><table class="form-table">';
	$f('hosts', 'Destination hosts', 'One per line. Links to these hosts (and their subdomains) are tracked. Example: <code>nakshanjali.app</code>', 'textarea');
	$f('auto_utm', 'Add UTM tags automatically', 'Adds utm_source, utm_medium, utm_campaign, utm_content and utm_term to tracked links. Links that already have utm_source are left alone.', 'check');
	$f('utm_source', 'utm_source value', 'Usually your website name, for example <code>nakshanjali.com</code>.');
	$f('utm_medium', 'utm_medium value', 'CTA buttons get <code>-cta</code> added, for example <code>website-cta</code>.');
	$f('cta_selectors', 'CTA button selectors', 'CSS selectors that mark a link as a CTA button. Any link with the attribute <code>data-nkot-cta</code> also counts.');
	echo '</table><h2>Link rewrite</h2><table class="form-table">';
	$f('rewrite_rules', 'Rewrite rules', 'One rule per line: <code>exact old URL|new URL</code>. Used to send every CTA to a better landing page, for example the app sign-in page. Applied on the server before the page is cached.', 'textarea');
	$f('group_rules', 'Page group rules', 'Optional. One per line: <code>regex|Label</code>, matched on the path without slashes at the ends. Example: <code>^tools/rahu-kaal-|Rahu Kaal pages</code>. Without rules, groups are made from the first folder and first two words of the page slug.', 'textarea');
	echo '</table><h2>Privacy and data</h2><table class="form-table">';
	$f('track_views', 'Count page views', 'Needed to calculate the click-through rate. Stores only counts, no personal data.', 'check');
	$f('exclude_admins', 'Ignore logged-in editors', 'Your own visits and tests do not count.', 'check');
	$f('respect_dnt', 'Respect Do Not Track', 'Visitors who send a DNT signal are not tracked.', 'check');
	$f('retention_days', 'Keep data for (days)', 'Older rows are deleted every day. Minimum 30.', 'number');
	$f('delete_on_uninstall', 'Delete data when the plugin is deleted', '', 'check');
	echo '</table>'; submit_button('Save settings'); echo '</form>';
	$h = nkot_hosts(); $ex = $h ? 'https://' . $h[0] . '/' : '';
	echo '<div class="nkot-box"><h3>How a tracked link looks</h3><p><code>' . esc_html($ex . '?utm_source=' . $o['utm_source'] . '&utm_medium=' . $o['utm_medium'] . '-cta&utm_campaign=tools-gun-milan&utm_content=gun-milan-calculator&utm_term=install-our-mobile-app') . '</code></p>';
	echo '<p class="description">Public JavaScript API: add <code>data-nkot-label="Text"</code> to a link to set its label, or <code>data-nkot-cta</code> to mark it as a CTA.</p></div>';
	echo '<form method="post" onsubmit="return confirm(\'Delete all tracking data? This cannot be undone.\');">'; wp_nonce_field('nkot_purge'); echo '<p><button class="button button-link-delete" name="nkot_purge" value="1">Delete all tracking data</button></p></form>';
}

/* ---------- CSV export ---------- */
add_action('admin_post_nkot_export', function () {
	if (!current_user_can('manage_options') || !check_admin_referer('nkot_export')) { wp_die('Not allowed'); }
	global $wpdb; $c = $wpdb->prefix . 'nkot_clicks';
	$from = preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['from'] ?? '') ? $_GET['from'] : current_time('Y-m-d');
	$to = preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['to'] ?? '') ? $_GET['to'] : current_time('Y-m-d');
	nocache_headers(); header('Content-Type: text/csv; charset=utf-8'); header('Content-Disposition: attachment; filename=outbound-clicks-' . $from . '-to-' . $to . '.csv');
	$o = fopen('php://output', 'w'); fwrite($o, "\xEF\xBB\xBF");
	$cols = ['clicked_at', 'page_path', 'page_title', 'page_group', 'link_text', 'link_kind', 'dest_url', 'utm_source', 'utm_medium', 'utm_campaign', 'utm_content', 'utm_term', 'channel', 'entry_ref', 'device', 'browser', 'os', 'visitor'];
	fputcsv($o, $cols);
	$rows = $wpdb->get_results($wpdb->prepare("SELECT " . implode(',', $cols) . " FROM $c WHERE day BETWEEN %s AND %s ORDER BY id", $from, $to), ARRAY_N);
	foreach ($rows as $r) { fputcsv($o, array_map(function ($v) { return preg_match('/^[=+\-@]/', (string) $v) ? "'" . $v : $v; }, $r)); }
	exit;
});

/* ---------- WordPress dashboard widget ---------- */
add_action('wp_dashboard_setup', function () {
	if (!current_user_can('manage_options')) { return; }
	wp_add_dashboard_widget('nkot_widget', 'Outbound clicks, last 7 days', function () {
		$to = current_time('Y-m-d'); $from = gmdate('Y-m-d', strtotime("$to -6 days"));
		$t = nkot_q_totals($from, $to);
		echo '<div class="nkot-cards nkot-mini">' . nkot_card('Clicks', number_format_i18n($t['clicks'])) . nkot_card('Visitors', number_format_i18n($t['visitors'])) . nkot_card('CTR', $t['ctr'] . '%') . '</div>';
		echo '<p><a href="' . esc_url(admin_url('admin.php?page=nkot')) . '">Open full dashboard</a></p>';
	});
});
