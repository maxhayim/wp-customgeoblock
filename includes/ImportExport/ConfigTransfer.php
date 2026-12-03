<?php
/**
 * Versioned JSON configuration export / import with backups.
 *
 * @package CustomGeoBlock
 */

namespace CustomGeoBlock\ImportExport;

use CustomGeoBlock\Network\IpListStore;
use CustomGeoBlock\Pages\CustomPages;
use CustomGeoBlock\Plugin;
use CustomGeoBlock\Security\LockoutGuard;
use CustomGeoBlock\SEO\SeoManager;
use CustomGeoBlock\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Format: docs/import-export.md. Secrets are never exported. Page references
 * carry id, slug, path and title so they can be re-mapped on another site.
 */
final class ConfigTransfer {

	const FORMAT         = 'customgeoblock-config';
	const FORMAT_VERSION = 1;
	const BACKUP_OPTION  = 'customgeoblock_backups';
	const MAX_BACKUPS    = 5;

	/**
	 * Settings never exported (environment-specific).
	 *
	 * @return string[]
	 */
	private static function skipped_settings() {
		return array( 'cloudflare_ranges', 'wizard_done' );
	}

	/**
	 * Page reference.
	 *
	 * @param int $id Page.
	 * @return array|null
	 */
	private static function page_ref( $id ) {
		$p = $id ? get_post( (int) $id ) : null;
		if ( ! $p ) {
			return null;
		}
		return array(
			'id'    => (int) $p->ID,
			'slug'  => $p->post_name,
			'path'  => (string) wp_parse_url( get_permalink( $p ), PHP_URL_PATH ),
			'title' => $p->post_title,
		);
	}

	/**
	 * Build the export.
	 *
	 * @param array $parts Which parts: rules, settings, ip_lists, pages.
	 * @return array
	 */
	public static function export( array $parts = array( 'rules', 'settings', 'ip_lists', 'pages' ) ) {
		$plugin = Plugin::instance();
		$out    = array(
			'format'         => self::FORMAT,
			'format_version' => self::FORMAT_VERSION,
			'plugin_version' => CUSTOMGEOBLOCK_VERSION,
			'exported_at'    => gmdate( 'c' ),
			'site'           => home_url( '/' ),
			'page_refs'      => array(),
		);
		$refs   = array();
		if ( in_array( 'rules', $parts, true ) ) {
			$out['rules'] = $plugin->rules()->all();
			foreach ( $out['rules'] as $r ) {
				if ( ! empty( $r['action']['page_id'] ) ) {
					$refs[] = (int) $r['action']['page_id'];
				}
			}
		}
		if ( in_array( 'settings', $parts, true ) ) {
			$stored = get_option( Settings::OPTION, array() );
			foreach ( self::skipped_settings() as $k ) {
				unset( $stored[ $k ] );
			}
			$out['settings'] = $stored;
			if ( ! empty( $stored['restrictions']['response']['page_id'] ) ) {
				$refs[] = (int) $stored['restrictions']['response']['page_id'];
			}
		}
		if ( in_array( 'ip_lists', $parts, true ) ) {
			$out['ip_lists'] = $plugin->ip_lists()->export_access_lists();
		}
		if ( in_array( 'pages', $parts, true ) ) {
			$out['pages'] = array();
			foreach ( array_unique( array_merge( CustomPages::ids(), array_keys( SeoManager::index() ) ) ) as $id ) {
				$out['pages'][] = array(
					'page' => (int) $id,
					'meta' => get_post_meta( $id, CustomPages::META, true ),
					'seo'  => get_post_meta( $id, SeoManager::META, true ),
				);
				$refs[]         = (int) $id;
			}
		}
		foreach ( array_unique( array_filter( $refs ) ) as $id ) {
			$ref = self::page_ref( $id );
			if ( $ref ) {
				$out['page_refs'][ (string) $id ] = $ref;
			}
		}
		return $out;
	}

	/**
	 * Validate and preview an import.
	 *
	 * @param mixed  $data Decoded JSON.
	 * @param string $mode merge|replace.
	 * @return array { ok, errors[], warnings[], summary[], page_map[] }
	 */
	public static function preview( $data, $mode = 'merge' ) {
		$res = array(
			'ok'       => false,
			'errors'   => array(),
			'warnings' => array(),
			'summary'  => array(),
			'page_map' => array(),
		);
		if ( ! is_array( $data ) || ( isset( $data['format'] ) ? $data['format'] : '' ) !== self::FORMAT ) {
			$res['errors'][] = __( 'This is not a CustomGeoBlock configuration file.', 'customgeoblock' );
			return $res;
		}
		if ( (int) ( isset( $data['format_version'] ) ? $data['format_version'] : 0 ) > self::FORMAT_VERSION ) {
			$res['errors'][] = __( 'The file was made by a newer CustomGeoBlock version. Update the plugin first.', 'customgeoblock' );
			return $res;
		}
		$plugin = Plugin::instance();
		// Map pages by path, then slug.
		foreach ( isset( $data['page_refs'] ) ? (array) $data['page_refs'] : array() as $old => $ref ) {
			$new = 0;
			if ( ! empty( $ref['path'] ) ) {
				$p   = get_page_by_path( trim( (string) $ref['path'], '/' ), OBJECT, array( 'page', 'post' ) );
				$new = $p ? (int) $p->ID : 0;
			}
			if ( ! $new && ! empty( $ref['slug'] ) ) {
				$p   = get_page_by_path( (string) $ref['slug'], OBJECT, array( 'page', 'post' ) );
				$new = $p ? (int) $p->ID : 0;
			}
			$res['page_map'][ (string) $old ] = $new;
			if ( ! $new ) {
				/* translators: %s: page title */
				$res['warnings'][] = sprintf( __( 'Page "%s" was not found on this site; rules that use it will be imported disabled.', 'customgeoblock' ), isset( $ref['title'] ) ? $ref['title'] : $old );
			}
		}
		$rules    = isset( $data['rules'] ) && is_array( $data['rules'] ) ? $data['rules'] : array();
		$existing = array();
		foreach ( $plugin->rules()->all() as $r ) {
			$existing[ $r['id'] ] = $r;
		}
		$conflicts = 0;
		foreach ( $rules as $r ) {
			if ( isset( $r['id'] ) && isset( $existing[ $r['id'] ] ) ) {
				++$conflicts;
			}
		}
		$res['summary'] = array(
			'rules'          => count( $rules ),
			'rule_conflicts' => $conflicts,
			'settings'       => isset( $data['settings'] ) ? count( (array) $data['settings'] ) : 0,
			'ip_entries'     => isset( $data['ip_lists'] ) ? count( (array) $data['ip_lists'] ) : 0,
			'pages'          => isset( $data['pages'] ) ? count( (array) $data['pages'] ) : 0,
			'mode'           => 'replace' === $mode ? 'replace' : 'merge',
		);
		if ( $conflicts && 'merge' === $mode ) {
			/* translators: %d: number */
			$res['warnings'][] = sprintf( __( '%d rules have the same id as existing rules and will overwrite them.', 'customgeoblock' ), $conflicts );
		}
		$candidate = self::candidate_rules( $rules, $res['page_map'], $mode, true );
		$restr     = isset( $data['settings']['restrictions'] ) ? Settings::sanitize_restrictions( (array) $data['settings']['restrictions'] ) : null;
		$res['warnings'] = array_merge( $res['warnings'], LockoutGuard::check( $candidate, $restr ) );
		$res['ok']       = true;
		return $res;
	}

	/**
	 * Rules after mapping and merging.
	 *
	 * @param array  $rules       Imported rules.
	 * @param array  $page_map    Old id => new id.
	 * @param string $mode        merge|replace.
	 * @param bool   $keep_enabled Keep enabled flags (for lockout simulation).
	 * @return array
	 */
	private static function candidate_rules( array $rules, array $page_map, $mode, $keep_enabled ) {
		$mapped = array();
		foreach ( $rules as $r ) {
			if ( ! is_array( $r ) ) {
				continue;
			}
			if ( ! empty( $r['action']['page_id'] ) ) {
				$old                    = (string) (int) $r['action']['page_id'];
				$r['action']['page_id'] = isset( $page_map[ $old ] ) ? (int) $page_map[ $old ] : 0;
				if ( ! $r['action']['page_id'] ) {
					$r['enabled'] = false;
				}
			}
			if ( ! $keep_enabled ) {
				$r['enabled'] = false;
			}
			$mapped[] = $r;
		}
		if ( 'replace' === $mode ) {
			return $mapped;
		}
		$by = array();
		foreach ( Plugin::instance()->rules()->all() as $r ) {
			$by[ $r['id'] ] = $r;
		}
		foreach ( $mapped as $r ) {
			$id        = isset( $r['id'] ) ? $r['id'] : uniqid( 'r_', false );
			$by[ $id ] = $r;
		}
		return array_values( $by );
	}

	/**
	 * Apply an import (a backup is taken first).
	 *
	 * @param array  $data         Data.
	 * @param string $mode         merge|replace.
	 * @param bool   $as_disabled  Import every rule disabled (default, prevents lockout).
	 * @return array Preview result + applied flag.
	 */
	public static function import( array $data, $mode = 'merge', $as_disabled = true ) {
		$preview = self::preview( $data, $mode );
		if ( ! $preview['ok'] ) {
			return $preview;
		}
		self::backup( __( 'Before import', 'customgeoblock' ) );
		$plugin = Plugin::instance();
		if ( isset( $data['rules'] ) ) {
			$plugin->rules()->replace_all( self::candidate_rules( (array) $data['rules'], $preview['page_map'], $mode, ! $as_disabled ) );
		}
		if ( isset( $data['settings'] ) && is_array( $data['settings'] ) ) {
			$s = $data['settings'];
			foreach ( self::skipped_settings() as $k ) {
				unset( $s[ $k ] );
			}
			if ( ! empty( $s['restrictions']['response']['page_id'] ) ) {
				$old                                   = (string) (int) $s['restrictions']['response']['page_id'];
				$s['restrictions']['response']['page_id'] = isset( $preview['page_map'][ $old ] ) ? $preview['page_map'][ $old ] : 0;
			}
			if ( $as_disabled && isset( $s['restrictions']['geo']['mode'] ) ) {
				$s['restrictions']['geo']['mode'] = 'off';
				$preview['warnings'][]            = __( 'Geographic restrictions were imported switched off. Review and enable them under Geographic Restrictions.', 'customgeoblock' );
			}
			if ( 'replace' === $mode ) {
				Settings::replace( $s );
			} else {
				Settings::update( $s );
			}
		}
		if ( isset( $data['ip_lists'] ) && is_array( $data['ip_lists'] ) ) {
			$store = $plugin->ip_lists();
			if ( 'replace' === $mode ) {
				$store->clear( 'allow', 'manual' );
				$store->clear( 'allow', 'import' );
				$store->clear( 'block', 'manual' );
				$store->clear( 'block', 'import' );
			}
			foreach ( $data['ip_lists'] as $row ) {
				if ( isset( $row['list_key'], $row['spec'] ) && in_array( $row['list_key'], IpListStore::ACCESS_LISTS, true ) ) {
					if ( $as_disabled && 'block' === $row['list_key'] ) {
						continue;
					}
					$store->add( $row['list_key'], (string) $row['spec'], 'import', isset( $row['note'] ) ? (string) $row['note'] : '', ! empty( $row['expires_at'] ) ? (string) $row['expires_at'] : null );
				}
			}
			if ( $as_disabled ) {
				$preview['warnings'][] = __( 'IP blocklist entries are skipped in safe mode. Untick "Import safely" to import them.', 'customgeoblock' );
			}
		}
		if ( isset( $data['pages'] ) && is_array( $data['pages'] ) ) {
			foreach ( $data['pages'] as $p ) {
				$old = (string) (int) ( isset( $p['page'] ) ? $p['page'] : 0 );
				$new = isset( $preview['page_map'][ $old ] ) ? (int) $preview['page_map'][ $old ] : 0;
				if ( ! $new ) {
					continue;
				}
				if ( is_array( $p['meta'] ) && $p['meta'] ) {
					CustomPages::save( $new, $p['meta'] );
				}
				if ( is_array( $p['seo'] ) && $p['seo'] ) {
					SeoManager::save( $new, $p['seo'] ); // Homepage noindex still requires confirmation.
				}
			}
		}
		$preview['applied'] = true;
		return $preview;
	}

	/**
	 * Store a backup of the current configuration.
	 *
	 * @param string $label Label.
	 */
	public static function backup( $label ) {
		$backups   = get_option( self::BACKUP_OPTION, array() );
		$backups   = is_array( $backups ) ? $backups : array();
		$backups[] = array(
			'id'    => uniqid( 'b', false ),
			'label' => sanitize_text_field( $label ),
			'time'  => time(),
			'data'  => self::export(),
		);
		update_option( self::BACKUP_OPTION, array_slice( $backups, -self::MAX_BACKUPS ), false );
	}

	/**
	 * Backups (without data).
	 *
	 * @return array
	 */
	public static function backups() {
		$out = array();
		foreach ( (array) get_option( self::BACKUP_OPTION, array() ) as $b ) {
			$out[] = array(
				'id'    => $b['id'],
				'label' => $b['label'],
				'time'  => $b['time'],
				'rules' => isset( $b['data']['rules'] ) ? count( $b['data']['rules'] ) : 0,
			);
		}
		return array_reverse( $out );
	}

	/**
	 * Restore a backup (replace mode, enabled flags kept as they were).
	 *
	 * @param string $id Backup id.
	 * @return bool
	 */
	public static function restore( $id ) {
		foreach ( (array) get_option( self::BACKUP_OPTION, array() ) as $b ) {
			if ( $b['id'] === $id ) {
				self::import( $b['data'], 'replace', false );
				return true;
			}
		}
		return false;
	}
}
