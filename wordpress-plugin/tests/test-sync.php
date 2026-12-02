<?php
/**
 * Sinhronizācijas tests bez WordPress: minimālas WP funkciju imitācijas.
 * Palaišana: php tests/test-sync.php   (izmanto ../data/data.json kā API atbildes paraugu)
 */
// phpcs:ignoreFile
define( 'ABSPATH', __DIR__ . '/' );
define( 'DAY_IN_SECONDS', 86400 );
define( 'MINUTE_IN_SECONDS', 60 );
$GLOBALS['opts']  = array( 'sig_tr_settings' => array( 'api_url' => 'https://sigtr-api.example.lv' ), 'sig_tr_api_key' => 'sigtr_testkey_0123456789abcdef' );
$GLOBALS['trans'] = array();
$GLOBALS['up']    = sys_get_temp_dir() . '/sigtr-up-' . getmypid();
$GLOBALS['resp']  = null;
date_default_timezone_set( 'Europe/Riga' );

function get_option( $k, $d = false ) { return isset( $GLOBALS['opts'][ $k ] ) ? $GLOBALS['opts'][ $k ] : $d; }
function update_option( $k, $v ) { $GLOBALS['opts'][ $k ] = $v; return true; }
function get_transient( $k ) { return isset( $GLOBALS['trans'][ $k ] ) ? $GLOBALS['trans'][ $k ] : false; }
function set_transient( $k, $v ) { $GLOBALS['trans'][ $k ] = $v; }
function delete_transient( $k ) { unset( $GLOBALS['trans'][ $k ] ); }
function wp_parse_args( $a, $d ) { return array_merge( $d, (array) $a ); }
function sanitize_text_field( $s ) { return trim( strip_tags( $s ) ); }
function wp_check_invalid_utf8( $s ) { return mb_check_encoding( $s, 'UTF-8' ) ? $s : ''; }
function wp_delete_file( $f ) { @unlink( $f ); }
function wp_mkdir_p( $d ) { return is_dir( $d ) || mkdir( $d, 0755, true ); }
function wp_generate_password( $n ) { return substr( md5( mt_rand() ), 0, $n ); }
function wp_json_encode( $d, $f = 0 ) { return json_encode( $d, $f ); }
function add_settings_error() {}
function is_wp_error( $x ) { return $x instanceof WP_Error; }
class WP_Error { private $m; function __construct( $c, $m ) { $this->m = $m; } function get_error_message() { return $this->m; } }
function wp_remote_retrieve_response_code( $r ) { return $r['code']; }
function wp_remote_retrieve_body( $r ) { return $r['body']; }
function wp_remote_retrieve_header( $r, $h ) { return isset( $r['headers'][ $h ] ) ? $r['headers'][ $h ] : ''; }
function wp_safe_remote_get( $url, $args ) {
	$GLOBALS['last_url']  = $url;
	$GLOBALS['last_args'] = $args;
	return is_callable( $GLOBALS['resp'] ) ? call_user_func( $GLOBALS['resp'], $args ) : $GLOBALS['resp'];
}

define( 'SIG_TR_VERSION', '2.0.0' );
define( 'SIG_TR_DIR', dirname( __DIR__ ) . '/sigulda-transports/' );
require SIG_TR_DIR . 'includes/class-sig-tr-settings.php';
require SIG_TR_DIR . 'includes/class-sig-tr-sync.php';
final class Sigulda_Transports {
	public static function data_location() {
		$d = $GLOBALS['up'] . '/sigulda-transports';
		return array( 'dir' => $d, 'file' => $d . '/data.json', 'url' => '' );
	}
}

$fail = 0;
$n    = 0;
function ok( $c, $m ) { global $fail, $n; $n++; echo ( $c ? '  ✓ ' : '  ✗ ' ) . $m . "\n"; if ( ! $c ) { $fail++; } }
$file = Sigulda_Transports::data_location()['file'];
$api  = json_decode( file_get_contents( dirname( __DIR__, 2 ) . '/data/data.json' ), true );
$etag = '"' . str_repeat( 'ab', 32 ) . '"';

echo "Iestatījumi\n";
$s = Sig_Tr_Settings::sanitize( array( 'api_url' => 'http://x.lv' ) );
ok( '' === $s['api_url'], 'http adrese noraidīta' );
$s = Sig_Tr_Settings::sanitize( array( 'api_url' => 'https://user:pw@x.lv' ) );
ok( '' === $s['api_url'], 'adrese ar lietotājvārdu noraidīta' );
$s = Sig_Tr_Settings::sanitize( array( 'api_url' => 'https://x.lv/api?a=1' ) );
ok( '' === $s['api_url'], 'adrese ar ceļu/vaicājumu noraidīta' );
$s = Sig_Tr_Settings::sanitize( array( 'api_url' => 'https://SigTr-API.azurewebsites.net/' ) );
ok( 'https://sigtr-api.azurewebsites.net' === $s['api_url'], 'derīga adrese normalizēta' );
ok( 'sigtr_testkey_0123456789abcdef' === Sig_Tr_Settings::sanitize_key_option( '' ), 'tukšs atslēgas lauks patur esošo' );
ok( 'sigtr_testkey_0123456789abcdef' === Sig_Tr_Settings::sanitize_key_option( "bad key'<>" ), 'nederīga atslēga netiek saglabāta' );

echo "Sinhronizācija\n";
$evil = $api;
$evil['public'][0]['name']                     = '<script>alert(1)</script>';
$evil['public'][0]['pdf']                      = 'javascript:alert(1)';
$evil['public'][0]['evil']                     = 'x';
$evil['public'][0]['dirs'][0]['trips'][0]['t'][0] = '<img>';
$evil['public'][0]['dirs'][0]['shapes']        = array( 'abc"<x>', str_repeat( 'a', 200 ) );
$evil['stops'][0]['n']                         = 'Siguldas AO';
$evil['meta']                                  = array( 'holidays' => array( array( '2026-12-22', '2027-01-03' ), array( 'x', 'y' ) ), 'secret' => 'nē' );
$GLOBALS['resp'] = array( 'code' => 200, 'body' => json_encode( $evil ), 'headers' => array( 'etag' => $etag ) );
$r = Sig_Tr_Sync::run( 'manual' );
ok( $r['ok'] && is_file( $file ), 'ielasīts un saglabāts: ' . $r['message'] );
ok( 'https://sigtr-api.example.lv/api/v1/network' === $GLOBALS['last_url'], 'pareizs galapunkts' );
$a = $GLOBALS['last_args'];
ok( 0 === $a['redirection'] && true === $a['reject_unsafe_urls'] && true === $a['sslverify'] && $a['limit_response_size'] <= 10485760, 'bez pāradresācijām, droši URL, TLS pārbaude, izmēra limits' );
ok( 'sigtr_testkey_0123456789abcdef' === $a['headers']['X-Api-Key'] && ! isset( $a['headers']['If-None-Match'] ), 'atslēga galvenē; pirmajā reizē bez If-None-Match' );
$d = json_decode( file_get_contents( $file ), true );
ok( ! isset( $d['public'][0]['evil'] ) && ! isset( $d['meta']['secret'] ), 'nezināmi lauki izmesti' );
ok( '' === $d['public'][0]['pdf'], 'javascript: saite izmesta' );
ok( null === $d['public'][0]['dirs'][0]['trips'][0]['t'][0], 'nederīgs laiks → null' );
ok( array( str_repeat( 'a', 200 ) ) === $d['public'][0]['dirs'][0]['shapes'], 'polyline ar neatļautām rakstzīmēm izmesta' );
ok( array( array( '2026-12-22', '2027-01-03' ) ) === $d['meta']['holidays'], 'brīvdienas: tikai derīgi datumi' );
ok( '<script>alert(1)</script>' === $d['public'][0]['name'], 'teksts saglabāts kā teksts (escapē pārlūka kods ar esc())' );
ok( $etag === get_option( 'sig_tr_state' )['etag'], 'ETag saglabāts' );

$GLOBALS['trans'] = array();
$GLOBALS['resp']  = array( 'code' => 304, 'body' => '', 'headers' => array() );
$before           = filemtime( $file );
$r                = Sig_Tr_Sync::run( 'cron' );
ok( $r['ok'] && $etag === $GLOBALS['last_args']['headers']['If-None-Match'], '304: If-None-Match nosūtīts, dati nav mainījušies' );

$small            = $api;
$small['public']  = array_slice( $api['public'], 0, 2 );
$GLOBALS['resp']  = array( 'code' => 200, 'body' => json_encode( $small ), 'headers' => array() );
$r                = Sig_Tr_Sync::run( 'cron' );
ok( ! $r['ok'] && count( json_decode( file_get_contents( $file ), true )['public'] ) === count( $api['public'] ), 'pārāk maz datu → iepriekšējie dati saglabāti' );
$GLOBALS['resp'] = array( 'code' => 401, 'body' => '', 'headers' => array() );
$r               = Sig_Tr_Sync::run( 'cron' );
ok( ! $r['ok'] && false !== strpos( $r['message'], '401' ), '401 → skaidrs kļūdas ziņojums, dati saglabāti' );
$GLOBALS['resp'] = array( 'code' => 200, 'body' => '<html>', 'headers' => array() );
ok( ! Sig_Tr_Sync::run( 'cron' )['ok'], 'ne-JSON atbilde noraidīta' );
$GLOBALS['resp'] = new WP_Error( 'x', 'cURL error 28' );
ok( ! Sig_Tr_Sync::run( 'cron' )['ok'], 'tīkla kļūda apstrādāta' );
$GLOBALS['opts']['sig_tr_settings']['api_url'] = '';
ok( ! Sig_Tr_Sync::run( 'cron' )['ok'], 'bez API adreses → kļūda, nekāds pieprasījums' );
$GLOBALS['trans']['sig_tr_sync_lock'] = 1;
ok( false !== strpos( Sig_Tr_Sync::run( 'cron' )['message'], 'jau notiek' ), 'slēdzene novērš paralēlas sinhronizācijas' );

array_map( 'unlink', glob( dirname( $file ) . '/*' ) );
rmdir( dirname( $file ) );
rmdir( $GLOBALS['up'] );
echo "\n" . ( $fail ? "NEIZDEVĀS: $fail no $n" : "Visi $n testi izdevās" ) . "\n";
exit( $fail ? 1 : 0 );
