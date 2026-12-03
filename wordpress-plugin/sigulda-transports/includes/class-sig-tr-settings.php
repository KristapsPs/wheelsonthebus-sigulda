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

	const OPTION     = 'sig_tr_settings';
	const KEY_OPTION = 'sig_tr_api_key';

	/**
	 * Noklusējuma vērtības.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'tile_url'         => 'https://tile.openstreetmap.org/{z}/{x}/{y}.png',
			'tile_attribution' => '© OpenStreetMap',
			'api_url'          => '',
			'load_font'        => 0,
			'walk_routing'     => 0,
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

		// API adrese: tikai https, tikai resursdators (+ ports), bez ceļa, vaicājuma un lietotājvārda.
		$api = isset( $in['api_url'] ) ? rtrim( trim( (string) $in['api_url'] ), '/' ) : '';
		$out['api_url'] = preg_match( '#^https://[a-z0-9]([a-z0-9.-]{0,251}[a-z0-9])?(:\d{2,5})?$#i', $api ) ? strtolower( $api ) : '';

		$out['load_font'] = empty( $in['load_font'] ) ? 0 : 1;
		$out['walk_routing'] = empty( $in['walk_routing'] ) ? 0 : 1;
		return $out;
	}

	/**
	 * API atslēga: ieteicams wp-config.php konstante SIG_TR_API_KEY (netiek glabāta datubāzē);
	 * rezerves variants - atsevišķa opcija bez autoload.
	 *
	 * @return string
	 */
	public static function api_key() {
		if ( defined( 'SIG_TR_API_KEY' ) && is_string( SIG_TR_API_KEY ) ) {
			return SIG_TR_API_KEY;
		}
		return (string) get_option( self::KEY_OPTION, '' );
	}

	/**
	 * Atslēgas sanitizācija: tukšs lauks = paturēt esošo (atslēga formā netiek atkārtoti rādīta).
	 *
	 * @param mixed $in Ievade.
	 * @return string
	 */
	public static function sanitize_key_option( $in ) {
		$in = trim( (string) $in );
		if ( '' === $in ) {
			return (string) get_option( self::KEY_OPTION, '' );
		}
		if ( 'DZĒST' === $in ) {
			return '';
		}
		if ( ! preg_match( '/^[A-Za-z0-9_\-]{20,200}$/', $in ) ) {
			add_settings_error( self::KEY_OPTION, 'sig_tr_key', 'API atslēgai jābūt 20-200 rakstzīmēm (burti, cipari, _ -). Esošā atslēga nav mainīta.' );
			return (string) get_option( self::KEY_OPTION, '' );
		}
		return $in;
	}
}
