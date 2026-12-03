<?php
/**
 * Administrācijas lapa: statuss, API iestatījumi, manuāla sinhronizācija.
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
		register_setting(
			'sig_tr_group',
			Sig_Tr_Settings::KEY_OPTION,
			array(
				'type'              => 'string',
				'sanitize_callback' => array( 'Sig_Tr_Settings', 'sanitize_key_option' ),
				'default'           => '',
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
			set_transient( self::THROTTLE, 1, MINUTE_IN_SECONDS ); // Ne biežāk kā reizi minūtē.
			$res  = Sig_Tr_Sync::run( 'manual' );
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
		$state = (array) get_option( Sig_Tr_Sync::STATE_OPTION, array() );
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
		$state = (array) get_option( Sig_Tr_Sync::STATE_OPTION, array() );
		$loc   = Sigulda_Transports::data_location();
		$s     = wp_parse_args( (array) get_option( Sig_Tr_Settings::OPTION, array() ), Sig_Tr_Settings::defaults() );
		$next  = wp_next_scheduled( Sigulda_Transports::CRON_HOOK );

		// Rezultāta kods tiek salīdzināts ar baltā saraksta vērtībām; teksts nāk no koda, nevis no URL.
		$result   = isset( $_GET['sig_tr_result'] ) ? sanitize_key( wp_unslash( $_GET['sig_tr_result'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- tikai attēlošana.
		$messages = array(
			'ok'   => array( 'success', 'Dati veiksmīgi atjaunoti.' ),
			'fail' => array( 'error', 'Atjaunošana neizdevās. Skatiet kļūdu zemāk.' ),
			'busy' => array( 'warning', 'Sinhronizāciju var palaist ne biežāk kā reizi minūtē.' ),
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
					<tr><th scope="row">Avots</th><td><code><?php echo esc_html( $s['api_url'] ? $s['api_url'] . '/api/v1/network' : 'nav iestatīts' ); ?></code><?php echo ! empty( $state['generated'] ) ? ' · sagatavots ' . esc_html( $state['generated'] ) : ''; ?></td></tr>
				</tbody>
			</table>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="margin:12px 0 28px">
				<input type="hidden" name="action" value="sig_tr_import_now">
				<?php wp_nonce_field( 'sig_tr_import_now' ); ?>
				<?php submit_button( 'Sinhronizēt tagad', 'secondary', 'submit', false ); ?>
				<span class="description">Ielasa jaunākos datus no Azure API (~150 KB). Automātiski - katru dienu 03:40.</span>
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
						<th scope="row"><label for="sig-tr-api">Azure API adrese</label></th>
						<td>
							<input type="url" id="sig-tr-api" class="regular-text code" placeholder="https://sigtr-api.azurewebsites.net" name="<?php echo esc_attr( Sig_Tr_Settings::OPTION ); ?>[api_url]" value="<?php echo esc_attr( $s['api_url'] ); ?>">
							<p class="description">Tikai https un resursdatora nosaukums (bez ceļa). Maršrutus, skolēnu reisus un brīvdienas pārvalda Azure plānotājā.</p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="sig-tr-key">API atslēga</label></th>
						<td>
							<?php if ( defined( 'SIG_TR_API_KEY' ) ) : ?>
								<p><strong>Iestatīta wp-config.php</strong> (konstante SIG_TR_API_KEY). Ieteicamais variants.</p>
							<?php else : ?>
								<input type="password" id="sig-tr-key" class="regular-text code" autocomplete="new-password" name="<?php echo esc_attr( Sig_Tr_Settings::KEY_OPTION ); ?>" value="" placeholder="<?php echo esc_attr( get_option( Sig_Tr_Settings::KEY_OPTION ) ? 'saglabāta - atstājiet tukšu, lai nemainītu' : 'sigtr_...' ); ?>">
								<p class="description">Drošāk: pievienojiet wp-config.php rindu <code>define( 'SIG_TR_API_KEY', '...' );</code> - tad atslēga netiek glabāta datubāzē. Lai dzēstu saglabāto atslēgu, ierakstiet DZĒST.</p>
							<?php endif; ?>
						</td>
					</tr>
					<tr>
						<th scope="row">Ceļš līdz pieturai</th>
						<td><label><input type="checkbox" name="<?php echo esc_attr( Sig_Tr_Settings::OPTION ); ?>[walk_routing]" value="1" <?php checked( 1, (int) $s['walk_routing'] ); ?>> Rādīt kājāmgājēja ceļu pa ielām (Azure Maps)</label>
						<p class="description">Apmeklētāja pārlūks nosūta savu atrašanās vietu un pieturu uz API <code>/api/v1/walk</code>. Azure pusē jābūt <code>AZURE_MAPS_KEY</code> un <code>PUBLIC_ORIGINS</code> ar šīs vietnes adresi; vietnes CSP <code>connect-src</code> jāatļauj API adrese. Izslēgts - rāda taisnu līniju.</p></td>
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
