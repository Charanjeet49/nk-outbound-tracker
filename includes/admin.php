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

	$o['report_title']  = sanitize_text_field( isset( $in['report_title'] ) ? $in['report_title'] : '' );
	$o['report_client'] = sanitize_text_field( isset( $in['report_client'] ) ? $in['report_client'] : '' );
	$o['report_by']     = sanitize_text_field( isset( $in['report_by'] ) ? $in['report_by'] : '' );

	$old                = get_option( 'nkot_settings', array() );
	$token              = is_array( $old ) && ! empty( $old['report_token'] ) ? (string) $old['report_token'] : '';
	$o['public_report'] = empty( $in['public_report'] ) ? 0 : 1;
	if ( ( $o['public_report'] && '' === $token ) || ! empty( $in['regen_token'] ) ) {
		$token = wp_generate_password( 32, false, false );
	}
	$o['report_token'] = $token;

	$mails = array();
	foreach ( preg_split( '/[\s,;]+/', isset( $in['email_to'] ) ? (string) $in['email_to'] : '', -1, PREG_SPLIT_NO_EMPTY ) as $m ) {
		$m = sanitize_email( $m );
		if ( $m && is_email( $m ) ) {
			$mails[] = $m;
		}
	}
	$o['email_to']   = implode( ', ', array_slice( array_unique( $mails ), 0, 5 ) );
	$o['email_freq'] = isset( $in['email_freq'] ) && in_array( $in['email_freq'], array( 'off', 'weekly', 'monthly' ), true ) ? $in['email_freq'] : 'off';

	$o['retention_days'] = max( 30, min( 1825, isset( $in['retention_days'] ) ? absint( $in['retention_days'] ) : 365 ) );
	foreach ( array( 'auto_utm', 'exclude_admins', 'respect_dnt', 'require_consent', 'track_views', 'delete_on_uninstall' ) as $k ) {
		$o[ $k ] = empty( $in[ $k ] ) ? 0 : 1;
	}
	return $o;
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
	return nkot_make_range( $from, $to, $r );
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
		'seo'      => __( 'SEO impact', 'nk-outbound-tracker' ),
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
	$t = nkot_q_totals( $rg['from'], $rg['to'] );
	$p = nkot_q_totals( $rg['pf'], $rg['pt'] );
	$h = '<div class="nkot-box"><h3>' . esc_html__( 'Key findings', 'nk-outbound-tracker' ) . '</h3><ul class="nkot-insights">';
	foreach ( nkot_insights( $rg ) as $line ) {
		$h .= '<li>' . esc_html( $line ) . '</li>';
	}
	$h .= '</ul></div>' . nkot_kpi_cards( $t, $p );
	$h .= '<div class="nkot-box"><h3>' . esc_html__( 'Clicks and page views per day', 'nk-outbound-tracker' ) . '</h3>' . nkot_chart( nkot_daily( $rg['from'], $rg['to'] ) ) . '</div>';

	$cols       = array(
		array( __( 'Page', 'nk-outbound-tracker' ), 'k', 'text' ),
		array( __( 'Views', 'nk-outbound-tracker' ), 'views', 'int' ),
		array( __( 'Clicks', 'nk-outbound-tracker' ), 'clicks', 'int' ),
		array( __( 'CTR %', 'nk-outbound-tracker' ), 'ctr', 'pct' ),
	);
	$gcol       = $cols;
	$gcol[0][0] = __( 'Group', 'nk-outbound-tracker' );
	$h .= '<div class="nkot-grid">';
	$h .= nkot_html_table( __( 'Top pages sending visitors', 'nk-outbound-tracker' ), nkot_joined( 'page_path', $rg['from'], $rg['to'], 10 ), $cols );
	$h .= nkot_html_table( __( 'Page groups', 'nk-outbound-tracker' ), nkot_joined( 'page_group', $rg['from'], $rg['to'], 10 ), $gcol, __( 'Sections of the site, so you can see which part works best.', 'nk-outbound-tracker' ) );
	$h .= '</div>';

	$tp = nkot_time_patterns( $rg['from'], $rg['to'] );
	$hm = max( 1, max( $tp['hours'] ) );
	$wm = max( 1, max( $tp['days'] ) );
	$h .= '<div class="nkot-grid"><div class="nkot-box"><h3>' . esc_html__( 'Clicks by hour of day', 'nk-outbound-tracker' ) . '</h3><div class="nkot-hours">';
	foreach ( $tp['hours'] as $i => $n ) {
		/* translators: 1: hour, 2: number of clicks */
		$tip = sprintf( __( '%1$02d:00 = %2$d clicks', 'nk-outbound-tracker' ), $i, $n );
		$h  .= '<div title="' . esc_attr( $tip ) . '"><i style="height:' . (int) round( $n / $hm * 100 ) . '%"></i><span>' . (int) $i . '</span></div>';
	}
	$h    .= '</div></div><div class="nkot-box"><h3>' . esc_html__( 'Clicks by weekday', 'nk-outbound-tracker' ) . '</h3>';
	$names = array( 1 => __( 'Sun', 'nk-outbound-tracker' ), 2 => __( 'Mon', 'nk-outbound-tracker' ), 3 => __( 'Tue', 'nk-outbound-tracker' ), 4 => __( 'Wed', 'nk-outbound-tracker' ), 5 => __( 'Thu', 'nk-outbound-tracker' ), 6 => __( 'Fri', 'nk-outbound-tracker' ), 7 => __( 'Sat', 'nk-outbound-tracker' ) );
	foreach ( $names as $k => $name ) {
		$v  = $tp['days'][ $k ];
		$h .= '<div class="nkot-row"><span>' . esc_html( $name ) . '</span><div class="nkot-bar"><i style="width:' . (int) round( $v / $wm * 100 ) . '%"></i></div><b>' . (int) $v . '</b></div>';
	}
	$h .= '</div></div>';
	nkot_out( $h );
}

/**
 * SEO impact tab: what search traffic does for the app.
 *
 * @param array $rg Range.
 */
function nkot_tab_seo( $rg ) {
	$f     = $rg['from'];
	$t     = $rg['to'];
	$daily = nkot_daily( $f, $t );
	$h     = '<div class="nkot-box"><h3>' . esc_html__( 'Search traffic per day', 'nk-outbound-tracker' ) . '</h3>' . nkot_chart( $daily, 'o', 'v', __( 'Clicks from search (left axis)', 'nk-outbound-tracker' ), __( 'Page views (right axis)', 'nk-outbound-tracker' ) ) . '</div>';
	$h    .= '<div class="nkot-grid">';
	$h    .= nkot_html_table( __( 'Search landing pages that send people to the app', 'nk-outbound-tracker' ), nkot_q_landing( $f, $t, true, 25 ), nkot_landing_cols(), __( 'Visits that started on this page from a search engine, and how many of those visits clicked through. Search engines do not share the search words, so keywords come from Search Console.', 'nk-outbound-tracker' ) );
	$h    .= nkot_html_table( __( 'Search engines', 'nk-outbound-tracker' ), nkot_q_engines( $f, $t ), array( array( __( 'Engine', 'nk-outbound-tracker' ), 'k', 'text' ), array( __( 'Clicks', 'nk-outbound-tracker' ), 'clicks', 'int' ), array( __( 'Visits that clicked', 'nk-outbound-tracker' ), 'conv', 'int' ) ) );
	$h    .= '</div><div class="nkot-grid">';
	$h    .= nkot_html_table( __( 'All landing pages (every source)', 'nk-outbound-tracker' ), nkot_q_landing( $f, $t, false, 25 ), nkot_landing_cols() );
	$h    .= nkot_html_table(
		__( 'Traffic sources', 'nk-outbound-tracker' ),
		nkot_q_channels( $f, $t ),
		array(
			array( __( 'Channel', 'nk-outbound-tracker' ), 'k', 'text' ),
			array( __( 'Visits', 'nk-outbound-tracker' ), 'ses', 'int' ),
			array( __( 'Page views', 'nk-outbound-tracker' ), 'views', 'int' ),
			array( __( 'Clicks', 'nk-outbound-tracker' ), 'clicks', 'int' ),
			array( __( 'Visits that clicked', 'nk-outbound-tracker' ), 'conv', 'int' ),
			array( __( 'Rate %', 'nk-outbound-tracker' ), 'rate', 'pct' ),
		)
	);
	$h    .= '</div>';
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
	$h  .= nkot_html_table( __( 'Browser language', 'nk-outbound-tracker' ), nkot_groupby_clicks( 'lang', $f, $t ), $ck( __( 'Language', 'nk-outbound-tracker' ) ) );
	$h  .= nkot_html_table( __( 'Where the clicks land in the app', 'nk-outbound-tracker' ), nkot_groupby_clicks( 'dest_path', $f, $t, 12 ), $ck( __( 'App page', 'nk-outbound-tracker' ) ) );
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
	echo '<div class="nkot-report"><p class="nkot-noprint"><button type="button" class="button button-primary" data-nkot-print="1">' . esc_html__( 'Print or save as PDF', 'nk-outbound-tracker' ) . '</button>';
	$link = nkot_public_url( 30 );
	if ( $link ) {
		echo ' <input type="text" readonly class="large-text nkot-link" value="' . esc_attr( $link ) . '" data-nkot-select="1">';
	} else {
		echo ' <span class="description">' . esc_html__( 'Tip: turn on the private report link in Settings to share this report with your client without a login.', 'nk-outbound-tracker' ) . '</span>';
	}
	echo '</p>';
	nkot_out( nkot_report_body( $rg ) );
	echo '</div>';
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
	if ( isset( $_POST['nkot_test_mail'] ) && check_admin_referer( 'nkot_test_mail' ) ) {
		$to_ = nkot_report_recipients();
		$td  = current_time( 'Y-m-d' );
		$ok_ = $to_ && nkot_send_report( nkot_make_range( gmdate( 'Y-m-d', strtotime( "$td -6 days" ) ), $td, '7' ), $to_ );
		echo '<div class="notice ' . ( $ok_ ? 'notice-success' : 'notice-error' ) . '"><p>' . esc_html( $ok_ ? __( 'Test report sent.', 'nk-outbound-tracker' ) : __( 'Could not send. Add at least one valid email address, save, and try again.', 'nk-outbound-tracker' ) ) . '</p></div>';
	}
	$o                = nkot_opt();
	$o['regen_token'] = 0;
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
	echo '</table><h2>' . esc_html__( 'Client report', 'nk-outbound-tracker' ) . '</h2><table class="form-table" role="presentation">';
	nkot_field( $o, 'report_title', __( 'Report title', 'nk-outbound-tracker' ), __( 'Shown at the top of the report, for example <code>SEO traffic report</code>.', 'nk-outbound-tracker' ) );
	nkot_field( $o, 'report_client', __( 'Client name', 'nk-outbound-tracker' ) );
	nkot_field( $o, 'report_by', __( 'Prepared by', 'nk-outbound-tracker' ), __( 'Your name or agency.', 'nk-outbound-tracker' ) );
	nkot_field( $o, 'public_report', __( 'Private report link', 'nk-outbound-tracker' ), __( 'Anyone with the secret link can open a live read-only report without logging in. The page is not indexed by search engines.', 'nk-outbound-tracker' ), 'check' );
	if ( $o['public_report'] && $o['report_token'] ) {
		echo '<tr><th scope="row">' . esc_html__( 'Your link', 'nk-outbound-tracker' ) . '</th><td><input type="text" readonly class="large-text code" value="' . esc_attr( nkot_public_url( 30 ) ) . '" data-nkot-select="1"></td></tr>';
	}
	nkot_field( $o, 'regen_token', __( 'Make a new link', 'nk-outbound-tracker' ), __( 'Tick and save to create a new secret link. The old link stops working.', 'nk-outbound-tracker' ), 'check' );
	echo '</table><h2>' . esc_html__( 'Email reports', 'nk-outbound-tracker' ) . '</h2><table class="form-table" role="presentation">';
	nkot_field( $o, 'email_to', __( 'Send to', 'nk-outbound-tracker' ), __( 'Up to five email addresses, separated by commas. Weekly reports go out on Monday, monthly reports on the 1st.', 'nk-outbound-tracker' ) );
	echo '<tr><th scope="row"><label for="nkot-email_freq">' . esc_html__( 'How often', 'nk-outbound-tracker' ) . '</label></th><td><select id="nkot-email_freq" name="nkot_settings[email_freq]">';
	foreach ( array( 'off' => __( 'Off', 'nk-outbound-tracker' ), 'weekly' => __( 'Weekly', 'nk-outbound-tracker' ), 'monthly' => __( 'Monthly', 'nk-outbound-tracker' ) ) as $fk => $fl ) {
		echo '<option value="' . esc_attr( $fk ) . '"' . selected( $o['email_freq'], $fk, false ) . '>' . esc_html( $fl ) . '</option>';
	}
	echo '</select></td></tr>';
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
	echo '<form method="post">';
	wp_nonce_field( 'nkot_test_mail' );
	echo '<p><button class="button" name="nkot_test_mail" value="1">' . esc_html__( 'Send a test report now (last 7 days)', 'nk-outbound-tracker' ) . '</button> <span class="description">' . esc_html__( 'Uses the saved email addresses.', 'nk-outbound-tracker' ) . '</span></p></form>';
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
		$head = array( 'clicked_at', 'page_path', 'page_title', 'page_group', 'link_text', 'link_kind', 'dest_url', 'utm_source', 'utm_medium', 'utm_campaign', 'utm_content', 'utm_term', 'channel', 'entry_ref', 'device', 'browser', 'os', 'visitor', 'landing_path', 'session_pages', 'secs_to_click', 'lang', 'dest_path' );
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
