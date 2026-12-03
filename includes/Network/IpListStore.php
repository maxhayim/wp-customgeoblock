<?php
/**
 * Persistent IP range lists.
 *
 * @package CustomGeoBlock
 */

namespace CustomGeoBlock\Network;

use CustomGeoBlock\Database\Schema;

defined( 'ABSPATH' ) || exit;

/**
 * Lists: allow, block (administrator access control) and tor, vpn, proxy,
 * datacenter, vpn_suspected... (network intelligence, usually downloaded).
 * Ranges are stored as packed binaries so a lookup is one indexed query.
 */
class IpListStore {

	const ACCESS_LISTS = array( 'allow', 'block' );

	/** @var array Per-request memo. */
	private $memo = array();

	/**
	 * Find the entry containing an IP in a list.
	 *
	 * @param string $ip   Address.
	 * @param string $list List key.
	 * @return array|null Row.
	 */
	public function lookup( $ip, $list ) {
		$bin = IpUtils::to_binary( $ip );
		if ( null === $bin ) {
			return null;
		}
		$key = $list . '|' . $bin;
		if ( array_key_exists( $key, $this->memo ) ) {
			return $this->memo[ $key ];
		}
		global $wpdb;
		$table   = Schema::tables()['ip_ranges'];
		$version = 4 === strlen( $bin ) ? 4 : 6;
		// Index range scan backwards from the address; the first row whose end
		// covers it wins (correct for overlapping ranges too).
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$rows  = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT id, spec, range_start, range_end, source, note, expires_at FROM `{$table}` WHERE list_key = %s AND ip_version = %d AND range_start <= %s AND range_end >= %s AND (expires_at IS NULL OR expires_at > %s) ORDER BY range_start DESC LIMIT 1", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$list,
				$version,
				$bin,
				$bin,
				gmdate( 'Y-m-d H:i:s' )
			),
			ARRAY_A
		);
		$found = null;
		foreach ( (array) $rows as $row ) {
			if ( strcmp( $bin, $row['range_end'] ) <= 0 && strcmp( $bin, $row['range_start'] ) >= 0 ) {
				unset( $row['range_start'], $row['range_end'] );
				$found = $row;
				break;
			}
		}
		$this->memo[ $key ] = $found;
		return $found;
	}

	/**
	 * Add a range.
	 *
	 * @param string      $list    List key.
	 * @param string      $spec    IP / CIDR / range.
	 * @param string      $source  manual|import|feed id.
	 * @param string      $note    Note.
	 * @param string|null $expires UTC datetime or null for permanent.
	 * @return int|\WP_Error Inserted id.
	 */
	public function add( $list, $spec, $source = 'manual', $note = '', $expires = null ) {
		$r = IpUtils::parse_range( $spec );
		if ( ! $r ) {
			/* translators: %s: invalid IP specification */
			return new \WP_Error( 'cgb_invalid_ip', sprintf( __( 'Invalid IP address, range or CIDR: %s', 'customgeoblock' ), $spec ) );
		}
		global $wpdb;
		$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			Schema::tables()['ip_ranges'],
			array(
				'list_key'    => sanitize_key( $list ),
				'ip_version'  => $r['version'],
				'range_start' => $r['start'],
				'range_end'   => $r['end'],
				'spec'        => $r['spec'],
				'source'      => substr( sanitize_key( $source ), 0, 64 ),
				'note'        => substr( sanitize_text_field( $note ), 0, 255 ),
				'expires_at'  => $expires,
				'created_at'  => gmdate( 'Y-m-d H:i:s' ),
			),
			array( '%s', '%d', '%s', '%s', '%s', '%s', '%s', '%s', '%s' )
		);
		$this->touch();
		return (int) $wpdb->insert_id;
	}

	/**
	 * Delete by id.
	 *
	 * @param int $id Row id.
	 */
	public function delete( $id ) {
		global $wpdb;
		$wpdb->delete( Schema::tables()['ip_ranges'], array( 'id' => (int) $id ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$this->touch();
	}

	/**
	 * Remove all ranges of a list from one source (before a feed refresh).
	 *
	 * @param string $list   List.
	 * @param string $source Source.
	 */
	public function clear( $list, $source = null ) {
		global $wpdb;
		$where = array( 'list_key' => $list );
		if ( null !== $source ) {
			$where['source'] = $source;
		}
		$wpdb->delete( Schema::tables()['ip_ranges'], $where ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$this->touch();
	}

	/**
	 * Replace a feed's ranges atomically from the visitor's point of view:
	 * new rows are inserted under a temporary source then swapped in.
	 *
	 * @param string   $list   List key.
	 * @param string   $source Feed id.
	 * @param string[] $specs  Ranges.
	 * @return int Number of ranges stored.
	 */
	public function replace_feed( $list, $source, array $specs ) {
		global $wpdb;
		$table = Schema::tables()['ip_ranges'];
		$tmp   = substr( 'tmp_' . $source, 0, 64 );
		$this->clear( $list, $tmp );
		$now   = gmdate( 'Y-m-d H:i:s' );
		$batch = array();
		$count = 0;
		foreach ( $specs as $spec ) {
			$r = IpUtils::parse_range( $spec );
			if ( ! $r ) {
				continue;
			}
			$batch[] = $wpdb->prepare( '(%s,%d,%s,%s,%s,%s,%s,%s)', $list, $r['version'], $r['start'], $r['end'], $r['spec'], $tmp, '', $now );
			++$count;
			if ( count( $batch ) >= 500 ) {
				$wpdb->query( "INSERT INTO `{$table}` (list_key,ip_version,range_start,range_end,spec,source,note,created_at) VALUES " . implode( ',', $batch ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery -- internal table name; every row built with prepare().
				$batch = array();
			}
		}
		if ( $batch ) {
			$wpdb->query( "INSERT INTO `{$table}` (list_key,ip_version,range_start,range_end,spec,source,note,created_at) VALUES " . implode( ',', $batch ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery -- internal table name; every row built with prepare().
		}
		$this->clear( $list, $source );
		$wpdb->update( $table, array( 'source' => $source ), array( 'list_key' => $list, 'source' => $tmp ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$this->touch();
		return $count;
	}

	/**
	 * Paged listing.
	 *
	 * @param string $list     List.
	 * @param int    $page     Page.
	 * @param int    $per_page Per page.
	 * @param string $search   Search.
	 * @return array { rows, total }
	 */
	public function all( $list, $page = 1, $per_page = 50, $search = '' ) {
		global $wpdb;
		$table  = Schema::tables()['ip_ranges'];
		$where  = $wpdb->prepare( 'list_key = %s', $list );
		if ( '' !== $search ) {
			$where .= $wpdb->prepare( ' AND (spec LIKE %s OR note LIKE %s)', '%' . $wpdb->esc_like( $search ) . '%', '%' . $wpdb->esc_like( $search ) . '%' );
		}
		$total  = (int) $wpdb->get_var( "SELECT COUNT(*) FROM `{$table}` WHERE {$where}" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
		$offset = max( 0, ( (int) $page - 1 ) * (int) $per_page );
		$rows   = $wpdb->get_results( "SELECT id, spec, source, note, expires_at, created_at FROM `{$table}` WHERE {$where} ORDER BY id DESC LIMIT " . (int) $per_page . ' OFFSET ' . (int) $offset, ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery -- internal table, prepared WHERE, integer LIMIT/OFFSET.
		return array(
			'rows'  => (array) $rows,
			'total' => $total,
		);
	}

	/**
	 * Count per list and source.
	 *
	 * @return array
	 */
	public function counts() {
		global $wpdb;
		$table = Schema::tables()['ip_ranges'];
		$rows  = $wpdb->get_results( "SELECT list_key, source, COUNT(*) AS n, MAX(created_at) AS updated FROM `{$table}` GROUP BY list_key, source", ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
		return (array) $rows;
	}

	/**
	 * Export the access lists (allow/block) with expiry.
	 *
	 * @return array
	 */
	public function export_access_lists() {
		global $wpdb;
		$table = Schema::tables()['ip_ranges'];
		$rows  = $wpdb->get_results( "SELECT list_key, spec, note, expires_at FROM `{$table}` WHERE list_key IN ('allow','block') AND source IN ('manual','import') ORDER BY id", ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
		return (array) $rows;
	}

	/**
	 * Delete expired temporary entries.
	 *
	 * @return int Rows removed.
	 */
	public function purge_expired() {
		global $wpdb;
		$table = Schema::tables()['ip_ranges'];
		return (int) $wpdb->query( $wpdb->prepare( "DELETE FROM `{$table}` WHERE expires_at IS NOT NULL AND expires_at <= %s", gmdate( 'Y-m-d H:i:s' ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * Parse a pasted / uploaded list: one entry per line, "#" comments,
	 * optional "spec, note" CSV.
	 *
	 * @param string $text Text.
	 * @return array { valid: array[], invalid: string[] }
	 */
	public static function parse_bulk( $text ) {
		$valid   = array();
		$invalid = array();
		foreach ( preg_split( '/\r\n|\r|\n/', (string) $text ) as $line ) {
			$line = trim( preg_replace( '/#.*$/', '', $line ) );
			if ( '' === $line ) {
				continue;
			}
			$parts = array_map( 'trim', explode( ',', $line, 2 ) );
			if ( IpUtils::parse_range( $parts[0] ) ) {
				$valid[] = array(
					'spec' => $parts[0],
					'note' => isset( $parts[1] ) ? $parts[1] : '',
				);
			} else {
				$invalid[] = $line;
			}
			if ( count( $valid ) > 200000 ) {
				break;
			}
		}
		return array(
			'valid'   => $valid,
			'invalid' => array_slice( $invalid, 0, 100 ),
		);
	}

	/**
	 * Invalidate memo and cached classifications after a change.
	 */
	private function touch() {
		$this->memo = array();
		$totals     = array();
		foreach ( $this->counts() as $row ) {
			if ( 0 !== strpos( $row['source'], 'tmp_' ) ) {
				$totals[ $row['list_key'] ] = ( isset( $totals[ $row['list_key'] ] ) ? $totals[ $row['list_key'] ] : 0 ) + (int) $row['n'];
			}
		}
		update_option( 'customgeoblock_list_totals', $totals, true );
		update_option( 'customgeoblock_data_version', microtime( true ), true );
	}

	/**
	 * Entries per list (kept in an autoloaded option, so reading it is free).
	 *
	 * @return array list_key => count
	 */
	public function totals() {
		$t = get_option( 'customgeoblock_list_totals', null );
		if ( ! is_array( $t ) ) {
			$this->touch();
			$t = (array) get_option( 'customgeoblock_list_totals', array() );
		}
		return $t;
	}
}
