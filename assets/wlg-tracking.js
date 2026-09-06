/**
 * WhatsApp Link Generator: atribucion de origen y envio de la conversion
 * a Google Analytics 4 y al Pixel de Meta.
 *
 * El redirect 302 del servidor corta la pagina, asi que el evento se dispara
 * en el clic (con transporte beacon) antes de que el navegador se vaya.
 */
( function () {
	'use strict';

	var cfg = window.WLG_CFG || {};
	var CLAVE = 'wlg_src';
	var VIGENCIA = 30 * 24 * 60 * 60 * 1000; // 30 dias

	// ─── Atribucion ────────────────────────────────────────────────────────────

	function leerParam( nombre ) {
		try {
			return new URLSearchParams( window.location.search ).get( nombre ) || '';
		} catch ( e ) {
			return '';
		}
	}

	function calcularFuente() {
		var utmSource = leerParam( 'utm_source' ).toLowerCase();
		var utmMedium = leerParam( 'utm_medium' ).toLowerCase();
		var pagado = /cpc|ppc|paid|ads|cpm|display/.test( utmMedium );

		if ( leerParam( 'gclid' ) || leerParam( 'gad_source' ) ) return 'ads-google';
		if ( leerParam( 'fbclid' ) && pagado ) return 'ads-meta';

		if ( utmSource ) {
			if ( /google/.test( utmSource ) ) return pagado ? 'ads-google' : 'organico';
			if ( /facebook|instagram|meta|fb|ig/.test( utmSource ) ) return pagado ? 'ads-meta' : 'social';
			if ( /email|mail|newsletter/.test( utmSource ) || utmMedium === 'email' ) return 'email';
			return pagado ? 'ads-meta' : 'referral';
		}

		var ref = document.referrer || '';
		if ( ! ref ) return 'directo';

		var host = '';
		try {
			host = new URL( ref ).hostname.toLowerCase();
		} catch ( e ) {
			return 'desconocido';
		}
		if ( host === window.location.hostname ) return '';           // navegacion interna: no cambia la fuente
		if ( /google\.|bing\.|duckduckgo|yahoo\./.test( host ) ) return 'organico';
		if ( /facebook|instagram|tiktok|linkedin|twitter|x\.com|pinterest/.test( host ) ) return 'social';
		return 'referral';
	}

	function fuenteGuardada() {
		try {
			var crudo = window.localStorage.getItem( CLAVE );
			if ( ! crudo ) return '';
			var dato = JSON.parse( crudo );
			if ( ! dato || ! dato.v || ! dato.t ) return '';
			if ( Date.now() - dato.t > VIGENCIA ) return '';
			return dato.v;
		} catch ( e ) {
			return '';
		}
	}

	function guardarFuente( valor ) {
		try {
			window.localStorage.setItem( CLAVE, JSON.stringify( { v: valor, t: Date.now() } ) );
		} catch ( e ) {
			/* modo privado o almacenamiento lleno: seguimos sin atribucion */
		}
	}

	/**
	 * El origen viaja en una cookie de primera parte, no pegado al enlace.
	 * Asi la URL que ve el visitante queda limpia y no se generan variantes
	 * de la misma direccion.
	 */
	function publicarCookie( valor ) {
		try {
			var seguro = window.location.protocol === 'https:' ? '; Secure' : '';
			document.cookie = CLAVE + '=' + encodeURIComponent( valor ) +
				'; path=/; max-age=' + ( VIGENCIA / 1000 ) + '; SameSite=Lax' + seguro;
		} catch ( e ) {
			/* sin cookies el servidor deduce el origen por el referer */
		}
	}

	function fuenteActual() {
		var nueva = calcularFuente();
		var previa = fuenteGuardada();
		var valor;

		// La primera fuente que trajo al visitante manda; solo la pisa una
		// visita nueva que llegue con origen propio.
		if ( nueva && nueva !== 'directo' ) {
			guardarFuente( nueva );
			valor = nueva;
		} else if ( previa ) {
			valor = previa;
		} else if ( nueva ) {
			guardarFuente( nueva );
			valor = nueva;
		} else {
			valor = 'desconocido';
		}

		publicarCookie( valor );
		return valor;
	}

	// ─── Enlaces ───────────────────────────────────────────────────────────────

	function esEnlaceWhatsApp( href ) {
		if ( ! href ) return false;
		return href.indexOf( '/wlg-go/' ) !== -1 ||
			href.indexOf( 'wlg_go=' ) !== -1 ||
			href.indexOf( 'wlg_click=' ) !== -1;
	}

	function preparar( enlace, fuente ) {
		if ( enlace.getAttribute( 'data-wlg-listo' ) === '1' ) return;
		enlace.setAttribute( 'data-wlg-listo', '1' );

		// Que Google no siga el enlace ni le pase autoridad a wa.me.
		var rel = ( enlace.getAttribute( 'rel' ) || '' ).split( /\s+/ ).filter( Boolean );
		[ 'nofollow', 'noopener' ].forEach( function ( r ) {
			if ( rel.indexOf( r ) === -1 ) rel.push( r );
		} );
		enlace.setAttribute( 'rel', rel.join( ' ' ) );

		// El href no se toca: el origen viaja en la cookie.
		enlace.addEventListener( 'click', function () {
			enviarEventos( enlace, fuente );
		} );
	}

	function enviarEventos( enlace, fuente ) {
		var etiqueta = ( cfg.titulo || document.title || '' ).toString();
		var datos = {
			metodo: 'whatsapp',
			fuente: fuente,
			pagina: etiqueta
		};

		if ( cfg.ga4 && typeof window.gtag === 'function' ) {
			window.gtag( 'event', cfg.eventoGa4 || 'generate_lead', {
				event_category: 'whatsapp',
				event_label: etiqueta,
				method: 'whatsapp',
				traffic_source: fuente,
				transport_type: 'beacon'
			} );
		}

		if ( cfg.pixel && typeof window.fbq === 'function' ) {
			window.fbq( 'track', cfg.eventoPixel || 'Contact', {
				content_name: etiqueta,
				content_category: 'whatsapp',
				source: fuente
			} );
		}

		if ( window.dataLayer && typeof window.dataLayer.push === 'function' ) {
			window.dataLayer.push( {
				event: 'wlg_whatsapp_click',
				wlg_pagina: etiqueta,
				wlg_fuente: fuente
			} );
		}

		if ( window.console && cfg.debug ) {
			window.console.log( '[WLG] clic registrado', datos, enlace.getAttribute( 'href' ) );
		}
	}

	function escanear() {
		var fuente = fuenteActual();
		var enlaces = document.querySelectorAll( 'a[href]' );
		for ( var i = 0; i < enlaces.length; i++ ) {
			if ( esEnlaceWhatsApp( enlaces[ i ].getAttribute( 'href' ) ) ) {
				preparar( enlaces[ i ], fuente );
			}
		}
	}

	function arrancar() {
		escanear();
		// Constructores como Elementor insertan contenido despues de cargar.
		if ( window.MutationObserver ) {
			var pendiente = null;
			new window.MutationObserver( function () {
				clearTimeout( pendiente );
				pendiente = setTimeout( escanear, 300 );
			} ).observe( document.body, { childList: true, subtree: true } );
		}
	}

	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', arrancar );
	} else {
		arrancar();
	}
} )();
