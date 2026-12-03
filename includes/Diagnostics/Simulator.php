<?php
/**
 * Rule simulator: evaluates hypothetical visitors without side effects.
 *
 * @package CustomGeoBlock
 */

namespace CustomGeoBlock\Diagnostics;

use CustomGeoBlock\Detection\AcceptLanguage;
use CustomGeoBlock\Detection\Classification;
use CustomGeoBlock\Detection\Visitor;
use CustomGeoBlock\Frontend\RequestHandler;
use CustomGeoBlock\Geolocation\GeoResolver;
use CustomGeoBlock\Network\IpUtils;
use CustomGeoBlock\Plugin;
use CustomGeoBlock\Rules\Destinations;
use CustomGeoBlock\SEO\Directives;
use CustomGeoBlock\SEO\SeoManager;
use CustomGeoBlock\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Never writes cookies, logs, statistics or rules.
 */
final class Simulator {

	/**
	 * Run a simulation.
	 *
	 * @param array      $in    Inputs (see docs/rule-builder.md#simulator).
	 * @param array|null $rules Optional unsaved rules to test instead of stored ones.
	 * @return array
	 */
	public static function run( array $in, $rules = null ) {
		$plugin = Plugin::instance();
		$s      = static function ( $k, $d = '' ) use ( $in ) {
			return isset( $in[ $k ] ) && '' !== $in[ $k ] ? $in[ $k ] : $d;
		};
		$ip     = $s( 'ip' ) ? IpUtils::normalize( (string) $s( 'ip' ) ) : null;
		$values = array(
			'ip'              => $ip,
			'ip_info'         => array(
				'ip'     => $ip,
				'source' => 'simulator',
			),
			'accept_language' => (string) $s( 'accept_language', $s( 'language' ) ),
			'cookies'         => array(),
			'pref_language'   => $s( 'pref_language' ) ? (string) $s( 'pref_language' ) : null,
			'pref_region'     => $s( 'pref_region' ) ? strtoupper( (string) $s( 'pref_region' ) ) : null,
			'pref_original'   => ! empty( $in['pref_original'] ),
			'logged_in'       => ! empty( $in['logged_in'] ) || $s( 'role' ),
			'roles'           => $s( 'role' ) ? array( sanitize_key( (string) $s( 'role' ) ) ) : array(),
			'returning'       => ! empty( $in['returning'] ),
		);
		// Date/time in the site timezone.
		$tz  = wp_timezone();
		$now = current_datetime();
		if ( $s( 'date' ) || $s( 'time' ) ) {
			try {
				$now = new \DateTimeImmutable( ( $s( 'date' ) ? $s( 'date' ) : $now->format( 'Y-m-d' ) ) . ' ' . ( $s( 'time' ) ? $s( 'time' ) : $now->format( 'H:i' ) ), $tz );
			} catch ( \Exception $e ) {
				$now = current_datetime();
			}
		}
		$values['now'] = $now;

		// Geography: real lookup for the IP, then explicit overrides.
		$geo = $plugin->geo()->lookup( $ip, array( 'server' => array(), 'via_cloudflare' => false ) );
		foreach ( array( 'country' => 'country', 'continent' => 'continent', 'city' => 'city', 'network_provider' => 'network_provider' ) as $field => $key ) {
			if ( $s( $key ) ) {
				$geo[ $field ]             = 'country' === $field || 'continent' === $field ? strtoupper( (string) $s( $key ) ) : (string) $s( $key );
				$geo['sources'][ $field ] = 'simulated';
			}
		}
		if ( $s( 'region' ) ) {
			$geo['subdivisions']            = array( strtoupper( (string) $s( 'region' ) ) );
			$geo['sources']['subdivisions'] = 'simulated';
		}
		if ( $s( 'asn' ) ) {
			$geo['asn']            = Settings::asn( $s( 'asn' ) );
			$geo['sources']['asn'] = 'simulated';
		}
		if ( ! empty( $geo['country'] ) && empty( $geo['continent'] ) ) {
			$geo['continent']            = GeoResolver::country_continent( $geo['country'] );
			$geo['sources']['continent'] = 'derived';
		}
		$values['geo'] = $geo;
		foreach ( GeoResolver::FIELDS as $f ) {
			$values[ $f ] = isset( $geo[ $f ] ) ? $geo[ $f ] : null;
		}
		// Network classification.
		$net = $plugin->network()->classify( $ip, array( 'server' => array(), 'via_cloudflare' => false, 'geo' => $geo ) );
		foreach ( Classification::CATEGORIES as $cat ) {
			$want = $s( $cat );
			if ( in_array( $want, array( 'detected', 'suspected', 'not_detected', 'unknown' ), true ) ) {
				$net[ $cat ] = Classification::result( $want, 'simulated' );
			}
			$values[ $cat ] = $net[ $cat ];
		}
		$values['net'] = $net;
		$visitor       = new Visitor(
			$values,
			array(
				'languages' => static function ( Visitor $v ) {
					return AcceptLanguage::parse( (string) $v->get( 'accept_language' ) );
				},
			)
		);
		$visitor->get( 'languages' );

		$url     = $s( 'url', home_url( '/' ) );
		$request = RequestHandler::request_for_url( (string) $url, 'GET' );
		$seen    = ! empty( $in['welcome_seen'] );
		$engine  = $plugin->engine(
			$rules,
			array(
				'welcome_seen'     => static function () use ( $seen ) {
					return $seen;
				},
				'notice_dismissed' => static function () {
					return false;
				},
			)
		);
		$d       = $engine->evaluate( $visitor, $request, true );

		return array(
			'visitor'   => self::visible_attributes( $visitor ),
			'sources'   => isset( $geo['sources'] ) ? $geo['sources'] : array(),
			'network'   => $net,
			'request'   => array(
				'url'           => $request->url,
				'path'          => $request->path,
				'is_front_page' => $request->is_front_page,
				'object_id'     => $request->object_id,
			),
			'decision'  => $d->to_array(),
			'response'  => self::expected_response( $d, $request ),
			'protected' => self::is_protected_path( $request->path ),
		);
	}

	/**
	 * Visitor attributes for display.
	 *
	 * @param Visitor $v Visitor.
	 * @return array
	 */
	private static function visible_attributes( Visitor $v ) {
		$snap = $v->snapshot();
		unset( $snap['ip_info'], $snap['geo'], $snap['net'], $snap['cookies'] );
		return $snap;
	}

	/**
	 * Is the path one CustomGeoBlock never handles?
	 *
	 * @param string $path Path.
	 * @return bool
	 */
	private static function is_protected_path( $path ) {
		foreach ( array( '/wp-admin', '/wp-login.php', '/wp-json', '/wp-cron.php', '/xmlrpc.php', '/robots.txt', '/wp-sitemap' ) as $p ) {
			if ( false !== strpos( $path, $p ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Expected HTTP response, robots and sitemap visibility.
	 *
	 * @param \CustomGeoBlock\Rules\Decision    $d Decision.
	 * @param \CustomGeoBlock\Rules\RequestInfo $r Request.
	 * @return array
	 */
	public static function expected_response( $d, $r ) {
		$a        = $d->action;
		$orig_seo = $r->object_id ? SeoManager::get( $r->object_id ) : Directives::defaults();
		$robots   = static function ( array $seo ) {
			return $seo['managed'] ? Directives::to_string( Directives::robots_array( $seo ) ) : __( 'unchanged (WordPress / SEO plugin settings)', 'customgeoblock' );
		};
		$out = array(
			'status'      => 200,
			'location'    => null,
			'retry_after' => null,
			'robots'      => $robots( $orig_seo ),
			'canonical'   => null,
			'cache'       => $d->is_passthrough() && ! $d->varies && ! $d->notices && 'all' !== Settings::get( 'cache_mode' ) ? 'cacheable' : 'private, no-store',
			'destination' => null,
			'notes'       => array(),
		);
		switch ( $d->type ) {
			case 'redirect':
				$dest            = Destinations::for_action( $a );
				$out['status']   = (int) $a['status'];
				$out['location'] = $dest;
				$out['robots']   = __( 'none on the redirect response', 'customgeoblock' );
				$out['destination'] = self::destination_info( $dest, isset( $a['page_id'] ) && 'page' === $a['target'] ? (int) $a['page_id'] : 0 );
				break;
			case 'page':
				$out['canonical']   = 'none' === Settings::get( 'replacement_canonical' ) ? null : $r->url;
				$out['notes'][]     = __( 'Same-URL replacement: the replacement page’s robots settings are not applied to this URL.', 'customgeoblock' );
				$out['destination'] = self::destination_info( Destinations::for_action( $a ), (int) $a['page_id'] );
				break;
			case 'block':
				$out['status'] = (int) $a['status'];
				break;
			case 'maintenance':
				$out['status']      = 503;
				$out['retry_after'] = (int) $a['retry_after'];
				$out['notes'][]     = __( 'Maintenance responses never add noindex to the URL.', 'customgeoblock' );
				break;
			case 'welcome':
				if ( 'redirect' === $a['mode'] ) {
					$out['status']      = 302;
					$out['location']    = Destinations::for_action( $a );
					$out['destination'] = self::destination_info( $out['location'], (int) $a['page_id'] );
				}
				break;
		}
		$out['sitemap'] = $r->object_id && in_array( $r->object_id, SeoManager::sitemap_excluded_ids(), true ) ? 'excluded' : 'default';
		return $out;
	}

	/**
	 * Destination page details (what a crawler sees when it visits it directly).
	 *
	 * @param string|null $url URL.
	 * @param int         $id  Page id.
	 * @return array|null
	 */
	private static function destination_info( $url, $id ) {
		if ( ! $url ) {
			return null;
		}
		if ( ! $id ) {
			$id = url_to_postid( $url );
		}
		$seo = $id ? SeoManager::get( $id ) : Directives::defaults();
		return array(
			'url'     => $url,
			'page_id' => $id,
			'status'  => 200,
			'robots'  => $seo['managed'] ? Directives::to_string( Directives::robots_array( $seo ) ) : __( 'unchanged (WordPress / SEO plugin settings)', 'customgeoblock' ),
			'sitemap' => $id && in_array( $id, SeoManager::sitemap_excluded_ids(), true ) ? 'excluded' : 'default',
			'x_robots_tag' => $seo['managed'] && Directives::is_restrictive( $seo ) ? Directives::to_string( Directives::robots_array( $seo ) ) : null,
		);
	}
}
