<?php
/**
 * Handlers for admin-post.php. Every handler checks the capability and a nonce.
 *
 * @package CustomGeoBlock
 */

namespace CustomGeoBlock\Admin;

use CustomGeoBlock\Database\DatabaseManager;
use CustomGeoBlock\Diagnostics\Diagnostics;
use CustomGeoBlock\ImportExport\ConfigTransfer;
use CustomGeoBlock\Network\IpListStore;
use CustomGeoBlock\Pages\CustomPages;
use CustomGeoBlock\Plugin;
use CustomGeoBlock\Rules\Examples;
use CustomGeoBlock\Security\Credentials;
use CustomGeoBlock\Security\LockoutGuard;
use CustomGeoBlock\SEO\SeoManager;
use CustomGeoBlock\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Form handlers.
 */
class Handlers {

	/** @var Plugin */
	private $plugin;

	/**
	 * Constructor.
	 *
	 * @param Plugin $plugin Plugin.
	 */
	public function __construct( Plugin $plugin ) {
		$this->plugin = $plugin;
	}

	/**
	 * Actions handled.
	 *
	 * @return string[]
	 */
	public static function actions() {
		return array(
			'save_settings', 'save_restrictions', 'ip_add', 'ip_bulk', 'ip_delete', 'ip_clear', 'ip_export',
			'db_upload', 'db_update', 'db_rollback', 'db_remove', 'credentials', 'page_create', 'page_register',
			'page_unregister', 'seo_save', 'logs_export', 'logs_purge', 'export', 'import', 'backup_restore',
			'emergency', 'report', 'example_add', 'rule_toggle', 'rule_delete', 'rule_duplicate', 'cache_ack', 'wizard',
		);
	}

	/**
	 * Hooks.
	 */
	public function register() {
		foreach ( self::actions() as $a ) {
			add_action( 'admin_post_cgb_' . $a, array( $this, 'dispatch' ) );
		}
	}

	/**
	 * Verify and dispatch.
	 */
	public function dispatch() {
		$action = isset( $_POST['action'] ) ? sanitize_key( wp_unslash( $_POST['action'] ) ) : ( isset( $_GET['action'] ) ? sanitize_key( wp_unslash( $_GET['action'] ) ) : '' ); // phpcs:ignore WordPress.Security.NonceVerification
		$name   = substr( $action, 4 );
		if ( ! current_user_can( Plugin::CAPABILITY ) ) {
			wp_die( esc_html__( 'You do not have permission to manage CustomGeoBlock.', 'customgeoblock' ), 403 );
		}
		check_admin_referer( 'cgb_' . $name );
		if ( ! in_array( $name, self::actions(), true ) ) {
			wp_die( 'Unknown action', 400 );
		}
		$method = 'h_' . $name;
		$this->$method();
		$this->back();
	}

	/**
	 * POST value.
	 *
	 * @param string $k       Key.
	 * @param mixed  $default Default.
	 * @return mixed Unslashed raw value (sanitised by the consumer).
	 */
	private function in( $k, $default = '' ) {
		// phpcs:ignore WordPress.Security.NonceVerification, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		return isset( $_REQUEST[ $k ] ) ? wp_unslash( $_REQUEST[ $k ] ) : $default;
	}

	/**
	 * Redirect back.
	 *
	 * @param string|null $url URL.
	 */
	private function back( $url = null ) {
		wp_safe_redirect( $url ? $url : ( wp_get_referer() ? wp_get_referer() : Admin::url( '' ) ) );
		exit;
	}

	/**
	 * Report lockout warnings.
	 *
	 * @param array|null $restr Restrictions candidate.
	 */
	private function lockout_check( $restr = null ) {
		foreach ( LockoutGuard::check( $this->plugin->rules()->all(), $restr ) as $w ) {
			Admin::add_flash( 'warning', esc_html( $w ) );
		}
	}

	/**
	 * Generic settings save: cgb[key] => value (only known keys).
	 */
	private function h_save_settings() {
		$in = (array) $this->in( 'cgb', array() );
		unset( $in['restrictions'] );
		$keys = array_intersect_key( $in, Settings::defaults() );
		if ( isset( $in['geo_providers_order'] ) ) {
			$keys['geo_providers'] = $in['geo_providers_order'];
		}
		Settings::update( $keys );
		if ( isset( $keys['auto_update'] ) || isset( $keys['update_frequency'] ) ) {
			DatabaseManager::schedule();
		}
		if ( isset( $keys['trust_cloudflare'] ) || isset( $keys['trusted_proxies'] ) || isset( $keys['bypass_roles'] ) ) {
			$this->lockout_check();
		}
		if ( isset( $keys['log_enabled'] ) && Settings::get( 'log_enabled' ) && 'full' === Settings::get( 'log_ip' ) ) {
			Admin::add_flash( 'info', esc_html__( 'Full IP addresses are personal data in many jurisdictions. Make sure your privacy policy covers this and keep retention short.', 'customgeoblock' ) );
		}
		Admin::add_flash( 'success', esc_html__( 'Settings saved.', 'customgeoblock' ) );
	}

	/**
	 * Geographic / ASN restrictions.
	 */
	private function h_save_restrictions() {
		$in    = (array) $this->in( 'cgb', array() );
		$restr = Settings::sanitize_restrictions( isset( $in['restrictions'] ) ? (array) $in['restrictions'] : array() );
		$warn  = LockoutGuard::check( $this->plugin->rules()->all(), $restr );
		if ( $warn && 'off' !== $restr['geo']['mode'] && ! $this->in( 'confirm_lockout' ) ) {
			foreach ( $warn as $w ) {
				Admin::add_flash( 'error', esc_html( $w ) );
			}
			Admin::add_flash( 'error', esc_html__( 'Restrictions were NOT saved. Add your IP to the exception list, or tick the confirmation box to save anyway.', 'customgeoblock' ) );
			return;
		}
		Settings::update( array( 'restrictions' => $restr ) );
		Admin::add_flash( 'success', esc_html__( 'Restrictions saved.', 'customgeoblock' ) );
	}

	/**
	 * Add one IP entry.
	 */
	private function h_ip_add() {
		$list    = in_array( $this->in( 'list' ), IpListStore::ACCESS_LISTS, true ) ? $this->in( 'list' ) : 'block';
		$expires = sanitize_text_field( (string) $this->in( 'expires' ) );
		$expires = $expires ? gmdate( 'Y-m-d H:i:s', (int) strtotime( $expires . ' ' . wp_timezone_string() ) ) : null;
		$res     = $this->plugin->ip_lists()->add( $list, sanitize_text_field( (string) $this->in( 'spec' ) ), 'manual', sanitize_text_field( (string) $this->in( 'note' ) ), $expires );
		if ( is_wp_error( $res ) ) {
			Admin::add_flash( 'error', esc_html( $res->get_error_message() ) );
			return;
		}
		Admin::add_flash( 'success', esc_html__( 'Entry added.', 'customgeoblock' ) );
		if ( 'block' === $list ) {
			$this->lockout_check();
		}
	}

	/**
	 * Bulk import (textarea or file).
	 */
	private function h_ip_bulk() {
		$list = in_array( $this->in( 'list' ), IpListStore::ACCESS_LISTS, true ) ? $this->in( 'list' ) : 'block';
		$text = (string) $this->in( 'bulk' );
		// Nonce and capability are verified in dispatch(); tmp_name is a server path checked by is_uploaded_file().
		// phpcs:disable WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		if ( ! empty( $_FILES['bulk_file']['tmp_name'] ) && is_uploaded_file( $_FILES['bulk_file']['tmp_name'] ) ) {
			$text .= "\n" . (string) file_get_contents( $_FILES['bulk_file']['tmp_name'], false, null, 0, 20 * MB_IN_BYTES );
		}
		// phpcs:enable
		$parsed = IpListStore::parse_bulk( $text );
		$added  = 0;
		foreach ( $parsed['valid'] as $row ) {
			if ( ! is_wp_error( $this->plugin->ip_lists()->add( $list, $row['spec'], 'import', $row['note'] ) ) ) {
				++$added;
			}
		}
		/* translators: 1: added, 2: invalid */
		Admin::add_flash( $parsed['invalid'] ? 'warning' : 'success', esc_html( sprintf( __( '%1$d entries added, %2$d lines invalid.', 'customgeoblock' ), $added, count( $parsed['invalid'] ) ) ) . ( $parsed['invalid'] ? '<br><code>' . esc_html( implode( ', ', array_slice( $parsed['invalid'], 0, 10 ) ) ) . '</code>' : '' ) );
		if ( 'block' === $list ) {
			$this->lockout_check();
		}
	}

	/**
	 * Delete entries.
	 */
	private function h_ip_delete() {
		foreach ( array_map( 'absint', (array) $this->in( 'ids', array() ) ) as $id ) {
			$this->plugin->ip_lists()->delete( $id );
		}
		Admin::add_flash( 'success', esc_html__( 'Entries deleted.', 'customgeoblock' ) );
	}

	/**
	 * Clear a list or a feed source.
	 */
	private function h_ip_clear() {
		$list   = sanitize_key( (string) $this->in( 'list' ) );
		$source = $this->in( 'source' ) ? sanitize_key( (string) $this->in( 'source' ) ) : null;
		$this->plugin->ip_lists()->clear( $list, $source );
		Admin::add_flash( 'success', esc_html__( 'List cleared.', 'customgeoblock' ) );
	}

	/**
	 * Export a list as text.
	 */
	private function h_ip_export() {
		$list = in_array( $this->in( 'list' ), IpListStore::ACCESS_LISTS, true ) ? $this->in( 'list' ) : 'block';
		nocache_headers();
		header( 'Content-Type: text/plain; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="customgeoblock-' . $list . '-' . gmdate( 'Ymd' ) . '.txt"' );
		foreach ( $this->plugin->ip_lists()->export_access_lists() as $row ) {
			if ( $row['list_key'] === $list ) {
				echo $row['spec'] . ( $row['note'] ? ', ' . str_replace( array( "\r", "\n" ), ' ', $row['note'] ) : '' ) . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- text/plain download.
			}
		}
		exit;
	}

	/**
	 * Upload a database.
	 */
	private function h_db_upload() {
		// Nonce verified in dispatch(); the file is validated by DatabaseManager before use.
		$f = isset( $_FILES['database'] ) ? $_FILES['database'] : null; // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput
		if ( ! $f || ! empty( $f['error'] ) || ! is_uploaded_file( $f['tmp_name'] ) ) {
			Admin::add_flash( 'error', esc_html__( 'Upload failed. Check upload_max_filesize / post_max_size, or place the file in the data directory via SFTP.', 'customgeoblock' ) );
			return;
		}
		$res = $this->plugin->databases()->install_upload( $f['tmp_name'], sanitize_file_name( $f['name'] ) );
		Admin::add_flash( is_wp_error( $res ) ? 'error' : 'success', is_wp_error( $res ) ? esc_html( $res->get_error_message() ) : esc_html__( 'Database installed and validated.', 'customgeoblock' ) );
	}

	/**
	 * Update now.
	 */
	private function h_db_update() {
		$item = sanitize_text_field( (string) $this->in( 'item' ) );
		$db   = $this->plugin->databases();
		switch ( $item ) {
			case 'all':
				$res = $db->update_all();
				$msg = $res ? implode(
					'; ',
					array_map(
						static function ( $k, $v ) {
							return $k . ': ' . ( is_array( $v ) ? wp_json_encode( $v ) : $v );
						},
						array_keys( $res ),
						$res
					)
				) : __( 'Nothing is configured for automatic download.', 'customgeoblock' );
				Admin::add_flash( 'info', esc_html( $msg ) );
				return;
			case 'tor':
				$res = $db->update_tor();
				break;
			case 'feeds':
				$res = $db->update_feeds();
				break;
			case 'cloudflare':
				$res = $db->update_cloudflare_ranges();
				break;
			case 'ip2location':
				$res = $db->update_ip2location();
				break;
			default:
				$res = $db->update_maxmind( $item );
		}
		if ( is_wp_error( $res ) ) {
			Admin::add_flash( 'error', esc_html( $res->get_error_message() ) );
		} else {
			Admin::add_flash( 'success', esc_html__( 'Update finished.', 'customgeoblock' ) . ' ' . esc_html( is_array( $res ) ? wp_json_encode( $res ) : (string) $res ) );
		}
	}

	/**
	 * Roll back.
	 */
	private function h_db_rollback() {
		$res = $this->plugin->databases()->rollback( sanitize_file_name( (string) $this->in( 'file' ) ) );
		Admin::add_flash( is_wp_error( $res ) ? 'error' : 'success', is_wp_error( $res ) ? esc_html( $res->get_error_message() ) : esc_html__( 'Previous database restored.', 'customgeoblock' ) );
	}

	/**
	 * Remove.
	 */
	private function h_db_remove() {
		$this->plugin->databases()->remove( sanitize_file_name( (string) $this->in( 'file' ) ) );
		Admin::add_flash( 'success', esc_html__( 'Database removed.', 'customgeoblock' ) );
	}

	/**
	 * Save credentials (empty field = keep; tick "clear" to remove).
	 */
	private function h_credentials() {
		$in = (array) $this->in( 'cred', array() );
		foreach ( Credentials::KEYS as $k ) {
			if ( ! empty( $in[ $k . '_clear' ] ) ) {
				Credentials::set( $k, '' );
			} elseif ( isset( $in[ $k ] ) && '' !== trim( (string) $in[ $k ] ) ) {
				Credentials::set( $k, trim( (string) $in[ $k ] ) );
			}
		}
		$s = (array) $this->in( 'cgb', array() );
		Settings::update( array_intersect_key( $s, array_flip( array( 'maxmind_account_id', 'maxmind_editions', 'ip2location_package' ) ) ) );
		Admin::add_flash( 'success', esc_html__( 'Credentials saved. Stored values are encrypted and never shown again.', 'customgeoblock' ) );
	}

	/**
	 * Create a page from a starter template.
	 */
	private function h_page_create() {
		$id = CustomPages::create_from_starter( sanitize_key( (string) $this->in( 'starter' ) ) );
		if ( is_wp_error( $id ) ) {
			Admin::add_flash( 'error', esc_html( $id->get_error_message() ) );
			return;
		}
		Admin::add_flash( 'success', esc_html__( 'Draft page created. Edit and publish it, then use it in a rule.', 'customgeoblock' ) );
		$this->back( get_edit_post_link( $id, 'raw' ) );
	}

	/**
	 * Register an existing page.
	 */
	private function h_page_register() {
		$id = absint( $this->in( 'page_id' ) );
		if ( ! $id || ! get_post( $id ) ) {
			Admin::add_flash( 'error', esc_html__( 'Choose a page.', 'customgeoblock' ) );
			return;
		}
		CustomPages::save(
			$id,
			array(
				'purpose'   => sanitize_key( (string) $this->in( 'purpose' ) ),
				'language'  => sanitize_text_field( (string) $this->in( 'language' ) ),
				'countries' => sanitize_text_field( (string) $this->in( 'countries' ) ),
			),
			(bool) $this->in( 'apply_seo' )
		);
		Admin::add_flash( 'success', esc_html__( 'Page registered.', 'customgeoblock' ) );
	}

	/**
	 * Unregister a page.
	 */
	private function h_page_unregister() {
		CustomPages::remove( absint( $this->in( 'page_id' ) ) );
		Admin::add_flash( 'success', esc_html__( 'Page removed from the list (the page itself was not deleted).', 'customgeoblock' ) );
	}

	/**
	 * SEO settings for a page (from SEO & Indexing screen).
	 */
	private function h_seo_save() {
		$id  = absint( $this->in( 'page_id' ) );
		$res = SeoManager::save( $id, (array) $this->in( 'seo', array() ), (bool) $this->in( 'confirm_front' ) );
		if ( true !== $res ) {
			foreach ( $res as $e ) {
				Admin::add_flash( 'error', esc_html( $e ) );
			}
			return;
		}
		Admin::add_flash( 'success', esc_html__( 'SEO settings saved for this page only.', 'customgeoblock' ) );
	}

	/**
	 * Export logs.
	 */
	private function h_logs_export() {
		$format = 'json' === $this->in( 'format' ) ? 'json' : 'csv';
		$f      = array_map( 'sanitize_text_field', (array) $this->in( 'f', array() ) );
		$f['per_page'] = 100000;
		$rows   = $this->plugin->logger()->query( $f )['rows'];
		nocache_headers();
		header( 'Content-Disposition: attachment; filename="customgeoblock-logs-' . gmdate( 'Ymd' ) . '.' . $format . '"' );
		if ( 'json' === $format ) {
			header( 'Content-Type: application/json; charset=utf-8' );
			echo wp_json_encode( $rows );
			exit;
		}
		header( 'Content-Type: text/csv; charset=utf-8' );
		$out = fopen( 'php://output', 'w' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
		if ( $rows ) {
			fputcsv( $out, array_keys( $rows[0] ) );
		}
		foreach ( $rows as $r ) {
			// Neutralise spreadsheet formulas.
			fputcsv(
				$out,
				array_map(
					static function ( $v ) {
						return is_string( $v ) && preg_match( '/^[=+\-@\t\r]/', $v ) ? "'" . $v : $v;
					},
					$r
				)
			);
		}
		exit;
	}

	/**
	 * Purge logs.
	 */
	private function h_logs_purge() {
		$this->plugin->logger()->purge( (bool) $this->in( 'stats' ) );
		Admin::add_flash( 'success', esc_html__( 'Logs deleted.', 'customgeoblock' ) );
	}

	/**
	 * Export configuration.
	 */
	private function h_export() {
		$parts = array_intersect( array_map( 'sanitize_key', (array) $this->in( 'parts', array() ) ), array( 'rules', 'settings', 'ip_lists', 'pages' ) );
		nocache_headers();
		header( 'Content-Type: application/json; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="customgeoblock-config-' . gmdate( 'Ymd-His' ) . '.json"' );
		echo wp_json_encode( ConfigTransfer::export( $parts ? array_values( $parts ) : array( 'rules', 'settings', 'ip_lists', 'pages' ) ), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
		exit;
	}

	/**
	 * Import (preview first, then apply with the stored upload).
	 */
	private function h_import() {
		$key = 'cgb_import_' . get_current_user_id();
		if ( $this->in( 'apply' ) ) {
			$data = get_transient( $key );
			delete_transient( $key );
			if ( ! is_array( $data ) ) {
				Admin::add_flash( 'error', esc_html__( 'The import expired. Upload the file again.', 'customgeoblock' ) );
				return;
			}
			$res = ConfigTransfer::import( $data, 'replace' === $this->in( 'mode' ) ? 'replace' : 'merge', ! $this->in( 'keep_enabled' ) );
			foreach ( $res['errors'] as $e ) {
				Admin::add_flash( 'error', esc_html( $e ) );
			}
			foreach ( array_unique( $res['warnings'] ) as $w ) {
				Admin::add_flash( 'warning', esc_html( $w ) );
			}
			if ( ! empty( $res['applied'] ) ) {
				Admin::add_flash( 'success', esc_html__( 'Configuration imported. A backup of the previous configuration was saved.', 'customgeoblock' ) );
			}
			$this->back( Admin::url( 'transfer' ) );
		}
		// Nonce verified in dispatch(); the JSON is validated by ConfigTransfer::preview().
		$f = isset( $_FILES['config'] ) ? $_FILES['config'] : null; // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput
		if ( ! $f || ! empty( $f['error'] ) || ! is_uploaded_file( $f['tmp_name'] ) || $f['size'] > 20 * MB_IN_BYTES ) {
			Admin::add_flash( 'error', esc_html__( 'Choose a JSON file (max 20 MB).', 'customgeoblock' ) );
			return;
		}
		$data = json_decode( (string) file_get_contents( $f['tmp_name'] ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$mode = 'replace' === $this->in( 'mode' ) ? 'replace' : 'merge';
		$prev = ConfigTransfer::preview( $data, $mode );
		if ( ! $prev['ok'] ) {
			foreach ( $prev['errors'] as $e ) {
				Admin::add_flash( 'error', esc_html( $e ) );
			}
			return;
		}
		set_transient( $key, $data, 15 * MINUTE_IN_SECONDS );
		set_transient( $key . '_preview', $prev, 15 * MINUTE_IN_SECONDS );
		$this->back( Admin::url( 'transfer', array( 'preview' => 1 ) ) );
	}

	/**
	 * Restore a backup.
	 */
	private function h_backup_restore() {
		ConfigTransfer::backup( __( 'Before restore', 'customgeoblock' ) );
		$ok = ConfigTransfer::restore( sanitize_key( (string) $this->in( 'backup' ) ) );
		Admin::add_flash( $ok ? 'success' : 'error', $ok ? esc_html__( 'Backup restored.', 'customgeoblock' ) : esc_html__( 'Backup not found.', 'customgeoblock' ) );
	}

	/**
	 * Emergency switch.
	 */
	private function h_emergency() {
		if ( 'on' === $this->in( 'state' ) ) {
			update_option( Settings::EMERGENCY, true, true );
			Admin::add_flash( 'warning', esc_html__( 'Enforcement is disabled. Rules are kept but no visitor is affected.', 'customgeoblock' ) );
		} else {
			delete_option( Settings::EMERGENCY );
			Admin::add_flash( 'success', esc_html__( 'Enforcement re-enabled.', 'customgeoblock' ) );
		}
	}

	/**
	 * Download diagnostics.
	 */
	private function h_report() {
		nocache_headers();
		header( 'Content-Type: application/json; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="customgeoblock-diagnostics-' . gmdate( 'Ymd-His' ) . '.json"' );
		echo wp_json_encode( Diagnostics::report( true ), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
		exit;
	}

	/**
	 * Add an example rule (disabled).
	 */
	private function h_example_add() {
		$all = Examples::all();
		$key = sanitize_key( (string) $this->in( 'key' ) );
		if ( ! isset( $all[ $key ] ) ) {
			return;
		}
		$rule                = $all[ $key ][2];
		$rule['enabled']     = false;
		$rule['tags']        = array( 'example' );
		$rule['description'] = $all[ $key ][1];
		$res                 = $this->plugin->rules()->save( $rule );
		Admin::add_flash( 'success', esc_html__( 'Example added as a disabled rule. Choose its destination, test it in the simulator, then enable it.', 'customgeoblock' ) );
		$this->back( Admin::url( 'rules', array( 'edit' => $res['rule']['id'] ) ) );
	}

	/**
	 * Enable / disable a rule (no-JS fallback).
	 */
	private function h_rule_toggle() {
		$id  = sanitize_text_field( (string) $this->in( 'rule' ) );
		$on  = (bool) $this->in( 'enable' );
		$res = $this->plugin->rules()->set_enabled( $id, $on );
		if ( true !== $res ) {
			Admin::add_flash( 'error', esc_html( implode( ' ', $res ) ) );
			return;
		}
		if ( $on ) {
			$this->lockout_check();
		}
		Admin::add_flash( 'success', $on ? esc_html__( 'Rule enabled.', 'customgeoblock' ) : esc_html__( 'Rule disabled.', 'customgeoblock' ) );
	}

	/**
	 * Delete a rule.
	 */
	private function h_rule_delete() {
		$this->plugin->rules()->delete( sanitize_text_field( (string) $this->in( 'rule' ) ) );
		Admin::add_flash( 'success', esc_html__( 'Rule deleted.', 'customgeoblock' ) );
	}

	/**
	 * Duplicate a rule.
	 */
	private function h_rule_duplicate() {
		$this->plugin->rules()->duplicate( sanitize_text_field( (string) $this->in( 'rule' ) ) );
		Admin::add_flash( 'success', esc_html__( 'Rule duplicated (disabled).', 'customgeoblock' ) );
	}

	/**
	 * Dismiss the cache notice.
	 */
	private function h_cache_ack() {
		update_option( 'customgeoblock_cache_ack', 1, false );
	}

	/**
	 * Setup wizard.
	 */
	private function h_wizard() {
		$in   = (array) $this->in( 'cgb', array() );
		$keep = array_intersect_key( $in, array_flip( array( 'trust_cloudflare', 'trusted_proxies', 'geo_enabled', 'log_enabled', 'stats_enabled', 'cache_mode' ) ) );
		$keep['wizard_done'] = true;
		Settings::update( $keep );
		$this->lockout_check();
		Admin::add_flash( 'success', esc_html__( 'Setup saved. No rules are active yet: add one from the example library or build your own.', 'customgeoblock' ) );
		$this->back( Admin::url( '' ) );
	}
}
