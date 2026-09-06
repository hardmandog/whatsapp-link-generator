<?php
/**
 * Shortcodes, boton de WhatsApp, integracion con WooCommerce y carga del JS.
 */

if ( ! defined( 'ABSPATH' ) ) exit;

class WLG_Frontend {

	public static function init() {
		// Compatibilidad: sigue devolviendo solo la URL, como en la version 3.
		add_shortcode( 'enlace_whatsapp', array( __CLASS__, 'shortcode_url' ) );
		// Boton completo, listo para usar.
		add_shortcode( 'whatsapp_boton', array( __CLASS__, 'shortcode_boton' ) );

		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
		add_action( 'wp_footer', array( __CLASS__, 'boton_flotante' ) );
		add_action( 'init', array( __CLASS__, 'woo_hooks' ) );
	}

	/** ID del post actual, valido tambien fuera del loop. */
	private static function post_id_actual() {
		$id = get_the_ID();
		if ( ! $id ) {
			global $post;
			$id = ( isset( $post ) && ! empty( $post->ID ) ) ? $post->ID : 0;
		}
		if ( ! $id && is_singular() ) {
			$id = get_queried_object_id();
		}
		return (int) $id;
	}

	// ─── Shortcodes ────────────────────────────────────────────────────────────

	public static function shortcode_url( $atts = array() ) {
		$atts    = shortcode_atts( array( 'id' => 0 ), $atts, 'enlace_whatsapp' );
		$post_id = (int) $atts['id'] ? (int) $atts['id'] : self::post_id_actual();
		if ( ! $post_id ) {
			return '';
		}
		return esc_url( WLG_Tracker::link( $post_id ) );
	}

	public static function shortcode_boton( $atts = array() ) {
		$atts = shortcode_atts( array(
			'id'     => 0,
			'texto'  => WLG_Settings::get( 'boton_texto' ),
			'color'  => WLG_Settings::get( 'boton_color' ),
			'clase'  => '',
			'ancho'  => '',
			'nueva_pestana' => '',
		), $atts, 'whatsapp_boton' );

		$post_id = (int) $atts['id'] ? (int) $atts['id'] : self::post_id_actual();
		if ( ! $post_id ) {
			return '';
		}
		$pestana = null;
		if ( $atts['nueva_pestana'] !== '' ) {
			$pestana = in_array( strtolower( $atts['nueva_pestana'] ), array( 'si', 'yes', '1', 'true' ), true );
		}
		return self::render_boton( $post_id, $atts['texto'], $atts['color'], $atts['clase'], $atts['ancho'] === 'completo', $pestana );
	}

	public static function render_boton( $post_id, $texto, $color = '', $clase = '', $ancho_completo = false, $nueva_pestana = null ) {
		if ( $nueva_pestana === null ) {
			$nueva_pestana = (bool) WLG_Settings::get( 'nueva_pestana' );
		}
		$color = preg_match( '/^#[0-9a-fA-F]{6}$/', (string) $color ) ? $color : WLG_Settings::get( 'boton_color' );
		$url   = WLG_Tracker::link( $post_id );
		if ( $url === '' ) {
			return '';
		}

		$estilo = 'display:inline-flex;align-items:center;gap:8px;background:' . esc_attr( $color ) . ';'
			. 'color:#fff;padding:12px 22px;border-radius:6px;text-decoration:none;font-weight:600;'
			. 'line-height:1.2;border:0;transition:filter .15s ease';
		if ( $ancho_completo ) {
			$estilo .= ';width:100%;justify-content:center';
		}

		$svg = '<svg width="20" height="20" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true" focusable="false">'
			. '<path d="M17.472 14.382c-.297-.149-1.758-.867-2.03-.967-.273-.099-.471-.148-.67.15-.197.297-.767.966-.94 1.164-.174.199-.347.223-.644.075-.297-.149-1.255-.463-2.39-1.475-.883-.788-1.48-1.761-1.653-2.059-.173-.297-.018-.458.13-.606.134-.133.298-.347.446-.52.149-.174.198-.298.298-.497.099-.198.05-.371-.025-.52-.075-.149-.669-1.612-.916-2.207-.242-.579-.487-.5-.669-.51l-.57-.01c-.198 0-.52.074-.792.372-.272.297-1.04 1.016-1.04 2.479 0 1.462 1.065 2.875 1.213 3.074.149.198 2.096 3.2 5.077 4.487.709.306 1.262.489 1.694.625.712.227 1.36.195 1.871.118.571-.085 1.758-.719 2.006-1.413.248-.694.248-1.289.173-1.413-.074-.124-.272-.198-.57-.347m-5.421 7.403h-.004a9.87 9.87 0 01-5.031-1.378l-.361-.214-3.741.982.998-3.648-.235-.374a9.86 9.86 0 01-1.51-5.26c.001-5.45 4.436-9.884 9.888-9.884 2.64 0 5.122 1.03 6.988 2.898a9.825 9.825 0 012.893 6.994c-.003 5.45-4.437 9.884-9.885 9.884m8.413-18.297A11.815 11.815 0 0012.05 0C5.495 0 .16 5.335.157 11.892c0 2.096.547 4.142 1.588 5.945L.057 24l6.305-1.654a11.882 11.882 0 005.683 1.448h.005c6.554 0 11.89-5.335 11.893-11.893a11.821 11.821 0 00-3.48-8.413Z"/>'
			. '</svg>';

		$clases = trim( 'wlg-boton ' . sanitize_html_class( str_replace( ' ', '-', (string) $clase ) ) );

		return sprintf(
			'<a href="%s" class="%s" style="%s" rel="nofollow noopener"%s data-wlg-boton="1">%s<span>%s</span></a>',
			esc_url( $url ),
			esc_attr( $clases ),
			$estilo,
			$nueva_pestana ? ' target="_blank"' : '',
			$svg,
			esc_html( $texto )
		);
	}

	// ─── Assets ────────────────────────────────────────────────────────────────

	public static function enqueue() {
		if ( is_admin() ) {
			return;
		}
		wp_enqueue_script(
			'wlg-tracking',
			plugins_url( 'assets/wlg-tracking.js', WLG_PLUGIN_FILE ),
			array(),
			WLG_VERSION,
			true
		);
		wp_localize_script( 'wlg-tracking', 'WLG_CFG', array(
			'ga4'         => WLG_Settings::get( 'ga4' ) ? 1 : 0,
			'pixel'       => WLG_Settings::get( 'meta_pixel' ) ? 1 : 0,
			'eventoGa4'   => WLG_Settings::get( 'evento_ga4' ),
			'eventoPixel' => WLG_Settings::get( 'evento_pixel' ),
			'titulo'      => wp_strip_all_tags( (string) get_the_title( self::post_id_actual() ) ),
			'debug'       => defined( 'WP_DEBUG' ) && WP_DEBUG ? 1 : 0,
		) );
	}

	// ─── Boton flotante ────────────────────────────────────────────────────────

	public static function boton_flotante() {
		if ( ! WLG_Settings::get( 'flotante' ) || is_admin() ) {
			return;
		}
		$post_id = self::post_id_actual();
		if ( ! $post_id ) {
			$post_id = (int) get_option( 'page_on_front' );
		}
		if ( ! $post_id ) {
			return;
		}
		$url = WLG_Tracker::link( $post_id );
		if ( $url === '' ) {
			return;
		}
		$color = WLG_Settings::get( 'boton_color' );
		$texto = WLG_Settings::get( 'flotante_texto' );
		?>
		<a href="<?php echo esc_url( $url ); ?>" rel="nofollow noopener"<?php echo WLG_Settings::get( 'nueva_pestana' ) ? ' target="_blank"' : ''; ?> data-wlg-boton="flotante"
		   aria-label="<?php echo esc_attr( $texto ); ?>"
		   style="position:fixed;right:18px;bottom:18px;z-index:9999;display:inline-flex;align-items:center;gap:8px;background:<?php echo esc_attr( $color ); ?>;color:#fff;padding:13px 18px;border-radius:40px;text-decoration:none;font-weight:600;box-shadow:0 4px 14px rgba(0,0,0,.22)">
			<svg width="22" height="22" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true" focusable="false"><path d="M17.472 14.382c-.297-.149-1.758-.867-2.03-.967-.273-.099-.471-.148-.67.15-.197.297-.767.966-.94 1.164-.174.199-.347.223-.644.075-.297-.149-1.255-.463-2.39-1.475-.883-.788-1.48-1.761-1.653-2.059-.173-.297-.018-.458.13-.606.134-.133.298-.347.446-.52.149-.174.198-.298.298-.497.099-.198.05-.371-.025-.52-.075-.149-.669-1.612-.916-2.207-.242-.579-.487-.5-.669-.51l-.57-.01c-.198 0-.52.074-.792.372-.272.297-1.04 1.016-1.04 2.479 0 1.462 1.065 2.875 1.213 3.074.149.198 2.096 3.2 5.077 4.487.709.306 1.262.489 1.694.625.712.227 1.36.195 1.871.118.571-.085 1.758-.719 2.006-1.413.248-.694.248-1.289.173-1.413-.074-.124-.272-.198-.57-.347m-5.421 7.403h-.004a9.87 9.87 0 01-5.031-1.378l-.361-.214-3.741.982.998-3.648-.235-.374a9.86 9.86 0 01-1.51-5.26c.001-5.45 4.436-9.884 9.888-9.884 2.64 0 5.122 1.03 6.988 2.898a9.825 9.825 0 012.893 6.994c-.003 5.45-4.437 9.884-9.885 9.884m8.413-18.297A11.815 11.815 0 0012.05 0C5.495 0 .16 5.335.157 11.892c0 2.096.547 4.142 1.588 5.945L.057 24l6.305-1.654a11.882 11.882 0 005.683 1.448h.005c6.554 0 11.89-5.335 11.893-11.893a11.821 11.821 0 00-3.48-8.413Z"/></svg>
			<span><?php echo esc_html( $texto ); ?></span>
		</a>
		<?php
	}

	// ─── WooCommerce ───────────────────────────────────────────────────────────

	/** Evita pintar el boton dos veces en la misma ficha. */
	private static $woo_pintado = false;

	public static function woo_hooks() {
		if ( ! WLG_Settings::get( 'woo_auto' ) || ! class_exists( 'WooCommerce' ) ) {
			return;
		}
		$mapa = array(
			'antes_carrito'   => array( 'woocommerce_before_add_to_cart_button', 5 ),
			'despues_carrito' => array( 'woocommerce_after_add_to_cart_button', 20 ),
			'despues_resumen' => array( 'woocommerce_single_product_summary', 45 ),
		);
		$pos  = WLG_Settings::get( 'woo_posicion' );
		$hook = isset( $mapa[ $pos ] ) ? $mapa[ $pos ] : $mapa['despues_carrito'];
		add_action( $hook[0], array( __CLASS__, 'woo_boton' ), $hook[1] );

		// Los hooks del carrito solo existen si el producto es comprable. En un
		// producto agotado, sin precio o con la tienda en modo catalogo el boton
		// desapareceria justo donde mas hace falta, asi que dejamos un respaldo
		// al final del resumen, que se pinta solo si no se pinto antes.
		if ( $pos !== 'despues_resumen' ) {
			add_action( 'woocommerce_single_product_summary', array( __CLASS__, 'woo_boton_respaldo' ), 55 );
		}
	}

	public static function woo_boton_respaldo() {
		if ( self::$woo_pintado ) {
			return;
		}
		self::woo_boton();
	}

	public static function woo_boton() {
		if ( self::$woo_pintado ) {
			return;
		}
		global $product;
		$post_id = 0;
		if ( $product && method_exists( $product, 'get_id' ) ) {
			$post_id = (int) $product->get_id();
		}
		if ( ! $post_id ) {
			$post_id = self::post_id_actual();
		}
		if ( ! $post_id ) {
			return;
		}
		self::$woo_pintado = true;
		echo '<div class="wlg-woo-boton" style="margin:14px 0">'
			. self::render_boton( $post_id, WLG_Settings::get( 'boton_texto' ), WLG_Settings::get( 'boton_color' ), 'wlg-woo', true )
			. '</div>';
	}
}
