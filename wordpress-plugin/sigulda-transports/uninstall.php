<?php
/**
 * Atinstalēšana: dzēš spraudņa iestatījumus, stāvokli, cron un ģenerētos failus uploads mapē.
 *
 * @package Sigulda_Transports
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

delete_option( 'sig_tr_settings' );
delete_option( 'sig_tr_state' );
delete_transient( 'sig_tr_sync_lock' );
delete_option( 'sig_tr_api_key' );
delete_transient( 'sig_tr_manual_throttle' );
wp_clear_scheduled_hook( 'sig_tr_daily_import' );

$sig_tr_up  = wp_upload_dir( null, false );
$sig_tr_dir = trailingslashit( $sig_tr_up['basedir'] ) . 'sigulda-transports';
if ( is_dir( $sig_tr_dir ) ) {
	// Dzēš tikai zināmos failus (nekad rekursīvi visu mapi).
	$sig_tr_files = array_merge( array( $sig_tr_dir . '/data.json', $sig_tr_dir . '/index.php' ), glob( $sig_tr_dir . '/data.json.tmp-*' ) ?: array() );
	foreach ( $sig_tr_files as $sig_tr_f ) {
		if ( is_file( $sig_tr_f ) ) {
			wp_delete_file( $sig_tr_f );
		}
	}
	@rmdir( $sig_tr_dir ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_rmdir
}
