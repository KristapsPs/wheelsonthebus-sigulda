<?php
/**
 * Plugin Name:       Sigulda Transports
 * Description:       Siguldas novada sabiedriskā transporta un skolēnu autobusu saraksts ar karti. Dati no Azure API (ATD GTFS + pašvaldības plānotājs). Īskods: [sigulda_transports]
 * Version:           2.0.0
 * Requires at least: 6.2
 * Requires PHP:      7.4
 * Author:            Biznesa Kods
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       sigulda-transports
 *
 * Drošības principi:
 * - Publiskajā daļā nav neviena PHP galapunkta (AJAX/REST) un netiek pieņemta lietotāja ievade.
 * - Dati tiek ģenerēti serverī un pasniegti kā statisks JSON fails uploads mapē.
 * - Sinhronizāciju var palaist tikai WP-Cron vai administrators (manage_options + nonce + laika ierobežojums).
 * - Dati tiek ielasīti no administratora iestatītas https API adreses (bez pāradresācijām, ar izmēra limitu),
 *   pārbaudīti un pārrakstīti tikai ar zināmiem laukiem; kļūdas gadījumā paliek pēdējie labie dati.
 * - Nav inline skriptu: konfigurācija tiek nodota caur data-config atribūtu (esc_attr + wp_json_encode).
 *
 * @package Sigulda_Transports
 */

defined( 'ABSPATH' ) || exit;

define( 'SIG_TR_VERSION', '2.0.0' );
define( 'SIG_TR_FILE', __FILE__ );
define( 'SIG_TR_DIR', plugin_dir_path( __FILE__ ) );
define( 'SIG_TR_URL', plugin_dir_url( __FILE__ ) );

require_once SIG_TR_DIR . 'includes/class-sig-tr-settings.php';
require_once SIG_TR_DIR . 'includes/class-sig-tr-sync.php';
require_once SIG_TR_DIR . 'includes/class-sig-tr-admin.php';

/**
 * Galvenā spraudņa klase: īskods, resursi, WP-Cron, aktivizācija.
 */
final class Sigulda_Transports {

	const CRON_HOOK = 'sig_tr_daily_import';
	const UPLOAD_SUBDIR = 'sigulda-transports';
	const DATA_FILE = 'data.json';

	/** Leaflet 1.9.4 no cdnjs ar SRI. Ja eksistē lokāla kopija assets/vendor/leaflet.js, izmanto to. */
	const LEAFLET_CDN = 'https://cdnjs.cloudflare.com/ajax/libs/leaflet/1.9.4/leaflet.min.js';
	const LEAFLET_SRI = 'sha512-puJW3E/qXDqYp9IfhAI54BJEaWIfloJ7JWs7OeD5i6ruC9JZL1gERT1wjtwXFlh7CjE7ZJ+/vcRZRkIYIb6p4g==';

	/** Inicializē āķus. */
	public static function init() {
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'register_assets' ) );
		add_shortcode( 'sigulda_transports', array( __CLASS__, 'render_shortcode' ) );
		add_filter( 'script_loader_tag', array( __CLASS__, 'add_sri' ), 10, 2 );
		add_action( self::CRON_HOOK, array( __CLASS__, 'run_cron_import' ) );
		if ( is_admin() ) {
			Sig_Tr_Admin::init();
		}
	}

	/**
	 * Absolūtais ceļš un URL uz ģenerēto datu failu uploads mapē.
	 *
	 * @return array{dir:string,file:string,url:string}
	 */
	public static function data_location() {
		$up  = wp_upload_dir( null, false );
		$dir = trailingslashit( $up['basedir'] ) . self::UPLOAD_SUBDIR;
		return array(
			'dir'  => $dir,
			'file' => $dir . '/' . self::DATA_FILE,
			'url'  => trailingslashit( $up['baseurl'] ) . self::UPLOAD_SUBDIR . '/' . self::DATA_FILE,
		);
	}

	/** Reģistrē (bet neielādē) resursus. Tie tiek ielādēti tikai lapās ar īskodu. */
	public static function register_assets() {
		$css = SIG_TR_DIR . 'assets/sigulda-transports.css';
		$js  = SIG_TR_DIR . 'assets/sigulda-transports.js';

		$local_leaflet = SIG_TR_DIR . 'assets/vendor/leaflet.js';
		if ( file_exists( $local_leaflet ) ) {
			wp_register_script( 'sig-tr-leaflet', SIG_TR_URL . 'assets/vendor/leaflet.js', array(), '1.9.4', true );
		} else {
			wp_register_script( 'sig-tr-leaflet', self::LEAFLET_CDN, array(), null, true ); // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion -- versija ir URL, SRI to piesaista.
		}

		wp_register_style( 'sig-tr', SIG_TR_URL . 'assets/sigulda-transports.css', array(), (string) filemtime( $css ) );
		wp_register_script( 'sig-tr', SIG_TR_URL . 'assets/sigulda-transports.js', array( 'sig-tr-leaflet' ), (string) filemtime( $js ), true );

		if ( Sig_Tr_Settings::get( 'load_font' ) ) {
			// Pēc noklusējuma izslēgts (GDPR: Google Fonts pieprasījums nodod apmeklētāja IP Google).
			wp_register_style( 'sig-tr-font', 'https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap', array(), null ); // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion
		}
	}

	/**
	 * Pievieno SRI un crossorigin atribūtus CDN Leaflet skriptam.
	 *
	 * @param string $tag    Skripta HTML.
	 * @param string $handle Skripta identifikators.
	 * @return string
	 */
	public static function add_sri( $tag, $handle ) {
		if ( 'sig-tr-leaflet' !== $handle || false === strpos( $tag, self::LEAFLET_CDN ) ) {
			return $tag;
		}
		return str_replace( ' src=', ' integrity="' . esc_attr( self::LEAFLET_SRI ) . '" crossorigin="anonymous" referrerpolicy="no-referrer" src=', $tag );
	}

	/**
	 * Īskoda [sigulda_transports] izvade. Atribūtus nepieņem (nav lietotāja ievades).
	 *
	 * @return string
	 */
	public static function render_shortcode() {
		wp_enqueue_style( 'sig-tr' );
		wp_enqueue_script( 'sig-tr' );
		if ( Sig_Tr_Settings::get( 'load_font' ) ) {
			wp_enqueue_style( 'sig-tr-font' );
		}

		$loc      = self::data_location();
		$data_url = file_exists( $loc['file'] ) ? $loc['url'] : SIG_TR_URL . 'data/data.json';
		$version  = file_exists( $loc['file'] ) ? (string) filemtime( $loc['file'] ) : SIG_TR_VERSION;

		$config = array(
			'dataUrl'         => esc_url_raw( add_query_arg( 'v', rawurlencode( $version ), $data_url ) ),
			'tileUrl'         => Sig_Tr_Settings::get( 'tile_url' ),
			'tileAttribution' => Sig_Tr_Settings::get( 'tile_attribution' ),
		);
		// Kājāmgājēja ceļš pa ielām (Azure Maps caur pašvaldības API): tikai, ja ieslēgts un API adrese iestatīta.
		if ( Sig_Tr_Settings::get( 'walk_routing' ) && Sig_Tr_Settings::get( 'api_url' ) ) {
			$config['walkUrl'] = Sig_Tr_Settings::get( 'api_url' ) . '/api/v1/walk';
		}

		$state          = get_option( Sig_Tr_Sync::STATE_OPTION, array() );
		$sig_tr_config  = wp_json_encode( $config, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
		$sig_tr_updated = ! empty( $state['last_success'] ) ? wp_date( 'd.m.Y', (int) $state['last_success'] ) : '01.12.2026';

		ob_start();
		include SIG_TR_DIR . 'templates/module.php';
		return (string) ob_get_clean();
	}

	/** WP-Cron uzdevums: ikdienas sinhronizācija ar Azure API. */
	public static function run_cron_import() {
		Sig_Tr_Sync::run( 'cron' );
	}

	/** Aktivizācija: mape uploads, sākuma dati, ikdienas cron (03:40 vietējā laikā). */
	public static function activate() {
		$loc = self::data_location();
		if ( ! wp_mkdir_p( $loc['dir'] ) ) {
			return;
		}
		// Aizliedz direktorija saraksta rādīšanu.
		$index = $loc['dir'] . '/index.php';
		if ( ! file_exists( $index ) ) {
			file_put_contents( $index, "<?php\n// Silence is golden.\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		}
		if ( ! file_exists( $loc['file'] ) ) {
			copy( SIG_TR_DIR . 'data/data.json', $loc['file'] );
		}
		if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
			$tz   = wp_timezone();
			$next = new DateTimeImmutable( 'tomorrow 03:40', $tz );
			wp_schedule_event( $next->getTimestamp(), 'daily', self::CRON_HOOK );
		}
	}

	/** Deaktivizācija: noņem cron. Dati paliek (dzēš uninstall.php). */
	public static function deactivate() {
		wp_clear_scheduled_hook( self::CRON_HOOK );
	}
}

register_activation_hook( __FILE__, array( 'Sigulda_Transports', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'Sigulda_Transports', 'deactivate' ) );
add_action( 'plugins_loaded', array( 'Sigulda_Transports', 'init' ) );
