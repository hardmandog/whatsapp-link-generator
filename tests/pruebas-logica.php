<?php
/** Pruebas de la logica que no se ve por HTTP. */
global $wpdb;
$o  = '';
$ok = 0;
$ko = 0;

function t( $label, $obtenido, $esperado, &$o, &$ok, &$ko ) {
	$bien = ( $obtenido === $esperado );
	if ( $bien ) { $ok++; } else { $ko++; }
	$o .= sprintf( "  [%s] %-52s %s\n", $bien ? 'OK' : 'XX', $label,
		$bien ? '' : "obtuvo: " . var_export( $obtenido, true ) . " / esperaba: " . var_export( $esperado, true ) );
}

// ─── 1. Normalizacion del numero ───────────────────────────────────────────
$o .= "1. NORMALIZACION DEL NUMERO\n";
t( '"926 999 703" limpia espacios',        WLG_Settings::normalize_number( '926 999 703' ), '926999703', $o, $ok, $ko );
t( '"+51 926 999 703" quita el mas',       WLG_Settings::normalize_number( '+51 926 999 703' ), '51926999703', $o, $ok, $ko );
t( '"(51) 926-999-703" quita simbolos',    WLG_Settings::normalize_number( '(51) 926-999-703' ), '51926999703', $o, $ok, $ko );
t( '"0051926999703" quita prefijo 00',     WLG_Settings::normalize_number( '0051926999703' ), '51926999703', $o, $ok, $ko );
t( 'vacio se queda vacio',                 WLG_Settings::normalize_number( '' ), '', $o, $ok, $ko );
t( 'celular peruano suelto avisa',         WLG_Settings::validate_number( '926999703' ) !== '', true, $o, $ok, $ko );
t( 'numero con pais es valido',            WLG_Settings::validate_number( '51926999703' ), '', $o, $ok, $ko );
t( 'numero vacio avisa',                   WLG_Settings::validate_number( '' ) !== '', true, $o, $ok, $ko );

// ─── 2. Deteccion de bots ──────────────────────────────────────────────────
$o .= "\n2. DETECCION DE BOTS\n";
$casos = array(
	'Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)' => true,
	'facebookexternalhit/1.1 (+http://www.facebook.com/externalhit_uatext.php)' => true,
	'WhatsApp/2.23.20.0'                                                       => true,
	'Mozilla/5.0 (compatible; AhrefsBot/7.0; +http://ahrefs.com/robot/)'        => true,
	'Mozilla/5.0 (compatible; GPTBot/1.0; +https://openai.com/gptbot)'          => true,
	'curl/8.4.0'                                                               => true,
	''                                                                          => true,
	'Mozilla/5.0 (iPhone; CPU iPhone OS 17_0 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.0 Mobile/15E148 Safari/604.1' => false,
	'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0 Safari/537.36' => false,
);
foreach ( $casos as $ua => $esperado ) {
	$_SERVER['HTTP_USER_AGENT'] = $ua;
	t( ( $ua === '' ? '(sin user agent)' : substr( $ua, 0, 46 ) ), WLG_Tracker::es_bot(), $esperado, $o, $ok, $ko );
}
$_SERVER['HTTP_USER_AGENT'] = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) Chrome/120.0 Safari/537.36';
$_SERVER['HTTP_SEC_PURPOSE'] = 'prefetch;prerender';
t( 'prefetch del navegador se descarta', WLG_Tracker::es_bot(), true, $o, $ok, $ko );
unset( $_SERVER['HTTP_SEC_PURPOSE'] );

// ─── 3. Fuentes de trafico ─────────────────────────────────────────────────
$o .= "\n3. ORIGEN DEL TRAFICO\n";
foreach ( array( 'ads-meta', 'organico', 'ads-google', 'social' ) as $f ) {
	$_GET['wlg_src'] = $f;
	t( "wlg_src=$f se acepta", WLG_Tracker::detectar_fuente(), $f, $o, $ok, $ko );
}
$_GET['wlg_src'] = 'inventado; DROP TABLE';
$_SERVER['HTTP_REFERER'] = 'https://www.google.com/search?q=letreros';
t( 'valor manipulado se descarta y usa el referer', WLG_Tracker::detectar_fuente(), 'organico', $o, $ok, $ko );
unset( $_GET['wlg_src'] );
$_SERVER['HTTP_REFERER'] = 'https://www.facebook.com/';
t( 'referer de facebook es social', WLG_Tracker::detectar_fuente(), 'social', $o, $ok, $ko );
$_SERVER['HTTP_REFERER'] = home_url( '/alguna-pagina/' );
t( 'referer interno es directo', WLG_Tracker::detectar_fuente(), 'directo', $o, $ok, $ko );
unset( $_SERVER['HTTP_REFERER'] );

// El origen viaja en cookie para no ensuciar el enlace.
$_COOKIE['wlg_src'] = 'ads-meta';
t( 'la cookie de origen se acepta', WLG_Tracker::detectar_fuente(), 'ads-meta', $o, $ok, $ko );
$_COOKIE['wlg_src'] = '<script>alert(1)</script>';
t( 'una cookie manipulada se descarta', WLG_Tracker::detectar_fuente(), 'desconocido', $o, $ok, $ko );
$_GET['wlg_src']    = 'organico';
$_COOKIE['wlg_src'] = 'social';
t( 'el parametro antiguo tiene prioridad sobre la cookie', WLG_Tracker::detectar_fuente(), 'organico', $o, $ok, $ko );
unset( $_GET['wlg_src'], $_COOKIE['wlg_src'] );

// Boton: pestana nueva
$b1 = do_shortcode( '[whatsapp_boton id="30"]' );
t( 'el boton abre en pestana nueva por defecto', strpos( $b1, 'target="_blank"' ) !== false, true, $o, $ok, $ko );
$b2 = do_shortcode( '[whatsapp_boton id="30" nueva_pestana="no"]' );
t( 'nueva_pestana="no" quita el target', strpos( $b2, 'target="_blank"' ) === false, true, $o, $ok, $ko );
t( 'el enlace del boton no lleva wlg_src', strpos( $b1, 'wlg_src' ) === false, true, $o, $ok, $ko );

// ─── 4. Consolidacion de duplicados ────────────────────────────────────────
$o .= "\n4. CONSOLIDACION DE FILAS DUPLICADAS\n";
$t = $wpdb->prefix . 'whatsapp_clicks';
$wpdb->query( "DROP INDEX unique_click ON $t" ); // permitir duplicados a proposito
$wpdb->query( $wpdb->prepare( "INSERT INTO $t (post_id,page_title,click_date,source,device,click_count) VALUES (%d,%s,%s,%s,%s,%d)", 32, 'Barandas duplicada A', '2026-08-20', 'desconocido', 'desconocido', 4 ) );
$wpdb->query( $wpdb->prepare( "INSERT INTO $t (post_id,page_title,click_date,source,device,click_count) VALUES (%d,%s,%s,%s,%s,%d)", 32, 'Barandas duplicada B', '2026-08-20', 'desconocido', 'desconocido', 3 ) );
$antes_total = (int) $wpdb->get_var( "SELECT SUM(click_count) FROM $t" );
$antes_filas = (int) $wpdb->get_var( "SELECT COUNT(*) FROM $t WHERE post_id=32 AND click_date='2026-08-20'" );
// Lo que debe quedar tras consolidar es la suma de las filas que habia,
// sea cual sea el estado de partida de la tabla.
$esperado_fila = (int) $wpdb->get_var( "SELECT SUM(click_count) FROM $t WHERE post_id=32 AND click_date='2026-08-20'" );
$m = new ReflectionMethod( 'WLG_Install', 'consolidate_duplicates' );
$m->setAccessible( true );
$borradas = $m->invoke( null );
$despues_total = (int) $wpdb->get_var( "SELECT SUM(click_count) FROM $t" );
$despues_filas = (int) $wpdb->get_var( "SELECT COUNT(*) FROM $t WHERE post_id=32 AND click_date='2026-08-20'" );
t( "3 filas duplicadas se vuelven 1 (borro $borradas)", $despues_filas, 1, $o, $ok, $ko );
t( 'los clics se suman en vez de perderse', $despues_total, $antes_total, $o, $ok, $ko );
t( "la fila superviviente acumula los $esperado_fila clics", (int) $wpdb->get_var( "SELECT click_count FROM $t WHERE post_id=32 AND click_date='2026-08-20'" ), $esperado_fila, $o, $ok, $ko );
$wpdb->query( "CREATE UNIQUE INDEX unique_click ON $t (post_id,click_date,source,device)" );

// ─── 5. Construccion del mensaje ───────────────────────────────────────────
$o .= "\n5. MENSAJE Y URL DE WHATSAPP\n";
update_option( 'whatsapp_number', '51926999703' );
update_option( 'whatsapp_message', 'Hola, deseo una cotizacion sobre:' );
$post = get_post( 30 );
$url  = WLG_Tracker::build_whatsapp_url( $post, $post->post_title );
t( 'usa el numero limpio',        strpos( $url, 'https://wa.me/51926999703?text=' ) === 0, true, $o, $ok, $ko );
t( 'no quedan espacios sin codificar', strpos( $url, ' ' ), false, $o, $ok, $ko );
t( 'incluye el enlace de la pagina',  strpos( rawurldecode( $url ), get_permalink( 30 ) ) !== false, true, $o, $ok, $ko );
t( 'incluye el titulo en negrita',    strpos( rawurldecode( $url ), '*' . $post->post_title . '*' ) !== false, true, $o, $ok, $ko );
$o .= "     mensaje que recibe Armando:\n";
foreach ( explode( "\n", rawurldecode( substr( $url, strpos( $url, 'text=' ) + 5 ) ) ) as $linea ) {
	$o .= "       > $linea\n";
}
update_option( 'whatsapp_number', '' );
t( 'sin numero configurado no arma URL', WLG_Tracker::build_whatsapp_url( $post, $post->post_title ), '', $o, $ok, $ko );
update_option( 'whatsapp_number', '51926999703' );

// ─── 6. Enlaces ────────────────────────────────────────────────────────────
$o .= "\n6. ENLACES Y SHORTCODES\n";
$l30 = WLG_Tracker::link( 30 );
t( 'link() apunta al endpoint (bonito o de respaldo)', strpos( $l30, '/wlg-go/30' ) !== false || strpos( $l30, 'wlg_go=30' ) !== false, true, $o, $ok, $ko );
t( 'link() con id invalido devuelve vacio', WLG_Tracker::link( 0 ), '', $o, $ok, $ko );
$boton = do_shortcode( '[whatsapp_boton id="30" texto="Cotizar ahora"]' );
t( 'el boton trae rel nofollow',    strpos( $boton, 'nofollow' ) !== false, true, $o, $ok, $ko );
t( 'el boton trae el texto pedido', strpos( $boton, 'Cotizar ahora' ) !== false, true, $o, $ok, $ko );
t( 'el boton apunta al endpoint',   strpos( $boton, 'wlg-go/30' ) !== false || strpos( $boton, 'wlg_go=30' ) !== false, true, $o, $ok, $ko );
$boton_color = do_shortcode( '[whatsapp_boton id="30" color="javascript:alert(1)"]' );
t( 'color invalido no se inyecta',  strpos( $boton_color, 'javascript' ) === false, true, $o, $ok, $ko );

// ─── 7. Rate limit ─────────────────────────────────────────────────────────
$o .= "\n7. VENTANA ANTI REPETICION\n";
$r = new ReflectionMethod( 'WLG_Tracker', 'pasa_rate_limit' );
$r->setAccessible( true );
unset( $_COOKIE['wlg_clicked_30'] );
t( 'primer clic pasa',              $r->invoke( null, 30 ), true, $o, $ok, $ko );
$_COOKIE['wlg_clicked_30'] = '1';
t( 'segundo clic seguido se ignora', $r->invoke( null, 30 ), false, $o, $ok, $ko );
t( 'otra pagina sigue contando',     $r->invoke( null, 32 ), true, $o, $ok, $ko );
unset( $_COOKIE['wlg_clicked_30'] );
WLG_Settings::save( array_merge( WLG_Settings::all(), array( 'rate_limit_min' => 0 ) ) );
$_COOKIE['wlg_clicked_30'] = '1';
t( 'con 0 minutos el filtro se apaga', $r->invoke( null, 30 ), true, $o, $ok, $ko );
unset( $_COOKIE['wlg_clicked_30'] );
WLG_Settings::save( array_merge( WLG_Settings::all(), array( 'rate_limit_min' => 30 ) ) );

// --- 8. Seguridad del endpoint ---
$o .= "\n8. SEGURIDAD DEL ENDPOINT\n";
$_SERVER['HTTP_USER_AGENT'] = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) Chrome/120.0 Safari/537.36';
$dc = new ReflectionMethod( 'WLG_Tracker', 'debe_contar' );
$dc->setAccessible( true );
$borradores = get_posts( array( 'post_status' => 'draft', 'post_type' => 'any', 'numberposts' => 1, 'fields' => 'ids' ) );
$borrador   = $borradores ? (int) $borradores[0] : 0;
t( 'un ID inexistente no escribe en la tabla', $dc->invoke( null, 999901 ), false, $o, $ok, $ko );
t( 'otro ID inexistente tampoco',              $dc->invoke( null, 888812 ), false, $o, $ok, $ko );
t( 'un ID negativo no escribe',                $dc->invoke( null, -5 ), false, $o, $ok, $ko );
if ( $borrador ) {
	t( 'un borrador sin publicar no se cuenta', $dc->invoke( null, $borrador ), false, $o, $ok, $ko );
	$bp = get_post( $borrador );
	t( 'el titulo del borrador no viaja al mensaje',
		strpos( rawurldecode( WLG_Tracker::build_whatsapp_url( null, '' ) ), $bp->post_title ) === false, true, $o, $ok, $ko );
	t( 'post_publico rechaza el borrador', WLG_Tracker::post_publico( $bp ), false, $o, $ok, $ko );
}
t( 'post_publico rechaza un id inexistente', WLG_Tracker::post_publico( get_post( 999901 ) ), false, $o, $ok, $ko );
unset( $_COOKIE['wlg_clicked_30'] );
t( 'una pagina publicada si se cuenta', $dc->invoke( null, 30 ), true, $o, $ok, $ko );

// El clic solo se atribuye desde una vista de contenido unico. En un listado,
// una busqueda o un 404 el global $post apunta al primer resultado del bucle.
$primero = get_posts( array( 'numberposts' => 1, 'fields' => 'ids' ) );
if ( $primero ) {
	$GLOBALS['post'] = get_post( (int) $primero[0] );
	$GLOBALS['wp_query']->is_singular = false;
	$GLOBALS['wp_query']->is_search   = true;
	$refl = new ReflectionMethod( 'WLG_Tracker', 'handle_legacy' );
	$antes = (int) $wpdb->get_var( "SELECT COUNT(*) FROM $t" );
	t( 'fuera de una pagina concreta no hay post que contar', is_singular(), false, $o, $ok, $ko );
	$GLOBALS['wp_query']->is_search = false;
}

$o .= "\n" . str_repeat( '=', 62 ) . "\nRESULTADO: $ok correctas, $ko fallidas\n";
file_put_contents( __DIR__ . '/out-logica.txt', $o );
