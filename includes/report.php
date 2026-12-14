<?php
/**
 * Private client report link and scheduled email reports.
 *
 * @package NK_Outbound_Tracker
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Create the secret token for the private report link if it is missing.
 *
 * @param bool $force Create a new one even if one exists.
 * @return string
 */
function nkot_ensure_token( $force = false ) {
	$o = get_option( 'nkot_settings', array() );
	$o = is_array( $o ) ? $o : array();
	if ( $force || empty( $o['report_token'] ) ) {
		$o['report_token'] = wp_generate_password( 32, false, false );
		update_option( 'nkot_settings', $o );
	}
	return (string) $o['report_token'];
}

/**
 * Address of the private report.
 *
 * @param int $days 7, 30 or 90.
 * @return string Empty when the private link is turned off.
 */
function nkot_public_url( $days = 30 ) {
	if ( ! nkot_opt( 'public_report' ) || ! nkot_opt( 'report_token' ) ) {
		return '';
	}
	return add_query_arg(
		array(
			'nkot_report' => nkot_opt( 'report_token' ),
			'days'        => $days,
		),
		home_url( '/' )
	);
}

/* ---------- private report page (no login, secret link) ---------- */
add_action(
	'template_redirect',
	function () {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- the secret token in the link is the credential.
		if ( ! isset( $_GET['nkot_report'] ) ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- the secret token in the link is the credential.
		$given = sanitize_text_field( wp_unslash( $_GET['nkot_report'] ) );
		$token = (string) nkot_opt( 'report_token' );
		nocache_headers();
		header( 'X-Robots-Tag: noindex, nofollow' );
		header( 'Referrer-Policy: no-referrer' );
		header( 'X-LiteSpeed-Cache-Control: no-cache' );
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- standard constant that page cache plugins look for.
			define( 'DONOTCACHEPAGE', true );
		}
		if ( ! nkot_opt( 'public_report' ) || '' === $token || ! hash_equals( $token, $given ) ) {
			status_header( 404 );
			wp_die( esc_html__( 'This report link is not valid.', 'nk-outbound-tracker' ), esc_html__( 'Not found', 'nk-outbound-tracker' ), array( 'response' => 404 ) );
		}
		$days = (int) nkot_get( 'days', '30' );
		$days = in_array( $days, array( 7, 30, 90 ), true ) ? $days : 30;
		$to   = current_time( 'Y-m-d' );
		$from = gmdate( 'Y-m-d', strtotime( "$to -" . ( $days - 1 ) . ' days' ) );
		$rg   = nkot_make_range( $from, $to, (string) $days );
		wp_enqueue_style( 'nkot-admin', NKOT_URL . 'assets/admin.css', array(), NKOT_VERSION );
		wp_enqueue_script( 'nkot-admin', NKOT_URL . 'assets/admin.js', array(), NKOT_VERSION, true );
		$title = nkot_opt( 'report_title' );
		$title = '' !== $title ? $title : __( 'SEO traffic report', 'nk-outbound-tracker' );
		?>
<!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
<meta charset="<?php bloginfo( 'charset' ); ?>">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title><?php echo esc_html( $title . ' - ' . get_bloginfo( 'name' ) ); ?></title>
		<?php wp_print_styles( 'nkot-admin' ); ?>
</head>
<body class="nkot-public">
<div class="nkot nkot-publicwrap">
<p class="nkot-noprint">
		<?php
		foreach ( array( 7, 30, 90 ) as $d ) {
			/* translators: %d: number of days */
			$label = sprintf( __( 'Last %d days', 'nk-outbound-tracker' ), $d );
			echo '<a class="button' . ( $d === $days ? ' button-primary' : '' ) . '" href="' . esc_url( add_query_arg( array( 'nkot_report' => $token, 'days' => $d ), home_url( '/' ) ) ) . '">' . esc_html( $label ) . '</a> ';
		}
		?>
<button type="button" class="button" data-nkot-print="1"><?php esc_html_e( 'Print or save as PDF', 'nk-outbound-tracker' ); ?></button>
</p>
<div class="nkot-report">
		<?php nkot_out( nkot_report_body( $rg ) ); ?>
</div>
</div>
		<?php wp_print_scripts( 'nkot-admin' ); ?>
</body>
</html>
		<?php
		exit;
	},
	0
);

/* ---------- email reports ---------- */

/**
 * Valid recipient addresses from settings (at most five).
 *
 * @return string[]
 */
function nkot_report_recipients() {
	$out = array();
	foreach ( preg_split( '/[\s,;]+/', (string) nkot_opt( 'email_to' ), -1, PREG_SPLIT_NO_EMPTY ) as $m ) {
		$m = sanitize_email( $m );
		if ( $m && is_email( $m ) ) {
			$out[] = $m;
		}
	}
	return array_slice( array_unique( $out ), 0, 5 );
}

/**
 * HTML for the email, with inline styles so mail apps show it correctly.
 *
 * @param array $rg Range.
 * @return string
 */
function nkot_email_html( $rg ) {
	$t     = nkot_q_totals( $rg['from'], $rg['to'] );
	$p     = nkot_q_totals( $rg['pf'], $rg['pt'] );
	$site  = (string) wp_parse_url( home_url(), PHP_URL_HOST );
	$hosts = nkot_hosts();
	$dest  = $hosts ? $hosts[0] : '';
	$title = nkot_opt( 'report_title' );
	$title = '' !== $title ? $title : __( 'SEO traffic report', 'nk-outbound-tracker' );
	$chg   = function ( $now, $prev ) {
		if ( $prev <= 0 ) {
			return $now > 0 ? __( 'new', 'nk-outbound-tracker' ) : '0%';
		}
		$x = (int) round( ( $now - $prev ) / $prev * 100 );
		return ( $x > 0 ? '+' : '' ) . $x . '%';
	};
	$cell  = function ( $label, $value, $delta = '' ) {
		return '<td style="padding:12px;border:1px solid #e3e3e3;background:#fff;width:33%;vertical-align:top"><div style="font-size:11px;color:#666;text-transform:uppercase;letter-spacing:.04em">' . esc_html( $label ) . '</div><div style="font-size:24px;font-weight:700;color:#142b6e;margin:4px 0">' . esc_html( $value ) . '</div><div style="font-size:12px;color:#666">' . esc_html( $delta ) . '</div></td>';
	};
	$h  = '<div style="font-family:Arial,Helvetica,sans-serif;max-width:640px;margin:0 auto;color:#2a2320">';
	$h .= '<h2 style="margin:0 0 4px;color:#142b6e">' . esc_html( $title ) . '</h2>';
	$h .= '<p style="margin:0 0 14px;color:#666;font-size:13px">' . esc_html( $site . ( $dest ? ' to ' . $dest : '' ) . ': ' . date_i18n( 'j M Y', strtotime( $rg['from'] ) ) . ' - ' . date_i18n( 'j M Y', strtotime( $rg['to'] ) ) ) . '</p>';
	$h .= '<table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="border-collapse:collapse;margin-bottom:14px"><tr>';
	$h .= $cell( __( 'Outbound clicks', 'nk-outbound-tracker' ), number_format_i18n( $t['clicks'] ), $chg( $t['clicks'], $p['clicks'] ) );
	$h .= $cell( __( 'Visitors sent', 'nk-outbound-tracker' ), number_format_i18n( $t['visitors'] ), $chg( $t['visitors'], $p['visitors'] ) );
	$h .= $cell( __( 'From search', 'nk-outbound-tracker' ), number_format_i18n( $t['organic'] ), $chg( $t['organic'], $p['organic'] ) );
	$h .= '</tr><tr>';
	$h .= $cell( __( 'Visits', 'nk-outbound-tracker' ), number_format_i18n( $t['sessions'] ), $chg( $t['sessions'], $p['sessions'] ) );
	$h .= $cell( __( 'Page views', 'nk-outbound-tracker' ), number_format_i18n( $t['views'] ), $chg( $t['views'], $p['views'] ) );
	$h .= $cell( __( 'Visits that clicked', 'nk-outbound-tracker' ), $t['conv_rate'] . '%', $chg( $t['conv_rate'], $p['conv_rate'] ) );
	$h .= '</tr></table>';
	$h .= '<h3 style="color:#142b6e;margin:16px 0 6px">' . esc_html__( 'Key findings', 'nk-outbound-tracker' ) . '</h3><ul style="padding-left:18px;line-height:1.6">';
	foreach ( nkot_insights( $rg ) as $line ) {
		$h .= '<li>' . esc_html( $line ) . '</li>';
	}
	$h .= '</ul>';
	$land = nkot_q_landing( $rg['from'], $rg['to'], true, 5 );
	if ( $land ) {
		$h .= '<h3 style="color:#142b6e;margin:16px 0 6px">' . esc_html__( 'Top search landing pages', 'nk-outbound-tracker' ) . '</h3><table width="100%" cellspacing="0" cellpadding="6" style="border-collapse:collapse;font-size:13px"><tr style="background:#f3f3f3"><th align="left">' . esc_html__( 'Page', 'nk-outbound-tracker' ) . '</th><th align="right">' . esc_html__( 'Visits', 'nk-outbound-tracker' ) . '</th><th align="right">' . esc_html__( 'Clicked', 'nk-outbound-tracker' ) . '</th></tr>';
		foreach ( $land as $l ) {
			$h .= '<tr><td style="border-bottom:1px solid #eee">' . esc_html( $l['k'] ) . '</td><td align="right" style="border-bottom:1px solid #eee">' . (int) $l['ent'] . '</td><td align="right" style="border-bottom:1px solid #eee">' . (int) $l['conv'] . '</td></tr>';
		}
		$h .= '</table>';
	}
	$url = nkot_public_url( 30 );
	if ( $url ) {
		$h .= '<p style="margin:20px 0"><a href="' . esc_url( $url ) . '" style="background:#b01a5c;color:#fff;padding:10px 18px;border-radius:4px;text-decoration:none">' . esc_html__( 'Open the full live report', 'nk-outbound-tracker' ) . '</a></p>';
	}
	$h .= '<p style="color:#888;font-size:11px">' . esc_html__( 'Sent by NK Outbound Tracker. Clicks are counted from the website to the destination and tagged with UTM parameters.', 'nk-outbound-tracker' ) . '</p></div>';
	return $h;
}

/**
 * Send the email report.
 *
 * @param array    $rg Range.
 * @param string[] $to Recipients.
 * @return bool
 */
function nkot_send_report( $rg, $to ) {
	if ( ! $to ) {
		return false;
	}
	$site = (string) wp_parse_url( home_url(), PHP_URL_HOST );
	/* translators: 1: site, 2: start date, 3: end date */
	$subject = sprintf( __( 'SEO traffic report for %1$s: %2$s to %3$s', 'nk-outbound-tracker' ), $site, $rg['from'], $rg['to'] );
	$body    = nkot_email_html( $rg );
	return wp_mail( $to, $subject, $body, array( 'Content-Type: text/html; charset=UTF-8' ) );
}

/**
 * Daily check: send the weekly report on Monday or the monthly report on the 1st.
 */
function nkot_report_tick() {
	$freq = nkot_opt( 'email_freq' );
	$to   = nkot_report_recipients();
	if ( ! $to || ! in_array( $freq, array( 'weekly', 'monthly' ), true ) ) {
		return;
	}
	$today = current_time( 'Y-m-d' );
	if ( get_option( 'nkot_last_report' ) === $today ) {
		return;
	}
	if ( 'weekly' === $freq && 1 === (int) current_time( 'N' ) ) {
		$rg = nkot_make_range( gmdate( 'Y-m-d', strtotime( "$today -7 days" ) ), gmdate( 'Y-m-d', strtotime( "$today -1 day" ) ), '7' );
	} elseif ( 'monthly' === $freq && 1 === (int) current_time( 'j' ) ) {
		$first = gmdate( 'Y-m-01', strtotime( "$today -1 month" ) );
		$rg    = nkot_make_range( $first, gmdate( 'Y-m-t', strtotime( $first ) ), 'month' );
	} else {
		return;
	}
	update_option( 'nkot_last_report', $today );
	nkot_send_report( $rg, $to );
}
add_action( 'nkot_report_tick', 'nkot_report_tick' );

add_action(
	'init',
	function () {
		if ( ! wp_next_scheduled( 'nkot_report_tick' ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'nkot_report_tick' );
		}
	}
);
