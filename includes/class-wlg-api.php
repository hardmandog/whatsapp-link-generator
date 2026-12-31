<?php
/**
 * API REST de solo lectura para consultar los clics desde fuera del panel
 * (Claude, scripts, reportes). Solo administradores.
 *
 *   GET /wp-json/wlg/v1/eventos   clics con detalle (pais, entrada, campana, boton)
 *   GET /wp-json/wlg/v1/clicks    contador diario historico (sin pais)
 *
 * Parametros comunes: desde, hasta (YYYY-MM-DD, por defecto ultimos 30 dias),
 * post_id, grupo, limite. Solo /eventos acepta ademas pais, fuente, entrada, boton.
 */

if ( ! defined( 'ABSPATH' ) ) exit;

class WLG_API {

	const NS = 'wlg/v1';

	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'rutas' ) );
	}

	/** Agrupaciones permitidas: nombre publico => expresion SQL fija (nunca viene del usuario). */
	private static function grupos_eventos() {
		return array(
			'pais'        => 'pais',
			'fuente'      => 'fuente',
			'entrada'     => 'entrada',
			'campana'     => 'campana',
			'boton'       => 'boton',
			'dispositivo' => 'dispositivo',
			'post_id'     => 'post_id',
			'nuevo'       => 'nuevo',
			'dia'         => 'DATE(creado)',
			'hora'        => 'HOUR(creado)',
		);
	}

	private static function grupos_clicks() {
		return array(
			'post_id'     => 'post_id',
			'fuente'      => 'source',
			'dispositivo' => 'device',
			'dia'         => 'click_date',
		);
	}

	public static function rutas() {
		$comunes = array(
			'desde'   => array( 'sanitize_callback' => array( __CLASS__, 'limpiar_fecha' ) ),
			'hasta'   => array( 'sanitize_callback' => array( __CLASS__, 'limpiar_fecha' ) ),
			'post_id' => array( 'sanitize_callback' => function ( $v ) { return (int) $v; } ),
			'limite'  => array( 'sanitize_callback' => function ( $v ) { return max( 1, min( 500, (int) $v ) ); } ),
			'grupo'   => array( 'sanitize_callback' => function ( $v ) { return sanitize_key( (string) $v ); } ),
		);
		$texto = function ( $v ) { return sanitize_text_field( (string) $v ); };

		register_rest_route( self::NS, '/eventos', array(
			'methods'             => 'GET',
			'callback'            => array( __CLASS__, 'eventos' ),
			'permission_callback' => array( __CLASS__, 'permiso' ),
			'args'                => $comunes + array(
				'pais'    => array( 'sanitize_callback' => function ( $v ) { return strtoupper( substr( sanitize_key( (string) $v ), 0, 2 ) ); } ),
				'fuente'  => array( 'sanitize_callback' => $texto ),
				'entrada' => array( 'sanitize_callback' => $texto ),
				'boton'   => array( 'sanitize_callback' => $texto ),
			),
		) );

		register_rest_route( self::NS, '/clicks', array(
			'methods'             => 'GET',
			'callback'            => array( __CLASS__, 'clicks' ),
			'permission_callback' => array( __CLASS__, 'permiso' ),
			'args'                => $comunes,
		) );
	}

	public static function permiso() {
		return current_user_can( 'manage_options' );
	}

	public static function limpiar_fecha( $v ) {
		$v = sanitize_text_field( (string) $v );
		return preg_match( '/^\d{4}-\d{2}-\d{2}$/', $v ) ? $v : '';
	}

	/** Rango por defecto: los ultimos 30 dias, hora local del sitio. */
	private static function rango( WP_REST_Request $req ) {
		$hasta = $req->get_param( 'hasta' ) ?: current_time( 'Y-m-d' );
		$desde = $req->get_param( 'desde' ) ?: gmdate( 'Y-m-d', strtotime( $hasta . ' -29 days' ) );
		return array( $desde, $hasta );
	}

	private static function titulo( $post_id ) {
		$post_id = (int) $post_id;
		return $post_id > 0 ? wp_strip_all_tags( (string) get_the_title( $post_id ) ) : '';
	}

	public static function eventos( WP_REST_Request $req ) {
		global $wpdb;
		$tabla = WLG_Install::table_eventos();
		list( $desde, $hasta ) = self::rango( $req );

		$grupos = self::grupos_eventos();
		$grupo  = $req->get_param( 'grupo' ) ?: 'pais';
		if ( ! isset( $grupos[ $grupo ] ) ) {
			return new WP_Error( 'wlg_grupo', 'Grupo no valido. Usa: ' . implode( ', ', array_keys( $grupos ) ), array( 'status' => 400 ) );
		}
		$expr   = $grupos[ $grupo ];
		$limite = (int) ( $req->get_param( 'limite' ) ?: 100 );

		$donde = array( 'creado >= %s', 'creado < %s' );
		$args  = array( $desde . ' 00:00:00', gmdate( 'Y-m-d', strtotime( $hasta . ' +1 day' ) ) . ' 00:00:00' );
		if ( $req->get_param( 'post_id' ) ) {
			$donde[] = 'post_id = %d';
			$args[]  = (int) $req->get_param( 'post_id' );
		}
		foreach ( array( 'pais', 'fuente', 'entrada', 'boton' ) as $campo ) {
			$valor = $req->get_param( $campo );
			if ( $valor !== null && $valor !== '' ) {
				$donde[] = "$campo = %s";
				$args[]  = $valor;
			}
		}

		$orden = in_array( $grupo, array( 'dia', 'hora' ), true ) ? 'clave ASC' : 'clics DESC';
		$sql   = "SELECT $expr AS clave, COUNT(*) AS clics FROM $tabla WHERE " . implode( ' AND ', $donde )
			. " GROUP BY clave ORDER BY $orden LIMIT %d";
		$args[] = $limite;

		$filas = $wpdb->get_results( $wpdb->prepare( $sql, $args ), ARRAY_A );
		$total = 0;
		foreach ( (array) $filas as &$f ) {
			$f['clics'] = (int) $f['clics'];
			$total     += $f['clics'];
			if ( $grupo === 'post_id' ) {
				$f['titulo'] = self::titulo( $f['clave'] );
			}
		}
		unset( $f );

		return rest_ensure_response( array(
			'fuente_datos' => 'eventos (con pais, entrada, campana y boton; solo desde que se instalo la v4.2)',
			'desde'        => $desde,
			'hasta'        => $hasta,
			'grupo'        => $grupo,
			'total'        => $total,
			'filas'        => $filas ?: array(),
		) );
	}

	public static function clicks( WP_REST_Request $req ) {
		global $wpdb;
		$tabla = WLG_Install::table();
		list( $desde, $hasta ) = self::rango( $req );

		$grupos = self::grupos_clicks();
		$grupo  = $req->get_param( 'grupo' ) ?: 'post_id';
		if ( ! isset( $grupos[ $grupo ] ) ) {
			return new WP_Error( 'wlg_grupo', 'Grupo no valido. Usa: ' . implode( ', ', array_keys( $grupos ) ), array( 'status' => 400 ) );
		}
		$expr   = $grupos[ $grupo ];
		$limite = (int) ( $req->get_param( 'limite' ) ?: 100 );

		$donde = array( 'click_date >= %s', 'click_date <= %s' );
		$args  = array( $desde, $hasta );
		if ( $req->get_param( 'post_id' ) ) {
			$donde[] = 'post_id = %d';
			$args[]  = (int) $req->get_param( 'post_id' );
		}

		$orden = $grupo === 'dia' ? 'clave ASC' : 'clics DESC';
		$sql   = "SELECT $expr AS clave, SUM(click_count) AS clics FROM $tabla WHERE " . implode( ' AND ', $donde )
			. " GROUP BY clave ORDER BY $orden LIMIT %d";
		$args[] = $limite;

		$filas = $wpdb->get_results( $wpdb->prepare( $sql, $args ), ARRAY_A );
		$total = 0;
		foreach ( (array) $filas as &$f ) {
			$f['clics'] = (int) $f['clics'];
			$total     += $f['clics'];
			if ( $grupo === 'post_id' ) {
				$f['titulo'] = self::titulo( $f['clave'] );
			}
		}
		unset( $f );

		return rest_ensure_response( array(
			'fuente_datos' => 'contador diario (historico completo, sin pais)',
			'desde'        => $desde,
			'hasta'        => $hasta,
			'grupo'        => $grupo,
			'total'        => $total,
			'filas'        => $filas ?: array(),
		) );
	}
}
