<?php
/**
 * Acceso centralizado a la configuracion del plugin.
 *
 * Las opciones whatsapp_number y whatsapp_message se conservan con su nombre
 * original para no perder la configuracion de instalaciones anteriores.
 * El resto vive en el array wlg_settings.
 */

if ( ! defined( 'ABSPATH' ) ) exit;

class WLG_Settings {

	const OPTION = 'wlg_settings';

	public static function defaults() {
		return array(
			'excluir_admins'   => 1,      // no contar clics de usuarios que editan el sitio
			'bloquear_bots'    => 1,      // no contar crawlers ni prefetch
			'rate_limit_min'   => 30,     // minutos que se ignora un reclic del mismo usuario
			'incluir_url'      => 1,      // adjuntar el enlace de la pagina al mensaje
			'incluir_sku'      => 1,      // adjuntar SKU en productos WooCommerce
			'incluir_precio'   => 0,      // adjuntar precio en productos WooCommerce
			'ga4'              => 1,      // disparar evento en Google Analytics 4
			'meta_pixel'       => 1,      // disparar evento en el Pixel de Meta
			'evento_ga4'       => 'generate_lead',
			'evento_pixel'     => 'Contact',
			'woo_auto'         => 0,      // insertar boton automatico en ficha de producto
			'woo_posicion'     => 'despues_carrito',
			'boton_texto'      => 'Cotizar por WhatsApp',
			'nueva_pestana'    => 1,      // abrir WhatsApp en otra pestana y no perder la visita
			'boton_color'      => '#25D366',
			'flotante'         => 0,      // boton flotante en todo el sitio
			'flotante_texto'   => 'Escríbenos',
		);
	}

	public static function all() {
		$saved = get_option( self::OPTION, array() );
		if ( ! is_array( $saved ) ) {
			$saved = array();
		}
		return array_merge( self::defaults(), $saved );
	}

	public static function get( $key, $fallback = null ) {
		$all = self::all();
		if ( array_key_exists( $key, $all ) ) {
			return $all[ $key ];
		}
		return $fallback;
	}

	public static function save( array $values ) {
		$clean    = array();
		$defaults = self::defaults();

		foreach ( $defaults as $key => $default ) {
			if ( ! array_key_exists( $key, $values ) ) {
				$clean[ $key ] = $default;
				continue;
			}
			if ( is_int( $default ) ) {
				$clean[ $key ] = (int) $values[ $key ];
			} else {
				$clean[ $key ] = sanitize_text_field( $values[ $key ] );
			}
		}

		$clean['rate_limit_min'] = max( 0, min( 1440, (int) $clean['rate_limit_min'] ) );

		if ( ! in_array( $clean['woo_posicion'], array( 'despues_carrito', 'despues_resumen', 'antes_carrito' ), true ) ) {
			$clean['woo_posicion'] = 'despues_carrito';
		}
		if ( ! preg_match( '/^#[0-9a-fA-F]{6}$/', $clean['boton_color'] ) ) {
			$clean['boton_color'] = '#25D366';
		}
		if ( $clean['boton_texto'] === '' ) {
			$clean['boton_texto'] = 'Cotizar por WhatsApp';
		}

		update_option( self::OPTION, $clean );
		return $clean;
	}

	/**
	 * Deja el numero como lo quiere wa.me: solo digitos, con codigo de pais.
	 * "+51 926 999 703" y "(51) 926-999-703" devuelven 51926999703.
	 */
	public static function normalize_number( $raw ) {
		$digits = preg_replace( '/\D+/', '', (string) $raw );
		if ( $digits === '' ) {
			return '';
		}
		// 00 51 ... es prefijo internacional escrito a la antigua.
		if ( strpos( $digits, '00' ) === 0 ) {
			$digits = substr( $digits, 2 );
		}
		return $digits;
	}

	/**
	 * Valida un numero ya normalizado. Devuelve '' si es correcto,
	 * o un mensaje explicando el problema.
	 */
	public static function validate_number( $digits ) {
		if ( $digits === '' ) {
			return 'Falta el numero de WhatsApp: los enlaces no funcionaran hasta que lo configures.';
		}
		if ( strlen( $digits ) < 8 ) {
			return 'El numero es demasiado corto para ser un numero de WhatsApp valido.';
		}
		if ( strlen( $digits ) > 15 ) {
			return 'El numero supera los 15 digitos que permite el estandar internacional.';
		}
		// Numero peruano de celular sin codigo de pais: 9 digitos que empiezan por 9.
		if ( strlen( $digits ) === 9 && $digits[0] === '9' ) {
			return 'Parece un celular peruano sin codigo de pais. Deberia empezar por 51 (ej. 51' . $digits . ').';
		}
		return '';
	}

	public static function number() {
		return self::normalize_number( get_option( 'whatsapp_number', '' ) );
	}

	public static function message() {
		return (string) get_option( 'whatsapp_message', 'Hola, deseo una cotizacion sobre: ' );
	}
}
