<?php
/**
 * Encrypted storage for provider credentials.
 *
 * @package CustomGeoBlock
 */

namespace CustomGeoBlock\Security;

defined( 'ABSPATH' ) || exit;

/**
 * Secrets are kept in a non-autoloaded option, encrypted with libsodium using
 * a key derived from the site's AUTH salt. A wp-config.php constant always
 * wins and is never written to the database:
 *   CUSTOMGEOBLOCK_MAXMIND_LICENSE_KEY, CUSTOMGEOBLOCK_IP2LOCATION_TOKEN,
 *   CUSTOMGEOBLOCK_HTTP_PROVIDER_KEY.
 * Secrets are excluded from exports, diagnostics and logs.
 */
final class Credentials {

	const OPTION = 'customgeoblock_secrets';
	const KEYS   = array( 'maxmind_license_key', 'ip2location_token', 'http_provider_key' );

	/**
	 * Get a secret.
	 *
	 * @param string $name Name.
	 * @return string
	 */
	public static function get( $name ) {
		$const = 'CUSTOMGEOBLOCK_' . strtoupper( $name );
		if ( 'maxmind_license_key' === $name ) {
			$const = 'CUSTOMGEOBLOCK_MAXMIND_LICENSE_KEY';
		}
		if ( defined( $const ) ) {
			return (string) constant( $const );
		}
		$all = get_option( self::OPTION, array() );
		if ( ! is_array( $all ) || empty( $all[ $name ] ) ) {
			return '';
		}
		return self::decrypt( (string) $all[ $name ] );
	}

	/**
	 * Is a secret set (without decrypting)?
	 *
	 * @param string $name Name.
	 * @return bool
	 */
	public static function has( $name ) {
		return '' !== self::get( $name );
	}

	/**
	 * Is the value coming from a constant?
	 *
	 * @param string $name Name.
	 * @return bool
	 */
	public static function from_constant( $name ) {
		return defined( 'CUSTOMGEOBLOCK_' . strtoupper( $name ) );
	}

	/**
	 * Set (empty string deletes).
	 *
	 * @param string $name  Name.
	 * @param string $value Value.
	 */
	public static function set( $name, $value ) {
		if ( ! in_array( $name, self::KEYS, true ) ) {
			return;
		}
		$all = get_option( self::OPTION, array() );
		$all = is_array( $all ) ? $all : array();
		if ( '' === (string) $value ) {
			unset( $all[ $name ] );
		} else {
			$all[ $name ] = self::encrypt( (string) $value );
		}
		update_option( self::OPTION, $all, false );
	}

	/**
	 * Mask for display.
	 *
	 * @param string $name Name.
	 * @return string
	 */
	public static function masked( $name ) {
		$v = self::get( $name );
		return '' === $v ? '' : str_repeat( '•', 8 ) . substr( $v, -4 );
	}

	/**
	 * Derive the key.
	 *
	 * @return string
	 */
	private static function key() {
		$salt = function_exists( 'wp_salt' ) ? wp_salt( 'auth' ) : 'customgeoblock';
		return hash( 'sha256', 'customgeoblock-credentials|' . $salt, true );
	}

	/**
	 * Encrypt.
	 *
	 * @param string $plain Plain text.
	 * @return string
	 */
	private static function encrypt( $plain ) {
		if ( function_exists( 'sodium_crypto_secretbox' ) ) {
			$nonce = random_bytes( SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
			return 's1:' . base64_encode( $nonce . sodium_crypto_secretbox( $plain, $nonce, self::key() ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
		}
		$iv = random_bytes( 16 );
		$ct = openssl_encrypt( $plain, 'aes-256-cbc', self::key(), OPENSSL_RAW_DATA, $iv );
		$mac = hash_hmac( 'sha256', $iv . $ct, self::key(), true );
		return 'o1:' . base64_encode( $iv . $mac . $ct ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
	}

	/**
	 * Decrypt ('' on failure, e.g. after salts changed).
	 *
	 * @param string $stored Stored value.
	 * @return string
	 */
	private static function decrypt( $stored ) {
		$raw = base64_decode( substr( $stored, 3 ), true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode
		if ( false === $raw ) {
			return '';
		}
		if ( 0 === strpos( $stored, 's1:' ) && function_exists( 'sodium_crypto_secretbox_open' ) ) {
			$nonce = substr( $raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
			$plain = sodium_crypto_secretbox_open( substr( $raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ), $nonce, self::key() );
			return false === $plain ? '' : $plain;
		}
		if ( 0 === strpos( $stored, 'o1:' ) ) {
			$iv  = substr( $raw, 0, 16 );
			$mac = substr( $raw, 16, 32 );
			$ct  = substr( $raw, 48 );
			if ( ! hash_equals( hash_hmac( 'sha256', $iv . $ct, self::key(), true ), $mac ) ) {
				return '';
			}
			$plain = openssl_decrypt( $ct, 'aes-256-cbc', self::key(), OPENSSL_RAW_DATA, $iv );
			return false === $plain ? '' : $plain;
		}
		return '';
	}
}
