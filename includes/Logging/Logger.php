<?php
/**
 * Optional request log and aggregate statistics.
 *
 * @package CustomGeoBlock
 */

namespace CustomGeoBlock\Logging;

use CustomGeoBlock\Database\Schema;
use CustomGeoBlock\Detection\Visitor;
use CustomGeoBlock\Network\IpUtils;
use CustomGeoBlock\Rules\Decision;
use CustomGeoBlock\Rules\RequestInfo;
use CustomGeoBlock\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Logging and statistics are off by default. Only attributes already
 * resolved for the decision are logged (logging never triggers extra
 * lookups). Query strings are never stored.
 */
class Logger {

	const CRON_HOOK = 'customgeoblock_cleanup';

	/**
	 * Record a decision.
	 *
	 * @param Decision    $d Decision.
	 * @param Visitor     $v Visitor.
	 * @param RequestInfo $r Request.
	 */
	public function record( Decision $d, Visitor $v, RequestInfo $r ) {
		$interesting = ! in_array( $d->type, array( 'none' ), true ) || $d->notices;
		if ( Settings::get( 'stats_enabled' ) ) {
			$this->count( $d, $v );
		}
		if ( ! Settings::get( 'log_enabled' ) || ( ! $interesting && ! Settings::get( 'log_all_requests' ) ) ) {
			return;
		}
		global $wpdb;
		$langs = $v->has_loaded( 'languages' ) ? (array) $v->get( 'languages' ) : array();
		$net   = static function ( $k ) use ( $v ) {
			if ( ! $v->has_loaded( 'net' ) ) {
				return null;
			}
			$c = $v->get( $k );
			return isset( $c['status'] ) ? $c['status'] : null;
		};
		$geo   = $v->has_loaded( 'geo' ) ? (array) $v->get( 'geo' ) : array();
		$ip    = null;
		$raw   = $v->has_loaded( 'ip' ) || $v->has_loaded( 'ip_info' ) ? $v->get( 'ip' ) : null;
		if ( $raw ) {
			$mode = Settings::get( 'log_ip' );
			$ip   = 'full' === $mode ? $raw : ( 'anonymized' === $mode ? IpUtils::anonymize( $raw ) : null );
		}
		$status = array(
			'none'        => 200,
			'allow'       => 200,
			'page'        => 200,
			'welcome'     => 'redirect' === ( isset( $d->action['mode'] ) ? $d->action['mode'] : '' ) ? 302 : 200,
			'redirect'    => isset( $d->action['status'] ) ? (int) $d->action['status'] : 302,
			'block'       => isset( $d->action['status'] ) ? (int) $d->action['status'] : 403,
			'maintenance' => 503,
		);
		$dest = '';
		if ( in_array( $d->type, array( 'redirect', 'page', 'welcome' ), true ) ) {
			$url  = \CustomGeoBlock\Rules\Destinations::for_action( $d->action );
			$dest = $url ? (string) wp_parse_url( $url, PHP_URL_PATH ) : '';
		}
		$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
			Schema::tables()['logs'],
			array(
				'created_at'  => gmdate( 'Y-m-d H:i:s' ),
				'ip'          => $ip,
				'country'     => isset( $geo['country'] ) ? $geo['country'] : null,
				'region'      => isset( $geo['subdivisions'][0] ) ? substr( $geo['subdivisions'][0], 0, 16 ) : null,
				'language'    => $langs ? substr( $langs[0]->tag, 0, 35 ) : null,
				'vpn'         => $net( 'vpn' ),
				'proxy'       => $net( 'proxy' ),
				'tor'         => $net( 'tor' ),
				'rule_id'     => $d->rule ? $d->rule['id'] : null,
				'rule_name'   => $d->rule ? substr( $d->rule['name'], 0, 190 ) : ( 'default' === $d->stage ? null : $d->stage ),
				'action'      => $d->notices && 'none' === $d->type ? 'notice' : $d->type,
				'stage'       => $d->stage,
				'path'        => substr( $r->path, 0, 255 ),
				'destination' => substr( $dest, 0, 255 ),
				'status'      => isset( $status[ $d->type ] ) ? $status[ $d->type ] : 200,
				'provider'    => isset( $geo['sources']['country'] ) ? $geo['sources']['country'] : null,
			)
		);
	}

	/**
	 * Increment daily aggregates in one statement.
	 *
	 * @param Decision $d Decision.
	 * @param Visitor  $v Visitor.
	 */
	private function count( Decision $d, Visitor $v ) {
		global $wpdb;
		$day  = current_time( 'Y-m-d' );
		$rows = array( array( 'requests', '' ), array( 'action', $d->notices && 'none' === $d->type ? 'notice' : $d->type ) );
		if ( $d->rule ) {
			$rows[] = array( 'rule', substr( $d->rule['id'], 0, 64 ) );
		}
		if ( $v->has_loaded( 'geo' ) ) {
			$geo    = (array) $v->get( 'geo' );
			$rows[] = array( 'country', isset( $geo['country'] ) ? $geo['country'] : 'unknown' );
		}
		if ( $v->has_loaded( 'languages' ) ) {
			$l      = (array) $v->get( 'languages' );
			$rows[] = array( 'language', $l ? substr( $l[0]->tag, 0, 64 ) : 'none' );
		}
		if ( $v->has_loaded( 'net' ) ) {
			foreach ( array( 'vpn', 'proxy', 'tor' ) as $cat ) {
				$c = $v->get( $cat );
				if ( isset( $c['status'] ) && in_array( $c['status'], array( 'detected', 'suspected' ), true ) ) {
					$rows[] = array( $cat, $c['status'] );
				}
			}
		}
		$values = array();
		foreach ( $rows as $row ) {
			$values[] = $wpdb->prepare( '(%s,%s,%s,1)', $day, $row[0], $row[1] );
		}
		$table = Schema::tables()['stats'];
		$wpdb->query( "INSERT INTO `{$table}` (stat_date, metric, dim, hits) VALUES " . implode( ',', $values ) . ' ON DUPLICATE KEY UPDATE hits = hits + 1' ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery -- internal table name; rows built with prepare().
	}

	/**
	 * Retention and size limits.
	 */
	public function cleanup() {
		global $wpdb;
		$t    = Schema::tables();
		$days = (int) Settings::get( 'log_retention_days', 30 );
		$wpdb->query( $wpdb->prepare( "DELETE FROM `{$t['logs']}` WHERE created_at < %s", gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
		$max   = (int) Settings::get( 'log_max_rows', 100000 );
		$count = (int) $wpdb->get_var( "SELECT COUNT(*) FROM `{$t['logs']}`" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
		if ( $count > $max ) {
			$cut = (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM `{$t['logs']}` ORDER BY id DESC LIMIT 1 OFFSET %d", $max ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
			if ( $cut ) {
				$wpdb->query( $wpdb->prepare( "DELETE FROM `{$t['logs']}` WHERE id <= %d", $cut ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
			}
		}
		$wpdb->query( $wpdb->prepare( "DELETE FROM `{$t['stats']}` WHERE stat_date < %s", gmdate( 'Y-m-d', time() - 400 * DAY_IN_SECONDS ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * Delete all logs (and optionally statistics).
	 *
	 * @param bool $stats Also delete statistics.
	 */
	public function purge( $stats = false ) {
		global $wpdb;
		$t = Schema::tables();
		$wpdb->query( "DELETE FROM `{$t['logs']}`" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
		if ( $stats ) {
			$wpdb->query( "DELETE FROM `{$t['stats']}`" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
		}
	}

	/**
	 * Query logs.
	 *
	 * @param array $f Filters: from, to, country, language, rule, action, page, per_page.
	 * @return array rows, total
	 */
	public function query( array $f ) {
		global $wpdb;
		$t     = Schema::tables()['logs'];
		$where = array( '1=1' );
		if ( ! empty( $f['from'] ) ) {
			$where[] = $wpdb->prepare( 'created_at >= %s', $f['from'] . ' 00:00:00' );
		}
		if ( ! empty( $f['to'] ) ) {
			$where[] = $wpdb->prepare( 'created_at <= %s', $f['to'] . ' 23:59:59' );
		}
		foreach ( array( 'country', 'action', 'rule_id' ) as $col ) {
			$key = 'rule_id' === $col ? 'rule' : $col;
			if ( ! empty( $f[ $key ] ) ) {
				$where[] = $wpdb->prepare( "{$col} = %s", $f[ $key ] ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			}
		}
		if ( ! empty( $f['language'] ) ) {
			$where[] = $wpdb->prepare( 'language LIKE %s', $wpdb->esc_like( $f['language'] ) . '%' );
		}
		$w        = implode( ' AND ', $where );
		$per_page = isset( $f['per_page'] ) ? max( 1, min( 100000, (int) $f['per_page'] ) ) : 50;
		$page     = isset( $f['page'] ) ? max( 1, (int) $f['page'] ) : 1;
		$total    = (int) $wpdb->get_var( "SELECT COUNT(*) FROM `{$t}` WHERE {$w}" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
		$rows     = $wpdb->get_results( "SELECT * FROM `{$t}` WHERE {$w} ORDER BY id DESC LIMIT " . (int) $per_page . ' OFFSET ' . (int) ( ( $page - 1 ) * $per_page ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery -- internal table, prepared WHERE, integer LIMIT/OFFSET.
		return array(
			'rows'  => (array) $rows,
			'total' => $total,
		);
	}

	/**
	 * Aggregates for the dashboard.
	 *
	 * @param int $days Days back.
	 * @return array metric => dim => hits
	 */
	public function stats( $days = 30 ) {
		global $wpdb;
		$t    = Schema::tables()['stats'];
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT metric, dim, SUM(hits) AS hits FROM `{$t}` WHERE stat_date >= %s GROUP BY metric, dim", gmdate( 'Y-m-d', time() - $days * DAY_IN_SECONDS ) ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
		$out  = array();
		foreach ( (array) $rows as $row ) {
			$out[ $row['metric'] ][ $row['dim'] ] = (int) $row['hits'];
		}
		foreach ( $out as &$dims ) {
			arsort( $dims );
		}
		return $out;
	}
}
