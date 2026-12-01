<?php
/**
 * Administrācijas lapa: statuss, iestatījumi, manuāla atjaunošana.
 * Visām darbībām: current_user_can( 'manage_options' ) + nonce; izvade caur esc_*.
 *
 * @package Sigulda_Transports
 */

defined( 'ABSPATH' ) || exit;

/**
 * Admin UI.
 */
final class Sig_Tr_Admin {

	const PAGE     = 'sigulda-transports';
	const CAP      = 'manage_options';
	const THROTTLE = 'sig_tr_manual_throttle';

	/** Āķi. */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_init', array( __CLASS__, 'register_settings' ) );
		add_action( 'admin_post_sig_tr_import_now', array( __CLASS__, 'handle_import_now' ) );
		add_action( 'admin_notices', array( __CLASS__, 'stale_notice' ) );
	}

	/** Izvēlnes punkts sadaļā Iestatījumi. */
	public static function menu() {
		add_options_page( 'Sabiedriskais transports', 'Sabiedriskais transports', self::CAP, self::PAGE, array( __CLASS__, 'render' ) );
	}

	/** Settings API ar sanitizācijas funkciju. */
	public static function register_settings() {
		register_setting(
			'sig_tr_group',
			Sig_Tr_Settings::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( 'Sig_Tr_Settings', 'sanitize' ),
				'default'           => Sig_Tr_Settings::defaults(),
				'show_in_rest'      => false,
			)
		);
	}

	/** Manuāla atjaunošana (admin-post.php). */
	public static function handle_import_now() {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'Nav tiesību.', 'sigulda-transports' ), 403 );
		}
		check_admin_referer( 'sig_tr_import_now' );

		$code = 'busy';
		if ( ! get_transient( self::THROTTLE ) ) {
			set_transient( self::THROTTLE, 1, 5 * MINUTE_IN_SECONDS ); // Ne biežāk kā reizi 5 minūtēs.
			$res  = Sig_Tr_Importer::run( 'manual' );
			$code = $res['ok'] ? 'ok' : 'fail';
		}
		wp_safe_redirect( add_query_arg( array( 'page' => self::PAGE, 'sig_tr_result' => $code ), admin_url( 'options-general.php' ) ) );
		exit;
	}

	/** Brīdinājums, ja dati nav atjaunoti ilgāk par 3 dienām. */
	public static function stale_notice() {
		if ( ! current_user_can( self::CAP ) ) {
			return;
		}
		$state = (array) get_option( Sig_Tr_Importer::STATE_OPTION, array() );
		$last  = isset( $state['last_success'] ) ? (int) $state['last_success'] : 0;
		if ( $last && ( time() - $last ) > 3 * DAY_IN_SECONDS ) {
			echo '<div class="notice notice-warning"><p>' . esc_html( sprintf( 'Sabiedriskā transporta dati nav atjaunoti kopš %s. Pārbaudiet spraudņa iestatījumus.', wp_date( 'd.m.Y H:i', $last ) ) ) . '</p></div>';
		}
	}

	/** Lapas izvade. */
	public static function render() {
		if ( ! current_user_can( self::CAP ) ) {
			return;
		}
		$state = (array) get_option( Sig_Tr_Importer::STATE_OPTION, array() );
		$loc   = Sigulda_Transports::data_location();
		$s     = wp_parse_args( (array) get_option( Sig_Tr_Settings::OPTION, array() ), Sig_Tr_Settings::defaults() );
		$next  = wp_next_scheduled( Sigulda_Transports::CRON_HOOK );

		// Rezultāta kods tiek salīdzināts ar baltā saraksta vērtībām; teksts nāk no koda, nevis no URL.
		$result   = isset( $_GET['sig_tr_result'] ) ? sanitize_key( wp_unslash( $_GET['sig_tr_result'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- tikai attēlošana.
		$messages = array(
			'ok'   => array( 'success', 'Dati veiksmīgi atjaunoti.' ),
			'fail' => array( 'error', 'Atjaunošana neizdevās. Skatiet kļūdu zemāk.' ),
			'busy' => array( 'warning', 'Atjaunošanu var palaist ne biežāk kā reizi 5 minūtēs.' ),
		);
		?>
		<div class="wrap">
			<h1>Sabiedriskais transports</h1>
			<p>Ievietojiet moduli jebkurā lapā ar īskodu <code>[sigulda_transports]</code>.</p>

			<?php if ( isset( $messages[ $result ] ) ) : ?>
				<div class="notice notice-<?php echo esc_attr( $messages[ $result ][0] ); ?>"><p><?php echo esc_html( $messages[ $result ][1] ); ?></p></div>
			<?php endif; ?>

			<h2>Datu statuss</h2>
			<table class="widefat striped" style="max-width:760px">
				<tbody>
					<tr><th scope="row">Pēdējā veiksmīgā atjaunošana</th><td><?php echo esc_html( ! empty( $state['last_success'] ) ? wp_date( 'd.m.Y H:i', (int) $state['last_success'] ) : 'vēl nav (izmanto spraudņa iebūvētos datus)' ); ?></td></tr>
					<tr><th scope="row">Pēdējais mēģinājums</th><td><?php echo esc_html( ! empty( $state['last_attempt'] ) ? wp_date( 'd.m.Y H:i', (int) $state['last_attempt'] ) . ' (' . ( isset( $state['last_trigger'] ) ? $state['last_trigger'] : '' ) . ')' : '-' ); ?></td></tr>
					<tr><th scope="row">Pēdējā kļūda</th><td><?php echo esc_html( ! empty( $state['last_error'] ) ? $state['last_error'] : '-' ); ?></td></tr>
					<tr><th scope="row">Saturs</th><td>
						<?php
						if ( ! empty( $state['counts'] ) && is_array( $state['counts'] ) ) {
							$c = array_map( 'intval', $state['counts'] );
							echo esc_html( sprintf( '%d sabiedriskā transporta maršruti, %d skolēnu maršruti, %d reisi, %d kartes pieturas', $c['public'], $c['school'], $c['trips'], $c['stops'] ) );
						} else {
							echo '-';
						}
						?>
					</td></tr>
					<tr><th scope="row">Datu fails</th><td><?php echo esc_html( file_exists( $loc['file'] ) ? size_format( (int) filesize( $loc['file'] ) ) : 'nav (izmanto iebūvētos datus)' ); ?></td></tr>
					<tr><th scope="row">Nākamā automātiskā atjaunošana</th><td><?php echo esc_html( $next ? wp_date( 'd.m.Y H:i', $next ) : 'nav ieplānota (deaktivizējiet un aktivizējiet spraudni)' ); ?></td></tr>
					<tr><th scope="row">Avots</th><td><code><?php echo esc_html( Sig_Tr_Importer::SOURCE_URL ); ?></code></td></tr>
				</tbody>
			</table>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="margin:12px 0 28px">
				<input type="hidden" name="action" value="sig_tr_import_now">
				<?php wp_nonce_field( 'sig_tr_import_now' ); ?>
				<?php submit_button( 'Atjaunot datus tagad', 'secondary', 'submit', false ); ?>
				<span class="description">Lejupielāde ~30 MB; var aizņemt līdz 2 minūtēm.</span>
			</form>

			<h2>Iestatījumi</h2>
			<form method="post" action="options.php">
				<?php settings_fields( 'sig_tr_group' ); ?>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="sig-tr-tile">Kartes flīžu URL</label></th>
						<td>
							<input type="url" id="sig-tr-tile" class="large-text code" name="<?php echo esc_attr( Sig_Tr_Settings::OPTION ); ?>[tile_url]" value="<?php echo esc_attr( $s['tile_url'] ); ?>">
							<p class="description">Tikai https, jāsatur {z}, {x}, {y}. OpenStreetMap bezmaksas flīzes nav paredzētas lielai noslodzei - produkcijā izmantojiet savu vai komerciālu servisu.</p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="sig-tr-attr">Kartes atsauce</label></th>
						<td><input type="text" id="sig-tr-attr" class="regular-text" maxlength="200" name="<?php echo esc_attr( Sig_Tr_Settings::OPTION ); ?>[tile_attribution]" value="<?php echo esc_attr( $s['tile_attribution'] ); ?>"></td>
					</tr>
					<tr>
						<th scope="row"><label for="sig-tr-routes">VTU maršruti (GTFS)</label></th>
						<td>
							<input type="text" id="sig-tr-routes" class="large-text code" name="<?php echo esc_attr( Sig_Tr_Settings::OPTION ); ?>[routes]" value="<?php echo esc_attr( $s['routes'] ); ?>">
							<p class="description">Maršrutu numuri, atdalīti ar komatu. Nosaukumi un kategorijas: <code>data/route-meta.json</code>.</p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="sig-tr-hol">Skolēnu brīvdienu periodi</label></th>
						<td>
							<textarea id="sig-tr-hol" class="large-text code" rows="5" name="<?php echo esc_attr( Sig_Tr_Settings::OPTION ); ?>[school_holidays]" placeholder="2026-12-21 - 2027-01-03"><?php echo esc_textarea( $s['school_holidays'] ); ?></textarea>
							<p class="description">Viens periods rindā, formātā GGGG-MM-DD - GGGG-MM-DD (pēc IZM mācību gada kalendāra). Izmanto, lai noteiktu "tikai skolas dienās" un "skolēnu brīvdienās" reisus.</p>
						</td>
					</tr>
					<tr>
						<th scope="row">Fonts</th>
						<td><label><input type="checkbox" name="<?php echo esc_attr( Sig_Tr_Settings::OPTION ); ?>[load_font]" value="1" <?php checked( 1, (int) $s['load_font'] ); ?>> Ielādēt Inter no Google Fonts</label>
						<p class="description">Pēc noklusējuma izslēgts (GDPR). Ieteicams fontu ielādēt lokāli tēmā.</p></td>
					</tr>
				</table>
				<?php submit_button( 'Saglabāt iestatījumus' ); ?>
			</form>
		</div>
		<?php
	}
}
