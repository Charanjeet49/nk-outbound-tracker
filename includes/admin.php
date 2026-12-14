<?php
/**
 * Admin dashboard, settings, CSV export and dashboard widget.
 *
 * @package NK_Outbound_Tracker
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action(
	'admin_menu',
	function () {
		add_menu_page(
			__( 'Outbound Tracker', 'nk-outbound-tracker' ),
			__( 'Outbound Tracker', 'nk-outbound-tracker' ),
			'manage_options',
			'nkot',
			'nkot_page',
			'dashicons-chart-area',
			58
		);
	}
);

add_action(
	'admin_enqueue_scripts',
	function ( $hook ) {
		if ( 'toplevel_page_nkot' === $hook || 'index.php' === $hook ) {
			wp_enqueue_style( 'nkot-admin', NKOT_URL . 'assets/admin.css', array(), NKOT_VERSION );
		}
		if ( 'toplevel_page_nkot' === $hook ) {
			wp_enqueue_script( 'nkot-admin', NKOT_URL . 'assets/admin.js', array(), NKOT_VERSION, true );
		}
	}
);

add_action(
	'admin_init',
	function () {
		register_setting(
			'nkot_group',
			'nkot_settings',
			array(
				'type'              => 'array',
				'sanitize_callback' => 'nkot_sanitize',
				'default'           => nkot_defaults(),
			)
		);
	}
);

/**
 * Clean a host list: one bare host per line.
 *
 * @param string $text Raw text.
 * @return string
 */
function nkot_clean_hosts( $text ) {
	$out = array();
	foreach ( preg_split( '/[\s,]+/', strtolower( (string) $text ), -1, PREG_SPLIT_NO_EMPTY ) as $h ) {
		$h = preg_replace( '#^[a-z]+://#', '', $h );
		$h = preg_replace( '#[/:?\#].*$#', '', $h );
		$h = preg_replace( '/[^a-z0-9.\-]/', '', $h );
		if ( '' !== $h ) {
			$out[] = $h;
		}
	}
	return implode( "\n", array_unique( $out ) );
}

/**
 * Sanitize the settings array.
 *
 * @param mixed $in Submitted values.
 * @return array
 */
function nkot_sanitize( $in ) {
	$in = is_array( $in ) ? $in : array();
	$d  = nkot_defaults();
	$o  = array();

	$o['hosts']         = nkot_clean_hosts( isset( $in['hosts'] ) ? $in['hosts'] : $d['hosts'] );
	$o['utm_source']    = sanitize_text_field( isset( $in['utm_source'] ) ? $in['utm_source'] : $d['utm_source'] );
	$o['utm_medium']    = sanitize_text_field( isset( $in['utm_medium'] ) ? $in['utm_medium'] : $d['utm_medium'] );
	$o['cta_selectors'] = sanitize_text_field( isset( $in['cta_selectors'] ) ? $in['cta_selectors'] : '' );

	$rules = array();
	foreach ( preg_split( '/\r?\n/', isset( $in['rewrite_rules'] ) ? (string) $in['rewrite_rules'] : '' ) as $line ) {
		$b = array_map( 'trim', explode( '|', $line, 2 ) );
		if ( 2 === count( $b ) && '' !== $b[0] && '' !== $b[1] ) {
			$from = esc_url_raw( $b[0] );
			$to   = esc_url_raw( $b[1] );
			if ( $from && $to ) {
				$rules[] = $from . '|' . $to;
			}
		}
	}
	$o['rewrite_rules'] = implode( "\n", $rules );

	$groups = array();
	foreach ( preg_split( '/\r?\n/', isset( $in['group_rules'] ) ? (string) $in['group_rules'] : '' ) as $line ) {
		$b = explode( '|', $line, 2 );
		if ( 2 !== count( $b ) || '' === trim( $b[0] ) ) {
			continue;
		}
		if ( ! nkot_regex_ok( trim( $b[0] ) ) ) {
			add_settings_error( 'nkot_settings', 'nkot_bad_regex', sprintf( /* translators: %s: pattern */ __( 'Page group rule skipped, the pattern is not valid: %s', 'nk-outbound-tracker' ), trim( $b[0] ) ) );
			continue;
		}
		$label = sanitize_text_field( $b[1] );
		if ( '' !== $label ) {
			$groups[] = trim( wp_unslash( $b[0] ) ) . '|' . $label;
		}
	}
	$o['group_rules'] = implode( "\n", $groups );

	$o['retention_days'] = max( 30, min( 1825, isset( $in['retention_days'] ) ? absint( $in['retention_days'] ) : 365 ) );
	foreach ( array( 'auto_utm', 'exclude_admins', 'respect_dnt', 'require_consent', 'track_views', 'delete_on_uninstall' ) as $k ) {
		$o[ $k ] = empty( $in[ $k ] ) ? 0 : 1;
	}
	return $o;
}

/**
 * Read a read-only filter value from the query string. These values only choose
 * what to display (dates, tab, search text) and change nothing, so no nonce is needed.
 *
 * @param string $key     Query variable.
 * @param string $default Fallback.
 * @return string
 */
function nkot_get( $key, $default = '' ) {
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only display filter.
	return isset( $_GET[ $key ] ) ? sanitize_text_field( wp_unslash( $_GET[ $key ] ) ) : $default;
}

/**
 * HTML allowed in dashboard output.
 *
 * @return array
 */
function nkot_allowed_html() {
	$c = array( 'class' => true, 'title' => true, 'style' => true );
	return array(
		'div'      => $c,
		'span'     => $c,
		'i'        => $c,
		'b'        => $c,
		'p'        => $c,
		'h3'       => $c,
		'small'    => $c,
		'code'     => $c,
		'table'    => $c,
		'thead'    => $c,
		'tbody'    => $c,
		'tr'       => $c,
		'th'       => $c,
		'td'       => $c,
		'a'        => array( 'href' => true, 'class' => true ),
		'svg'      => array( 'class' => true, 'viewbox' => true, 'role' => true, 'aria-label' => true ),
		'line'     => array( 'x1' => true, 'x2' => true, 'y1' => true, 'y2' => true, 'class' => true ),
		'text'     => array( 'x' => true, 'y' => true, 'text-anchor' => true, 'class' => true ),
		'rect'     => array( 'x' => true, 'y' => true, 'width' => true, 'height' => true, 'rx' => true, 'class' => true ),
		'polyline' => array( 'points' => true, 'class' => true ),
		'title'    => array(),
	);
}

/**
 * Print dashboard HTML after filtering it.
 *
 * @param string $html Markup built by this plugin.
 */
function nkot_out( $html ) {
	echo wp_kses( $html, nkot_allowed_html() );
}

/* ---------- date range ---------- */

/**
 * Selected reporting range and the previous period of the same length.
 *
 * @return array
 */
function nkot_range() {
	$r     = sanitize_key( nkot_get( 'range', '30' ) );
	$today = current_time( 'Y-m-d' );
	$from  = nkot_get( 'from' );
	$to    = nkot_get( 'to' );
	if ( 'custom' === $r && preg_match( '/^\d{4}-\d{2}-\d{2}$/', $from ) && preg_match( '/^\d{4}-\d{2}-\d{2}$/', $to ) ) {
		if ( $from > $to ) {
			list( $from, $to ) = array( $to, $from );
		}
	} else {
		$n    = 'today' === $r ? 1 : ( in_array( $r, array( '7', '30', '90', '365' ), true ) ? (int) $r : 30 );
		$from = gmdate( 'Y-m-d', strtotime( "$today -" . ( $n - 1 ) . ' days' ) );
		$to   = $today;
		$r    = 'today' === $r ? 'today' : (string) $n;
	}
	$days = (int) round( ( strtotime( $to ) - strtotime( $from ) ) / DAY_IN_SECONDS ) + 1;
	$pt   = gmdate( 'Y-m-d', strtotime( "$from -1 day" ) );
	$pf   = gmdate( 'Y-m-d', strtotime( "$pt -" . ( $days - 1 ) . ' days' ) );
	return array( 'r' => $r, 'from' => $from, 'to' => $to, 'days' => $days, 'pf' => $pf, 'pt' => $pt );
}

/**
 * Change versus the previous period.
 *
 * @param float $now  Current value.
 * @param float $prev Previous value.
 * @return string
 */
function nkot_delta( $now, $prev ) {
	if ( $prev <= 0 ) {
		return $now > 0
			? '<span class="nkot-up">' . esc_html__( 'new', 'nk-outbound-tracker' ) . '</span>'
			: '<span class="nkot-flat">0%</span>';
	}
	$p   = (int) round( ( $now - $prev ) / $prev * 100 );
	$cls = $p > 0 ? 'nkot-up' : ( $p < 0 ? 'nkot-down' : 'nkot-flat' );
	return '<span class="' . esc_attr( $cls ) . '">' . esc_html( ( $p > 0 ? '+' : '' ) . $p . '%' ) . '</span>';
}

/**
 * KPI card.
 *
 * @param string $label Label.
 * @param string $val   Value.
 * @param string $delta Delta markup.
 * @param string $sub   Small text.
 * @return string
 */
function nkot_card( $label, $val, $delta = '', $sub = '' ) {
	return '<div class="nkot-card"><span class="nkot-lbl">' . esc_html( $label ) . '</span><b>' . esc_html( $val ) . '</b><span class="nkot-sub">' . $delta . ( $sub ? ' ' . esc_html( $sub ) : '' ) . '</span></div>';
}

/* ---------- charts ---------- */

/**
 * Daily clicks (bars) and page views (line) as inline SVG.
 *
 * @param array $rows Rows from nkot_daily().
 * @return string
 */
function nkot_chart( $rows ) {
	$n = count( $rows );
	if ( ! $n ) {
		return '';
	}
	$W  = 920;
	$H  = 270;
	$L  = 44;
	$R  = 44;
	$T  = 16;
	$B  = 34;
	$mc = max( 1, max( array_column( $rows, 'c' ) ) );
	$mv = max( 1, max( array_column( $rows, 'v' ) ) );
	$iw = $W - $L - $R;
	$ih = $H - $T - $B;
	$bw = max( 2, $iw / $n * 0.62 );
	$s  = '<svg class="nkot-chart" viewBox="0 0 ' . (int) $W . ' ' . (int) $H . '" role="img" aria-label="' . esc_attr__( 'Daily clicks and page views', 'nk-outbound-tracker' ) . '">';
	for ( $i = 0; $i <= 4; $i++ ) {
		$y  = $T + $ih - $ih * $i / 4;
		$s .= '<line x1="' . (int) $L . '" x2="' . (int) ( $W - $R ) . '" y1="' . esc_attr( round( $y, 1 ) ) . '" y2="' . esc_attr( round( $y, 1 ) ) . '" class="g"/>';
		$s .= '<text x="' . (int) ( $L - 6 ) . '" y="' . esc_attr( round( $y + 4, 1 ) ) . '" text-anchor="end" class="a">' . esc_html( round( $mc * $i / 4 ) ) . '</text>';
		$s .= '<text x="' . (int) ( $W - $R + 6 ) . '" y="' . esc_attr( round( $y + 4, 1 ) ) . '" class="a2">' . esc_html( round( $mv * $i / 4 ) ) . '</text>';
	}
	$pts = array();
	foreach ( $rows as $i => $r ) {
		$x    = $L + $iw * ( $i + 0.5 ) / $n;
		$h    = $ih * $r['c'] / $mc;
		/* translators: 1: date, 2: number of clicks, 3: number of page views */
		$tip  = sprintf( __( '%1$s: %2$d clicks, %3$d views', 'nk-outbound-tracker' ), $r['d'], $r['c'], $r['v'] );
		$s   .= '<rect x="' . esc_attr( round( $x - $bw / 2, 1 ) ) . '" y="' . esc_attr( round( $T + $ih - $h, 1 ) ) . '" width="' . esc_attr( round( $bw, 1 ) ) . '" height="' . esc_attr( round( $h, 1 ) ) . '" rx="2" class="bar"><title>' . esc_html( $tip ) . '</title></rect>';
		$pts[] = round( $x, 1 ) . ',' . round( $T + $ih - $ih * $r['v'] / $mv, 1 );
		if ( $n <= 14 || 0 === $i % (int) ceil( $n / 8 ) ) {
			$s .= '<text x="' . esc_attr( round( $x, 1 ) ) . '" y="' . (int) ( $H - 12 ) . '" text-anchor="middle" class="a">' . esc_html( gmdate( 'd M', strtotime( $r['d'] ) ) ) . '</text>';
		}
	}
	$s .= '<polyline points="' . esc_attr( implode( ' ', $pts ) ) . '" class="ln"/></svg>';
	$s .= '<p class="nkot-legend"><i class="b"></i> ' . esc_html__( 'Clicks (left axis)', 'nk-outbound-tracker' ) . ' <i class="l"></i> ' . esc_html__( 'Page views (right axis)', 'nk-outbound-tracker' ) . '</p>';
	return $s;
}

/**
 * Table box.
 *
 * @param string $title Box title.
 * @param array  $rows  Rows.
 * @param array  $cols  Columns: array( label, key, type ) where type is text|int|pct.
 * @param string $hint  Optional hint.
 * @return string
 */
function nkot_html_table( $title, $rows, $cols, $hint = '' ) {
	$s = '<div class="nkot-box"><h3>' . esc_html( $title ) . '</h3>' . ( $hint ? '<p class="nkot-hint">' . esc_html( $hint ) . '</p>' : '' );
	if ( ! $rows ) {
		return $s . '<p class="nkot-empty">' . esc_html__( 'No data yet for this period.', 'nk-outbound-tracker' ) . '</p></div>';
	}
	$s .= '<table class="widefat striped"><thead><tr>';
	foreach ( $cols as $c ) {
		$s .= '<th>' . esc_html( $c[0] ) . '</th>';
	}
	$s .= '</tr></thead><tbody>';
	foreach ( $rows as $r ) {
		$s .= '<tr>';
		foreach ( $cols as $i => $c ) {
			$val  = isset( $r[ $c[1] ] ) ? $r[ $c[1] ] : '';
			$type = isset( $c[2] ) ? $c[2] : 'text';
			if ( 0 === $i ) {
				$s .= '<td class="nkot-name">' . esc_html( '' === $val ? __( '(none)', 'nk-outbound-tracker' ) : $val ) . '</td>';
			} elseif ( 'int' === $type ) {
				$s .= '<td>' . esc_html( number_format_i18n( (float) $val ) ) . '</td>';
			} elseif ( 'pct' === $type ) {
				$s .= '<td>' . esc_html( number_format_i18n( (float) $val, 2 ) ) . '</td>';
			} else {
				$s .= '<td>' . esc_html( $val ) . '</td>';
			}
		}
		$s .= '</tr>';
	}
	return $s . '</tbody></table></div>';
}

/* ---------- pages ---------- */

/**
 * Dashboard screen.
 */
function nkot_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$tabs = array(
		'overview' => __( 'Overview', 'nk-outbound-tracker' ),
		'pages'    => __( 'Pages and buttons', 'nk-outbound-tracker' ),
		'sources'  => __( 'Sources and devices', 'nk-outbound-tracker' ),
		'log'      => __( 'Click log', 'nk-outbound-tracker' ),
		'report'   => __( 'Client report', 'nk-outbound-tracker' ),
		'settings' => __( 'Settings', 'nk-outbound-tracker' ),
	);
	$tab  = sanitize_key( nkot_get( 'tab', 'overview' ) );
	if ( ! isset( $tabs[ $tab ] ) ) {
		$tab = 'overview';
	}
	echo '<div class="wrap nkot"><h1 class="nkot-h1"><span class="dashicons dashicons-chart-area"></span> ' . esc_html__( 'Outbound Tracker', 'nk-outbound-tracker' ) . ' <small>v' . esc_html( NKOT_VERSION ) . '</small></h1><nav class="nav-tab-wrapper">';
	foreach ( $tabs as $k => $l ) {
		echo '<a class="nav-tab' . ( $tab === $k ? ' nav-tab-active' : '' ) . '" href="' . esc_url( add_query_arg( array( 'page' => 'nkot', 'tab' => $k ), admin_url( 'admin.php' ) ) ) . '">' . esc_html( $l ) . '</a>';
	}
	echo '</nav>';
	if ( ! nkot_hosts() && 'settings' !== $tab ) {
		echo '<div class="notice notice-warning inline"><p>' . esc_html__( 'No destination host is set yet. Open the Settings tab and enter the site or app you want to track.', 'nk-outbound-tracker' ) . '</p></div>';
	}
	if ( 'settings' === $tab ) {
		nkot_tab_settings();
	} else {
		$rg = nkot_range();
		nkot_range_bar( $tab, $rg );
		call_user_func( 'nkot_tab_' . $tab, $rg );
	}
	echo '</div>';
}

/**
 * Date range controls.
 *
 * @param string $tab Current tab.
 * @param array  $rg  Range.
 */
function nkot_range_bar( $tab, $rg ) {
	echo '<form class="nkot-range" method="get"><input type="hidden" name="page" value="nkot"><input type="hidden" name="tab" value="' . esc_attr( $tab ) . '">';
	$presets = array(
		'today' => __( 'Today', 'nk-outbound-tracker' ),
		'7'     => __( '7 days', 'nk-outbound-tracker' ),
		'30'    => __( '30 days', 'nk-outbound-tracker' ),
		'90'    => __( '90 days', 'nk-outbound-tracker' ),
		'365'   => __( '1 year', 'nk-outbound-tracker' ),
	);
	foreach ( $presets as $k => $l ) {
		echo '<a class="button' . ( $rg['r'] === (string) $k ? ' button-primary' : '' ) . '" href="' . esc_url( add_query_arg( array( 'page' => 'nkot', 'tab' => $tab, 'range' => $k ), admin_url( 'admin.php' ) ) ) . '">' . esc_html( $l ) . '</a> ';
	}
	echo '<span class="nkot-cust"><input type="hidden" name="range" value="custom"><input type="date" name="from" value="' . esc_attr( $rg['from'] ) . '"> ' . esc_html__( 'to', 'nk-outbound-tracker' ) . ' <input type="date" name="to" value="' . esc_attr( $rg['to'] ) . '"> <button class="button">' . esc_html__( 'Apply', 'nk-outbound-tracker' ) . '</button></span>';
	$ex = wp_nonce_url( add_query_arg( array( 'action' => 'nkot_export', 'from' => $rg['from'], 'to' => $rg['to'] ), admin_url( 'admin-post.php' ) ), 'nkot_export' );
	echo ' <a class="button" href="' . esc_url( $ex ) . '">' . esc_html__( 'Export CSV', 'nk-outbound-tracker' ) . '</a>';
	echo '<span class="nkot-period">' . esc_html( $rg['from'] . ' - ' . $rg['to'] ) . '</span></form>';
}

/**
 * Overview tab.
 *
 * @param array $rg Range.
 */
function nkot_tab_overview( $rg ) {
	$t   = nkot_q_totals( $rg['from'], $rg['to'] );
	$p   = nkot_q_totals( $rg['pf'], $rg['pt'] );
	$vs  = __( 'vs previous period', 'nk-outbound-tracker' );
	$org = $t['clicks'] ? sprintf( /* translators: %d: percent */ __( '%d%% of clicks', 'nk-outbound-tracker' ), round( $t['organic'] / $t['clicks'] * 100 ) ) : '';
	$h   = '<div class="nkot-cards">';
	$h  .= nkot_card( __( 'Outbound clicks', 'nk-outbound-tracker' ), number_format_i18n( $t['clicks'] ), nkot_delta( $t['clicks'], $p['clicks'] ), $vs );
	$h  .= nkot_card( __( 'Unique visitors sent', 'nk-outbound-tracker' ), number_format_i18n( $t['visitors'] ), nkot_delta( $t['visitors'], $p['visitors'] ) );
	$h  .= nkot_card( __( 'Click-through rate', 'nk-outbound-tracker' ), $t['ctr'] . '%', nkot_delta( $t['ctr'], $p['ctr'] ), __( 'clicks per page view', 'nk-outbound-tracker' ) );
	$h  .= nkot_card( __( 'Page views', 'nk-outbound-tracker' ), number_format_i18n( $t['views'] ), nkot_delta( $t['views'], $p['views'] ) );
	$h  .= nkot_card( __( 'From organic search', 'nk-outbound-tracker' ), number_format_i18n( $t['organic'] ), nkot_delta( $t['organic'], $p['organic'] ), $org );
	$h  .= nkot_card( __( 'CTA button clicks', 'nk-outbound-tracker' ), number_format_i18n( $t['ctas'] ), nkot_delta( $t['ctas'], $p['ctas'] ) );
	$h  .= '</div><div class="nkot-box"><h3>' . esc_html__( 'Clicks and page views per day', 'nk-outbound-tracker' ) . '</h3>' . nkot_chart( nkot_daily( $rg['from'], $rg['to'] ) ) . '</div>';

	$cols = array(
		array( __( 'Page', 'nk-outbound-tracker' ), 'k', 'text' ),
		array( __( 'Views', 'nk-outbound-tracker' ), 'views', 'int' ),
		array( __( 'Clicks', 'nk-outbound-tracker' ), 'clicks', 'int' ),
		array( __( 'CTR %', 'nk-outbound-tracker' ), 'ctr', 'pct' ),
	);
	$gcol = $cols;
	$gcol[0][0] = __( 'Group', 'nk-outbound-tracker' );
	$h .= '<div class="nkot-grid">';
	$h .= nkot_html_table( __( 'Top pages sending visitors', 'nk-outbound-tracker' ), nkot_joined( 'page_path', $rg['from'], $rg['to'], 10 ), $cols );
	$h .= nkot_html_table( __( 'Page groups', 'nk-outbound-tracker' ), nkot_joined( 'page_group', $rg['from'], $rg['to'], 10 ), $gcol, __( 'Sections of the site, so you can see which part works best.', 'nk-outbound-tracker' ) );
	$h .= '</div>';

	$tp  = nkot_time_patterns( $rg['from'], $rg['to'] );
	$hm  = max( 1, max( $tp['hours'] ) );
	$wm  = max( 1, max( $tp['days'] ) );
	$h  .= '<div class="nkot-grid"><div class="nkot-box"><h3>' . esc_html__( 'Clicks by hour of day', 'nk-outbound-tracker' ) . '</h3><div class="nkot-hours">';
	foreach ( $tp['hours'] as $i => $n ) {
		/* translators: 1: hour, 2: number of clicks */
		$tip = sprintf( __( '%1$02d:00 = %2$d clicks', 'nk-outbound-tracker' ), $i, $n );
		$h  .= '<div title="' . esc_attr( $tip ) . '"><i style="height:' . (int) round( $n / $hm * 100 ) . '%"></i><span>' . (int) $i . '</span></div>';
	}
	$h .= '</div></div><div class="nkot-box"><h3>' . esc_html__( 'Clicks by weekday', 'nk-outbound-tracker' ) . '</h3>';
	$names = array( 1 => __( 'Sun', 'nk-outbound-tracker' ), 2 => __( 'Mon', 'nk-outbound-tracker' ), 3 => __( 'Tue', 'nk-outbound-tracker' ), 4 => __( 'Wed', 'nk-outbound-tracker' ), 5 => __( 'Thu', 'nk-outbound-tracker' ), 6 => __( 'Fri', 'nk-outbound-tracker' ), 7 => __( 'Sat', 'nk-outbound-tracker' ) );
	foreach ( $names as $k => $name ) {
		$v  = $tp['days'][ $k ];
		$h .= '<div class="nkot-row"><span>' . esc_html( $name ) . '</span><div class="nkot-bar"><i style="width:' . (int) round( $v / $wm * 100 ) . '%"></i></div><b>' . (int) $v . '</b></div>';
	}
	$h .= '</div></div>';
	nkot_out( $h );
}

/**
 * Pages and buttons tab.
 *
 * @param array $rg Range.
 */
function nkot_tab_pages( $rg ) {
	$f = $rg['from'];
	$t = $rg['to'];
	$h  = '<div class="nkot-grid">';
	$h .= nkot_html_table(
		__( 'All pages (clicks, views, CTR)', 'nk-outbound-tracker' ),
		nkot_joined( 'page_path', $f, $t, 50 ),
		array(
			array( __( 'Page', 'nk-outbound-tracker' ), 'k', 'text' ),
			array( __( 'Path', 'nk-outbound-tracker' ), 'path', 'text' ),
			array( __( 'Views', 'nk-outbound-tracker' ), 'views', 'int' ),
			array( __( 'Clicks', 'nk-outbound-tracker' ), 'clicks', 'int' ),
			array( __( 'Visitors', 'nk-outbound-tracker' ), 'visitors', 'int' ),
			array( __( 'CTR %', 'nk-outbound-tracker' ), 'ctr', 'pct' ),
		)
	);
	$h .= nkot_html_table(
		__( 'Buttons and links clicked', 'nk-outbound-tracker' ),
		nkot_q_buttons( $f, $t ),
		array(
			array( __( 'Link text', 'nk-outbound-tracker' ), 'k', 'text' ),
			array( __( 'Type', 'nk-outbound-tracker' ), 'kind', 'text' ),
			array( __( 'Clicks', 'nk-outbound-tracker' ), 'clicks', 'int' ),
			array( __( 'Visitors', 'nk-outbound-tracker' ), 'visitors', 'int' ),
		)
	);
	$h .= '</div><div class="nkot-grid">';
	$h .= nkot_html_table(
		__( 'Destination URLs', 'nk-outbound-tracker' ),
		nkot_q_destinations( $f, $t ),
		array(
			array( __( 'Destination', 'nk-outbound-tracker' ), 'k', 'text' ),
			array( __( 'Clicks', 'nk-outbound-tracker' ), 'clicks', 'int' ),
		),
		__( 'Where the clicks land, without tracking parameters.', 'nk-outbound-tracker' )
	);
	$h .= nkot_html_table(
		__( 'UTM campaigns', 'nk-outbound-tracker' ),
		nkot_q_campaigns( $f, $t ),
		array(
			array( __( 'source / medium / campaign', 'nk-outbound-tracker' ), 'k', 'text' ),
			array( __( 'Clicks', 'nk-outbound-tracker' ), 'clicks', 'int' ),
			array( __( 'Visitors', 'nk-outbound-tracker' ), 'visitors', 'int' ),
		),
		__( 'These are the tags the destination site sees in its own analytics.', 'nk-outbound-tracker' )
	);
	$h .= '</div>';
	nkot_out( $h );
}

/**
 * Sources and devices tab.
 *
 * @param array $rg Range.
 */
function nkot_tab_sources( $rg ) {
	$f   = $rg['from'];
	$t   = $rg['to'];
	$ck  = function ( $label ) {
		return array(
			array( $label, 'k', 'text' ),
			array( __( 'Clicks', 'nk-outbound-tracker' ), 'clicks', 'int' ),
			array( __( 'Visitors', 'nk-outbound-tracker' ), 'visitors', 'int' ),
		);
	};
	$vk  = function ( $label ) {
		return array(
			array( $label, 'k', 'text' ),
			array( __( 'Views', 'nk-outbound-tracker' ), 'views', 'int' ),
		);
	};
	$h   = '<div class="nkot-grid">';
	$h  .= nkot_html_table( __( 'How visitors reached the website (channel)', 'nk-outbound-tracker' ), nkot_groupby_clicks( 'channel', $f, $t ), $ck( __( 'Channel', 'nk-outbound-tracker' ) ), __( 'Organic means they came from a search engine such as Google or Bing.', 'nk-outbound-tracker' ) );
	$h  .= nkot_html_table( __( 'Entry source (first referrer of the visit)', 'nk-outbound-tracker' ), nkot_groupby_clicks( 'entry_ref', $f, $t, 15 ), $ck( __( 'Referrer', 'nk-outbound-tracker' ) ) );
	$h  .= '</div><div class="nkot-grid">';
	$h  .= nkot_html_table( __( 'Devices', 'nk-outbound-tracker' ), nkot_groupby_clicks( 'device', $f, $t ), $ck( __( 'Device', 'nk-outbound-tracker' ) ) );
	$h  .= nkot_html_table( __( 'Browsers', 'nk-outbound-tracker' ), nkot_groupby_clicks( 'browser', $f, $t ), $ck( __( 'Browser', 'nk-outbound-tracker' ) ) );
	$h  .= nkot_html_table( __( 'Operating systems', 'nk-outbound-tracker' ), nkot_groupby_clicks( 'os', $f, $t ), $ck( __( 'OS', 'nk-outbound-tracker' ) ) );
	$h  .= '</div><div class="nkot-grid">';
	$h  .= nkot_html_table( __( 'Page views by channel', 'nk-outbound-tracker' ), nkot_groupby_views( 'channel', $f, $t ), $vk( __( 'Channel', 'nk-outbound-tracker' ) ) );
	$h  .= nkot_html_table( __( 'Page views by device', 'nk-outbound-tracker' ), nkot_groupby_views( 'device', $f, $t ), $vk( __( 'Device', 'nk-outbound-tracker' ) ) );
	$h  .= '</div>';
	nkot_out( $h );
}

/**
 * Click log tab.
 *
 * @param array $rg Range.
 */
function nkot_tab_log( $rg ) {
	$pg    = max( 1, absint( nkot_get( 'paged', '1' ) ) );
	$per   = 50;
	$s     = nkot_get( 's' );
	$total = nkot_log_count( $rg['from'], $rg['to'], $s );
	$rows  = nkot_log_rows( $rg['from'], $rg['to'], $s, $per, ( $pg - 1 ) * $per );

	echo '<form method="get" class="nkot-search"><input type="hidden" name="page" value="nkot"><input type="hidden" name="tab" value="log"><input type="hidden" name="range" value="' . esc_attr( $rg['r'] ) . '"><input type="hidden" name="from" value="' . esc_attr( $rg['from'] ) . '"><input type="hidden" name="to" value="' . esc_attr( $rg['to'] ) . '"><input type="search" name="s" value="' . esc_attr( $s ) . '" placeholder="' . esc_attr__( 'Search page, button, URL or campaign', 'nk-outbound-tracker' ) . '"> <button class="button">' . esc_html__( 'Search', 'nk-outbound-tracker' ) . '</button></form>';
	/* translators: %s: number of clicks */
	echo '<div class="nkot-box"><h3>' . esc_html__( 'Click log', 'nk-outbound-tracker' ) . ' <small>(' . esc_html( sprintf( _n( '%s click', '%s clicks', $total, 'nk-outbound-tracker' ), number_format_i18n( $total ) ) ) . ')</small></h3>';
	if ( ! $rows ) {
		echo '<p class="nkot-empty">' . esc_html__( 'No clicks recorded in this period yet.', 'nk-outbound-tracker' ) . '</p></div>';
		return;
	}
	echo '<div class="nkot-scroll"><table class="widefat striped"><thead><tr>';
	foreach ( array( __( 'Time', 'nk-outbound-tracker' ), __( 'Page', 'nk-outbound-tracker' ), __( 'Button / link', 'nk-outbound-tracker' ), __( 'Type', 'nk-outbound-tracker' ), __( 'Channel', 'nk-outbound-tracker' ), __( 'Device', 'nk-outbound-tracker' ), __( 'UTM campaign', 'nk-outbound-tracker' ), __( 'Destination', 'nk-outbound-tracker' ) ) as $th ) {
		echo '<th>' . esc_html( $th ) . '</th>';
	}
	echo '</tr></thead><tbody>';
	foreach ( $rows as $r ) {
		echo '<tr><td>' . esc_html( $r['clicked_at'] ) . '</td><td title="' . esc_attr( $r['page_path'] ) . '">' . esc_html( $r['page_title'] ? $r['page_title'] : $r['page_path'] ) . '</td><td>' . esc_html( $r['link_text'] ) . '</td><td>' . esc_html( $r['link_kind'] ) . '</td><td>' . esc_html( $r['channel'] ) . '</td><td>' . esc_html( $r['device'] . ' / ' . $r['browser'] ) . '</td><td>' . esc_html( $r['utm_campaign'] ) . '</td><td><code>' . esc_html( mb_substr( $r['dest_url'], 0, 90 ) ) . '</code></td></tr>';
	}
	echo '</tbody></table></div>';
	$pages = (int) ceil( $total / $per );
	if ( $pages > 1 ) {
		echo '<div class="tablenav"><div class="tablenav-pages">' . wp_kses_post( paginate_links( array( 'base' => add_query_arg( 'paged', '%#%' ), 'format' => '', 'current' => $pg, 'total' => $pages ) ) ) . '</div></div>';
	}
	echo '</div>';
}

/**
 * Printable client report tab.
 *
 * @param array $rg Range.
 */
function nkot_tab_report( $rg ) {
	$t     = nkot_q_totals( $rg['from'], $rg['to'] );
	$p     = nkot_q_totals( $rg['pf'], $rg['pt'] );
	$site  = (string) wp_parse_url( home_url(), PHP_URL_HOST );
	$hosts = nkot_hosts();
	$dest  = $hosts ? $hosts[0] : __( 'the destination', 'nk-outbound-tracker' );
	$cols  = array(
		array( __( 'Page', 'nk-outbound-tracker' ), 'k', 'text' ),
		array( __( 'Views', 'nk-outbound-tracker' ), 'views', 'int' ),
		array( __( 'Clicks', 'nk-outbound-tracker' ), 'clicks', 'int' ),
		array( __( 'CTR %', 'nk-outbound-tracker' ), 'ctr', 'pct' ),
	);
	$gcols    = $cols;
	$gcols[0][0] = __( 'Section', 'nk-outbound-tracker' );

	echo '<div class="nkot-report"><p class="nkot-noprint"><button type="button" class="button button-primary" data-nkot-print="1">' . esc_html__( 'Print or save as PDF', 'nk-outbound-tracker' ) . '</button></p>';
	/* translators: 1: this site, 2: destination host */
	echo '<h2>' . esc_html( sprintf( __( 'Traffic sent from %1$s to %2$s', 'nk-outbound-tracker' ), $site, $dest ) ) . '</h2>';
	/* translators: 1: start date, 2: end date, 3: number of days */
	echo '<p class="nkot-period">' . esc_html( sprintf( __( '%1$s to %2$s (%3$d days)', 'nk-outbound-tracker' ), date_i18n( 'j M Y', strtotime( $rg['from'] ) ), date_i18n( 'j M Y', strtotime( $rg['to'] ) ), $rg['days'] ) ) . '</p>';

	/* translators: 1: number of visitors, 2: destination host, 3: number of clicks */
	$lead = sprintf( esc_html__( '%1$s clicked through to %2$s in this period, in %3$s.', 'nk-outbound-tracker' ), '<b>' . esc_html( sprintf( _n( '%s visitor', '%s visitors', $t['visitors'], 'nk-outbound-tracker' ), number_format_i18n( $t['visitors'] ) ) ) . '</b>', esc_html( $dest ), '<b>' . esc_html( sprintf( _n( '%s click', '%s clicks', $t['clicks'], 'nk-outbound-tracker' ), number_format_i18n( $t['clicks'] ) ) ) . '</b>' );
	if ( $t['clicks'] ) {
		/* translators: 1: number of clicks from search, 2: percent */
		$lead .= ' ' . sprintf( esc_html__( '%1$s of these clicks (%2$d%%) came from visitors who found the website through a search engine.', 'nk-outbound-tracker' ), '<b>' . esc_html( number_format_i18n( $t['organic'] ) ) . '</b>', (int) round( $t['organic'] / $t['clicks'] * 100 ) );
	} else {
		$lead .= ' ' . esc_html__( 'No clicks have been recorded yet.', 'nk-outbound-tracker' );
	}
	$h  = '<p class="nkot-lead">' . $lead . '</p>';
	$h .= '<div class="nkot-cards">' . nkot_card( __( 'Outbound clicks', 'nk-outbound-tracker' ), number_format_i18n( $t['clicks'] ), nkot_delta( $t['clicks'], $p['clicks'] ), __( 'vs previous period', 'nk-outbound-tracker' ) ) . nkot_card( __( 'Unique visitors', 'nk-outbound-tracker' ), number_format_i18n( $t['visitors'] ), nkot_delta( $t['visitors'], $p['visitors'] ) ) . nkot_card( __( 'Website page views', 'nk-outbound-tracker' ), number_format_i18n( $t['views'] ), nkot_delta( $t['views'], $p['views'] ) ) . nkot_card( __( 'Click-through rate', 'nk-outbound-tracker' ), $t['ctr'] . '%' ) . '</div>';
	$h .= '<div class="nkot-box"><h3>' . esc_html__( 'Daily trend', 'nk-outbound-tracker' ) . '</h3>' . nkot_chart( nkot_daily( $rg['from'], $rg['to'] ) ) . '</div>';
	$h .= '<div class="nkot-grid">' . nkot_html_table( __( 'Best pages', 'nk-outbound-tracker' ), nkot_joined( 'page_path', $rg['from'], $rg['to'], 5 ), $cols ) . nkot_html_table( __( 'Best sections', 'nk-outbound-tracker' ), nkot_joined( 'page_group', $rg['from'], $rg['to'], 5 ), $gcols ) . '</div>';
	/* translators: 1: destination host, 2: utm_source value */
	$h .= '<p class="nkot-hint">' . esc_html( sprintf( __( 'How this is measured: every click on a link to %1$s is counted once and tagged with UTM parameters (utm_source=%2$s), so the same visits can be matched in the analytics of %1$s. Bots are excluded and visitors are identified only by a random ID.', 'nk-outbound-tracker' ), $dest, nkot_opt( 'utm_source' ) ) ) . '</p></div>';
	nkot_out( $h );
}

/**
 * Print one settings row.
 *
 * @param array  $o    Current settings.
 * @param string $k    Setting key.
 * @param string $label Label.
 * @param string $help Help text (HTML allowed).
 * @param string $type text|textarea|check|number.
 */
function nkot_field( $o, $k, $label, $help = '', $type = 'text' ) {
	$name = 'nkot_settings[' . $k . ']';
	echo '<tr><th scope="row"><label for="nkot-' . esc_attr( $k ) . '">' . esc_html( $label ) . '</label></th><td>';
	if ( 'textarea' === $type ) {
		echo '<textarea id="nkot-' . esc_attr( $k ) . '" name="' . esc_attr( $name ) . '" rows="4" class="large-text code">' . esc_textarea( $o[ $k ] ) . '</textarea>';
	} elseif ( 'check' === $type ) {
		echo '<label><input type="checkbox" id="nkot-' . esc_attr( $k ) . '" name="' . esc_attr( $name ) . '" value="1"' . checked( ! empty( $o[ $k ] ), true, false ) . '> ' . esc_html__( 'Enabled', 'nk-outbound-tracker' ) . '</label>';
	} else {
		echo '<input type="' . esc_attr( $type ) . '" id="nkot-' . esc_attr( $k ) . '" name="' . esc_attr( $name ) . '" value="' . esc_attr( $o[ $k ] ) . '" class="regular-text">';
	}
	if ( $help ) {
		echo '<p class="description">' . wp_kses( $help, array( 'code' => array() ) ) . '</p>';
	}
	echo '</td></tr>';
}

/**
 * Settings tab.
 */
function nkot_tab_settings() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	if ( isset( $_POST['nkot_purge'] ) && check_admin_referer( 'nkot_purge' ) ) {
		nkot_purge_all();
		echo '<div class="notice notice-success"><p>' . esc_html__( 'All tracking data deleted.', 'nk-outbound-tracker' ) . '</p></div>';
	}
	$o = nkot_opt();
	settings_errors( 'nkot_settings' );
	echo '<form method="post" action="options.php" class="nkot-set">';
	settings_fields( 'nkot_group' );

	echo '<h2>' . esc_html__( 'Tracked destinations', 'nk-outbound-tracker' ) . '</h2><table class="form-table" role="presentation">';
	nkot_field( $o, 'hosts', __( 'Destination hosts', 'nk-outbound-tracker' ), __( 'One per line. Links to these hosts (and their subdomains) are tracked. Example: <code>example.com</code>', 'nk-outbound-tracker' ), 'textarea' );
	nkot_field( $o, 'auto_utm', __( 'Add UTM tags automatically', 'nk-outbound-tracker' ), __( 'Adds utm_source, utm_medium, utm_campaign, utm_content and utm_term to tracked links. Links that already have utm_source are left alone.', 'nk-outbound-tracker' ), 'check' );
	nkot_field( $o, 'utm_source', __( 'utm_source value', 'nk-outbound-tracker' ), __( 'Usually your website name, for example <code>example.org</code>.', 'nk-outbound-tracker' ) );
	nkot_field( $o, 'utm_medium', __( 'utm_medium value', 'nk-outbound-tracker' ), __( 'CTA buttons get <code>-cta</code> added, for example <code>website-cta</code>.', 'nk-outbound-tracker' ) );
	nkot_field( $o, 'cta_selectors', __( 'CTA button selectors', 'nk-outbound-tracker' ), __( 'CSS selectors that mark a link as a CTA button. Any link with the attribute <code>data-nkot-cta</code> also counts.', 'nk-outbound-tracker' ) );
	echo '</table><h2>' . esc_html__( 'Link rewrite', 'nk-outbound-tracker' ) . '</h2><table class="form-table" role="presentation">';
	nkot_field( $o, 'rewrite_rules', __( 'Rewrite rules', 'nk-outbound-tracker' ), __( 'One rule per line: <code>exact old URL|new URL</code>. Used to send every button to a better landing page. Applied on the server before the page is cached.', 'nk-outbound-tracker' ), 'textarea' );
	nkot_field( $o, 'group_rules', __( 'Page group rules', 'nk-outbound-tracker' ), __( 'Optional. One per line: <code>regex|Label</code>, matched on the path without slashes at the ends. Example: <code>^tools/rahu-kaal-|Rahu Kaal pages</code>. Without rules, groups are made from the first folder and first two words of the page slug.', 'nk-outbound-tracker' ), 'textarea' );
	echo '</table><h2>' . esc_html__( 'Privacy and data', 'nk-outbound-tracker' ) . '</h2><table class="form-table" role="presentation">';
	nkot_field( $o, 'require_consent', __( 'Wait for visitor consent', 'nk-outbound-tracker' ), __( 'Nothing is stored and no cookie is set until your cookie banner runs <code>document.dispatchEvent(new Event("nkot:consent"))</code> or sets <code>window.NKOT_CONSENT = true</code>.', 'nk-outbound-tracker' ), 'check' );
	nkot_field( $o, 'track_views', __( 'Count page views', 'nk-outbound-tracker' ), __( 'Needed to calculate the click-through rate. Stores only counts, no personal data.', 'nk-outbound-tracker' ), 'check' );
	nkot_field( $o, 'exclude_admins', __( 'Ignore logged-in editors', 'nk-outbound-tracker' ), __( 'Your own visits and tests do not count.', 'nk-outbound-tracker' ), 'check' );
	nkot_field( $o, 'respect_dnt', __( 'Respect Do Not Track', 'nk-outbound-tracker' ), __( 'Visitors who send a Do Not Track signal are not tracked.', 'nk-outbound-tracker' ), 'check' );
	nkot_field( $o, 'retention_days', __( 'Keep data for (days)', 'nk-outbound-tracker' ), __( 'Older rows are deleted every day. Minimum 30.', 'nk-outbound-tracker' ), 'number' );
	nkot_field( $o, 'delete_on_uninstall', __( 'Delete data when the plugin is deleted', 'nk-outbound-tracker' ), '', 'check' );
	echo '</table>';
	submit_button( __( 'Save settings', 'nk-outbound-tracker' ) );
	echo '</form>';

	$h  = nkot_hosts();
	$ex = $h ? 'https://' . $h[0] . '/' : 'https://example.com/';
	echo '<div class="nkot-box"><h3>' . esc_html__( 'How a tracked link looks', 'nk-outbound-tracker' ) . '</h3><p><code>' . esc_html( $ex . '?utm_source=' . $o['utm_source'] . '&utm_medium=' . $o['utm_medium'] . '-cta&utm_campaign=tools-calculator&utm_content=my-page&utm_term=install-the-app' ) . '</code></p>';
	echo '<p class="description">' . wp_kses( __( 'Add <code>data-nkot-label="Text"</code> to a link to set its label, or <code>data-nkot-cta</code> to mark it as a CTA.', 'nk-outbound-tracker' ), array( 'code' => array() ) ) . '</p></div>';
	echo '<form method="post" data-nkot-confirm="' . esc_attr__( 'Delete all tracking data? This cannot be undone.', 'nk-outbound-tracker' ) . '">';
	wp_nonce_field( 'nkot_purge' );
	echo '<p><button class="button button-link-delete" name="nkot_purge" value="1">' . esc_html__( 'Delete all tracking data', 'nk-outbound-tracker' ) . '</button></p></form>';
}

/* ---------- CSV export ---------- */

/**
 * One CSV cell, protected against spreadsheet formula injection.
 *
 * @param mixed $v Value.
 * @return string
 */
function nkot_csv_cell( $v ) {
	$v = (string) $v;
	if ( preg_match( '/^[=+\-@\t\r]/', $v ) ) {
		$v = "'" . $v;
	}
	return '"' . str_replace( '"', '""', $v ) . '"';
}

add_action(
	'admin_post_nkot_export',
	function () {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'nk-outbound-tracker' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'nkot_export' );
		$from = nkot_get( 'from' );
		$to   = nkot_get( 'to' );
		$from = preg_match( '/^\d{4}-\d{2}-\d{2}$/', $from ) ? $from : current_time( 'Y-m-d' );
		$to   = preg_match( '/^\d{4}-\d{2}-\d{2}$/', $to ) ? $to : current_time( 'Y-m-d' );
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="outbound-clicks-' . $from . '-to-' . $to . '.csv"' );
		$head = array( 'clicked_at', 'page_path', 'page_title', 'page_group', 'link_text', 'link_kind', 'dest_url', 'utm_source', 'utm_medium', 'utm_campaign', 'utm_content', 'utm_term', 'channel', 'entry_ref', 'device', 'browser', 'os', 'visitor' );
		// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- CSV file download, every cell is quoted by nkot_csv_cell().
		echo "\xEF\xBB\xBF" . implode( ',', array_map( 'nkot_csv_cell', $head ) ) . "\r\n";
		foreach ( nkot_export_rows( $from, $to ) as $r ) {
			echo implode( ',', array_map( 'nkot_csv_cell', $r ) ) . "\r\n";
		}
		// phpcs:enable WordPress.Security.EscapeOutput.OutputNotEscaped
		exit;
	}
);

/* ---------- WordPress dashboard widget ---------- */
add_action(
	'wp_dashboard_setup',
	function () {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		wp_add_dashboard_widget(
			'nkot_widget',
			__( 'Outbound clicks, last 7 days', 'nk-outbound-tracker' ),
			function () {
				$to   = current_time( 'Y-m-d' );
				$from = gmdate( 'Y-m-d', strtotime( "$to -6 days" ) );
				$t    = nkot_q_totals( $from, $to );
				nkot_out( '<div class="nkot-cards nkot-mini">' . nkot_card( __( 'Clicks', 'nk-outbound-tracker' ), number_format_i18n( $t['clicks'] ) ) . nkot_card( __( 'Visitors', 'nk-outbound-tracker' ), number_format_i18n( $t['visitors'] ) ) . nkot_card( __( 'CTR', 'nk-outbound-tracker' ), $t['ctr'] . '%' ) . '</div>' );
				echo '<p><a href="' . esc_url( admin_url( 'admin.php?page=nkot' ) ) . '">' . esc_html__( 'Open full dashboard', 'nk-outbound-tracker' ) . '</a></p>';
			}
		);
	}
);
