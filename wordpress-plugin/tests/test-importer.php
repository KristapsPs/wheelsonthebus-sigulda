<?php
/**
 * Importētāja tests bez WordPress: minimālas WP funkciju imitācijas.
 * Palaišana: php tests/test-importer.php
 */
// phpcs:ignoreFile
define( 'ABSPATH', __DIR__ . '/' );
define( 'DAY_IN_SECONDS', 86400 );
define( 'MINUTE_IN_SECONDS', 60 );
$GLOBALS['opts']  = array( 'sig_tr_settings' => array( 'school_holidays' => "2026-12-21 - 2027-01-03\n2027-03-08 - 2027-03-14" ) );
$GLOBALS['trans'] = array();
$GLOBALS['up']    = sys_get_temp_dir() . '/sigtr-up-' . getmypid();
$GLOBALS['remote_mode'] = 'ok';
date_default_timezone_set( 'Europe/Riga' );
$GLOBALS['now'] = strtotime( '2026-12-01 12:00:00' );

function wp_timezone() { return new DateTimeZone( 'Europe/Riga' ); }
function wp_date( $f, $ts = null ) { return date( $f, null === $ts ? $GLOBALS['now'] : $ts ); }
function get_option( $k, $d = false ) { return isset( $GLOBALS['opts'][ $k ] ) ? $GLOBALS['opts'][ $k ] : $d; }
function update_option( $k, $v ) { $GLOBALS['opts'][ $k ] = $v; return true; }
function get_transient( $k ) { return isset( $GLOBALS['trans'][ $k ] ) ? $GLOBALS['trans'][ $k ] : false; }
function set_transient( $k, $v ) { $GLOBALS['trans'][ $k ] = $v; }
function delete_transient( $k ) { unset( $GLOBALS['trans'][ $k ] ); }
function wp_parse_args( $a, $d ) { return array_merge( $d, (array) $a ); }
function sanitize_text_field( $s ) { return trim( strip_tags( $s ) ); }
function wp_tempnam( $p ) { return tempnam( sys_get_temp_dir(), $p ); }
function wp_delete_file( $f ) { @unlink( $f ); }
function wp_mkdir_p( $d ) { return is_dir( $d ) || mkdir( $d, 0755, true ); }
function wp_upload_dir() { return array( 'basedir' => $GLOBALS['up'], 'baseurl' => 'https://example.lv/uploads' ); }
function trailingslashit( $s ) { return rtrim( $s, '/' ) . '/'; }
function wp_generate_password( $n ) { return substr( md5( mt_rand() ), 0, $n ); }
function wp_json_encode( $d, $f = 0 ) { return json_encode( $d, $f ); }
function home_url() { return 'https://example.lv/'; }
function is_wp_error( $x ) { return $x instanceof WP_Error; }
class WP_Error { private $m; function __construct( $c, $m ) { $this->m = $m; } function get_error_message() { return $this->m; } }
function wp_remote_retrieve_response_code( $r ) { return $r['code']; }
function wp_safe_remote_get( $url, $args ) {
	$GLOBALS['last_url']  = $url;
	$GLOBALS['last_args'] = $args;
	switch ( $GLOBALS['remote_mode'] ) {
		case 'error': return new WP_Error( 'x', 'cURL error 28: timeout' );
		case '404':   file_put_contents( $args['filename'], 'Not found' ); return array( 'code' => 404 );
		case 'html':  file_put_contents( $args['filename'], str_repeat( '<html>', 300000 ) ); return array( 'code' => 200 );
		default:      copy( __DIR__ . '/sample-gtfs.zip', $args['filename'] ); return array( 'code' => 200 );
	}
}
function plugin_dir_path( $f ) { return dirname( $f ) . '/'; }
function plugin_dir_url( $f ) { return 'https://example.lv/plugin/'; }

define( 'SIG_TR_VERSION', '1.0.0' );
define( 'SIG_TR_DIR', dirname( __DIR__ ) . '/sigulda-transports/' );
require SIG_TR_DIR . 'includes/class-sig-tr-settings.php';
require SIG_TR_DIR . 'includes/class-sig-tr-importer.php';
final class Sigulda_Transports {
	public static function data_location() {
		$d = $GLOBALS['up'] . '/sigulda-transports';
		return array( 'dir' => $d, 'file' => $d . '/data.json', 'url' => '' );
	}
}

$fail = 0;
function check( $cond, $msg ) { global $fail; echo ( $cond ? "  OK   " : "  FAIL " ) . $msg . "\n"; if ( ! $cond ) { $fail++; } }

// Samazina MIN_ZIP pārbaudi testam (paraugs ir mazāks par 1 MB): izmantojam klases kopiju ar citu konstanti.
$src = file_get_contents( SIG_TR_DIR . 'includes/class-sig-tr-importer.php' );
// (Paraugarhīvs tiek papildināts līdz 1 MB ar shapes.txt, tāpēc kods netiek mainīts.)

echo "1) Veiksmīgs imports\n";
$res = Sig_Tr_Importer::run( 'manual' );
check( $res['ok'], 'run() ok: ' . $res['message'] );
check( 'https://www.atd.lv/sites/default/files/GTFS/gtfs-latvia-lv.zip' === $GLOBALS['last_url'], 'lejupielāde tikai no fiksētās ATD adreses' );
check( 0 === $GLOBALS['last_args']['redirection'] && true === $GLOBALS['last_args']['sslverify'] && $GLOBALS['last_args']['limit_response_size'] > 0, 'bez pāradresācijām, SSL pārbaude, izmēra limits' );
$file = $GLOBALS['up'] . '/sigulda-transports/data.json';
$D    = json_decode( file_get_contents( $file ), true );
$ref  = json_decode( file_get_contents( dirname( __DIR__, 2 ) . '/data/data.json' ), true );
check( 17 === count( $D['public'] ) && 39 === count( $D['school'] ), 'maršrutu skaits 17 + 39' );
$nums = array_column( $D['public'], 'num' );
check( ! in_array( '9999', $nums, true ), 'svešs maršruts 9999 ignorēts' );
// Reisu salīdzinājums ar Python atsauces datiem (laiki un dienu kodi).
function sig( $routes ) {
	$o = array();
	foreach ( $routes as $r ) { foreach ( $r['dirs'] as $d ) { foreach ( $d['trips'] as $t ) {
		if ( ! empty( $t['from'] ) && $t['from'] > '20270331' ) { continue; } // sezonāli reisi ārpus 120 dienu loga
		$o[ $r['num'] ][] = $t['d'] . $t['m'] . ( isset( $t['from'] ) ? $t['from'] : '' ) . ':' . implode( ',', array_filter( $t['t'] ) );
	} } sort( $o[ $r['num'] ] ); }
	ksort( $o ); return $o;
}
$a = sig( $D['public'] ); $b = sig( $ref['public'] );
$diff = array();
foreach ( $b as $k => $v ) { if ( ! isset( $a[ $k ] ) || $a[ $k ] !== $v ) { $diff[] = $k; } }
check( ! $diff, 'visi reisi (laiki + dienu tipi S/H/X) sakrīt ar atsauces datiem' . ( $diff ? ' - atšķiras: ' . implode( ',', $diff ) : '' ) );
$dn = function ( $routes ) { $o = array(); foreach ( $routes as $r ) { if ( 'ATD GTFS' !== $r['src'] ) { continue; } foreach ( $r['dirs'] as $d ) { $o[ $r['num'] ][] = $d['name'] . ' [' . count( $d['stops'] ) . ']'; } } ksort( $o ); return $o; };
$dA = $dn( $D['public'] ); $dB = $dn( $ref['public'] ); $dd = array();
foreach ( $dB as $k => $v ) { if ( ! isset( $dA[ $k ] ) || $dA[ $k ] !== $v ) { $dd[] = $k; } }
foreach ( $dd as $k ) { echo "   PHP: " . implode( " | ", $dA[ $k ] ) . "\n   PY : " . implode( " | ", $dB[ $k ] ) . "\n"; }
check( ! $dd, 'virzieni (nosaukumi un pieturu skaits) sakrīt ar atsauces datiem' . ( $dd ? ' - atšķiras: ' . implode( ',', $dd ) : '' ) );
$r3113 = null; foreach ( $D['public'] as $r ) { if ( '3113' === $r['num'] ) { $r3113 = $r; } }
check( 2 === count( $r3113['dirs'] ) && 23 === count( $r3113['dirs'][0]['stops'] ) && 23 === count( $r3113['dirs'][1]['stops'] ) && $r3113['dirs'][0]['name'] !== $r3113['dirs'][1]['name'], '3113: divi atsevišķi pretēji loki pa 23 pieturām' );
$old = false; foreach ( $D['public'] as $r ) { foreach ( $r['dirs'] as $d ) { foreach ( $d['trips'] as $t ) { if ( '05:00' === $t['t'][0] && '3113' === $r['num'] ) { $old = true; } } } }
check( ! $old, 'aizstātais serviss (beidzas 06.12.) izslēgts' );
$seasonal = 0; foreach ( $D['public'] as $r ) { foreach ( $r['dirs'] as $d ) { foreach ( $d['trips'] as $t ) { if ( ! empty( $t['from'] ) ) { $seasonal++; } } } }
check( 0 === $seasonal, 'sezonālie reisi (no 01.05.2027) vēl netiek rādīti - ārpus 120 dienu loga' );
$ok = true; foreach ( array_merge( $D['public'], $D['school'] ) as $r ) { foreach ( $r['dirs'] as $d ) { $n = count( $d['stops'] ); if ( count( $d['sid'] ) !== $n || count( $d['coords'] ) !== $n ) { $ok = false; } } }
check( $ok, 'masīvu garumi konsekventi' );
check( count( $D['stops'] ) > 200, 'kartes pieturas: ' . count( $D['stops'] ) );
$perm = substr( sprintf( '%o', fileperms( $file ) ), -4 );
check( '0644' === $perm, 'datu faila tiesības 0644' );
check( ! glob( dirname( $file ) . '/*.tmp-*' ), 'nav palikuši pagaidu faili' );
check( ! glob( sys_get_temp_dir() . '/sig-tr-gtfs*' ), 'pagaidu ZIP izdzēsts' );

echo "2) Kļūdu gadījumi - iepriekšējie dati paliek\n";
$before = md5_file( $file );
foreach ( array( 'error' => 'tīkla kļūda', '404' => 'HTTP 404', 'html' => 'nav ZIP' ) as $mode => $label ) {
	$GLOBALS['remote_mode'] = $mode;
	$r = Sig_Tr_Importer::run( 'cron' );
	check( ! $r['ok'] && md5_file( $file ) === $before, $label . ' → noraidīts, dati nemainīti (' . $r['message'] . ')' );
}
$GLOBALS['remote_mode'] = 'ok';

echo "3) Slēdzene\n";
set_transient( 'sig_tr_import_lock', 1 );
$r = Sig_Tr_Importer::run( 'cron' );
check( ! $r['ok'] && false !== strpos( $r['message'], 'jau notiek' ), 'otrs vienlaicīgs imports noraidīts' );
delete_transient( 'sig_tr_import_lock' );

echo "4) Kļūdas teksts bez servera ceļiem\n";
$st = get_option( 'sig_tr_state' );
check( false === strpos( (string) $st['last_error'], sys_get_temp_dir() ), 'ceļi aizvietoti' );

echo "5) Iestatījumu sanitizācija\n";
$s = Sig_Tr_Settings::sanitize( array(
	'tile_url' => 'javascript:alert(1)//{z}{x}{y}', 'tile_attribution' => '<script>x</script>OSM',
	'routes' => "3111, 6255; DROP TABLE; 12, 123456", 'school_holidays' => "2026-12-21 - 2027-01-03\n<b>bad</b>\n2027-02-30 - 2027-03-01\n2027-05-01 - 2027-04-01",
) );
check( 'https://tile.openstreetmap.org/{z}/{x}/{y}.png' === $s['tile_url'], 'nedrošs flīžu URL aizstāts ar noklusējumu' );
check( false === strpos( $s['tile_attribution'], '<' ), 'HTML izņemts no atsauces' );
check( '3111,6255' === $s['routes'], 'maršruti tikai 3-5 ciparu numuri: ' . $s['routes'] );
check( '2026-12-21 - 2027-01-03' === $s['school_holidays'], 'brīvdienas: tikai derīgi periodi' );
$s2 = Sig_Tr_Settings::sanitize( array( 'tile_url' => 'https://tiles.example.lv/{z}/{x}/{y}.png" onerror="x' ) );
check( 'https://tile.openstreetmap.org/{z}/{x}/{y}.png' === $s2['tile_url'], 'URL ar pēdiņām noraidīts' );

exec( 'rm -rf ' . escapeshellarg( $GLOBALS['up'] ) );
echo $fail ? "\nNEIZDEVĀS: $fail\n" : "\nVisi testi izdevās.\n";
exit( $fail ? 1 : 0 );
