<?php
/**
 * Shared rendering: cards, charts, tables, insights and the report body.
 * Used by the dashboard, the private report link and the email report.
 *
 * @package NK_Outbound_Tracker
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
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
		'h2'       => $c,
		'ul'       => $c,
		'li'       => $c,
		'em'       => $c,
		'strong'   => $c,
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
 * Bars (left axis) and a line (right axis) per day as inline SVG.
 *
 * @param array  $rows     Rows from nkot_daily().
 * @param string $bar      Key for the bars.
 * @param string $line     Key for the line.
 * @param string $bar_lbl  Legend text for the bars.
 * @param string $line_lbl Legend text for the line.
 * @return string
 */
function nkot_chart( $rows, $bar = 'c', $line = 'v', $bar_lbl = '', $line_lbl = '' ) {
	$n = count( $rows );
	if ( ! $n ) {
		return '';
	}
	$bar_lbl  = '' !== $bar_lbl ? $bar_lbl : __( 'Clicks (left axis)', 'nk-outbound-tracker' );
	$line_lbl = '' !== $line_lbl ? $line_lbl : __( 'Page views (right axis)', 'nk-outbound-tracker' );
	$W        = 920;
	$H        = 270;
	$L        = 44;
	$R        = 44;
	$T        = 16;
	$B        = 34;
	$mc       = max( 1, max( array_column( $rows, $bar ) ) );
	$mv       = max( 1, max( array_column( $rows, $line ) ) );
	$iw       = $W - $L - $R;
	$ih       = $H - $T - $B;
	$bw       = max( 2, $iw / $n * 0.62 );
	$s        = '<svg class="nkot-chart" viewBox="0 0 ' . (int) $W . ' ' . (int) $H . '" role="img" aria-label="' . esc_attr( $bar_lbl . ' / ' . $line_lbl ) . '">';
	for ( $i = 0; $i <= 4; $i++ ) {
		$y  = $T + $ih - $ih * $i / 4;
		$s .= '<line x1="' . (int) $L . '" x2="' . (int) ( $W - $R ) . '" y1="' . esc_attr( round( $y, 1 ) ) . '" y2="' . esc_attr( round( $y, 1 ) ) . '" class="g"/>';
		$s .= '<text x="' . (int) ( $L - 6 ) . '" y="' . esc_attr( round( $y + 4, 1 ) ) . '" text-anchor="end" class="a">' . esc_html( round( $mc * $i / 4 ) ) . '</text>';
		$s .= '<text x="' . (int) ( $W - $R + 6 ) . '" y="' . esc_attr( round( $y + 4, 1 ) ) . '" class="a2">' . esc_html( round( $mv * $i / 4 ) ) . '</text>';
	}
	$pts = array();
	foreach ( $rows as $i => $r ) {
		$x     = $L + $iw * ( $i + 0.5 ) / $n;
		$h     = $ih * $r[ $bar ] / $mc;
		/* translators: 1: date, 2: bar value, 3: line value */
		$tip   = sprintf( __( '%1$s: %2$d / %3$d', 'nk-outbound-tracker' ), $r['d'], $r[ $bar ], $r[ $line ] );
		$s    .= '<rect x="' . esc_attr( round( $x - $bw / 2, 1 ) ) . '" y="' . esc_attr( round( $T + $ih - $h, 1 ) ) . '" width="' . esc_attr( round( $bw, 1 ) ) . '" height="' . esc_attr( round( $h, 1 ) ) . '" rx="2" class="bar"><title>' . esc_html( $tip ) . '</title></rect>';
		$pts[] = round( $x, 1 ) . ',' . round( $T + $ih - $ih * $r[ $line ] / $mv, 1 );
		if ( $n <= 14 || 0 === $i % (int) ceil( $n / 8 ) ) {
			$s .= '<text x="' . esc_attr( round( $x, 1 ) ) . '" y="' . (int) ( $H - 12 ) . '" text-anchor="middle" class="a">' . esc_html( gmdate( 'd M', strtotime( $r['d'] ) ) ) . '</text>';
		}
	}
	$s .= '<polyline points="' . esc_attr( implode( ' ', $pts ) ) . '" class="ln"/></svg>';
	$s .= '<p class="nkot-legend"><i class="b"></i> ' . esc_html( $bar_lbl ) . ' <i class="l"></i> ' . esc_html( $line_lbl ) . '</p>';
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
 * Build a range array from two dates.
 *
 * @param string $from Start date Y-m-d.
 * @param string $to   End date Y-m-d.
 * @param string $r    Range key.
 * @return array
 */
function nkot_make_range( $from, $to, $r = 'custom' ) {
	$days = (int) round( ( strtotime( $to ) - strtotime( $from ) ) / DAY_IN_SECONDS ) + 1;
	$pt   = gmdate( 'Y-m-d', strtotime( "$from -1 day" ) );
	$pf   = gmdate( 'Y-m-d', strtotime( "$pt -" . ( $days - 1 ) . ' days' ) );
	return array( 'r' => $r, 'from' => $from, 'to' => $to, 'days' => $days, 'pf' => $pf, 'pt' => $pt );
}

/**
 * Seconds as "1m 20s".
 *
 * @param int $s Seconds.
 * @return string
 */
function nkot_fmt_secs( $s ) {
	$s = (int) $s;
	if ( $s < 60 ) {
		return $s . 's';
	}
	return floor( $s / 60 ) . 'm ' . ( $s % 60 ) . 's';
}

/**
 * Plain-language findings for a period.
 *
 * @param array $rg Range.
 * @return string[] Plain text sentences (escape on output).
 */
function nkot_insights( $rg ) {
	$t  = nkot_q_totals( $rg['from'], $rg['to'] );
	$p  = nkot_q_totals( $rg['pf'], $rg['pt'] );
	$o  = array();
	$hs = nkot_hosts();
	$d  = $hs ? $hs[0] : __( 'the destination', 'nk-outbound-tracker' );
	if ( ! $t['clicks'] ) {
		return array( __( 'No outbound clicks have been recorded in this period yet.', 'nk-outbound-tracker' ) );
	}
	if ( $p['clicks'] > 0 ) {
		$pc = (int) round( ( $t['clicks'] - $p['clicks'] ) / $p['clicks'] * 100 );
		if ( 0 !== $pc ) {
			/* translators: 1: destination, 2: up or down, 3: percent, 4: clicks now, 5: clicks before */
			$o[] = sprintf( __( 'Clicks to %1$s are %2$s %3$d%% compared with the previous period (%4$d now, %5$d before).', 'nk-outbound-tracker' ), $d, $pc > 0 ? __( 'up', 'nk-outbound-tracker' ) : __( 'down', 'nk-outbound-tracker' ), abs( $pc ), $t['clicks'], $p['clicks'] );
		}
	} else {
		/* translators: 1: number of clicks, 2: destination */
		$o[] = sprintf( _n( '%1$d click to %2$s was recorded in this period, with no data in the period before.', '%1$d clicks to %2$s were recorded in this period, with no data in the period before.', $t['clicks'], 'nk-outbound-tracker' ), $t['clicks'], $d );
	}
	$share = (int) round( $t['organic'] / $t['clicks'] * 100 );
	$eng   = nkot_q_engines( $rg['from'], $rg['to'] );
	if ( $t['organic'] ) {
		/* translators: 1: percent, 2: number of organic clicks */
		$line = sprintf( __( '%1$d%% of clicks (%2$d) came from visitors who found the website through a search engine.', 'nk-outbound-tracker' ), $share, $t['organic'] );
		if ( $eng ) {
			/* translators: 1: search engine name, 2: number of clicks */
			$line .= ' ' . sprintf( _n( '%1$s sends the most (%2$d click).', '%1$s sends the most (%2$d clicks).', $eng[0]['clicks'], 'nk-outbound-tracker' ), $eng[0]['k'], $eng[0]['clicks'] );
		}
		$o[] = $line;
	}
	$land = nkot_q_landing( $rg['from'], $rg['to'], true, 5 );
	foreach ( $land as $l ) {
		if ( $l['conv'] > 0 && $l['ent'] > 0 ) {
			/* translators: 1: page title, 2: visits from search, 3: visits that clicked, 4: percent */
			$o[] = sprintf( __( 'Best search landing page: "%1$s". %3$d of %2$d visits from search clicked through (%4$s%%).', 'nk-outbound-tracker' ), $l['k'], $l['ent'], $l['conv'], number_format_i18n( $l['rate'], 1 ) );
			break;
		}
	}
	if ( $t['sessions'] > 0 && $t['conv'] > 0 ) {
		/* translators: 1: percent of visits */
		$line = sprintf( __( '%s%% of all visits clicked through to the app.', 'nk-outbound-tracker' ), number_format_i18n( $t['conv_rate'], 1 ) );
		if ( $t['avg_secs'] > 0 ) {
			/* translators: 1: time, 2: pages */
			$line .= ' ' . sprintf( __( 'On average they clicked after %1$s and %2$s pages.', 'nk-outbound-tracker' ), nkot_fmt_secs( $t['avg_secs'] ), number_format_i18n( $t['avg_pages'], 1 ) );
		}
		$o[] = $line;
	}
	$tp   = nkot_time_patterns( $rg['from'], $rg['to'] );
	$best = array_keys( $tp['hours'], max( $tp['hours'] ), true );
	if ( max( $tp['hours'] ) > 0 && $best ) {
		/* translators: %s: hour such as 21:00 */
		$o[] = sprintf( __( 'Most clicks happen around %s (site time).', 'nk-outbound-tracker' ), sprintf( '%02d:00', $best[0] ) );
	}
	$dev = nkot_groupby_clicks( 'device', $rg['from'], $rg['to'], 3 );
	if ( $dev ) {
		/* translators: 1: device, 2: percent */
		$o[] = sprintf( __( '%1$s visitors make %2$d%% of the clicks.', 'nk-outbound-tracker' ), ucfirst( $dev[0]['k'] ), (int) round( $dev[0]['clicks'] / $t['clicks'] * 100 ) );
	}
	$btn = nkot_q_buttons( $rg['from'], $rg['to'] );
	if ( $btn && '' !== $btn[0]['k'] ) {
		/* translators: 1: button text, 2: clicks */
		$o[] = sprintf( _n( 'Top button: "%1$s" with %2$d click.', 'Top button: "%1$s" with %2$d clicks.', $btn[0]['clicks'], 'nk-outbound-tracker' ), $btn[0]['k'], $btn[0]['clicks'] );
	}
	return $o;
}

/**
 * KPI cards for the report.
 *
 * @param array $t Totals.
 * @param array $p Previous totals.
 * @return string
 */
function nkot_kpi_cards( $t, $p ) {
	$vs = __( 'vs previous period', 'nk-outbound-tracker' );
	$h  = '<div class="nkot-cards">';
	$h .= nkot_card( __( 'Visits (sessions)', 'nk-outbound-tracker' ), number_format_i18n( $t['sessions'] ), nkot_delta( $t['sessions'], $p['sessions'] ), $vs );
	$h .= nkot_card( __( 'Page views', 'nk-outbound-tracker' ), number_format_i18n( $t['views'] ), nkot_delta( $t['views'], $p['views'] ) );
	$h .= nkot_card( __( 'Outbound clicks', 'nk-outbound-tracker' ), number_format_i18n( $t['clicks'] ), nkot_delta( $t['clicks'], $p['clicks'] ) );
	$h .= nkot_card( __( 'Unique visitors sent', 'nk-outbound-tracker' ), number_format_i18n( $t['visitors'] ), nkot_delta( $t['visitors'], $p['visitors'] ) );
	$h .= nkot_card( __( 'Visits that clicked', 'nk-outbound-tracker' ), $t['conv_rate'] . '%', nkot_delta( $t['conv_rate'], $p['conv_rate'] ), __( 'of all visits', 'nk-outbound-tracker' ) );
	$h .= nkot_card( __( 'From organic search', 'nk-outbound-tracker' ), number_format_i18n( $t['organic'] ), nkot_delta( $t['organic'], $p['organic'] ), $t['clicks'] ? round( $t['organic'] / $t['clicks'] * 100 ) . '% ' . __( 'of clicks', 'nk-outbound-tracker' ) : '' );
	$h .= nkot_card( __( 'Time to click', 'nk-outbound-tracker' ), $t['avg_secs'] ? nkot_fmt_secs( $t['avg_secs'] ) : '-', '', __( 'average', 'nk-outbound-tracker' ) );
	$h .= nkot_card( __( 'Pages before click', 'nk-outbound-tracker' ), $t['avg_pages'] ? (string) $t['avg_pages'] : '-', '', __( 'average', 'nk-outbound-tracker' ) );
	return $h . '</div>';
}

/**
 * Table columns for landing page rows.
 *
 * @return array
 */
function nkot_landing_cols() {
	return array(
		array( __( 'Landing page', 'nk-outbound-tracker' ), 'k', 'text' ),
		array( __( 'Visits started', 'nk-outbound-tracker' ), 'ent', 'int' ),
		array( __( 'Visits that clicked', 'nk-outbound-tracker' ), 'conv', 'int' ),
		array( __( 'Rate %', 'nk-outbound-tracker' ), 'rate', 'pct' ),
	);
}

/**
 * Full report body. Shared by the admin tab, the private link and the email summary.
 *
 * @param array $rg Range.
 * @return string HTML (pass through nkot_out()).
 */
function nkot_report_body( $rg ) {
	$t     = nkot_q_totals( $rg['from'], $rg['to'] );
	$p     = nkot_q_totals( $rg['pf'], $rg['pt'] );
	$site  = (string) wp_parse_url( home_url(), PHP_URL_HOST );
	$hosts = nkot_hosts();
	$dest  = $hosts ? $hosts[0] : __( 'the destination', 'nk-outbound-tracker' );
	$title = nkot_opt( 'report_title' );
	$h     = '<h2>' . esc_html( '' !== $title ? $title : __( 'SEO traffic report', 'nk-outbound-tracker' ) ) . '</h2>';
	$meta  = array();
	if ( nkot_opt( 'report_client' ) ) {
		/* translators: %s: client name */
		$meta[] = sprintf( __( 'Prepared for %s', 'nk-outbound-tracker' ), nkot_opt( 'report_client' ) );
	}
	if ( nkot_opt( 'report_by' ) ) {
		/* translators: %s: agency or person name */
		$meta[] = sprintf( __( 'Prepared by %s', 'nk-outbound-tracker' ), nkot_opt( 'report_by' ) );
	}
	/* translators: 1: start date, 2: end date, 3: days */
	$meta[] = sprintf( __( '%1$s to %2$s (%3$d days)', 'nk-outbound-tracker' ), date_i18n( 'j M Y', strtotime( $rg['from'] ) ), date_i18n( 'j M Y', strtotime( $rg['to'] ) ), $rg['days'] );
	$h    .= '<p class="nkot-period">' . esc_html( implode( ' | ', $meta ) ) . '</p>';

	/* translators: 1: this site, 2: destination, 3: number of visitors, 4: number of clicks */
	$lead = sprintf( esc_html__( 'In this period %1$s sent %3$s to %2$s, in %4$s.', 'nk-outbound-tracker' ), esc_html( $site ), esc_html( $dest ), '<b>' . esc_html( sprintf( _n( '%s visitor', '%s visitors', $t['visitors'], 'nk-outbound-tracker' ), number_format_i18n( $t['visitors'] ) ) ) . '</b>', '<b>' . esc_html( sprintf( _n( '%s click', '%s clicks', $t['clicks'], 'nk-outbound-tracker' ), number_format_i18n( $t['clicks'] ) ) ) . '</b>' );
	$h   .= '<p class="nkot-lead">' . $lead . '</p>';

	$h .= '<div class="nkot-box"><h3>' . esc_html__( 'Key findings', 'nk-outbound-tracker' ) . '</h3><ul class="nkot-insights">';
	foreach ( nkot_insights( $rg ) as $line ) {
		$h .= '<li>' . esc_html( $line ) . '</li>';
	}
	$h .= '</ul></div>';
	$h .= nkot_kpi_cards( $t, $p );

	$daily = nkot_daily( $rg['from'], $rg['to'] );
	$h    .= '<div class="nkot-box"><h3>' . esc_html__( 'Visits and clicks per day', 'nk-outbound-tracker' ) . '</h3>' . nkot_chart( $daily, 'c', 's', __( 'Clicks to the app (left axis)', 'nk-outbound-tracker' ), __( 'Visits to the website (right axis)', 'nk-outbound-tracker' ) ) . '</div>';
	$h    .= '<div class="nkot-box"><h3>' . esc_html__( 'Search traffic per day', 'nk-outbound-tracker' ) . '</h3>' . nkot_chart( $daily, 'o', 'v', __( 'Clicks from search (left axis)', 'nk-outbound-tracker' ), __( 'Page views (right axis)', 'nk-outbound-tracker' ) ) . '</div>';

	$h .= '<div class="nkot-grid">';
	$h .= nkot_html_table( __( 'Search landing pages that send people to the app', 'nk-outbound-tracker' ), nkot_q_landing( $rg['from'], $rg['to'], true, 10 ), nkot_landing_cols(), __( 'Visits that started on this page from a search engine, and how many of those visits clicked through.', 'nk-outbound-tracker' ) );
	$h .= nkot_html_table(
		__( 'Search engines', 'nk-outbound-tracker' ),
		nkot_q_engines( $rg['from'], $rg['to'] ),
		array(
			array( __( 'Engine', 'nk-outbound-tracker' ), 'k', 'text' ),
			array( __( 'Clicks', 'nk-outbound-tracker' ), 'clicks', 'int' ),
			array( __( 'Visits that clicked', 'nk-outbound-tracker' ), 'conv', 'int' ),
		)
	);
	$h .= '</div><div class="nkot-grid">';
	$h .= nkot_html_table(
		__( 'Traffic sources', 'nk-outbound-tracker' ),
		nkot_q_channels( $rg['from'], $rg['to'] ),
		array(
			array( __( 'Channel', 'nk-outbound-tracker' ), 'k', 'text' ),
			array( __( 'Visits', 'nk-outbound-tracker' ), 'ses', 'int' ),
			array( __( 'Clicks', 'nk-outbound-tracker' ), 'clicks', 'int' ),
			array( __( 'Rate %', 'nk-outbound-tracker' ), 'rate', 'pct' ),
		)
	);
	$h .= nkot_html_table(
		__( 'Where the clicks land in the app', 'nk-outbound-tracker' ),
		nkot_groupby_clicks( 'dest_path', $rg['from'], $rg['to'], 10 ),
		array(
			array( __( 'App page', 'nk-outbound-tracker' ), 'k', 'text' ),
			array( __( 'Clicks', 'nk-outbound-tracker' ), 'clicks', 'int' ),
		)
	);
	$h .= '</div><div class="nkot-grid">';
	$cols = array(
		array( __( 'Page', 'nk-outbound-tracker' ), 'k', 'text' ),
		array( __( 'Views', 'nk-outbound-tracker' ), 'views', 'int' ),
		array( __( 'Clicks', 'nk-outbound-tracker' ), 'clicks', 'int' ),
		array( __( 'CTR %', 'nk-outbound-tracker' ), 'ctr', 'pct' ),
	);
	$gcol = $cols;
	$gcol[0][0] = __( 'Section', 'nk-outbound-tracker' );
	$h .= nkot_html_table( __( 'Best pages', 'nk-outbound-tracker' ), nkot_joined( 'page_path', $rg['from'], $rg['to'], 8 ), $cols );
	$h .= nkot_html_table( __( 'Best sections', 'nk-outbound-tracker' ), nkot_joined( 'page_group', $rg['from'], $rg['to'], 8 ), $gcol );
	$h .= '</div>';
	/* translators: 1: destination host, 2: utm_source value */
	$h .= '<p class="nkot-hint">' . esc_html( sprintf( __( 'How this is measured: every click on a link to %1$s is counted once and tagged with UTM parameters (utm_source=%2$s), so the same visits can be matched in the analytics of %1$s. A visit is one browser tab session. Bots are excluded and visitors are identified only by a random ID.', 'nk-outbound-tracker' ), $dest, nkot_opt( 'utm_source' ) ) ) . '</p>';
	return $h;
}
