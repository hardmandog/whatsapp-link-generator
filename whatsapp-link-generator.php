<?php
/*
Plugin Name: WhatsApp Link Generator
Plugin URI: https://github.com/hardmandog/whatsapp-link-generator
Description: Botones y enlaces rastreables de WhatsApp. Registra cada clic por pagina y por origen de trafico, y envia la conversion a Google Analytics 4, al Pixel de Meta y al dataLayer.
Version: 4.3.0
Author: hardmandog
Author URI: https://github.com/hardmandog
License: GPLv2 or later
Text Domain: whatsapp-link-generator
Requires at least: 5.8
Requires PHP: 7.4
*/

if ( ! defined( 'ABSPATH' ) ) exit;

define( 'WLG_VERSION', '4.3.0' );
define( 'WLG_PLUGIN_FILE', __FILE__ );
define( 'WLG_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );

require_once WLG_PLUGIN_DIR . 'includes/class-wlg-settings.php';
require_once WLG_PLUGIN_DIR . 'includes/class-wlg-install.php';
require_once WLG_PLUGIN_DIR . 'includes/class-wlg-tracker.php';
require_once WLG_PLUGIN_DIR . 'includes/class-wlg-frontend.php';
require_once WLG_PLUGIN_DIR . 'includes/class-wlg-api.php';

if ( is_admin() ) {
	require_once WLG_PLUGIN_DIR . 'includes/class-wlg-admin.php';
	WLG_Admin::init();
}

register_activation_hook( __FILE__, array( 'WLG_Install', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'WLG_Install', 'deactivate' ) );

WLG_Tracker::init();
WLG_Frontend::init();
WLG_API::init();
add_action( 'wlg_limpiar_eventos', array( 'WLG_Install', 'limpiar_eventos' ) );

// ─── Auto-updater desde GitHub ──────────────────────────────────────────────
require_once __DIR__ . '/class-github-updater.php';
// Se registra en toda peticion, no solo en el admin: WordPress tambien busca
// actualizaciones por WP-Cron y por REST, y sin el filtro esas comprobaciones
// borraban el aviso. El constructor solo engancha filtros; la consulta a
// GitHub ocurre unicamente cuando WordPress revisa actualizaciones.
add_action( 'plugins_loaded', function () {
	new WLG_GitHub_Updater( WLG_PLUGIN_FILE, 'hardmandog', 'whatsapp-link-generator' );
}, 5 );
