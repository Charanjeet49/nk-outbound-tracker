<?php
/**
 * Public side: tracker script, link rewrite and REST endpoints.
 *
 * @package NK_Outbound_Tracker
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/* ---------- script on the public site ---------- */
add_action(
	'wp_enqueue_scripts',
	function () {
		if ( is_admin() || is_feed() || is_embed() || is_404() || is_search() ) {
			return;
		}
		if ( ! nkot_hosts() || ! apply_filters( 'nkot_tracking_enabled', true ) ) {
			return;
		}
		if ( nkot_opt( 'exclude_admins' ) && current_user_can( 'edit_posts' ) ) {
			return;
		}
		$uri  = nkot_server( 'REQUEST_URI' );
		$path = '/' . trim( (string) wp_parse_url( '' === $uri ? '/' : $uri, PHP_URL_PATH ), '/' );
		$path = '/' === $path ? '/' : $path . '/';
		if ( is_front_page() ) {
			$type = 'home';
		} elseif ( is_singular( 'post' ) ) {
			$type = 'post';
		} elseif ( is_page() ) {
			$type = 'page';
		} elseif ( is_archive() || is_home() ) {
			$type = 'archive';
		} else {
			$type = 'other';
		}
		$title = is_singular() ? get_the_title( get_queried_object_id() ) : wp_get_document_title();
		wp_enqueue_script( 'nkot-tracker', NKOT_URL . 'assets/tracker.js', array(), NKOT_VERSION, array( 'in_footer' => true, 'strategy' => 'defer' ) );
		wp_localize_script(
			'nkot-tracker',
			'NKOT',
			array(
				'rest'    => esc_url_raw( rest_url( 'nkot/v1/' ) ),
				'hosts'   => nkot_hosts(),
				'auto'    => (bool) nkot_opt( 'auto_utm' ),
				'source'  => nkot_opt( 'utm_source' ),
				'medium'  => nkot_opt( 'utm_medium' ),
				'cta'     => nkot_opt( 'cta_selectors' ),
				'views'   => (bool) nkot_opt( 'track_views' ),
				'dnt'     => (bool) nkot_opt( 'respect_dnt' ),
				'consent' => (bool) nkot_opt( 'require_consent' ),
				'path'    => $path,
				'pid'     => (int) get_queried_object_id(),
				'title'   => wp_strip_all_tags( $title ),
				'type'    => $type,
				'group'   => nkot_group_for( $path, $type ),
				'slug'    => nkot_slug( '' === trim( $path, '/' ) ? 'home' : basename( trim( $path, '/' ) ) ),
			)
		);
	}
);

/* ---------- link rewrite (server side, so every CTA points to the right landing URL) ---------- */
add_action(
	'template_redirect',
	function () {
		$rules = nkot_rewrite_rules();
		if ( ! $rules || is_feed() || is_embed() || is_robots() || is_trackback() ) {
			return;
		}
		ob_start(
			function ( $html ) use ( $rules ) {
				if ( false === stripos( $html, '<html' ) ) {
					return $html;
				}
				foreach ( $rules as $from => $to ) {
					$to_attr = esc_attr( $to );
					$html    = str_replace( array( 'href="' . $from . '"', "href='" . $from . "'", 'href="' . esc_attr( $from ) . '"' ), 'href="' . $to_attr . '"', $html );
				}
				return $html;
			}
		);
	},
	1
);

/**
 * Parsed rewrite rules, old URL => new URL.
 *
 * @return array
 */
function nkot_rewrite_rules() {
	$out = array();
	foreach ( preg_split( '/\r?\n/', (string) nkot_opt( 'rewrite_rules' ) ) as $line ) {
		$b = array_map( 'trim', explode( '|', $line, 2 ) );
		if ( 2 === count( $b ) && '' !== $b[0] && '' !== $b[1] && $b[0] !== $b[1] ) {
			$out[ $b[0] ] = $b[1];
		}
	}
	return $out;
}

/* ---------- REST endpoints (public by design: they only record anonymous statistics) ---------- */
add_action(
	'rest_api_init',
	function () {
		register_rest_route(
			'nkot/v1',
			'/c',
			array(
				'methods'             => 'POST',
				'callback'            => 'nkot_rest_click',
				'permission_callback' => '__return_true',
			)
		);
		register_rest_route(
			'nkot/v1',
			'/v',
			array(
				'methods'             => 'POST',
				'callback'            => 'nkot_rest_view',
				'permission_callback' => '__return_true',
			)
		);
	}
);

/**
 * Decode the JSON body, with a size limit.
 *
 * @param WP_REST_Request $req Request.
 * @return array
 */
function nkot_payload( $req ) {
	$body = (string) $req->get_body();
	if ( strlen( $body ) > 8192 ) {
		return array();
	}
	$d = json_decode( $body, true );
	return is_array( $d ) ? $d : array();
}

/**
 * Short sanitized string from the payload.
 *
 * @param array  $d Payload.
 * @param string $k Key.
 * @param int    $n Maximum length.
 * @return string
 */
function nkot_str( $d, $k, $n ) {
	return isset( $d[ $k ] ) && is_scalar( $d[ $k ] ) ? mb_substr( sanitize_text_field( (string) $d[ $k ] ), 0, $n ) : '';
}

/**
 * Empty success response.
 *
 * @return WP_REST_Response
 */
function nkot_ok() {
	return new WP_REST_Response( array( 'ok' => true ), 202 );
}

/**
 * Reject browser requests that come from another website.
 * Requests without an Origin header (older browsers, tools) are accepted.
 *
 * @return bool
 */
function nkot_same_origin() {
	$origin = nkot_server( 'HTTP_ORIGIN' );
	if ( '' === $origin ) {
		return true;
	}
	$a = strtolower( (string) wp_parse_url( $origin, PHP_URL_HOST ) );
	$b = strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
	return preg_replace( '/^www\./', '', $a ) === preg_replace( '/^www\./', '', $b );
}

/**
 * Fields shared by click and view requests, or null when the request must be ignored.
 *
 * @param array $d Payload.
 * @return array|null
 */
function nkot_common( $d ) {
	$ua = nkot_server( 'HTTP_USER_AGENT' );
	if ( nkot_is_bot( $ua ) ) {
		return null;
	}
	if ( nkot_opt( 'respect_dnt' ) && '1' === nkot_server( 'HTTP_DNT' ) ) {
		return null;
	}
	if ( ! nkot_same_origin() ) {
		return null;
	}
	$path = nkot_str( $d, 'path', 300 );
	if ( '' === $path || ! preg_match( '#^/[A-Za-z0-9/_\-.%~+]*$#', $path ) ) {
		return null;
	}
	$type = nkot_str( $d, 'type', 16 );
	$ref  = strtolower( nkot_str( $d, 'ref', 120 ) );
	$lp   = nkot_str( $d, 'lp', 300 );
	if ( ! preg_match( '#^/[A-Za-z0-9/_\-.%~+]*$#', $lp ) ) {
		$lp = '';
	}
	$grp  = nkot_str( $d, 'group', 80 );
	return array(
		'path'    => $path,
		'type'    => $type,
		'title'   => nkot_str( $d, 'title', 200 ),
		'group'   => '' !== $grp ? $grp : nkot_group_for( $path, $type ),
		'device'  => nkot_device( $ua ),
		'browser' => nkot_browser( $ua ),
		'os'      => nkot_os( $ua ),
		'ref'     => $ref,
		'channel' => nkot_channel( $ref ),
		'visitor' => preg_replace( '/[^a-f0-9]/', '', nkot_str( $d, 'vid', 32 ) ),
		'sid'     => substr( preg_replace( '/[^a-f0-9]/', '', nkot_str( $d, 'sid', 32 ) ), 0, 16 ),
		'landing' => $lp,
		'pages'   => isset( $d['pages'] ) ? min( 999, absint( $d['pages'] ) ) : 0,
		'secs'    => isset( $d['secs'] ) ? min( 86400, absint( $d['secs'] ) ) : 0,
		'lang'    => preg_replace( '/[^A-Za-z\-]/', '', nkot_str( $d, 'lang', 10 ) ),
	);
}

/**
 * Simple per-visitor hourly limit.
 *
 * @param string $key Counter key.
 * @param int    $max Maximum per hour.
 * @return bool True when allowed.
 */
function nkot_throttle( $key, $max ) {
	$k = 'nkot_t_' . md5( $key );
	$n = (int) get_transient( $k );
	if ( $n >= $max ) {
		return false;
	}
	set_transient( $k, $n + 1, HOUR_IN_SECONDS );
	return true;
}

/**
 * Record a click.
 *
 * @param WP_REST_Request $req Request.
 * @return WP_REST_Response
 */
function nkot_rest_click( $req ) {
	$d = nkot_payload( $req );
	$c = nkot_common( $d );
	if ( ! $c ) {
		return nkot_ok();
	}
	$url  = isset( $d['url'] ) && is_string( $d['url'] ) ? esc_url_raw( mb_substr( $d['url'], 0, 700 ) ) : '';
	$host = $url ? strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) ) : '';
	if ( ! $host || ! nkot_host_allowed( $host ) ) {
		return nkot_ok();
	}
	$hash = nkot_ip_hash();
	if ( ! nkot_throttle( 'c|' . $hash . '|' . $c['visitor'], 60 ) || ! nkot_throttle( 'ci|' . $hash, 1500 ) ) {
		return nkot_ok();
	}
	$q = array();
	parse_str( (string) wp_parse_url( $url, PHP_URL_QUERY ), $q );
	$g    = function ( $k ) use ( $q ) {
		return isset( $q[ $k ] ) && is_string( $q[ $k ] ) ? mb_substr( sanitize_text_field( $q[ $k ] ), 0, 160 ) : '';
	};
	$kind = nkot_str( $d, 'kind', 12 );
	nkot_insert_click(
		array(
			'clicked_at'   => current_time( 'mysql' ),
			'day'          => current_time( 'Y-m-d' ),
			'dest_url'     => $url,
			'dest_host'    => $host,
			'link_text'    => nkot_str( $d, 'text', 160 ),
			'link_kind'    => in_array( $kind, array( 'cta', 'link' ), true ) ? $kind : 'link',
			'page_path'    => $c['path'],
			'page_id'      => isset( $d['pid'] ) ? absint( $d['pid'] ) : 0,
			'page_title'   => $c['title'],
			'page_type'    => $c['type'],
			'page_group'   => $c['group'],
			'utm_source'   => $g( 'utm_source' ),
			'utm_medium'   => $g( 'utm_medium' ),
			'utm_campaign' => $g( 'utm_campaign' ),
			'utm_content'  => $g( 'utm_content' ),
			'utm_term'     => $g( 'utm_term' ),
			'visitor'      => $c['visitor'],
			'ip_hash'      => $hash,
			'device'       => $c['device'],
			'browser'      => $c['browser'],
			'os'           => $c['os'],
			'entry_ref'    => $c['ref'],
			'channel'      => $c['channel'],
			'sid'          => $c['sid'],
			'landing_path' => $c['landing'],
			'session_pages' => $c['pages'],
			'secs_to_click' => $c['secs'],
			'lang'         => $c['lang'],
			'dest_path'    => mb_substr( (string) wp_parse_url( $url, PHP_URL_PATH ), 0, 190 ),
		)
	);
	return nkot_ok();
}

/**
 * Count a page view.
 *
 * @param WP_REST_Request $req Request.
 * @return WP_REST_Response
 */
function nkot_rest_view( $req ) {
	if ( ! nkot_opt( 'track_views' ) ) {
		return nkot_ok();
	}
	$c = nkot_common( nkot_payload( $req ) );
	if ( ! $c ) {
		return nkot_ok();
	}
	$hash = nkot_ip_hash();
	if ( ! nkot_throttle( 'v|' . $hash . '|' . $c['visitor'], 300 ) || ! nkot_throttle( 'vi|' . $hash, 6000 ) ) {
		return nkot_ok();
	}
	$d = nkot_payload( $req );
	nkot_count_view( mb_substr( $c['path'], 0, 190 ), $c['title'], $c['group'], $c['channel'], $c['device'], ! empty( $d['isnew'] ) );
	return nkot_ok();
}
