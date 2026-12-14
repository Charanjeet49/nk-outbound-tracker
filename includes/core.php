<?php
/**
 * Settings, helpers and classification functions.
 *
 * @package NK_Outbound_Tracker
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Default settings.
 *
 * @return array
 */
function nkot_defaults() {
	$host = wp_parse_url( home_url(), PHP_URL_HOST );
	return array(
		'hosts'               => '',
		'auto_utm'            => 1,
		'utm_source'          => $host ? preg_replace( '/^www\./', '', $host ) : 'website',
		'utm_medium'          => 'website',
		'cta_selectors'       => '[data-nkot-cta], .nkot-cta',
		'rewrite_rules'       => '',
		'group_rules'         => '',
		'exclude_admins'      => 1,
		'respect_dnt'         => 1,
		'require_consent'     => 0,
		'track_views'         => 1,
		'retention_days'      => 365,
		'delete_on_uninstall' => 0,
		'report_title'        => '',
		'report_client'       => '',
		'report_by'           => '',
		'public_report'       => 0,
		'report_token'        => '',
		'email_to'            => '',
		'email_freq'          => 'off',
	);
}

/**
 * Read one setting, or all settings when no key is given.
 *
 * @param string|null $key Setting key.
 * @return mixed
 */
function nkot_opt( $key = null ) {
	$o = wp_parse_args( get_option( 'nkot_settings', array() ), nkot_defaults() );
	if ( null === $key ) {
		return $o;
	}
	return isset( $o[ $key ] ) ? $o[ $key ] : null;
}

/**
 * Read a sanitized server variable.
 *
 * @param string $key $_SERVER key.
 * @return string
 */
function nkot_server( $key ) {
	return isset( $_SERVER[ $key ] ) ? sanitize_text_field( wp_unslash( $_SERVER[ $key ] ) ) : '';
}

/**
 * Table name for a plugin table.
 *
 * @param string $name clicks|views.
 * @return string
 */
function nkot_table( $name ) {
	global $wpdb;
	return $wpdb->prefix . 'nkot_' . $name;
}

/**
 * Destination hosts from settings.
 *
 * @return string[]
 */
function nkot_hosts() {
	$list = preg_split( '/[\s,]+/', strtolower( (string) nkot_opt( 'hosts' ) ), -1, PREG_SPLIT_NO_EMPTY );
	$list = array_map(
		function ( $x ) {
			return preg_replace( '#^https?://#', '', trim( $x, '/' ) );
		},
		$list
	);
	return array_values( array_unique( array_filter( $list ) ) );
}

/**
 * Whether a host (or one of its subdomains) is a tracked destination.
 *
 * @param string $host Host name.
 * @return bool
 */
function nkot_host_allowed( $host ) {
	$host = strtolower( (string) $host );
	foreach ( nkot_hosts() as $h ) {
		if ( $host === $h || substr( $host, -strlen( $h ) - 1 ) === '.' . $h ) {
			return true;
		}
	}
	return false;
}

/**
 * Activation: tables, default settings, daily cleanup.
 */
function nkot_activate() {
	nkot_install_tables();
	if ( ! get_option( 'nkot_settings' ) ) {
		add_option( 'nkot_settings', nkot_defaults() );
	}
	if ( ! wp_next_scheduled( 'nkot_daily' ) ) {
		wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'nkot_daily' );
	}
}

/**
 * Deactivation: stop the daily cleanup.
 */
function nkot_deactivate() {
	wp_clear_scheduled_hook( 'nkot_daily' );
	wp_clear_scheduled_hook( 'nkot_report_tick' );
}

/**
 * Create or update the database tables.
 */
function nkot_install_tables() {
	global $wpdb;
	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	$cc     = $wpdb->get_charset_collate();
	$clicks = nkot_table( 'clicks' );
	$views  = nkot_table( 'views' );
	dbDelta(
		"CREATE TABLE {$clicks} (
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
		sid varchar(16) NOT NULL DEFAULT '',
		landing_path varchar(300) NOT NULL DEFAULT '',
		session_pages smallint(5) unsigned NOT NULL DEFAULT 0,
		secs_to_click int(10) unsigned NOT NULL DEFAULT 0,
		lang varchar(10) NOT NULL DEFAULT '',
		dest_path varchar(190) NOT NULL DEFAULT '',
		PRIMARY KEY  (id),
		KEY day (day),
		KEY sid (sid),
		KEY landing (landing_path(100)),
		KEY page_path (page_path(100)),
		KEY visitor (visitor),
		KEY channel (channel)
	) {$cc};"
	);
	dbDelta(
		"CREATE TABLE {$views} (
		day date NOT NULL,
		page_path varchar(190) NOT NULL,
		page_title varchar(200) NOT NULL DEFAULT '',
		page_group varchar(80) NOT NULL DEFAULT '',
		channel varchar(20) NOT NULL DEFAULT '',
		device varchar(12) NOT NULL DEFAULT '',
		views int(10) unsigned NOT NULL DEFAULT 0,
		sessions int(10) unsigned NOT NULL DEFAULT 0,
		PRIMARY KEY  (day,page_path,channel,device)
	) {$cc};"
	);
	update_option( 'nkot_db_version', NKOT_VERSION );
}

add_action(
	'plugins_loaded',
	function () {
		if ( get_option( 'nkot_db_version' ) !== NKOT_VERSION ) {
			nkot_install_tables();
		}
	}
);

add_action( 'nkot_daily', 'nkot_purge_old' );

/* ---------- classification helpers ---------- */

/**
 * Device type from a user agent.
 *
 * @param string $ua User agent.
 * @return string
 */
function nkot_device( $ua ) {
	if ( preg_match( '/ipad|tablet|kindle|silk/i', $ua ) ) {
		return 'tablet';
	}
	if ( preg_match( '/mobi|android|iphone|ipod/i', $ua ) ) {
		return 'mobile';
	}
	return 'desktop';
}

/**
 * Browser name from a user agent.
 *
 * @param string $ua User agent.
 * @return string
 */
function nkot_browser( $ua ) {
	$map = array(
		'Edg'            => 'Edge',
		'OPR'            => 'Opera',
		'SamsungBrowser' => 'Samsung',
		'Firefox'        => 'Firefox',
		'CriOS'          => 'Chrome',
		'Chrome'         => 'Chrome',
		'Safari'         => 'Safari',
	);
	foreach ( $map as $k => $v ) {
		if ( false !== stripos( $ua, $k ) ) {
			return $v;
		}
	}
	return 'Other';
}

/**
 * Operating system from a user agent.
 *
 * @param string $ua User agent.
 * @return string
 */
function nkot_os( $ua ) {
	$map = array(
		'Windows' => 'Windows',
		'Android' => 'Android',
		'iPhone'  => 'iOS',
		'iPad'    => 'iOS',
		'Mac OS'  => 'macOS',
		'Linux'   => 'Linux',
	);
	foreach ( $map as $k => $v ) {
		if ( false !== stripos( $ua, $k ) ) {
			return $v;
		}
	}
	return 'Other';
}

/**
 * Whether a user agent looks like a bot.
 *
 * @param string $ua User agent.
 * @return bool
 */
function nkot_is_bot( $ua ) {
	return '' === $ua || (bool) preg_match( '/bot|crawl|spider|slurp|headless|lighthouse|pagespeed|gtmetrix|curl|wget|python|monitor|preview|facebookexternalhit/i', $ua );
}

/**
 * Traffic channel from the entry referrer.
 *
 * @param string $ref Referrer host or "utm:source".
 * @return string
 */
function nkot_channel( $ref ) {
	$ref = strtolower( (string) $ref );
	if ( '' === $ref || '(direct)' === $ref ) {
		return 'direct';
	}
	if ( 0 === strpos( $ref, 'utm:' ) ) {
		$s = substr( $ref, 4 );
		if ( preg_match( '/google|bing|yahoo|duck|baidu|yandex|organic/', $s ) ) {
			return 'organic';
		}
		if ( preg_match( '/facebook|instagram|twitter|x\.com|linkedin|youtube|whatsapp|telegram|pinterest|reddit|social/', $s ) ) {
			return 'social';
		}
		if ( preg_match( '/cpc|ads|paid/', $s ) ) {
			return 'paid';
		}
		if ( preg_match( '/mail|newsletter/', $s ) ) {
			return 'email';
		}
		return 'campaign';
	}
	if ( preg_match( '/(^|\.)(google|bing|yahoo|duckduckgo|baidu|yandex|ecosia|brave|startpage|qwant)\./', $ref ) ) {
		return 'organic';
	}
	if ( preg_match( '/facebook|fb\.|instagram|t\.co$|twitter|x\.com|linkedin|lnkd|youtube|youtu\.be|whatsapp|telegram|t\.me|pinterest|reddit/', $ref ) ) {
		return 'social';
	}
	$own = wp_parse_url( home_url(), PHP_URL_HOST );
	if ( $own && false !== strpos( $ref, preg_replace( '/^www\./', '', $own ) ) ) {
		return 'direct';
	}
	return 'referral';
}

/**
 * Search engine name from an entry referrer ("google.com", "utm:bing").
 *
 * @param string $ref Referrer host or "utm:source".
 * @return string
 */
function nkot_engine( $ref ) {
	$ref = strtolower( (string) $ref );
	$map = array(
		'google'     => 'Google',
		'bing'       => 'Bing',
		'duckduckgo' => 'DuckDuckGo',
		'yahoo'      => 'Yahoo',
		'baidu'      => 'Baidu',
		'yandex'     => 'Yandex',
		'ecosia'     => 'Ecosia',
		'brave'      => 'Brave',
		'startpage'  => 'Startpage',
		'qwant'      => 'Qwant',
	);
	foreach ( $map as $k => $v ) {
		if ( false !== strpos( $ref, $k ) ) {
			return $v;
		}
	}
	return 'Other';
}

/**
 * Check a user supplied regular expression body.
 *
 * @param string $body Pattern without delimiters.
 * @return bool
 */
function nkot_regex_ok( $body ) {
	$body = str_replace( '~', '\~', $body );
	// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- validating a user supplied pattern.
	return false !== @preg_match( '~' . $body . '~', '' );
}

/**
 * Page group (section) for a path.
 *
 * @param string $path Request path.
 * @param string $type Page type.
 * @return string
 */
function nkot_group_for( $path, $type ) {
	$path = trim( $path, '/' );
	if ( '' === $path ) {
		return 'Home';
	}
	foreach ( preg_split( '/\r?\n/', (string) nkot_opt( 'group_rules' ) ) as $line ) {
		$bits = explode( '|', $line, 2 );
		if ( 2 !== count( $bits ) || '' === trim( $bits[0] ) ) {
			continue;
		}
		$body = str_replace( '~', '\~', trim( $bits[0] ) );
		if ( nkot_regex_ok( trim( $bits[0] ) ) && preg_match( '~' . $body . '~', $path ) ) {
			return mb_substr( trim( $bits[1] ), 0, 80 );
		}
	}
	if ( 'post' === $type ) {
		return 'Blog posts';
	}
	$parts = explode( '/', $path );
	if ( count( $parts ) >= 2 ) {
		$w = explode( '-', end( $parts ) );
		return mb_substr( ucfirst( $parts[0] ) . ': ' . ucwords( implode( ' ', array_slice( $w, 0, 2 ) ) ), 0, 80 );
	}
	return mb_substr( ucwords( str_replace( '-', ' ', $parts[0] ) ), 0, 80 );
}

/**
 * Daily salted hash of IP and user agent. The IP itself is never stored.
 *
 * @return string
 */
function nkot_ip_hash() {
	return substr( hash_hmac( 'sha256', nkot_server( 'REMOTE_ADDR' ) . '|' . nkot_server( 'HTTP_USER_AGENT' ) . '|' . current_time( 'Y-m-d' ), wp_salt( 'auth' ) ), 0, 16 );
}

/**
 * URL-safe slug.
 *
 * @param string $s Text.
 * @return string
 */
function nkot_slug( $s ) {
	return substr( trim( preg_replace( '/[^a-z0-9]+/', '-', strtolower( remove_accents( (string) $s ) ) ), '-' ), 0, 80 );
}

/**
 * Suggested text for the site privacy policy.
 */
add_action(
	'admin_init',
	function () {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}
		$text  = '<h2>' . esc_html__( 'Outbound link tracking', 'nk-outbound-tracker' ) . '</h2>';
		$text .= '<p>' . esc_html__( 'This site counts clicks on links to selected partner sites or apps and the page views that lead to them. A random visitor ID is stored in a first-party cookie named nkot_v for up to one year. The IP address is never stored: only a short one-way hash that changes every day is kept. Browser type, device type, the page, the button clicked and the source of the visit (for example a search engine) are stored. No data is sent to any third party by this plugin. Visitors who send a Do Not Track signal are not tracked. Data is deleted automatically after the retention period set by the site owner.', 'nk-outbound-tracker' ) . '</p>';
		wp_add_privacy_policy_content( 'NK Outbound Tracker', wp_kses_post( $text ) );
	}
);
