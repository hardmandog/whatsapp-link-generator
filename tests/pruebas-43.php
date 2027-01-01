<?php
/**
 * Pruebas de lo nuevo en la 4.3.
 *   php wp-cli.phar eval-file tests/pruebas-43.php --path=C:/Users/Ideas/wp-local --allow-root
 */
global $wpdb;
$ok = 0; $ko = 0; $o = '';
function t43( $label, $obtenido, $esperado, &$o, &$ok, &$ko ) {
	$bien = ( $obtenido === $esperado );
	$bien ? $ok++ : $ko++;
	$o .= sprintf( "  [%s] %-56s %s\n", $bien ? 'OK' : 'XX', $label, $bien ? '' : 'obtuvo: ' . var_export( $obtenido, true ) . ' / esperaba: ' . var_export( $esperado, true ) );
}
function priv( $clase, $metodo, $args = array() ) {
	$m = new ReflectionMethod( $clase, $metodo );
	$m->setAccessible( true );
	return $m->invokeArgs( null, $args );
}

$o .= "1. TOPE POR VISITANTE (sin cookies)\n";
$_SERVER['REMOTE_ADDR'] = '203.0.113.' . wp_rand( 1, 250 );
unset( $_SERVER['HTTP_CF_CONNECTING_IP'] );
$pasan = 0;
for ( $i = 0; $i < 25; $i++ ) {
	if ( priv( 'WLG_Tracker', 'pasa_tope_servidor' ) ) $pasan++;
}
t43( '25 clics seguidos de una IP: cuentan 20', $pasan, 20, $o, $ok, $ko );
$_SERVER['REMOTE_ADDR'] = '198.51.100.' . wp_rand( 1, 250 );
t43( 'otra IP no queda bloqueada', priv( 'WLG_Tracker', 'pasa_tope_servidor' ), true, $o, $ok, $ko );
$_SERVER['HTTP_CF_CONNECTING_IP'] = 'no-es-ip';
t43( 'CF-Connecting-IP invalido cae a REMOTE_ADDR', priv( 'WLG_Tracker', 'ip_visitante' ), $_SERVER['REMOTE_ADDR'], $o, $ok, $ko );
$_SERVER['HTTP_CF_CONNECTING_IP'] = '2001:db8::7';
t43( 'CF-Connecting-IP valido manda', priv( 'WLG_Tracker', 'ip_visitante' ), '2001:db8::7', $o, $ok, $ko );
$_SERVER['HTTP_X_FORWARDED_FOR'] = '1.2.3.4';
unset( $_SERVER['HTTP_CF_CONNECTING_IP'] );
t43( 'X-Forwarded-For se ignora', priv( 'WLG_Tracker', 'ip_visitante' ) !== '1.2.3.4', true, $o, $ok, $ko );
add_filter( 'wlg_tope_clics_hora', '__return_zero' );
t43( 'tope 0 desactiva el filtro', priv( 'WLG_Tracker', 'pasa_tope_servidor' ), true, $o, $ok, $ko );
remove_filter( 'wlg_tope_clics_hora', '__return_zero' );
$guardada = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->options} WHERE option_value LIKE '%203.0.113.%'" );
t43( 'la IP no se guarda en ninguna opcion', $guardada, 0, $o, $ok, $ko );

$o .= "2. PETICIONES HEAD\n";
$_SERVER['HTTP_USER_AGENT'] = 'Mozilla/5.0 (Windows NT 10.0) Chrome/130';
$_SERVER['REQUEST_METHOD'] = 'HEAD';
t43( 'HEAD se trata como bot', WLG_Tracker::es_bot(), true, $o, $ok, $ko );
$_SERVER['REQUEST_METHOD'] = 'GET';
t43( 'GET con navegador normal no es bot', WLG_Tracker::es_bot(), false, $o, $ok, $ko );

$o .= "3. CSV SIN FORMULAS\n";
if ( ! class_exists( 'WLG_Admin' ) ) require_once WLG_PLUGIN_DIR . 'includes/class-wlg-admin.php';
$f = fopen( 'php://memory', 'w+' );
priv( 'WLG_Admin', 'fila_csv', array( $f, array( '=HYPERLINK("x")', '+1', '@SUM(A1)', '-2+3', "\tA", 'normal', '-5', 12, 'letreros 3d' ) ) );
rewind( $f );
$linea = stream_get_contents( $f );
fclose( $f );
$celdas = str_getcsv( trim( $linea ) );
t43( '= queda neutralizado', $celdas[0], "'=HYPERLINK(\"x\")", $o, $ok, $ko );
t43( '+1 es numero, se deja', $celdas[1], '+1', $o, $ok, $ko );
t43( '@ queda neutralizado', $celdas[2], "'@SUM(A1)", $o, $ok, $ko );
t43( '-2+3 queda neutralizado', $celdas[3], "'-2+3", $o, $ok, $ko );
t43( 'tabulador al inicio neutralizado', $celdas[4], "'\tA", $o, $ok, $ko );
t43( 'texto normal intacto', $celdas[5], 'normal', $o, $ok, $ko );
t43( 'id negativo (huerfano) intacto', $celdas[6], '-5', $o, $ok, $ko );
t43( 'entero intacto', $celdas[7], '12', $o, $ok, $ko );

$o .= "4. OPCION DE REESCRITURA AUTOCARGADA\n";
delete_option( 'wlg_rewrite_version' );
update_option( 'wlg_rewrite_version', '4.0.0', false );
WLG_Tracker::maybe_flush_rules();
$auto = $wpdb->get_var( "SELECT autoload FROM {$wpdb->options} WHERE option_name = 'wlg_rewrite_version'" );
t43( 'pasa a autoload al actualizar desde 4.0', in_array( $auto, array( 'yes', 'on', 'auto-on' ), true ), true, $o, $ok, $ko );
t43( 'queda en la version 4.3.0', get_option( 'wlg_rewrite_version' ), '4.3.0', $o, $ok, $ko );

$o .= "5. ACTUALIZADOR\n";
global $wp_filter;
$tiene = false;
foreach ( (array) ( $wp_filter['pre_set_site_transient_update_plugins']->callbacks ?? array() ) as $prio ) {
	foreach ( $prio as $cb ) {
		if ( is_array( $cb['function'] ) && $cb['function'][0] instanceof WLG_GitHub_Updater ) $tiene = true;
	}
}
t43( 'el filtro de actualizacion existe fuera del admin', $tiene, true, $o, $ok, $ko );

$o .= "\nRESULTADO: $ok correctas, $ko fallidas\n";
file_put_contents( __DIR__ . '/out-43.txt', $o );
echo $o;
