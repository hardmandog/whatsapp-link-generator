<?php
/**
 * Registro del clic y redireccion a WhatsApp.
 *
 * Dos rutas de entrada:
 *   /wlg-go/{post_id}/   endpoint propio, excluido de buscadores y de cache
 *   ?wlg_click=1         formato antiguo, se mantiene para no romper los
 *                        botones ya pegados a mano en Elementor
 */

if ( ! defined( 'ABSPATH' ) ) exit;

class WLG_Tracker {

	const REWRITE_VERSION = '4.3.0';

	/** Fuentes de trafico aceptadas. Cualquier otra cosa se guarda como desconocido. */
	public static function fuentes_validas() {
		return array( 'organico', 'ads-google', 'ads-meta', 'social', 'referral', 'directo', 'email', 'desconocido' );
	}

	public static function init() {
		add_action( 'init', array( __CLASS__, 'add_rewrite_rules' ), 1 );
		add_action( 'init', array( __CLASS__, 'maybe_flush_rules' ), 20 );
		add_filter( 'query_vars', array( __CLASS__, 'register_query_var' ) );
		add_action( 'parse_request', array( __CLASS__, 'handle_endpoint' ) );
		add_action( 'template_redirect', array( __CLASS__, 'handle_legacy' ) );
		add_filter( 'robots_txt', array( __CLASS__, 'robots_txt' ), 10, 2 );
	}

	public static function add_rewrite_rules() {
		add_rewrite_rule( '^wlg-go/([0-9]+)/?$', 'index.php?wlg_go=$matches[1]', 'top' );
	}

	/** Regenera las reglas si el plugin se actualizo sin pasar por la activacion. */
	public static function maybe_flush_rules() {
		if ( get_option( 'wlg_rewrite_version' ) === self::REWRITE_VERSION ) {
			return;
		}
		flush_rewrite_rules( false );
		// Autocargada: se lee en cada visita y, sin autoload, costaba una
		// consulta a la base de datos por pagina en todo el sitio.
		update_option( 'wlg_rewrite_version', self::REWRITE_VERSION, true );
	}

	public static function register_query_var( $vars ) {
		$vars[] = 'wlg_go';
		return $vars;
	}

	/** URL rastreable de un post. */
	public static function link( $post_id, $extra = array() ) {
		$post_id = (int) $post_id;
		if ( $post_id <= 0 ) {
			return '';
		}
		if ( get_option( 'permalink_structure' ) ) {
			$url = home_url( '/wlg-go/' . $post_id . '/' );
		} else {
			$url = add_query_arg( 'wlg_go', $post_id, home_url( '/' ) );
		}
		if ( ! empty( $extra ) ) {
			$url = add_query_arg( $extra, $url );
		}
		return $url;
	}

	// ─── Entradas ──────────────────────────────────────────────────────────────

	public static function handle_endpoint( $wp ) {
		$post_id = 0;
		if ( isset( $wp->query_vars['wlg_go'] ) ) {
			$post_id = (int) $wp->query_vars['wlg_go'];
		} elseif ( isset( $_GET['wlg_go'] ) ) {
			// Respaldo por si las reglas de reescritura no estan activas.
			$post_id = (int) $_GET['wlg_go'];
		}
		if ( $post_id > 0 ) {
			self::process( $post_id );
		}
	}

	public static function handle_legacy() {
		if ( ! isset( $_GET['wlg_click'] ) ) {
			return;
		}
		// En un listado, una busqueda o un 404, el global $post apunta al primer
		// resultado del bucle. Usarlo atribuiria el clic a una pagina que el
		// visitante nunca vio, asi que solo vale en una vista de contenido unico.
		$post_id = is_singular() ? (int) get_queried_object_id() : 0;

		if ( ! $post_id && isset( $_SERVER['REQUEST_URI'] ) ) {
			$post_id = (int) url_to_postid( esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) );
		}

		self::process( $post_id );
	}

	// ─── Nucleo ────────────────────────────────────────────────────────────────

	private static function process( $post_id ) {
		self::no_cache_headers();

		$post = $post_id > 0 ? get_post( $post_id ) : null;

		// Sin esta comprobacion, cualquiera podria pedir /wlg-go/999999/ en
		// bucle y llenar la tabla con filas de paginas que no existen, o leer
		// en la redireccion el titulo de un borrador sin publicar.
		if ( ! self::post_publico( $post ) ) {
			$post    = null;
			$post_id = 0;
		}

		$title = ( $post && ! empty( $post->post_title ) ) ? $post->post_title : '';

		if ( self::debe_contar( $post_id ) ) {
			self::registrar( $post_id, $title );
			self::registrar_evento( $post_id );
		}

		$url = self::build_whatsapp_url( $post, $title );

		if ( $url === '' ) {
			// Sin numero configurado no hay a donde ir: devolvemos al visitante
			// a la pagina de origen en vez de dejarlo en una pantalla en blanco.
			$fallback = $post ? get_permalink( $post ) : home_url( '/' );
			wp_safe_redirect( $fallback, 302 );
			exit;
		}

		self::redirect_a_whatsapp( $url );
	}

	/**
	 * wp_redirect() borra las secuencias %0A como defensa contra inyeccion de
	 * cabeceras, y justo esas son los saltos de linea del mensaje. Emitimos la
	 * cabecera nosotros, pero solo tras comprobar que la URL es la que armamos:
	 * dominio fijo de WhatsApp y sin ningun salto de linea real.
	 */
	private static function redirect_a_whatsapp( $url ) {
		$segura = ( strpos( $url, 'https://wa.me/' ) === 0 ) && ! preg_match( '/[\r\n]/', $url );

		if ( $segura && ! headers_sent() ) {
			header( 'Location: ' . $url, true, 302 );
			exit;
		}

		// Cualquier caso raro vuelve al camino conservador de WordPress.
		wp_redirect( $url, 302 );
		exit;
	}

	/** Arma la URL de wa.me con el mensaje ya compuesto. */
	public static function build_whatsapp_url( $post, $title = '' ) {
		$numero = WLG_Settings::number();
		if ( $numero === '' ) {
			return '';
		}

		$mensaje = trim( WLG_Settings::message() );
		$partes  = array();

		if ( $title !== '' ) {
			$partes[] = $mensaje . ' *' . $title . '*';
		} else {
			$partes[] = $mensaje;
		}

		if ( $post ) {
			$extra = self::datos_producto( $post );
			if ( $extra !== '' ) {
				$partes[] = $extra;
			}
			if ( WLG_Settings::get( 'incluir_url' ) ) {
				$partes[] = get_permalink( $post );
			}
		}

		$texto = implode( "\n", array_filter( $partes ) );
		return 'https://wa.me/' . $numero . '?text=' . rawurlencode( $texto );
	}

	/** SKU y precio cuando el post es un producto de WooCommerce. */
	private static function datos_producto( $post ) {
		if ( ! function_exists( 'wc_get_product' ) || $post->post_type !== 'product' ) {
			return '';
		}
		$producto = wc_get_product( $post->ID );
		if ( ! $producto ) {
			return '';
		}
		$datos = array();
		if ( WLG_Settings::get( 'incluir_sku' ) && $producto->get_sku() ) {
			$datos[] = 'SKU: ' . $producto->get_sku();
		}
		if ( WLG_Settings::get( 'incluir_precio' ) && $producto->get_price() !== '' ) {
			$datos[] = 'Precio: ' . html_entity_decode( wp_strip_all_tags( wc_price( $producto->get_price() ) ) );
		}
		return implode( ' | ', $datos );
	}

	// ─── Filtros de calidad del dato ───────────────────────────────────────────

	/**
	 * Solo se cuentan y se nombran paginas realmente publicas. Un borrador
	 * solo pasa para quien tiene permiso de leerlo, para poder probar el boton
	 * antes de publicar.
	 */
	public static function post_publico( $post ) {
		if ( ! $post instanceof WP_Post ) {
			return false;
		}
		$tipo = get_post_type_object( $post->post_type );
		if ( ! $tipo || empty( $tipo->public ) ) {
			return false;
		}
		if ( $post->post_status === 'publish' ) {
			return true;
		}
		return is_user_logged_in() && current_user_can( 'read_post', $post->ID );
	}

	private static function debe_contar( $post_id ) {
		if ( $post_id <= 0 ) {
			return false;
		}
		// La comprobacion vive aqui, en el punto donde se decide escribir, para
		// que ninguna via de entrada pueda saltarsela.
		if ( ! self::post_publico( get_post( $post_id ) ) ) {
			return false;
		}
		if ( WLG_Settings::get( 'bloquear_bots' ) && self::es_bot() ) {
			return false;
		}
		if ( WLG_Settings::get( 'excluir_admins' ) && is_user_logged_in() && current_user_can( 'edit_posts' ) ) {
			return false;
		}
		if ( ! self::pasa_rate_limit( $post_id ) ) {
			return false;
		}
		return self::pasa_tope_servidor();
	}

	/**
	 * Tope por visitante que no depende de cookies: un script que no las
	 * guarda podia sumar clics sin limite y llenar la tabla de eventos.
	 * La IP solo se usa para derivar una clave con hash y sal, que vive
	 * una hora en un transient; no se guarda en ninguna tabla.
	 */
	private static function pasa_tope_servidor() {
		$tope = (int) apply_filters( 'wlg_tope_clics_hora', 20 );
		if ( $tope <= 0 ) {
			return true;
		}
		$ip = self::ip_visitante();
		if ( $ip === '' ) {
			return true;
		}
		$clave  = 'wlg_tope_' . substr( hash_hmac( 'sha256', $ip, wp_salt( 'nonce' ) ), 0, 20 );
		$usados = (int) get_transient( $clave );
		if ( $usados >= $tope ) {
			return false;
		}
		set_transient( $clave, $usados + 1, HOUR_IN_SECONDS );
		return true;
	}

	/** IP real tras Cloudflare; nunca X-Forwarded-For, que cualquiera puede inventar. */
	private static function ip_visitante() {
		foreach ( array( 'HTTP_CF_CONNECTING_IP', 'REMOTE_ADDR' ) as $k ) {
			if ( ! empty( $_SERVER[ $k ] ) ) {
				$ip = trim( (string) wp_unslash( $_SERVER[ $k ] ) );
				if ( filter_var( $ip, FILTER_VALIDATE_IP ) ) {
					return $ip;
				}
			}
		}
		return '';
	}

	/**
	 * Crawlers, prefetch de redes sociales y herramientas de monitoreo.
	 * Sin esto, cada rastreo de Googlebot o previsualizacion de WhatsApp
	 * se cuenta como un contacto real.
	 */
	public static function es_bot() {
		// Un HEAD no abre WhatsApp: lo mandan comprobadores de enlaces y previsualizadores.
		if ( isset( $_SERVER['REQUEST_METHOD'] ) && strtoupper( (string) $_SERVER['REQUEST_METHOD'] ) === 'HEAD' ) {
			return true;
		}
		$ua = isset( $_SERVER['HTTP_USER_AGENT'] ) ? strtolower( $_SERVER['HTTP_USER_AGENT'] ) : '';
		if ( $ua === '' ) {
			return true;
		}
		$patrones = array(
			'bot', 'crawler', 'spider', 'crawling', 'slurp', 'facebookexternalhit', 'facebot',
			'whatsapp', 'telegrambot', 'twitterbot', 'linkedinbot', 'pinterest', 'discordbot',
			'embedly', 'quora link preview', 'showyoubot', 'outbrain', 'vkshare', 'w3c_validator',
			'redditbot', 'applebot', 'flipboard', 'tumblr', 'bitlybot', 'skypeuripreview',
			'nuzzel', 'qwantify', 'chrome-lighthouse', 'headlesschrome', 'phantomjs', 'python-requests',
			'curl/', 'wget', 'gptbot', 'claudebot', 'perplexitybot', 'ccbot', 'ahrefs', 'semrush',
			'mj12bot', 'dotbot', 'petalbot', 'bytespider', 'dataforseo', 'uptimerobot', 'pingdom',
		);
		foreach ( $patrones as $p ) {
			if ( strpos( $ua, $p ) !== false ) {
				return true;
			}
		}
		// Prefetch del navegador: la peticion no la pidio una persona.
		if ( isset( $_SERVER['HTTP_PURPOSE'] ) && strtolower( $_SERVER['HTTP_PURPOSE'] ) === 'prefetch' ) {
			return true;
		}
		if ( isset( $_SERVER['HTTP_X_PURPOSE'] ) && strtolower( $_SERVER['HTTP_X_PURPOSE'] ) === 'preview' ) {
			return true;
		}
		if ( isset( $_SERVER['HTTP_SEC_PURPOSE'] ) && strpos( strtolower( $_SERVER['HTTP_SEC_PURPOSE'] ), 'prefetch' ) !== false ) {
			return true;
		}
		return false;
	}

	private static function pasa_rate_limit( $post_id ) {
		$minutos = (int) WLG_Settings::get( 'rate_limit_min' );
		if ( $minutos <= 0 ) {
			return true;
		}
		$cookie = 'wlg_clicked_' . $post_id;
		if ( isset( $_COOKIE[ $cookie ] ) ) {
			return false;
		}
		if ( ! headers_sent() ) {
			setcookie( $cookie, '1', array(
				'expires'  => time() + ( $minutos * 60 ),
				'path'     => COOKIEPATH,
				'domain'   => COOKIE_DOMAIN,
				'secure'   => is_ssl(),
				'httponly' => true,
				'samesite' => 'Lax',
			) );
		}
		return true;
	}

	// ─── Escritura ─────────────────────────────────────────────────────────────

	private static function registrar( $post_id, $title ) {
		global $wpdb;
		$table = WLG_Install::table();

		$fecha  = current_time( 'Y-m-d' );
		$fuente = self::detectar_fuente();
		$device = wp_is_mobile() ? 'movil' : 'escritorio';

		// INSERT atomico: el contador no se pierde con clics simultaneos.
		// page_title se refresca en cada clic, asi el historico sigue al post
		// aunque le cambies el titulo.
		$wpdb->query( $wpdb->prepare(
			"INSERT INTO $table (post_id, page_title, click_date, source, device, click_count)
			 VALUES (%d, %s, %s, %s, %s, 1)
			 ON DUPLICATE KEY UPDATE click_count = click_count + 1, page_title = VALUES(page_title)",
			$post_id,
			$title,
			$fecha,
			$fuente,
			$device
		) );
	}

	// ─── Evento detallado ──────────────────────────────────────────────────────

	/**
	 * Una fila por clic con el contexto que el contador diario no puede guardar.
	 * No se guarda IP ni ningun dato personal: el pais sale de la zona horaria
	 * del dispositivo. Si algo falla aqui, el clic ya fue contado arriba.
	 */
	private static function registrar_evento( $post_id ) {
		global $wpdb;
		WLG_Install::asegurar_eventos();

		$ctx = self::leer_contexto();
		$pais = self::detectar_pais( $ctx['z'], $ctx['l'] );

		$wpdb->insert(
			WLG_Install::table_eventos(),
			array(
				'creado'      => current_time( 'mysql' ),
				'post_id'     => (int) $post_id,
				'fuente'      => self::detectar_fuente(),
				'dispositivo' => wp_is_mobile() ? 'movil' : 'escritorio',
				'pais'        => $pais,
				'zona'        => $ctx['z'],
				'idioma'      => $ctx['l'],
				'entrada'     => $ctx['e'],
				'campana'     => $ctx['c'],
				'boton'       => self::leer_boton(),
				'nuevo'       => $ctx['n'],
			),
			array( '%s', '%d', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%d' )
		);
	}

	/** Lee y limpia la cookie wlg_ctx. Todo valor se recorta y se sanea. */
	public static function leer_contexto() {
		$vacio = array( 'z' => '', 'l' => '', 'e' => '', 'c' => '', 'n' => 2 );
		if ( empty( $_COOKIE['wlg_ctx'] ) ) {
			return $vacio;
		}
		$crudo = json_decode( wp_unslash( (string) $_COOKIE['wlg_ctx'] ), true );
		if ( ! is_array( $crudo ) ) {
			return $vacio;
		}

		$z = isset( $crudo['z'] ) ? (string) $crudo['z'] : '';
		$l = isset( $crudo['l'] ) ? (string) $crudo['l'] : '';
		$e = isset( $crudo['e'] ) ? (string) $crudo['e'] : '';
		$c = isset( $crudo['c'] ) ? (string) $crudo['c'] : '';

		// Solo caracteres de una zona horaria o idioma reales.
		$z = preg_match( '/^[A-Za-z0-9_\/+\-]{1,64}$/', $z ) ? $z : '';
		$l = preg_match( '/^[A-Za-z]{2,3}([-_][A-Za-z0-9]{2,8})?$/', $l ) ? $l : '';
		// La entrada es una ruta del propio sitio, nunca una URL completa.
		$e = ( $e !== '' && $e[0] === '/' ) ? substr( sanitize_text_field( $e ), 0, 191 ) : '';
		$c = substr( sanitize_text_field( $c ), 0, 100 );

		$n = 2;
		if ( isset( $crudo['n'] ) ) {
			$n = ( (int) $crudo['n'] === 1 ) ? 1 : ( ( (int) $crudo['n'] === 0 ) ? 0 : 2 );
		}

		return array( 'z' => $z, 'l' => $l, 'e' => $e, 'c' => $c, 'n' => $n );
	}

	/** Boton pulsado (cookie de 1 minuto que escribe el JS en el clic). */
	private static function leer_boton() {
		if ( empty( $_COOKIE['wlg_btn'] ) ) {
			return '';
		}
		$b = (string) wp_unslash( $_COOKIE['wlg_btn'] );
		return preg_match( '/^[A-Za-z0-9_\-]{1,48}$/', $b ) ? $b : '';
	}

	/**
	 * Pais por zona horaria (PHP trae la tabla zona a pais). Si la zona es
	 * generica o falta, se intenta con la region del idioma (es-PE). XX = no se sabe.
	 */
	public static function detectar_pais( $zona, $idioma = '' ) {
		if ( $zona !== '' ) {
			try {
				$tz  = new DateTimeZone( $zona );
				$loc = $tz->getLocation();
				if ( is_array( $loc ) && ! empty( $loc['country_code'] ) && $loc['country_code'] !== '??' ) {
					return strtoupper( $loc['country_code'] );
				}
			} catch ( Exception $e ) {
				// zona invalida: se prueba con el idioma
			}
		}
		if ( preg_match( '/^[A-Za-z]{2,3}[-_]([A-Za-z]{2})$/', $idioma, $m ) ) {
			return strtoupper( $m[1] );
		}
		return 'XX';
	}

	/**
	 * La fuente la calcula el JS en la primera visita y viaja en wlg_src.
	 * Si no llega, se deduce del referer del propio clic.
	 */
	public static function detectar_fuente() {
		// 1. Parametro en la URL. Ya no se genera, pero se sigue aceptando
		//    por los enlaces antiguos que puedan quedar guardados o compartidos.
		if ( isset( $_GET['wlg_src'] ) ) {
			$src = sanitize_key( wp_unslash( $_GET['wlg_src'] ) );
			if ( in_array( $src, self::fuentes_validas(), true ) ) {
				return $src;
			}
		}

		// 2. Cookie de primera parte que escribe el JS. Es la via normal:
		//    llega sola en la peticion y deja el enlace limpio.
		if ( isset( $_COOKIE['wlg_src'] ) ) {
			$src = sanitize_key( wp_unslash( $_COOKIE['wlg_src'] ) );
			if ( in_array( $src, self::fuentes_validas(), true ) ) {
				return $src;
			}
		}

		// 3. Ultimo recurso: deducirlo del referer del propio clic.
		$ref = isset( $_SERVER['HTTP_REFERER'] ) ? strtolower( $_SERVER['HTTP_REFERER'] ) : '';
		if ( $ref === '' ) {
			return 'desconocido';
		}
		$host_propio = strtolower( wp_parse_url( home_url(), PHP_URL_HOST ) );
		$host_ref    = strtolower( (string) wp_parse_url( $ref, PHP_URL_HOST ) );
		if ( $host_ref === '' || $host_ref === $host_propio ) {
			return 'directo';
		}
		if ( strpos( $host_ref, 'google.' ) !== false || strpos( $host_ref, 'bing.' ) !== false || strpos( $host_ref, 'duckduckgo' ) !== false ) {
			return 'organico';
		}
		if ( strpos( $host_ref, 'facebook' ) !== false || strpos( $host_ref, 'instagram' ) !== false || strpos( $host_ref, 'tiktok' ) !== false || strpos( $host_ref, 'linkedin' ) !== false ) {
			return 'social';
		}
		return 'referral';
	}

	// ─── Cache y buscadores ────────────────────────────────────────────────────

	/**
	 * Sin esto LiteSpeed o cualquier cache de pagina puede guardar el 302 y
	 * dejar de contar clics sin dar ningun error visible.
	 */
	public static function no_cache_headers() {
		if ( ! defined( 'DONOTCACHEPAGE' ) ) define( 'DONOTCACHEPAGE', true );
		if ( ! defined( 'DONOTCACHEOBJECT' ) ) define( 'DONOTCACHEOBJECT', true );
		if ( ! defined( 'DONOTCACHEDB' ) ) define( 'DONOTCACHEDB', true );
		if ( headers_sent() ) {
			return;
		}
		nocache_headers();
		header( 'X-LiteSpeed-Cache-Control: no-cache' );
		// El enlace no debe indexarse ni transmitir autoridad hacia wa.me.
		header( 'X-Robots-Tag: noindex, nofollow' );
	}

	public static function robots_txt( $output, $public ) {
		if ( ! $public ) {
			return $output;
		}
		$reglas = "\n# WhatsApp Link Generator: enlaces de salida, no indexar\n";
		$reglas .= "Disallow: /wlg-go/\n";
		$reglas .= "Disallow: /*?wlg_click=\n";
		$reglas .= "Disallow: /*?wlg_go=\n";
		return $output . $reglas;
	}
}
