<?php
/**
 * Sinhronizācija ar Azure API → data.json uploads mapē (lokālā kešatmiņa).
 *
 * Plūsma: reizi diennaktī (WP-Cron 03:40) vai pēc administratora pogas → GET {api}/api/v1/network ar X-Api-Key
 * un If-None-Match → 304: nekas nav mainījies; 200: stingra validācija + tikai zināmo lauku pārrakstīšana →
 * atomāra ierakstīšana. Jebkuras kļūdas gadījumā paliek iepriekšējais (pēdējais labais) fails.
 *
 * Kāpēc fails, nevis datubāze vai atmiņa: sk. README "Kešošana".
 *
 * @package Sigulda_Transports
 */

defined( 'ABSPATH' ) || exit;

/**
 * API klients un kešs.
 */
final class Sig_Tr_Sync {

	const STATE_OPTION = 'sig_tr_state';
	const LOCK         = 'sig_tr_sync_lock';
	const MAX_BYTES    = 10485760; // 10 MB.
	const TIME_RE      = '/^([01]\d|2[0-9]):([0-5]\d|--)$/';

	/**
	 * Palaiž sinhronizāciju ar slēdzeni.
	 *
	 * @param string $trigger 'cron' vai 'manual'.
	 * @return array{ok:bool,message:string}
	 */
	public static function run( $trigger = 'cron' ) {
		if ( get_transient( self::LOCK ) ) {
			return array( 'ok' => false, 'message' => 'Sinhronizācija jau notiek.' );
		}
		set_transient( self::LOCK, 1, 5 * MINUTE_IN_SECONDS );
		$state                 = (array) get_option( self::STATE_OPTION, array() );
		$state['last_attempt'] = time();
		$state['last_trigger'] = 'manual' === $trigger ? 'manual' : 'cron';
		try {
			$res = self::fetch( isset( $state['etag'] ) ? (string) $state['etag'] : '' );
			if ( null === $res ) {
				$state['last_success'] = time();
				$state['last_error']   = '';
				$out                   = array( 'ok' => true, 'message' => 'Dati nav mainījušies (304).' );
			} else {
				$data   = self::clean( $res['data'] );
				$counts = self::validate( $data );
				self::write( $data );
				$state['etag']         = $res['etag'];
				$state['last_success'] = time();
				$state['last_error']   = '';
				$state['counts']       = $counts;
				$state['generated']    = isset( $res['data']['generated'] ) ? sanitize_text_field( (string) $res['data']['generated'] ) : '';
				$out                   = array( 'ok' => true, 'message' => sprintf( 'Atjaunots: %d sabiedriskā transporta un %d skolēnu maršruti, %d reisi.', $counts['public'], $counts['school'], $counts['trips'] ) );
			}
		} catch ( Throwable $e ) {
			$state['last_error'] = mb_substr( preg_replace( '#(/[^\s]+)+#', '[ceļš]', $e->getMessage() ), 0, 300 );
			$out                 = array( 'ok' => false, 'message' => 'Sinhronizācija neizdevās: ' . $state['last_error'] );
		}
		update_option( self::STATE_OPTION, $state, false );
		delete_transient( self::LOCK );
		return $out;
	}

	/**
	 * Pieprasījums uz API. Atgriež null, ja 304.
	 *
	 * @param string $etag Iepriekšējais ETag.
	 * @return array{data:array,etag:string}|null
	 * @throws RuntimeException Kļūdas gadījumā.
	 */
	private static function fetch( $etag ) {
		$base = Sig_Tr_Settings::get( 'api_url' );
		$key  = Sig_Tr_Settings::api_key();
		if ( '' === $base || '' === $key ) {
			throw new RuntimeException( 'Nav iestatīta API adrese vai atslēga.' );
		}
		$headers = array( 'X-Api-Key' => $key, 'Accept' => 'application/json' );
		if ( '' !== $etag && preg_match( '/^"[0-9a-f]{64}"$/', $etag ) && file_exists( Sigulda_Transports::data_location()['file'] ) ) {
			$headers['If-None-Match'] = $etag;
		}
		$res = wp_safe_remote_get(
			$base . '/api/v1/network',
			array(
				'timeout'             => 30,
				'redirection'         => 0,
				'headers'             => $headers,
				'limit_response_size' => self::MAX_BYTES,
				'sslverify'           => true,
				'reject_unsafe_urls'  => true,
				'user-agent'          => 'SiguldaTransports-WP/' . SIG_TR_VERSION,
			)
		);
		if ( is_wp_error( $res ) ) {
			throw new RuntimeException( 'Savienojums neizdevās: ' . $res->get_error_message() );
		}
		$code = (int) wp_remote_retrieve_response_code( $res );
		if ( 304 === $code ) {
			return null;
		}
		if ( 401 === $code ) {
			throw new RuntimeException( 'API noraidīja atslēgu (401).' );
		}
		if ( 200 !== $code ) {
			throw new RuntimeException( 'API atbildēja ar HTTP ' . $code . '.' );
		}
		$body = (string) wp_remote_retrieve_body( $res );
		if ( strlen( $body ) >= self::MAX_BYTES ) {
			throw new RuntimeException( 'Atbilde ir pārāk liela.' );
		}
		$data = json_decode( $body, true );
		if ( ! is_array( $data ) || ! isset( $data['public'], $data['school'], $data['stops'] ) ) {
			throw new RuntimeException( 'Neparedzēts atbildes formāts.' );
		}
		$tag = (string) wp_remote_retrieve_header( $res, 'etag' );
		return array( 'data' => $data, 'etag' => preg_match( '/^"[0-9a-f]{64}"$/', $tag ) ? $tag : '' );
	}

	/* ------------------------------------------------------------------ */
	/* Validācija: tikai zināmi lauki ar pārbaudītu formātu tiek saglabāti */
	/* ------------------------------------------------------------------ */

	/**
	 * Teksts ar garuma ierobežojumu.
	 *
	 * @param mixed $v   Vērtība.
	 * @param int   $max Maks. garums.
	 * @return string
	 */
	private static function str( $v, $max = 200 ) {
		return is_string( $v ) ? mb_substr( wp_check_invalid_utf8( $v ), 0, $max ) : '';
	}

	/**
	 * Koordināta vai null.
	 *
	 * @param mixed $c [lat, lng].
	 * @return array|null
	 */
	private static function coord( $c ) {
		if ( ! is_array( $c ) || count( $c ) !== 2 || ! is_numeric( $c[0] ) || ! is_numeric( $c[1] ) ) {
			return null;
		}
		$la = (float) $c[0];
		$lo = (float) $c[1];
		return ( abs( $la ) <= 90 && abs( $lo ) <= 180 ) ? array( round( $la, 5 ), round( $lo, 5 ) ) : null;
	}

	/**
	 * Pārraksta datus, paturot tikai zināmos laukus (aizsardzība dziļumā; pārlūka kods validē vēlreiz).
	 *
	 * @param array $d API dati.
	 * @return array
	 */
	public static function clean( $d ) {
		$route = function ( $r ) {
			if ( ! is_array( $r ) || ! isset( $r['dirs'] ) || ! is_array( $r['dirs'] ) ) {
				return null;
			}
			$pdf  = self::str( isset( $r['pdf'] ) ? $r['pdf'] : '', 500 );
			$dirs = array();
			foreach ( array_slice( $r['dirs'], 0, 12 ) as $x ) {
				if ( ! is_array( $x ) || ! isset( $x['stops'], $x['trips'] ) || ! is_array( $x['stops'] ) || ! is_array( $x['trips'] ) ) {
					continue;
				}
				$n     = min( count( $x['stops'] ), 200 );
				$stops = array_map( function ( $s ) { return self::str( $s, 120 ); }, array_slice( $x['stops'], 0, $n ) );
				$coords = array();
				$sid    = array();
				for ( $i = 0; $i < $n; $i++ ) {
					$coords[] = self::coord( isset( $x['coords'][ $i ] ) ? $x['coords'][ $i ] : null );
					$sid[]    = isset( $x['sid'][ $i ] ) && is_int( $x['sid'][ $i ] ) && $x['sid'][ $i ] >= 0 ? $x['sid'][ $i ] : null;
				}
				$trips = array();
				foreach ( array_slice( $x['trips'], 0, 500 ) as $t ) {
					if ( ! is_array( $t ) || ! isset( $t['t'] ) || ! is_array( $t['t'] ) ) {
						continue;
					}
					$tt = array();
					for ( $i = 0; $i < $n; $i++ ) {
						$v    = isset( $t['t'][ $i ] ) ? $t['t'][ $i ] : null;
						$tt[] = is_string( $v ) && preg_match( self::TIME_RE, $v ) ? $v : null;
					}
					$trips[] = array(
						'd'    => isset( $t['d'] ) && in_array( $t['d'], array( 'X', 'S', 'H' ), true ) ? $t['d'] : 'X',
						'm'    => isset( $t['m'] ) && is_string( $t['m'] ) && preg_match( '/^[1-7]{1,7}$/', $t['m'] ) ? $t['m'] : '1234567',
						'from' => isset( $t['from'] ) && is_string( $t['from'] ) && preg_match( '/^\d{8}$/', $t['from'] ) ? $t['from'] : '',
						'lbl'  => self::str( isset( $t['lbl'] ) ? $t['lbl'] : '', 30 ),
						'p'    => ! empty( $t['p'] ),
						't'    => $tt,
					);
				}
				$o = array( 'name' => self::str( isset( $x['name'] ) ? $x['name'] : '' ), 'stops' => $stops, 'sid' => $sid, 'coords' => $coords, 'trips' => $trips );
				$shapes = array();
				foreach ( isset( $x['shapes'] ) && is_array( $x['shapes'] ) ? array_slice( $x['shapes'], 0, 8 ) : array() as $s ) {
					if ( is_string( $s ) && strlen( $s ) <= 80000 && preg_match( '/^[\x3f-\x7e]+$/', $s ) ) {
						$shapes[] = $s;
					}
				}
				if ( $shapes ) {
					$o['shapes'] = $shapes;
				}
				$dirs[] = $o;
			}
			return array(
				'id'     => self::str( isset( $r['id'] ) ? $r['id'] : '', 60 ),
				'num'    => self::str( isset( $r['num'] ) ? $r['num'] : '', 20 ),
				'name'   => self::str( isset( $r['name'] ) ? $r['name'] : '' ),
				'cat'    => isset( $r['cat'] ) && in_array( $r['cat'], array( 'city', 'parish', 'regional', 'school' ), true ) ? $r['cat'] : 'parish',
				'kind'   => isset( $r['kind'] ) && 'school' === $r['kind'] ? 'school' : 'public',
				'area'   => self::str( isset( $r['area'] ) ? $r['area'] : '', 60 ),
				'school' => self::str( isset( $r['school'] ) ? $r['school'] : '', 120 ),
				'pdf'    => preg_match( '#^https://[^\s"\'<>]+$#', $pdf ) ? $pdf : '',
				'src'    => self::str( isset( $r['src'] ) ? $r['src'] : '', 60 ),
				'note'   => self::str( isset( $r['note'] ) ? $r['note'] : '', 400 ),
				'dirs'   => $dirs,
			);
		};
		$hol = array();
		foreach ( isset( $d['meta']['holidays'] ) && is_array( $d['meta']['holidays'] ) ? array_slice( $d['meta']['holidays'], 0, 30 ) : array() as $h ) {
			if ( is_array( $h ) && isset( $h[0], $h[1] ) && is_string( $h[0] ) && is_string( $h[1] ) && preg_match( '/^\d{4}-\d{2}-\d{2}$/', $h[0] ) && preg_match( '/^\d{4}-\d{2}-\d{2}$/', $h[1] ) ) {
				$hol[] = array( $h[0], $h[1] );
			}
		}
		$stops = array();
		foreach ( array_slice( (array) $d['stops'], 0, 5000 ) as $s ) {
			if ( is_array( $s ) && isset( $s['id'] ) && is_int( $s['id'] ) && isset( $s['la'], $s['lo'] ) && is_numeric( $s['la'] ) && is_numeric( $s['lo'] ) ) {
				$stops[] = array( 'id' => $s['id'], 'n' => self::str( isset( $s['n'] ) ? $s['n'] : '', 120 ), 'la' => round( (float) $s['la'], 5 ), 'lo' => round( (float) $s['lo'], 5 ), 'k' => isset( $s['k'] ) && is_string( $s['k'] ) && preg_match( '/^[ps]{1,2}$/', $s['k'] ) ? $s['k'] : 'p' );
			}
		}
		return array(
			'version'   => 1,
			'generated' => self::str( isset( $d['generated'] ) ? $d['generated'] : '', 40 ),
			'public'    => array_values( array_filter( array_map( $route, array_slice( (array) $d['public'], 0, 200 ) ) ) ),
			'school'    => array_values( array_filter( array_map( $route, array_slice( (array) $d['school'], 0, 300 ) ) ) ),
			'stops'     => $stops,
			'meta'      => array( 'holidays' => $hol ),
		);
	}

	/**
	 * Apjoma pārbaude: ja API pēkšņi atgriež ļoti maz datu, labie dati netiek pārrakstīti.
	 *
	 * @param array $data Dati.
	 * @return array{public:int,school:int,trips:int,stops:int}
	 * @throws RuntimeException Ja dati izskatās nepareizi.
	 */
	private static function validate( $data ) {
		$trips = 0;
		foreach ( array_merge( $data['public'], $data['school'] ) as $r ) {
			foreach ( $r['dirs'] as $d ) {
				$trips += count( $d['trips'] );
			}
		}
		$pub = count( $data['public'] );
		if ( $pub < 5 || $trips < 50 || count( $data['stops'] ) < 20 ) {
			throw new RuntimeException( 'Pārāk maz datu (' . $pub . ' maršruti, ' . $trips . ' reisi). Iepriekšējie dati saglabāti.' );
		}
		return array( 'public' => $pub, 'school' => count( $data['school'] ), 'trips' => $trips, 'stops' => count( $data['stops'] ) );
	}

	/**
	 * Atomāra ierakstīšana: pagaidu fails + rename.
	 *
	 * @param array $data Dati.
	 * @throws RuntimeException Ierakstīšanas kļūdas gadījumā.
	 */
	private static function write( $data ) {
		$loc = Sigulda_Transports::data_location();
		if ( ! wp_mkdir_p( $loc['dir'] ) ) {
			throw new RuntimeException( 'Neizdevās izveidot datu mapi.' );
		}
		$json = wp_json_encode( $data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
		if ( ! $json ) {
			throw new RuntimeException( 'Neizdevās izveidot JSON.' );
		}
		$tmp = $loc['file'] . '.tmp-' . wp_generate_password( 8, false );
		if ( false === file_put_contents( $tmp, $json, LOCK_EX ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
			throw new RuntimeException( 'Neizdevās ierakstīt datus.' );
		}
		@chmod( $tmp, 0644 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_chmod
		if ( ! rename( $tmp, $loc['file'] ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename
			wp_delete_file( $tmp );
			throw new RuntimeException( 'Neizdevās aizstāt datu failu.' );
		}
	}
}
