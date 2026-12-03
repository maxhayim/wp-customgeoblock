<?php
/**
 * Detection database storage, uploads, downloads, updates and rollback.
 *
 * @package CustomGeoBlock
 */

namespace CustomGeoBlock\Database;

use CustomGeoBlock\Geolocation\Ip2LocationBinReader;
use CustomGeoBlock\Geolocation\MmdbReader;
use CustomGeoBlock\Network\IpListStore;
use CustomGeoBlock\Network\IpUtils;
use CustomGeoBlock\Security\Credentials;
use CustomGeoBlock\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Files live in CUSTOMGEOBLOCK_DATA_DIR (recommended: outside the web root)
 * or wp-content/customgeoblock-data/ protected by deny rules. Every install is
 * validated first, then swapped in with rename(); the previous file is kept as
 * "<name>.prev" for rollback. A failed or invalid download never replaces a
 * working database.
 */
class DatabaseManager {

	const STATUS_OPTION = 'customgeoblock_db_status';
	const CRON_HOOK     = 'customgeoblock_update_databases';
	const TOR_URL       = 'https://check.torproject.org/torbulkexitlist';
	const MAXMIND_URL   = 'https://download.maxmind.com/geoip/databases/%s/download?suffix=%s';
	const IP2L_URL      = 'https://www.ip2location.com/download/?token=%s&file=%s';
	const CF_V4         = 'https://www.cloudflare.com/ips-v4';
	const CF_V6         = 'https://www.cloudflare.com/ips-v6';
	const MAX_DOWNLOAD  = 157286400; // 150 MB.

	/** @var IpListStore */
	private $lists;

	/**
	 * Constructor.
	 *
	 * @param IpListStore $lists IP list store.
	 */
	public function __construct( IpListStore $lists ) {
		$this->lists = $lists;
	}

	/**
	 * Data directory (created and protected on first use).
	 *
	 * @return string
	 */
	public function dir() {
		$dir = defined( 'CUSTOMGEOBLOCK_DATA_DIR' ) ? rtrim( (string) CUSTOMGEOBLOCK_DATA_DIR, '/\\' ) : WP_CONTENT_DIR . '/customgeoblock-data';
		/**
		 * Filter the detection database directory.
		 *
		 * @param string $dir Directory.
		 */
		$dir = apply_filters( 'customgeoblock_data_dir', $dir );
		if ( ! is_dir( $dir ) ) {
			wp_mkdir_p( $dir );
		}
		$this->protect( $dir );
		return $dir;
	}

	/**
	 * Write deny files for Apache, IIS and directory listing.
	 *
	 * @param string $dir Directory.
	 */
	private function protect( $dir ) {
		if ( ! is_dir( $dir ) || ! wp_is_writable( $dir ) ) {
			return;
		}
		$files = array(
			'.htaccess'  => "# CustomGeoBlock: deny web access to detection databases.\n<IfModule mod_authz_core.c>\n\tRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\n\tDeny from all\n</IfModule>\n",
			'web.config' => "<?xml version=\"1.0\"?>\n<configuration><system.webServer><authorization><deny users=\"*\" /></authorization></system.webServer></configuration>\n",
			'index.php'  => "<?php\n// Silence is golden.\n",
		);
		foreach ( $files as $name => $body ) {
			if ( ! file_exists( $dir . '/' . $name ) ) {
				file_put_contents( $dir . '/' . $name, $body ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
			}
		}
	}

	/**
	 * Is the data directory inside the public web root?
	 *
	 * @return bool
	 */
	public function dir_is_public() {
		$root = realpath( ABSPATH );
		$dir  = realpath( $this->dir() );
		return $root && $dir && 0 === strpos( $dir, $root );
	}

	/**
	 * Path of a named database file.
	 *
	 * @param string $name File name.
	 * @return string
	 */
	public function path( $name ) {
		return $this->dir() . '/' . basename( $name );
	}

	/**
	 * File details.
	 *
	 * @param string $name File name.
	 * @return array|null
	 */
	public function file_info( $name ) {
		$f = $this->path( $name );
		if ( ! is_file( $f ) ) {
			return null;
		}
		$mtime = (int) filemtime( $f );
		$info  = array(
			'file'       => basename( $f ),
			'size'       => (int) filesize( $f ),
			'installed'  => $mtime,
			'age_days'   => (int) floor( ( time() - $mtime ) / DAY_IN_SECONDS ),
			'build'      => null,
			'type'       => null,
			'can_revert' => is_file( $f . '.prev' ),
		);
		if ( '.mmdb' === substr( $name, -5 ) ) {
			try {
				$r             = new MmdbReader( $f );
				$info['build'] = $r->build_epoch();
				$info['type']  = $r->type();
				if ( $info['build'] ) {
					$info['age_days'] = (int) floor( ( time() - $info['build'] ) / DAY_IN_SECONDS );
				}
			} catch ( \Throwable $e ) {
				$info['type'] = 'invalid';
			}
		}
		return $info;
	}

	/**
	 * Installed databases.
	 *
	 * @return array
	 */
	public function installed() {
		$out = array();
		foreach ( (array) glob( $this->dir() . '/*' ) as $f ) {
			$name = basename( (string) $f );
			if ( preg_match( '/\.(mmdb|BIN)$/', $name ) ) {
				$out[ $name ] = $this->file_info( $name );
			}
		}
		return $out;
	}

	/**
	 * Validate a candidate database file.
	 *
	 * @param string $file Candidate.
	 * @param string $name Target name (decides the format).
	 * @return true|string
	 */
	public function validate( $file, $name ) {
		if ( ! is_file( $file ) || filesize( $file ) < 64 ) {
			return __( 'The file is empty or incomplete.', 'customgeoblock' );
		}
		if ( '.mmdb' === substr( $name, -5 ) ) {
			$hint = preg_replace( '/^(GeoLite2|GeoIP2)-|\.mmdb$/', '', $name );
			return MmdbReader::validate( $file, $hint );
		}
		if ( '.BIN' === substr( $name, -4 ) ) {
			return Ip2LocationBinReader::validate( $file );
		}
		return __( 'Unsupported database type.', 'customgeoblock' );
	}

	/**
	 * Validate and atomically install a database file.
	 *
	 * @param string $tmp  Candidate file (will be moved or deleted).
	 * @param string $name Target name.
	 * @return true|\WP_Error
	 */
	public function install( $tmp, $name ) {
		$name  = basename( $name );
		$valid = $this->validate( $tmp, $name );
		if ( true !== $valid ) {
			wp_delete_file( $tmp );
			$this->record( $name, false, (string) $valid );
			return new \WP_Error( 'cgb_invalid_db', (string) $valid );
		}
		$target = $this->path( $name );
		$stage  = $target . '.new';
		if ( ! @copy( $tmp, $stage ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			wp_delete_file( $tmp );
			return new \WP_Error( 'cgb_write', __( 'Could not write to the data directory.', 'customgeoblock' ) );
		}
		wp_delete_file( $tmp );
		if ( true !== $this->validate( $stage, $name ) ) {
			wp_delete_file( $stage );
			return new \WP_Error( 'cgb_write', __( 'The copied file failed validation.', 'customgeoblock' ) );
		}
		if ( is_file( $target ) ) {
			@rename( $target, $target . '.prev' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.rename_rename
		}
		if ( ! @rename( $stage, $target ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.rename_rename
			if ( is_file( $target . '.prev' ) ) {
				@rename( $target . '.prev', $target ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.rename_rename
			}
			return new \WP_Error( 'cgb_write', __( 'Could not replace the database file.', 'customgeoblock' ) );
		}
		$this->record( $name, true, '' );
		$this->flush_lookup_cache();
		return true;
	}

	/**
	 * Restore the previous version of a database.
	 *
	 * @param string $name Name.
	 * @return true|\WP_Error
	 */
	public function rollback( $name ) {
		$target = $this->path( $name );
		if ( ! is_file( $target . '.prev' ) ) {
			return new \WP_Error( 'cgb_no_prev', __( 'No previous version is available.', 'customgeoblock' ) );
		}
		if ( true !== $this->validate( $target . '.prev', $name ) ) {
			return new \WP_Error( 'cgb_invalid_db', __( 'The previous version is not valid.', 'customgeoblock' ) );
		}
		$swap = $target . '.swap';
		@rename( $target, $swap ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.rename_rename
		@rename( $target . '.prev', $target ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.rename_rename
		@rename( $swap, $target . '.prev' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.rename_rename
		$this->record( $name, true, 'rolled back' );
		$this->flush_lookup_cache();
		return true;
	}

	/**
	 * Delete a database (and its previous version).
	 *
	 * @param string $name Name.
	 */
	public function remove( $name ) {
		$target = $this->path( $name );
		foreach ( array( $target, $target . '.prev' ) as $f ) {
			if ( is_file( $f ) ) {
				wp_delete_file( $f );
			}
		}
		$this->flush_lookup_cache();
	}

	/**
	 * Install an uploaded file (.mmdb, .BIN, .tar.gz, .zip).
	 *
	 * @param string $tmp           Uploaded temp file.
	 * @param string $original_name Client file name.
	 * @return true|\WP_Error
	 */
	public function install_upload( $tmp, $original_name ) {
		$lower = strtolower( $original_name );
		$work  = wp_tempnam( 'cgb-upload' );
		if ( ! @copy( $tmp, $work ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			return new \WP_Error( 'cgb_upload', __( 'Could not read the upload.', 'customgeoblock' ) );
		}
		if ( preg_match( '/\.(tar\.gz|tgz)$/', $lower ) ) {
			$extracted = $this->extract_tar_gz( $work, '/\.mmdb$/i' );
			wp_delete_file( $work );
			if ( is_wp_error( $extracted ) ) {
				return $extracted;
			}
			return $this->install( $extracted['file'], $this->canonical_name( $extracted['name'] ) );
		}
		if ( '.zip' === substr( $lower, -4 ) ) {
			$extracted = $this->extract_zip( $work, '/\.(bin|mmdb)$/i' );
			wp_delete_file( $work );
			if ( is_wp_error( $extracted ) ) {
				return $extracted;
			}
			return $this->install( $extracted['file'], $this->canonical_name( $extracted['name'] ) );
		}
		if ( '.mmdb' === substr( $lower, -5 ) || '.bin' === substr( $lower, -4 ) ) {
			return $this->install( $work, $this->canonical_name( $original_name, $work ) );
		}
		wp_delete_file( $work );
		return new \WP_Error( 'cgb_upload', __( 'Upload a .mmdb, .BIN, .tar.gz or .zip file.', 'customgeoblock' ) );
	}

	/**
	 * Map an uploaded file name to the stored name.
	 *
	 * @param string      $name Original name.
	 * @param string|null $file File, to read the MMDB type.
	 * @return string
	 */
	private function canonical_name( $name, $file = null ) {
		$base = basename( $name );
		if ( preg_match( '/\.bin$/i', $base ) ) {
			return 'IP2LOCATION.BIN';
		}
		$type = '';
		if ( $file ) {
			try {
				$type = ( new MmdbReader( $file ) )->type();
			} catch ( \Throwable $e ) {
				$type = '';
			}
		}
		foreach ( array( 'GeoIP2-Anonymous-IP', 'GeoLite2-ASN', 'GeoIP2-City', 'GeoLite2-City', 'GeoIP2-Country', 'GeoLite2-Country' ) as $edition ) {
			if ( 0 === stripos( $base, $edition ) || 0 === stripos( $type, $edition ) ) {
				return $edition . '.mmdb';
			}
		}
		if ( $type && preg_match( '/ASN/i', $type ) ) {
			return 'GeoLite2-ASN.mmdb';
		}
		if ( $type && preg_match( '/City/i', $type ) ) {
			return 'GeoLite2-City.mmdb';
		}
		return 'GeoLite2-Country.mmdb';
	}

	/**
	 * Stream-extract the first matching member from a .tar.gz.
	 *
	 * @param string $archive Archive.
	 * @param string $pattern Member name regex.
	 * @return array|\WP_Error { file, name }
	 */
	public function extract_tar_gz( $archive, $pattern ) {
		$gz = @gzopen( $archive, 'rb' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		if ( ! $gz ) {
			return new \WP_Error( 'cgb_archive', __( 'Not a gzip archive.', 'customgeoblock' ) );
		}
		$found = null;
		while ( ! gzeof( $gz ) ) {
			$header = gzread( $gz, 512 );
			if ( false === $header || strlen( $header ) < 512 || trim( $header, "\0" ) === '' ) {
				break;
			}
			$name = rtrim( substr( $header, 0, 100 ), "\0" );
			$pref = rtrim( substr( $header, 345, 155 ), "\0" );
			if ( '' !== $pref ) {
				$name = $pref . '/' . $name;
			}
			$size   = octdec( trim( substr( $header, 124, 12 ), "\0 " ) );
			$type   = substr( $header, 156, 1 );
			$padded = (int) ( ceil( $size / 512 ) * 512 );
			if ( $size > self::MAX_DOWNLOAD ) {
				break;
			}
			if ( ( '0' === $type || "\0" === $type ) && preg_match( $pattern, $name ) && false === strpos( $name, '..' ) ) {
				$out = wp_tempnam( 'cgb-extract' );
				$fh  = fopen( $out, 'wb' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
				$left = $size;
				while ( $left > 0 ) {
					$chunk = gzread( $gz, (int) min( 1048576, $left ) );
					if ( false === $chunk || '' === $chunk ) {
						break;
					}
					fwrite( $fh, $chunk ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite
					$left -= strlen( $chunk );
				}
				fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
				if ( $left > 0 ) {
					wp_delete_file( $out );
					break;
				}
				$found = array(
					'file' => $out,
					'name' => basename( $name ),
				);
				break;
			}
			// Skip member data.
			$skip = $padded;
			while ( $skip > 0 ) {
				$chunk = gzread( $gz, (int) min( 1048576, $skip ) );
				if ( false === $chunk || '' === $chunk ) {
					break 2;
				}
				$skip -= strlen( $chunk );
			}
		}
		gzclose( $gz );
		return $found ? $found : new \WP_Error( 'cgb_archive', __( 'No database file was found in the archive.', 'customgeoblock' ) );
	}

	/**
	 * Extract the first matching member from a zip.
	 *
	 * @param string $archive Archive.
	 * @param string $pattern Member regex.
	 * @return array|\WP_Error
	 */
	public function extract_zip( $archive, $pattern ) {
		if ( ! class_exists( '\ZipArchive' ) ) {
			return new \WP_Error( 'cgb_archive', __( 'The PHP zip extension is required to read .zip files. Upload the extracted .BIN file instead.', 'customgeoblock' ) );
		}
		$zip = new \ZipArchive();
		if ( true !== $zip->open( $archive ) ) {
			return new \WP_Error( 'cgb_archive', __( 'Not a zip archive (the provider may have returned an error message instead of a file).', 'customgeoblock' ) );
		}
		for ( $i = 0; $i < $zip->numFiles; $i++ ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
			$stat = $zip->statIndex( $i );
			if ( $stat && preg_match( $pattern, $stat['name'] ) && $stat['size'] <= self::MAX_DOWNLOAD ) {
				$in  = $zip->getStream( $stat['name'] );
				$out = wp_tempnam( 'cgb-extract' );
				$fh  = fopen( $out, 'wb' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
				stream_copy_to_stream( $in, $fh );
				fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
				fclose( $in ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
				$zip->close();
				return array(
					'file' => $out,
					'name' => basename( $stat['name'] ),
				);
			}
		}
		$zip->close();
		return new \WP_Error( 'cgb_archive', __( 'No database file was found in the archive.', 'customgeoblock' ) );
	}

	/**
	 * Download to a temp file.
	 *
	 * @param string $url     URL.
	 * @param array  $headers Headers.
	 * @param int    $redirects Remaining manual redirects.
	 * @return string|\WP_Error Temp file.
	 */
	private function download( $url, array $headers = array(), $redirects = 3 ) {
		$tmp  = wp_tempnam( 'cgb-dl' );
		$resp = wp_safe_remote_get(
			$url,
			array(
				'timeout'             => 120,
				'redirection'         => 0,
				'stream'              => true,
				'filename'            => $tmp,
				'limit_response_size' => self::MAX_DOWNLOAD,
				'headers'             => $headers,
				'user-agent'          => 'CustomGeoBlock/' . CUSTOMGEOBLOCK_VERSION . '; WordPress',
			)
		);
		if ( is_wp_error( $resp ) ) {
			wp_delete_file( $tmp );
			return $resp;
		}
		$code = (int) wp_remote_retrieve_response_code( $resp );
		if ( in_array( $code, array( 301, 302, 303, 307, 308 ), true ) && $redirects > 0 ) {
			wp_delete_file( $tmp );
			$location = wp_remote_retrieve_header( $resp, 'location' );
			if ( ! $location || 0 !== stripos( $location, 'https://' ) ) {
				return new \WP_Error( 'cgb_download', __( 'The provider returned an invalid redirect.', 'customgeoblock' ) );
			}
			// Credentials are never forwarded to the redirect target (pre-signed URLs).
			return $this->download( $location, array(), $redirects - 1 );
		}
		if ( 200 !== $code ) {
			wp_delete_file( $tmp );
			/* translators: %d: HTTP status code */
			return new \WP_Error( 'cgb_download', sprintf( __( 'Download failed with HTTP %d. Check the credentials and download limits.', 'customgeoblock' ), $code ) );
		}
		return $tmp;
	}

	/**
	 * Download and install a MaxMind edition with SHA-256 verification.
	 *
	 * @param string $edition Edition id (GeoLite2-Country, GeoLite2-City, GeoLite2-ASN, GeoIP2-*).
	 * @return true|\WP_Error
	 */
	public function update_maxmind( $edition ) {
		$account = (string) Settings::get( 'maxmind_account_id' );
		$key     = Credentials::get( 'maxmind_license_key' );
		if ( '' === $account || '' === $key ) {
			return new \WP_Error( 'cgb_credentials', __( 'Enter your MaxMind account ID and licence key first.', 'customgeoblock' ) );
		}
		if ( ! preg_match( '/^(GeoLite2|GeoIP2)-[A-Za-z\-]+$/', $edition ) ) {
			return new \WP_Error( 'cgb_edition', __( 'Unknown edition.', 'customgeoblock' ) );
		}
		$auth = array( 'Authorization' => 'Basic ' . base64_encode( $account . ':' . $key ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
		$sum  = $this->download( sprintf( self::MAXMIND_URL, rawurlencode( $edition ), 'tar.gz.sha256' ), $auth );
		if ( is_wp_error( $sum ) ) {
			$this->record( $edition . '.mmdb', false, $sum->get_error_message() );
			return $sum;
		}
		$expected = strtolower( substr( trim( (string) file_get_contents( $sum ) ), 0, 64 ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		wp_delete_file( $sum );
		$archive = $this->download( sprintf( self::MAXMIND_URL, rawurlencode( $edition ), 'tar.gz' ), $auth );
		if ( is_wp_error( $archive ) ) {
			$this->record( $edition . '.mmdb', false, $archive->get_error_message() );
			return $archive;
		}
		if ( ! preg_match( '/^[a-f0-9]{64}$/', $expected ) || ! hash_equals( $expected, hash_file( 'sha256', $archive ) ) ) {
			wp_delete_file( $archive );
			$msg = __( 'Checksum verification failed; the existing database was kept.', 'customgeoblock' );
			$this->record( $edition . '.mmdb', false, $msg );
			return new \WP_Error( 'cgb_checksum', $msg );
		}
		$ex = $this->extract_tar_gz( $archive, '/\.mmdb$/i' );
		wp_delete_file( $archive );
		if ( is_wp_error( $ex ) ) {
			$this->record( $edition . '.mmdb', false, $ex->get_error_message() );
			return $ex;
		}
		return $this->install( $ex['file'], $edition . '.mmdb' );
	}

	/**
	 * Download and install the IP2Location package.
	 *
	 * @return true|\WP_Error
	 */
	public function update_ip2location() {
		$token   = Credentials::get( 'ip2location_token' );
		$package = (string) Settings::get( 'ip2location_package' );
		if ( '' === $token ) {
			return new \WP_Error( 'cgb_credentials', __( 'Enter your IP2Location download token first.', 'customgeoblock' ) );
		}
		$zip = $this->download( sprintf( self::IP2L_URL, rawurlencode( $token ), rawurlencode( $package ) ) );
		if ( is_wp_error( $zip ) ) {
			$this->record( 'IP2LOCATION.BIN', false, $zip->get_error_message() );
			return $zip;
		}
		$ex = $this->extract_zip( $zip, '/\.bin$/i' );
		wp_delete_file( $zip );
		if ( is_wp_error( $ex ) ) {
			$this->record( 'IP2LOCATION.BIN', false, $ex->get_error_message() );
			return $ex;
		}
		return $this->install( $ex['file'], 'IP2LOCATION.BIN' );
	}

	/**
	 * Fetch a plain-text list of IPs / CIDRs.
	 *
	 * @param string $url URL.
	 * @return string[]|\WP_Error
	 */
	private function fetch_list( $url ) {
		$file = $this->download( $url );
		if ( is_wp_error( $file ) ) {
			return $file;
		}
		$fh    = fopen( $file, 'rb' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
		$specs = array();
		$bad   = 0;
		while ( $fh && false !== ( $line = fgets( $fh ) ) ) { // phpcs:ignore Generic.CodeAnalysis.AssignmentInCondition.FoundInWhileCondition
			$line = trim( preg_replace( '/[#;].*$/', '', $line ) );
			if ( '' === $line ) {
				continue;
			}
			$token = preg_split( '/[\s,]+/', $line )[0];
			if ( IpUtils::parse_range( $token ) ) {
				$specs[] = $token;
			} else {
				++$bad;
			}
			if ( count( $specs ) > 1000000 ) {
				break;
			}
		}
		if ( $fh ) {
			fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		}
		wp_delete_file( $file );
		if ( ! $specs || $bad > count( $specs ) ) {
			return new \WP_Error( 'cgb_list', __( 'The list did not contain valid IP addresses or networks; the existing list was kept.', 'customgeoblock' ) );
		}
		return $specs;
	}

	/**
	 * Refresh the official Tor exit list.
	 *
	 * @return int|\WP_Error Count.
	 */
	public function update_tor() {
		$specs = $this->fetch_list( self::TOR_URL );
		if ( is_wp_error( $specs ) ) {
			$this->record( 'tor', false, $specs->get_error_message() );
			return $specs;
		}
		if ( count( $specs ) < 100 ) {
			$msg = __( 'The Tor exit list looked incomplete (fewer than 100 entries); the existing list was kept.', 'customgeoblock' );
			$this->record( 'tor', false, $msg );
			return new \WP_Error( 'cgb_list', $msg );
		}
		$n = $this->lists->replace_feed( 'tor', 'torproject', $specs );
		$this->record( 'tor', true, '', array( 'entries' => $n ) );
		$this->flush_lookup_cache();
		return $n;
	}

	/**
	 * Refresh administrator-configured VPN / proxy / datacenter feeds.
	 *
	 * @return array url => count|error message
	 */
	public function update_feeds() {
		$out = array();
		foreach ( (array) Settings::get( 'vpn_lists', array() ) as $feed ) {
			$specs = $this->fetch_list( $feed['url'] );
			$id    = 'feed_' . substr( md5( $feed['url'] ), 0, 8 );
			if ( is_wp_error( $specs ) ) {
				$out[ $feed['url'] ] = $specs->get_error_message();
				$this->record( $id, false, $specs->get_error_message(), array( 'url' => $feed['url'] ) );
				continue;
			}
			$list                = 'suspected' === $feed['confidence'] ? $feed['category'] . '_suspected' : $feed['category'];
			$n                   = $this->lists->replace_feed( $list, $id, $specs );
			$out[ $feed['url'] ] = $n;
			$this->record( $id, true, '', array( 'url' => $feed['url'], 'entries' => $n, 'list' => $list ) );
		}
		$this->flush_lookup_cache();
		return $out;
	}

	/**
	 * Refresh Cloudflare's published ranges.
	 *
	 * @return int|\WP_Error
	 */
	public function update_cloudflare_ranges() {
		$all = array();
		foreach ( array( self::CF_V4, self::CF_V6 ) as $url ) {
			$specs = $this->fetch_list( $url );
			if ( is_wp_error( $specs ) ) {
				$this->record( 'cloudflare_ranges', false, $specs->get_error_message() );
				return $specs;
			}
			$all = array_merge( $all, $specs );
		}
		if ( count( $all ) < 5 ) {
			return new \WP_Error( 'cgb_list', __( 'Unexpected Cloudflare range list; kept the existing one.', 'customgeoblock' ) );
		}
		Settings::update( array( 'cloudflare_ranges' => $all ) );
		$this->record( 'cloudflare_ranges', true, '', array( 'entries' => count( $all ) ) );
		return count( $all );
	}

	/**
	 * Cloudflare ranges in use (stored, or bundled).
	 *
	 * @return string[]
	 */
	public static function cloudflare_ranges() {
		$stored = (array) Settings::get( 'cloudflare_ranges', array() );
		return $stored ? $stored : require CUSTOMGEOBLOCK_DIR . 'includes/Data/cloudflare-ips.php';
	}

	/**
	 * Scheduled update of everything configured.
	 *
	 * @return array Results.
	 */
	public function update_all() {
		$results = array();
		if ( Credentials::has( 'maxmind_license_key' ) && Settings::get( 'maxmind_account_id' ) ) {
			foreach ( (array) Settings::get( 'maxmind_editions', array() ) as $edition ) {
				$r                       = $this->update_maxmind( $edition );
				$results[ $edition ]     = is_wp_error( $r ) ? $r->get_error_message() : 'ok';
			}
		}
		if ( Credentials::has( 'ip2location_token' ) ) {
			$r                      = $this->update_ip2location();
			$results['ip2location'] = is_wp_error( $r ) ? $r->get_error_message() : 'ok';
		}
		if ( Settings::get( 'tor_enabled' ) ) {
			$r              = $this->update_tor();
			$results['tor'] = is_wp_error( $r ) ? $r->get_error_message() : $r;
		}
		if ( Settings::get( 'vpn_lists' ) ) {
			$results['feeds'] = $this->update_feeds();
		}
		if ( Settings::get( 'trust_cloudflare' ) ) {
			$r                            = $this->update_cloudflare_ranges();
			$results['cloudflare_ranges'] = is_wp_error( $r ) ? $r->get_error_message() : $r;
		}
		update_option( 'customgeoblock_last_update_run', time(), false );
		return $results;
	}

	/**
	 * (Re)schedule automatic updates.
	 */
	public static function schedule() {
		$hook = self::CRON_HOOK;
		$want = Settings::get( 'auto_update' ) ? (string) Settings::get( 'update_frequency', 'weekly' ) : '';
		$next = wp_next_scheduled( $hook );
		$cur  = $next ? wp_get_schedule( $hook ) : '';
		$map  = array(
			'daily'   => 'daily',
			'weekly'  => 'weekly',
			'monthly' => 'customgeoblock_monthly',
		);
		$want = isset( $map[ $want ] ) ? $map[ $want ] : '';
		if ( $cur === $want ) {
			return;
		}
		wp_clear_scheduled_hook( $hook );
		if ( $want ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, $want, $hook );
		}
	}

	/**
	 * Record an update attempt.
	 *
	 * @param string $item  Item.
	 * @param bool   $ok    Success.
	 * @param string $error Error.
	 * @param array  $extra Extra data.
	 */
	public function record( $item, $ok, $error, array $extra = array() ) {
		$s = get_option( self::STATUS_OPTION, array() );
		$s = is_array( $s ) ? $s : array();
		$e = isset( $s[ $item ] ) ? $s[ $item ] : array();

		$e['last_attempt'] = time();
		if ( $ok ) {
			$e['last_success'] = time();
			$e['last_error']   = '';
		} else {
			$e['last_error'] = $this->redact( $error );
		}
		$s[ $item ] = array_merge( $e, $extra );
		update_option( self::STATUS_OPTION, $s, false );
	}

	/**
	 * Remove credentials from messages.
	 *
	 * @param string $msg Message.
	 * @return string
	 */
	private function redact( $msg ) {
		foreach ( Credentials::KEYS as $k ) {
			$v = Credentials::get( $k );
			if ( strlen( $v ) > 3 ) {
				$msg = str_replace( $v, '[redacted]', $msg );
			}
		}
		return preg_replace( '/(token|license_key|key)=[^&\s]+/i', '$1=[redacted]', (string) $msg );
	}

	/**
	 * Update status.
	 *
	 * @return array
	 */
	public function status() {
		$s = get_option( self::STATUS_OPTION, array() );
		return is_array( $s ) ? $s : array();
	}

	/**
	 * Invalidate cached lookups after data changed.
	 */
	public function flush_lookup_cache() {
		if ( function_exists( 'wp_cache_flush_group' ) && wp_cache_supports( 'flush_group' ) ) {
			wp_cache_flush_group( 'customgeoblock' );
		}
		update_option( 'customgeoblock_data_version', time(), true );
	}
}
