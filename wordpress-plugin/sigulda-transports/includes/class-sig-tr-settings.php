<?php
/**
 * Iestatījumi: glabāšana un stingra validācija.
 *
 * @package Sigulda_Transports
 */

defined( 'ABSPATH' ) || exit;

/**
 * Iestatījumu piekļuve un sanitizācija.
 */
final class Sig_Tr_Settings {

	const OPTION = 'sig_tr_settings';

	/**
	 * Noklusējuma vērtības.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'tile_url'         => 'https://tile.openstreetmap.org/{z}/{x}/{y}.png',
			'tile_attribution' => '© OpenStreetMap',
			'routes'           => '3111,3112,3113,5087,5591,5607,5610,5612,6251,6255,6261,6321,6645,6876,7175',
			'school_holidays'  => '',
			'load_font'        => 0,
		);
	}

	/**
	 * Viena iestatījuma vērtība.
	 *
	 * @param string $key Atslēga.
	 * @return mixed
	 */
	public static function get( $key ) {
		$all = wp_parse_args( (array) get_option( self::OPTION, array() ), self::defaults() );
		return isset( $all[ $key ] ) ? $all[ $key ] : null;
	}

	/**
	 * Sanitizē visus iestatījumus. Nederīgas vērtības aizstāj ar noklusējumu.
	 *
	 * @param mixed $in Ievade no formas.
	 * @return array
	 */
	public static function sanitize( $in ) {
		$d   = self::defaults();
		$in  = is_array( $in ) ? $in : array();
		$out = array();

		// Flīžu URL: tikai https, obligāti {z}, {x}, {y}, bez pēdiņām un atstarpēm.
		$tile = isset( $in['tile_url'] ) ? trim( (string) $in['tile_url'] ) : '';
		$out['tile_url'] = ( preg_match( '#^https://[^\s"\'<>]+$#', $tile ) && false !== strpos( $tile, '{z}' ) && false !== strpos( $tile, '{x}' ) && false !== strpos( $tile, '{y}' ) )
			? $tile : $d['tile_url'];

		$attr = isset( $in['tile_attribution'] ) ? sanitize_text_field( (string) $in['tile_attribution'] ) : '';
		$out['tile_attribution'] = '' !== $attr ? mb_substr( $attr, 0, 200 ) : $d['tile_attribution'];

		// Maršrutu numuri: tikai 3-5 ciparu numuri, maks. 60.
		$routes = isset( $in['routes'] ) ? (string) $in['routes'] : '';
		preg_match_all( '/\b\d{3,5}\b/', $routes, $m );
		$list = array_slice( array_values( array_unique( $m[0] ) ), 0, 60 );
		$out['routes'] = $list ? implode( ',', $list ) : $d['routes'];

		// Skolēnu brīvdienu periodi: rindas formātā GGGG-MM-DD - GGGG-MM-DD.
		$lines = isset( $in['school_holidays'] ) ? preg_split( '/\r\n|\r|\n/', (string) $in['school_holidays'] ) : array();
		$valid = array();
		foreach ( array_slice( $lines, 0, 30 ) as $line ) {
			if ( preg_match( '/^\s*(\d{4}-\d{2}-\d{2})\s*[-–]\s*(\d{4}-\d{2}-\d{2})\s*$/u', $line, $p )
				&& self::valid_date( $p[1] ) && self::valid_date( $p[2] ) && $p[1] <= $p[2] ) {
				$valid[] = $p[1] . ' - ' . $p[2];
			}
		}
		$out['school_holidays'] = implode( "\n", $valid );

		$out['load_font'] = empty( $in['load_font'] ) ? 0 : 1;
		return $out;
	}

	/**
	 * Skolēnu brīvdienu periodi kā [no, līdz] pāri formātā Ymd.
	 *
	 * @return array<int,array{0:string,1:string}>
	 */
	public static function holiday_periods() {
		$res = array();
		foreach ( preg_split( '/\n/', (string) self::get( 'school_holidays' ) ) as $line ) {
			if ( preg_match( '/^(\d{4})-(\d{2})-(\d{2}) - (\d{4})-(\d{2})-(\d{2})$/', trim( $line ), $p ) ) {
				$res[] = array( $p[1] . $p[2] . $p[3], $p[4] . $p[5] . $p[6] );
			}
		}
		return $res;
	}

	/**
	 * Maršrutu numuru saraksts.
	 *
	 * @return string[]
	 */
	public static function route_numbers() {
		return array_filter( explode( ',', (string) self::get( 'routes' ) ) );
	}

	/**
	 * Pārbauda, vai datums GGGG-MM-DD eksistē.
	 *
	 * @param string $s Datums.
	 * @return bool
	 */
	private static function valid_date( $s ) {
		$p = explode( '-', $s );
		return 3 === count( $p ) && checkdate( (int) $p[1], (int) $p[2], (int) $p[0] );
	}
}
