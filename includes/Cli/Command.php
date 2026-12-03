<?php
/**
 * WP-CLI commands: wp customgeoblock …
 *
 * @package CustomGeoBlock
 */

namespace CustomGeoBlock\Cli;

use CustomGeoBlock\Diagnostics\Simulator;
use CustomGeoBlock\ImportExport\ConfigTransfer;
use CustomGeoBlock\Plugin;
use CustomGeoBlock\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Manage CustomGeoBlock rules, databases and emergency recovery.
 */
class Command {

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
	 * List rules.
	 *
	 * ## OPTIONS
	 *
	 * [--format=<format>]
	 * : table, json, csv, yaml. Default table.
	 *
	 * ## EXAMPLES
	 *
	 *     wp customgeoblock rules
	 *
	 * @subcommand rules
	 * @param array $args  Args.
	 * @param array $assoc Assoc.
	 */
	public function rules( $args, $assoc ) {
		$rows = array();
		foreach ( \CustomGeoBlock\Rules\RuleEngine::sort_rules( $this->plugin->rules()->all() ) as $r ) {
			$rows[] = array(
				'id'       => $r['id'],
				'priority' => $r['priority'],
				'enabled'  => $r['enabled'] ? 'yes' : 'no',
				'action'   => $r['action']['type'],
				'name'     => $r['name'],
			);
		}
		\WP_CLI\Utils\format_items( isset( $assoc['format'] ) ? $assoc['format'] : 'table', $rows, array( 'id', 'priority', 'enabled', 'action', 'name' ) );
	}

	/**
	 * Enable a rule.
	 *
	 * ## OPTIONS
	 *
	 * <id>
	 * : Rule id.
	 *
	 * @param array $args Args.
	 */
	public function enable( $args ) {
		$res = $this->plugin->rules()->set_enabled( $args[0], true );
		if ( true !== $res ) {
			\WP_CLI::error( implode( ' ', $res ) );
		}
		foreach ( \CustomGeoBlock\Security\LockoutGuard::check( $this->plugin->rules()->all() ) as $w ) {
			\WP_CLI::warning( $w );
		}
		\WP_CLI::success( 'Rule enabled.' );
	}

	/**
	 * Disable a rule, or all rules with --all.
	 *
	 * ## OPTIONS
	 *
	 * [<id>]
	 * : Rule id.
	 *
	 * [--all]
	 * : Disable every rule.
	 *
	 * @param array $args  Args.
	 * @param array $assoc Assoc.
	 */
	public function disable( $args, $assoc ) {
		if ( ! empty( $assoc['all'] ) ) {
			\WP_CLI::success( sprintf( '%d rules disabled.', $this->plugin->rules()->disable_all() ) );
			return;
		}
		if ( empty( $args[0] ) ) {
			\WP_CLI::error( 'Give a rule id or --all.' );
		}
		$res = $this->plugin->rules()->set_enabled( $args[0], false );
		if ( true !== $res ) {
			\WP_CLI::error( implode( ' ', $res ) );
		}
		\WP_CLI::success( 'Rule disabled.' );
	}

	/**
	 * Simulate a request and show the decision.
	 *
	 * ## OPTIONS
	 *
	 * [--url=<url>]
	 * : URL or path. Default home.
	 *
	 * [--ip=<ip>]
	 * : Visitor IP (looked up in installed databases).
	 *
	 * [--country=<cc>]
	 * : Override country.
	 *
	 * [--lang=<accept-language>]
	 * : Accept-Language header, e.g. "zh-CN,zh;q=0.9".
	 *
	 * [--vpn=<status>]
	 * : detected|suspected|not_detected|unknown.
	 *
	 * [--tor=<status>]
	 * : detected|not_detected|unknown.
	 *
	 * [--role=<role>]
	 * : Simulate a logged-in role.
	 *
	 * [--format=<format>]
	 * : summary (default) or json.
	 *
	 * ## EXAMPLES
	 *
	 *     wp customgeoblock simulate --country=US --lang="zh-CN,zh;q=0.9"
	 *
	 * @param array $args  Args.
	 * @param array $assoc Assoc.
	 */
	public function simulate( $args, $assoc ) {
		$res = Simulator::run(
			array(
				'url'             => isset( $assoc['url'] ) ? $assoc['url'] : home_url( '/' ),
				'ip'              => isset( $assoc['ip'] ) ? $assoc['ip'] : '',
				'country'         => isset( $assoc['country'] ) ? $assoc['country'] : '',
				'accept_language' => isset( $assoc['lang'] ) ? $assoc['lang'] : '',
				'vpn'             => isset( $assoc['vpn'] ) ? $assoc['vpn'] : '',
				'tor'             => isset( $assoc['tor'] ) ? $assoc['tor'] : '',
				'role'            => isset( $assoc['role'] ) ? $assoc['role'] : '',
			)
		);
		if ( isset( $assoc['format'] ) && 'json' === $assoc['format'] ) {
			\WP_CLI::line( wp_json_encode( $res, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) );
			return;
		}
		$d = $res['decision'];
		\WP_CLI::line( 'Decision:  ' . $d['type'] . ( $d['rule'] ? ' (rule "' . $d['rule'] . '")' : '' ) );
		\WP_CLI::line( 'Reason:    ' . $d['reason'] );
		\WP_CLI::line( 'Status:    ' . $res['response']['status'] . ( $res['response']['location'] ? ' → ' . $res['response']['location'] : '' ) );
		\WP_CLI::line( 'Robots:    ' . $res['response']['robots'] );
		if ( $res['response']['destination'] ) {
			\WP_CLI::line( 'Dest robots: ' . $res['response']['destination']['robots'] . '; sitemap: ' . $res['response']['destination']['sitemap'] );
		}
		foreach ( $d['trace'] as $t ) {
			\WP_CLI::line( sprintf( '  [%s] %s (%s): %s', $t['result'], $t['name'], $t['action'], $t['reason'] ) );
		}
	}

	/**
	 * Test one rule against a simulated visitor (only that rule is evaluated).
	 *
	 * ## OPTIONS
	 *
	 * <id>
	 * : Rule id.
	 *
	 * [--country=<cc>]
	 * : Country.
	 *
	 * [--lang=<accept-language>]
	 * : Accept-Language.
	 *
	 * [--url=<url>]
	 * : URL.
	 *
	 * @param array $args  Args.
	 * @param array $assoc Assoc.
	 */
	public function test( $args, $assoc ) {
		$rule = $this->plugin->rules()->get( $args[0] );
		if ( ! $rule ) {
			\WP_CLI::error( 'Rule not found.' );
		}
		$rule['enabled'] = true;
		$res             = Simulator::run(
			array(
				'url'             => isset( $assoc['url'] ) ? $assoc['url'] : home_url( '/' ),
				'country'         => isset( $assoc['country'] ) ? $assoc['country'] : '',
				'accept_language' => isset( $assoc['lang'] ) ? $assoc['lang'] : '',
			),
			array( $rule )
		);
		\WP_CLI::line( $res['decision']['type'] . ': ' . $res['decision']['reason'] );
	}

	/**
	 * Update detection databases and lists now.
	 *
	 * @subcommand update-databases
	 */
	public function update_databases() {
		foreach ( $this->plugin->databases()->update_all() as $item => $result ) {
			\WP_CLI::line( $item . ': ' . ( is_array( $result ) ? wp_json_encode( $result ) : $result ) );
		}
		\WP_CLI::success( 'Update run finished.' );
	}

	/**
	 * Show provider status.
	 *
	 * @subcommand providers
	 */
	public function providers() {
		$rows = array();
		foreach ( $this->plugin->geo()->providers() as $id => $p ) {
			$h      = $p->health();
			$rows[] = array(
				'provider' => 'geo:' . $id,
				'status'   => $h['status'],
				'provides' => implode( ',', $p->capabilities() ),
				'message'  => $h['message'],
			);
		}
		foreach ( $this->plugin->network()->providers() as $id => $p ) {
			$h      = $p->health();
			$rows[] = array(
				'provider' => 'network:' . $id,
				'status'   => $h['status'],
				'provides' => implode( ',', $p->covers() ),
				'message'  => $h['message'],
			);
		}
		\WP_CLI\Utils\format_items( 'table', $rows, array( 'provider', 'status', 'provides', 'message' ) );
	}

	/**
	 * Export configuration as JSON (no secrets).
	 *
	 * [--file=<path>]
	 * : Write to a file instead of stdout.
	 *
	 * @param array $args  Args.
	 * @param array $assoc Assoc.
	 */
	public function export( $args, $assoc ) {
		$json = wp_json_encode( ConfigTransfer::export(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
		if ( ! empty( $assoc['file'] ) ) {
			file_put_contents( $assoc['file'], $json ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
			\WP_CLI::success( 'Written to ' . $assoc['file'] );
			return;
		}
		\WP_CLI::line( $json );
	}

	/**
	 * Import configuration JSON.
	 *
	 * <file>
	 * : JSON file.
	 *
	 * [--mode=<mode>]
	 * : merge (default) or replace.
	 *
	 * [--dry-run]
	 * : Only show what would change.
	 *
	 * [--keep-enabled]
	 * : Keep enabled flags and import blocklists (default imports everything disabled).
	 *
	 * @param array $args  Args.
	 * @param array $assoc Assoc.
	 */
	public function import( $args, $assoc ) {
		$data = json_decode( (string) file_get_contents( $args[0] ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$mode = isset( $assoc['mode'] ) && 'replace' === $assoc['mode'] ? 'replace' : 'merge';
		$res  = ! empty( $assoc['dry-run'] ) ? ConfigTransfer::preview( $data, $mode ) : ConfigTransfer::import( (array) $data, $mode, empty( $assoc['keep-enabled'] ) );
		foreach ( $res['errors'] as $e ) {
			\WP_CLI::error( $e, false );
		}
		foreach ( $res['warnings'] as $w ) {
			\WP_CLI::warning( $w );
		}
		\WP_CLI::line( wp_json_encode( $res['summary'] ) );
		if ( $res['ok'] ) {
			\WP_CLI::success( ! empty( $assoc['dry-run'] ) ? 'Dry run complete.' : 'Imported.' );
		}
	}

	/**
	 * Emergency: stop all enforcement immediately (rules stay as they are).
	 *
	 * ## EXAMPLES
	 *
	 *     wp customgeoblock emergency-disable
	 *
	 * @subcommand emergency-disable
	 */
	public function emergency_disable() {
		update_option( Settings::EMERGENCY, true, true );
		\WP_CLI::success( 'Enforcement disabled. Re-enable with: wp customgeoblock emergency-enable' );
	}

	/**
	 * Re-enable enforcement after an emergency stop.
	 *
	 * @subcommand emergency-enable
	 */
	public function emergency_enable() {
		delete_option( Settings::EMERGENCY );
		if ( defined( 'CUSTOMGEOBLOCK_DISABLE_ENFORCEMENT' ) && CUSTOMGEOBLOCK_DISABLE_ENFORCEMENT ) {
			\WP_CLI::warning( 'CUSTOMGEOBLOCK_DISABLE_ENFORCEMENT is still set in wp-config.php; enforcement stays off until you remove it.' );
		}
		\WP_CLI::success( 'Emergency switch cleared.' );
	}

	/**
	 * Reset access control: disable all rules, turn off geographic and ASN
	 * restrictions and clear the IP blocklist. A backup is taken first.
	 *
	 * [--yes]
	 * : Skip confirmation.
	 *
	 * @subcommand reset-access
	 * @param array $args  Args.
	 * @param array $assoc Assoc.
	 */
	public function reset_access( $args, $assoc ) {
		\WP_CLI::confirm( 'Disable all rules and clear restrictions and the IP blocklist?', $assoc );
		ConfigTransfer::backup( 'Before WP-CLI reset' );
		$n = $this->plugin->rules()->disable_all();
		$r = (array) Settings::get( 'restrictions' );
		$r['geo']['mode'] = 'off';
		$r['asn_block']   = array();
		Settings::update( array( 'restrictions' => $r ) );
		$this->plugin->ip_lists()->clear( 'block' );
		\WP_CLI::success( sprintf( 'Reset done: %d rules disabled, restrictions off, blocklist cleared. A backup is under Import / Export.', $n ) );
	}
}
