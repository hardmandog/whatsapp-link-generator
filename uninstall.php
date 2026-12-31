<?php
/**
 * Limpieza al desinstalar el plugin desde el panel de WordPress.
 * Solo corre cuando se pulsa "Eliminar", no al desactivar.
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) exit;

global $wpdb;

$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}whatsapp_clicks" );
$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}whatsapp_eventos" );
wp_clear_scheduled_hook( 'wlg_limpiar_eventos' );

foreach ( array(
	'whatsapp_number',
	'whatsapp_message',
	'wlg_settings',
	'wlg_db_version',
	'wlg_eventos_db',
	'wlg_rewrite_version',
	'wlg_orphan_map',
	'wlg_migration_report',
	'wlg_migration_error',
) as $opcion ) {
	delete_option( $opcion );
}

// Cache del comprobador de actualizaciones de GitHub.
$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '_transient_ghu_%' OR option_name LIKE '_transient_timeout_ghu_%'" );
