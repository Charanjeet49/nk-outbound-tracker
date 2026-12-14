<?php
/**
 * Database access. Every query uses $wpdb->prepare() with identifier placeholders.
 * Results are cached in the object cache, and the cache is reset whenever data changes.
 *
 * @package NK_Outbound_Tracker
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom plugin tables, cached through nkot_cached().

/**
 * Run a query callback through the object cache.
 *
 * @param string   $name Query name.
 * @param array    $args Query arguments (part of the cache key).
 * @param callable $cb   Callback that runs the query.
 * @return mixed
 */
function nkot_cached( $name, $args, $cb ) {
	$ver = wp_cache_get( 'ver', 'nkot' );
	if ( false === $ver ) {
		$ver = (string) microtime( true );
		wp_cache_set( 'ver', $ver, 'nkot' );
	}
	$key = $name . '_' . md5( wp_json_encode( $args ) . $ver );
	$hit = wp_cache_get( $key, 'nkot' );
	if ( false !== $hit ) {
		return $hit;
	}
	$val = $cb();
	wp_cache_set( $key, $val, 'nkot', 60 );
	return $val;
}

/**
 * Reset the query cache after data changed.
 */
function nkot_cache_reset() {
	wp_cache_set( 'ver', (string) microtime( true ), 'nkot' );
}

/**
 * Store one click.
 *
 * @param array $row Column values.
 */
function nkot_insert_click( $row ) {
	global $wpdb;
	$wpdb->insert( nkot_table( 'clicks' ), $row );
	nkot_cache_reset();
}

/**
 * Count one page view.
 *
 * @param string $path  Page path.
 * @param string $title Page title.
 * @param string $group Page group.
 * @param string $chan  Channel.
 * @param string $dev   Device.
 * @param bool   $is_new True when this page view starts a new visit.
 */
function nkot_count_view( $path, $title, $group, $chan, $dev, $is_new = false ) {
	global $wpdb;
	$wpdb->query(
		$wpdb->prepare(
			'INSERT INTO %i (day,page_path,page_title,page_group,channel,device,views,sessions) VALUES (%s,%s,%s,%s,%s,%s,1,%d) ON DUPLICATE KEY UPDATE views=views+1, sessions=sessions+VALUES(sessions), page_title=VALUES(page_title), page_group=VALUES(page_group)',
			nkot_table( 'views' ),
			current_time( 'Y-m-d' ),
			$path,
			$title,
			$group,
			$chan,
			$dev,
			$is_new ? 1 : 0
		)
	);
	nkot_cache_reset();
}

/**
 * Delete rows older than the retention period.
 */
function nkot_purge_old() {
	global $wpdb;
	$days = max( 30, (int) nkot_opt( 'retention_days' ) );
	$cut  = gmdate( 'Y-m-d', strtotime( current_time( 'Y-m-d' ) . " -{$days} days" ) );
	$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE day < %s', nkot_table( 'clicks' ), $cut ) );
	$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE day < %s', nkot_table( 'views' ), $cut ) );
	nkot_cache_reset();
}

/**
 * Delete all tracking data.
 */
function nkot_purge_all() {
	global $wpdb;
	$wpdb->query( $wpdb->prepare( 'TRUNCATE TABLE %i', nkot_table( 'clicks' ) ) );
	$wpdb->query( $wpdb->prepare( 'TRUNCATE TABLE %i', nkot_table( 'views' ) ) );
	nkot_cache_reset();
}

/**
 * Headline numbers for a period.
 *
 * @param string $from Start date.
 * @param string $to   End date.
 * @return array
 */
function nkot_q_totals( $from, $to ) {
	return nkot_cached(
		'totals',
		array( $from, $to ),
		function () use ( $from, $to ) {
			global $wpdb;
			$row  = $wpdb->get_row(
				$wpdb->prepare(
					"SELECT COUNT(*) clicks, COUNT(DISTINCT NULLIF(visitor,'')) visitors, SUM(link_kind='cta') ctas, SUM(channel='organic') organic, COUNT(DISTINCT NULLIF(sid,'')) conv, AVG(NULLIF(session_pages,0)) avg_pages, AVG(IF(sid<>'',secs_to_click,NULL)) avg_secs FROM %i WHERE day BETWEEN %s AND %s",
					nkot_table( 'clicks' ),
					$from,
					$to
				),
				ARRAY_A
			);
			$v    = $wpdb->get_row(
				$wpdb->prepare( 'SELECT COALESCE(SUM(views),0) views, COALESCE(SUM(sessions),0) sessions FROM %i WHERE day BETWEEN %s AND %s', nkot_table( 'views' ), $from, $to ),
				ARRAY_A
			);
			$row  = $row ? $row : array();
			$out  = array(
				'clicks'    => (int) ( isset( $row['clicks'] ) ? $row['clicks'] : 0 ),
				'visitors'  => (int) ( isset( $row['visitors'] ) ? $row['visitors'] : 0 ),
				'ctas'      => (int) ( isset( $row['ctas'] ) ? $row['ctas'] : 0 ),
				'organic'   => (int) ( isset( $row['organic'] ) ? $row['organic'] : 0 ),
				'conv'      => (int) ( isset( $row['conv'] ) ? $row['conv'] : 0 ),
				'avg_pages' => round( (float) ( isset( $row['avg_pages'] ) ? $row['avg_pages'] : 0 ), 1 ),
				'avg_secs'  => (int) round( (float) ( isset( $row['avg_secs'] ) ? $row['avg_secs'] : 0 ) ),
				'views'     => (int) ( $v ? $v['views'] : 0 ),
				'sessions'  => (int) ( $v ? $v['sessions'] : 0 ),
			);
			$out['ctr']       = $out['views'] > 0 ? round( $out['clicks'] / $out['views'] * 100, 2 ) : 0;
			$out['conv_rate'] = $out['sessions'] > 0 ? min( 100, round( $out['conv'] / $out['sessions'] * 100, 2 ) ) : 0;
			return $out;
		}
	);
}

/**
 * Clicks and views per day.
 *
 * @param string $from Start date.
 * @param string $to   End date.
 * @return array
 */
function nkot_daily( $from, $to ) {
	return nkot_cached(
		'daily',
		array( $from, $to ),
		function () use ( $from, $to ) {
			global $wpdb;
			$cl  = $wpdb->get_results(
				$wpdb->prepare( "SELECT day, COUNT(*) n, SUM(channel='organic') o FROM %i WHERE day BETWEEN %s AND %s GROUP BY day", nkot_table( 'clicks' ), $from, $to ),
				OBJECT_K
			);
			$vw  = $wpdb->get_results(
				$wpdb->prepare( 'SELECT day, SUM(views) n, SUM(sessions) s FROM %i WHERE day BETWEEN %s AND %s GROUP BY day', nkot_table( 'views' ), $from, $to ),
				OBJECT_K
			);
			$out = array();
			for ( $t = strtotime( $from ); $t <= strtotime( $to ); $t += DAY_IN_SECONDS ) {
				$d     = gmdate( 'Y-m-d', $t );
				$out[] = array(
					'd' => $d,
					'c' => isset( $cl[ $d ] ) ? (int) $cl[ $d ]->n : 0,
					'o' => isset( $cl[ $d ] ) ? (int) $cl[ $d ]->o : 0,
					'v' => isset( $vw[ $d ] ) ? (int) $vw[ $d ]->n : 0,
					's' => isset( $vw[ $d ] ) ? (int) $vw[ $d ]->s : 0,
				);
			}
			return $out;
		}
	);
}

/**
 * Clicks grouped by one column.
 *
 * @param string $col   channel|entry_ref|device|browser|os|lang|dest_path.
 * @param string $from  Start date.
 * @param string $to    End date.
 * @param int    $limit Row limit.
 * @return array
 */
function nkot_groupby_clicks( $col, $from, $to, $limit = 12 ) {
	if ( ! in_array( $col, array( 'channel', 'entry_ref', 'device', 'browser', 'os', 'lang', 'dest_path' ), true ) ) {
		return array();
	}
	return nkot_cached(
		'gbc',
		array( $col, $from, $to, $limit ),
		function () use ( $col, $from, $to, $limit ) {
			global $wpdb;
			return $wpdb->get_results(
				$wpdb->prepare(
					"SELECT %i AS k, COUNT(*) clicks, COUNT(DISTINCT NULLIF(visitor,'')) visitors FROM %i WHERE day BETWEEN %s AND %s GROUP BY %i ORDER BY clicks DESC LIMIT %d",
					$col,
					nkot_table( 'clicks' ),
					$from,
					$to,
					$col,
					$limit
				),
				ARRAY_A
			);
		}
	);
}

/**
 * Page views grouped by one column.
 *
 * @param string $col   channel|device.
 * @param string $from  Start date.
 * @param string $to    End date.
 * @param int    $limit Row limit.
 * @return array
 */
function nkot_groupby_views( $col, $from, $to, $limit = 12 ) {
	if ( ! in_array( $col, array( 'channel', 'device' ), true ) ) {
		return array();
	}
	return nkot_cached(
		'gbv',
		array( $col, $from, $to, $limit ),
		function () use ( $col, $from, $to, $limit ) {
			global $wpdb;
			return $wpdb->get_results(
				$wpdb->prepare(
					'SELECT %i AS k, SUM(views) views FROM %i WHERE day BETWEEN %s AND %s GROUP BY %i ORDER BY views DESC LIMIT %d',
					$col,
					nkot_table( 'views' ),
					$from,
					$to,
					$col,
					$limit
				),
				ARRAY_A
			);
		}
	);
}

/**
 * Clicks and views joined on page_path or page_group, with CTR.
 *
 * @param string $col   page_path|page_group.
 * @param string $from  Start date.
 * @param string $to    End date.
 * @param int    $limit Row limit.
 * @return array
 */
function nkot_joined( $col, $from, $to, $limit = 15 ) {
	if ( ! in_array( $col, array( 'page_path', 'page_group' ), true ) ) {
		return array();
	}
	return nkot_cached(
		'joined',
		array( $col, $from, $to, $limit ),
		function () use ( $col, $from, $to, $limit ) {
			global $wpdb;
			$cl   = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT %i k, MAX(page_title) t, COUNT(*) clicks, COUNT(DISTINCT NULLIF(visitor,'')) visitors FROM %i WHERE day BETWEEN %s AND %s GROUP BY %i",
					$col,
					nkot_table( 'clicks' ),
					$from,
					$to,
					$col
				),
				OBJECT_K
			);
			$vw   = $wpdb->get_results(
				$wpdb->prepare(
					'SELECT %i k, MAX(page_title) t, SUM(views) views FROM %i WHERE day BETWEEN %s AND %s GROUP BY %i',
					$col,
					nkot_table( 'views' ),
					$from,
					$to,
					$col
				),
				OBJECT_K
			);
			$keys = array_unique( array_merge( array_keys( $cl ), array_keys( $vw ) ) );
			$rows = array();
			foreach ( $keys as $k ) {
				$cn    = isset( $cl[ $k ] ) ? (int) $cl[ $k ]->clicks : 0;
				$vn    = isset( $vw[ $k ] ) ? (int) $vw[ $k ]->views : 0;
				$title = isset( $cl[ $k ] ) && $cl[ $k ]->t ? $cl[ $k ]->t : ( isset( $vw[ $k ] ) ? $vw[ $k ]->t : '' );
				$rows[] = array(
					'k'        => 'page_path' === $col ? ( $title ? $title : $k ) : $k,
					'path'     => $k,
					'views'    => $vn,
					'clicks'   => $cn,
					'visitors' => isset( $cl[ $k ] ) ? (int) $cl[ $k ]->visitors : 0,
					'ctr'      => $vn > 0 ? round( $cn / $vn * 100, 2 ) : 0,
				);
			}
			usort(
				$rows,
				function ( $a, $b ) {
					return array( $b['clicks'], $b['views'] ) <=> array( $a['clicks'], $a['views'] );
				}
			);
			return array_slice( $rows, 0, $limit );
		}
	);
}

/**
 * Clicks per hour of day and per weekday.
 *
 * @param string $from Start date.
 * @param string $to   End date.
 * @return array
 */
function nkot_time_patterns( $from, $to ) {
	return nkot_cached(
		'time',
		array( $from, $to ),
		function () use ( $from, $to ) {
			global $wpdb;
			$h = $wpdb->get_results(
				$wpdb->prepare( 'SELECT HOUR(clicked_at) h, COUNT(*) n FROM %i WHERE day BETWEEN %s AND %s GROUP BY h', nkot_table( 'clicks' ), $from, $to ),
				OBJECT_K
			);
			$w = $wpdb->get_results(
				$wpdb->prepare( 'SELECT DAYOFWEEK(day) d, COUNT(*) n FROM %i WHERE day BETWEEN %s AND %s GROUP BY d', nkot_table( 'clicks' ), $from, $to ),
				OBJECT_K
			);
			$out = array(
				'hours' => array_fill( 0, 24, 0 ),
				'days'  => array_fill( 1, 7, 0 ),
			);
			foreach ( $h as $k => $o ) {
				$out['hours'][ (int) $k ] = (int) $o->n;
			}
			foreach ( $w as $k => $o ) {
				$out['days'][ (int) $k ] = (int) $o->n;
			}
			return $out;
		}
	);
}

/**
 * Most clicked buttons and links.
 *
 * @param string $from Start date.
 * @param string $to   End date.
 * @return array
 */
function nkot_q_buttons( $from, $to ) {
	return nkot_cached(
		'buttons',
		array( $from, $to ),
		function () use ( $from, $to ) {
			global $wpdb;
			return $wpdb->get_results(
				$wpdb->prepare(
					"SELECT link_text k, link_kind kind, COUNT(*) clicks, COUNT(DISTINCT NULLIF(visitor,'')) visitors FROM %i WHERE day BETWEEN %s AND %s GROUP BY link_text, link_kind ORDER BY clicks DESC LIMIT 25",
					nkot_table( 'clicks' ),
					$from,
					$to
				),
				ARRAY_A
			);
		}
	);
}

/**
 * Destination URLs without query strings.
 *
 * @param string $from Start date.
 * @param string $to   End date.
 * @return array
 */
function nkot_q_destinations( $from, $to ) {
	return nkot_cached(
		'dest',
		array( $from, $to ),
		function () use ( $from, $to ) {
			global $wpdb;
			return $wpdb->get_results(
				$wpdb->prepare(
					"SELECT SUBSTRING_INDEX(dest_url,'?',1) k, COUNT(*) clicks FROM %i WHERE day BETWEEN %s AND %s GROUP BY k ORDER BY clicks DESC LIMIT 15",
					nkot_table( 'clicks' ),
					$from,
					$to
				),
				ARRAY_A
			);
		}
	);
}

/**
 * UTM source / medium / campaign combinations.
 *
 * @param string $from Start date.
 * @param string $to   End date.
 * @return array
 */
function nkot_q_campaigns( $from, $to ) {
	return nkot_cached(
		'camp',
		array( $from, $to ),
		function () use ( $from, $to ) {
			global $wpdb;
			return $wpdb->get_results(
				$wpdb->prepare(
					"SELECT CONCAT(utm_source,' / ',utm_medium,' / ',utm_campaign) k, COUNT(*) clicks, COUNT(DISTINCT NULLIF(visitor,'')) visitors FROM %i WHERE day BETWEEN %s AND %s GROUP BY k ORDER BY clicks DESC LIMIT 20",
					nkot_table( 'clicks' ),
					$from,
					$to
				),
				ARRAY_A
			);
		}
	);
}

/**
 * Number of clicks for the log, optionally filtered.
 *
 * @param string $from   Start date.
 * @param string $to     End date.
 * @param string $search Search text.
 * @return int
 */
function nkot_log_count( $from, $to, $search = '' ) {
	return (int) nkot_cached(
		'logn',
		array( $from, $to, $search ),
		function () use ( $from, $to, $search ) {
			global $wpdb;
			if ( '' === $search ) {
				return $wpdb->get_var(
					$wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE day BETWEEN %s AND %s', nkot_table( 'clicks' ), $from, $to )
				);
			}
			$like = '%' . $wpdb->esc_like( $search ) . '%';
			return $wpdb->get_var(
				$wpdb->prepare(
					'SELECT COUNT(*) FROM %i WHERE day BETWEEN %s AND %s AND (page_path LIKE %s OR link_text LIKE %s OR dest_url LIKE %s OR utm_campaign LIKE %s)',
					nkot_table( 'clicks' ),
					$from,
					$to,
					$like,
					$like,
					$like,
					$like
				)
			);
		}
	);
}

/**
 * One page of the click log.
 *
 * @param string $from   Start date.
 * @param string $to     End date.
 * @param string $search Search text.
 * @param int    $limit  Rows per page.
 * @param int    $offset Offset.
 * @return array
 */
function nkot_log_rows( $from, $to, $search, $limit, $offset ) {
	return nkot_cached(
		'logr',
		array( $from, $to, $search, $limit, $offset ),
		function () use ( $from, $to, $search, $limit, $offset ) {
			global $wpdb;
			if ( '' === $search ) {
				return $wpdb->get_results(
					$wpdb->prepare(
						'SELECT * FROM %i WHERE day BETWEEN %s AND %s ORDER BY id DESC LIMIT %d OFFSET %d',
						nkot_table( 'clicks' ),
						$from,
						$to,
						$limit,
						$offset
					),
					ARRAY_A
				);
			}
			$like = '%' . $wpdb->esc_like( $search ) . '%';
			return $wpdb->get_results(
				$wpdb->prepare(
					'SELECT * FROM %i WHERE day BETWEEN %s AND %s AND (page_path LIKE %s OR link_text LIKE %s OR dest_url LIKE %s OR utm_campaign LIKE %s) ORDER BY id DESC LIMIT %d OFFSET %d',
					nkot_table( 'clicks' ),
					$from,
					$to,
					$like,
					$like,
					$like,
					$like,
					$limit,
					$offset
				),
				ARRAY_A
			);
		}
	);
}

/**
 * Landing pages: visits that started on a page and the visits from it that clicked through.
 *
 * @param string $from    Start date.
 * @param string $to      End date.
 * @param bool   $organic Only visits that came from a search engine.
 * @param int    $limit   Row limit.
 * @return array
 */
function nkot_q_landing( $from, $to, $organic = true, $limit = 25 ) {
	return nkot_cached(
		'landing',
		array( $from, $to, $organic, $limit ),
		function () use ( $from, $to, $organic, $limit ) {
			global $wpdb;
			if ( $organic ) {
				$cl = $wpdb->get_results(
					$wpdb->prepare(
						"SELECT landing_path k, MAX(page_title) t, COUNT(*) clicks, COUNT(DISTINCT NULLIF(sid,'')) conv FROM %i WHERE day BETWEEN %s AND %s AND landing_path<>'' AND channel='organic' GROUP BY landing_path",
						nkot_table( 'clicks' ),
						$from,
						$to
					),
					OBJECT_K
				);
				$vw = $wpdb->get_results(
					$wpdb->prepare(
						"SELECT page_path k, MAX(page_title) t, SUM(sessions) ent FROM %i WHERE day BETWEEN %s AND %s AND channel='organic' GROUP BY page_path HAVING ent>0",
						nkot_table( 'views' ),
						$from,
						$to
					),
					OBJECT_K
				);
			} else {
				$cl = $wpdb->get_results(
					$wpdb->prepare(
						"SELECT landing_path k, MAX(page_title) t, COUNT(*) clicks, COUNT(DISTINCT NULLIF(sid,'')) conv FROM %i WHERE day BETWEEN %s AND %s AND landing_path<>'' GROUP BY landing_path",
						nkot_table( 'clicks' ),
						$from,
						$to
					),
					OBJECT_K
				);
				$vw = $wpdb->get_results(
					$wpdb->prepare(
						'SELECT page_path k, MAX(page_title) t, SUM(sessions) ent FROM %i WHERE day BETWEEN %s AND %s GROUP BY page_path HAVING ent>0',
						nkot_table( 'views' ),
						$from,
						$to
					),
					OBJECT_K
				);
			}
			$rows = array();
			foreach ( array_unique( array_merge( array_keys( $cl ), array_keys( $vw ) ) ) as $k ) {
				$ent   = isset( $vw[ $k ] ) ? (int) $vw[ $k ]->ent : 0;
				$conv  = isset( $cl[ $k ] ) ? (int) $cl[ $k ]->conv : 0;
				$title = isset( $vw[ $k ] ) && $vw[ $k ]->t ? $vw[ $k ]->t : ( isset( $cl[ $k ] ) ? $cl[ $k ]->t : '' );
				$rows[] = array(
					'k'       => $title ? $title : $k,
					'path'    => $k,
					'ent'     => $ent,
					'conv'    => $conv,
					'clicks'  => isset( $cl[ $k ] ) ? (int) $cl[ $k ]->clicks : 0,
					'rate'    => $ent > 0 ? min( 100, round( $conv / $ent * 100, 2 ) ) : 0,
				);
			}
			usort(
				$rows,
				function ( $a, $b ) {
					return array( $b['conv'], $b['ent'] ) <=> array( $a['conv'], $a['ent'] );
				}
			);
			return array_slice( $rows, 0, $limit );
		}
	);
}

/**
 * Organic clicks per search engine.
 *
 * @param string $from Start date.
 * @param string $to   End date.
 * @return array
 */
function nkot_q_engines( $from, $to ) {
	return nkot_cached(
		'engines',
		array( $from, $to ),
		function () use ( $from, $to ) {
			global $wpdb;
			$res = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT entry_ref k, COUNT(*) clicks, COUNT(DISTINCT NULLIF(sid,'')) conv FROM %i WHERE day BETWEEN %s AND %s AND channel='organic' GROUP BY entry_ref",
					nkot_table( 'clicks' ),
					$from,
					$to
				),
				ARRAY_A
			);
			$agg = array();
			foreach ( $res as $r ) {
				$e = nkot_engine( $r['k'] );
				if ( ! isset( $agg[ $e ] ) ) {
					$agg[ $e ] = array( 'k' => $e, 'clicks' => 0, 'conv' => 0 );
				}
				$agg[ $e ]['clicks'] += (int) $r['clicks'];
				$agg[ $e ]['conv']   += (int) $r['conv'];
			}
			$agg = array_values( $agg );
			usort(
				$agg,
				function ( $a, $b ) {
					return $b['clicks'] <=> $a['clicks'];
				}
			);
			return $agg;
		}
	);
}

/**
 * Per channel: visits, page views, clicking visits, rate.
 *
 * @param string $from Start date.
 * @param string $to   End date.
 * @return array
 */
function nkot_q_channels( $from, $to ) {
	return nkot_cached(
		'chperf',
		array( $from, $to ),
		function () use ( $from, $to ) {
			global $wpdb;
			$cl   = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT channel k, COUNT(*) clicks, COUNT(DISTINCT NULLIF(sid,'')) conv FROM %i WHERE day BETWEEN %s AND %s GROUP BY channel",
					nkot_table( 'clicks' ),
					$from,
					$to
				),
				OBJECT_K
			);
			$vw   = $wpdb->get_results(
				$wpdb->prepare( 'SELECT channel k, SUM(views) views, SUM(sessions) ses FROM %i WHERE day BETWEEN %s AND %s GROUP BY channel', nkot_table( 'views' ), $from, $to ),
				OBJECT_K
			);
			$rows = array();
			foreach ( array_unique( array_merge( array_keys( $cl ), array_keys( $vw ) ) ) as $k ) {
				$ses    = isset( $vw[ $k ] ) ? (int) $vw[ $k ]->ses : 0;
				$conv   = isset( $cl[ $k ] ) ? (int) $cl[ $k ]->conv : 0;
				$rows[] = array(
					'k'      => $k,
					'ses'    => $ses,
					'views'  => isset( $vw[ $k ] ) ? (int) $vw[ $k ]->views : 0,
					'clicks' => isset( $cl[ $k ] ) ? (int) $cl[ $k ]->clicks : 0,
					'conv'   => $conv,
					'rate'   => $ses > 0 ? min( 100, round( $conv / $ses * 100, 2 ) ) : 0,
				);
			}
			usort(
				$rows,
				function ( $a, $b ) {
					return array( $b['ses'], $b['clicks'] ) <=> array( $a['ses'], $a['clicks'] );
				}
			);
			return $rows;
		}
	);
}

/**
 * Rows for the CSV export.
 *
 * @param string $from Start date.
 * @param string $to   End date.
 * @return array
 */
function nkot_export_rows( $from, $to ) {
	global $wpdb;
	return $wpdb->get_results(
		$wpdb->prepare(
			'SELECT clicked_at, page_path, page_title, page_group, link_text, link_kind, dest_url, utm_source, utm_medium, utm_campaign, utm_content, utm_term, channel, entry_ref, device, browser, os, visitor, landing_path, session_pages, secs_to_click, lang, dest_path FROM %i WHERE day BETWEEN %s AND %s ORDER BY id',
			nkot_table( 'clicks' ),
			$from,
			$to
		),
		ARRAY_N
	);
}

// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
