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

	// ─── Contexto de la visita ─────────────────────────────────────────────────
	// Pais (por zona horaria del dispositivo, sin IP), pagina de entrada,
	// campana y si el visitante es nuevo. Viaja en una cookie de primera parte
	// junto con la fuente. La entrada y la campana mandan la primera vez y
	// duran lo mismo que la fuente.

	var CLAVE_CTX = 'wlg_ctx';
	var CLAVE_VISTO = 'wlg_visto';

	function leerAlmacen( clave ) {
		try {
			var crudo = window.localStorage.getItem( clave );
			return crudo ? JSON.parse( crudo ) : null;
		} catch ( e ) {
			return null;
		}
	}

	function escribirAlmacen( clave, valor ) {
		try {
			window.localStorage.setItem( clave, JSON.stringify( valor ) );
		} catch ( e ) { /* sin almacenamiento: el contexto se arma en cada visita */ }
	}

	function zonaHoraria() {
		try {
			return ( Intl.DateTimeFormat().resolvedOptions().timeZone || '' ).slice( 0, 64 );
		} catch ( e ) {
			return '';
		}
	}

	function contextoActual() {
		var previo = leerAlmacen( CLAVE_CTX );
		if ( previo && previo.t && Date.now() - previo.t <= VIGENCIA && previo.e ) {
			return previo;
		}
		var visto = leerAlmacen( CLAVE_VISTO );
		var ctx = {
			t: Date.now(),
			e: ( window.location.pathname || '/' ).slice( 0, 190 ),
			c: leerParam( 'utm_campaign' ).slice( 0, 100 ),
			n: visto ? 0 : 1
		};
		escribirAlmacen( CLAVE_CTX, ctx );
		escribirAlmacen( CLAVE_VISTO, { t: Date.now() } );
		return ctx;
	}

	function publicarContexto() {
		var ctx = contextoActual();
		var cuerpo = {
			z: zonaHoraria(),
			l: ( navigator.language || '' ).slice( 0, 16 ),
			e: ctx.e,
			c: ctx.c,
			n: ctx.n
		};
		escribirCookie( CLAVE_CTX, JSON.stringify( cuerpo ), VIGENCIA / 1000 );
	}

	function escribirCookie( nombre, valor, segundos ) {
		try {
			var seguro = window.location.protocol === 'https:' ? '; Secure' : '';
			document.cookie = nombre + '=' + encodeURIComponent( valor ) +
				'; path=/; max-age=' + segundos + '; SameSite=Lax' + seguro;
		} catch ( e ) { /* sin cookies el servidor registra el clic sin este dato */ }
	}

	/** Etiqueta corta de que boton se pulso, para saber cual sobra y cual rinde. */
	function identificarBoton( enlace ) {
		var marca = enlace.getAttribute( 'data-wlg-boton' ) || '';
		if ( marca === 'flotante' ) return 'flotante';
		if ( ( enlace.className || '' ).toString().indexOf( 'wlg-woo' ) !== -1 || ( enlace.closest && enlace.closest( '.wlg-woo-boton' ) ) ) return 'woo';
		if ( marca === '1' ) return 'shortcode';
		if ( enlace.closest ) {
			if ( enlace.closest( 'header, [data-elementor-type="header"]' ) ) return 'cabecera';
			if ( enlace.closest( 'footer, [data-elementor-type="footer"]' ) ) return 'pie';
			var widget = enlace.closest( '.elementor-element[data-id]' );
			if ( widget ) return ( 'el-' + widget.getAttribute( 'data-id' ) ).slice( 0, 48 );
		}
		return 'enlace';
	}

	// ─── Enlaces ───────────────────────────────────────────────────────────────

	function esEnlaceWhatsApp( href ) {
		if ( ! href ) return false;
		return href.indexOf( '/wlg-go/' ) !== -1 ||
			href.indexOf( 'wlg_go=' ) !== -1 ||
			href.indexOf( 'wlg_click=' ) !== -1;
	}

	/** Que Google no siga el enlace ni le pase autoridad a wa.me. El href no se toca. */
	function marcarRel( enlace ) {
		if ( enlace.getAttribute( 'data-wlg-listo' ) === '1' ) return;
		enlace.setAttribute( 'data-wlg-listo', '1' );
		var rel = ( enlace.getAttribute( 'rel' ) || '' ).split( /\s+/ ).filter( Boolean );
		[ 'nofollow', 'noopener' ].forEach( function ( r ) {
			if ( rel.indexOf( r ) === -1 ) rel.push( r );
		} );
		enlace.setAttribute( 'rel', rel.join( ' ' ) );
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

	var fuente = 'desconocido';

	function marcarTodos() {
		var enlaces = document.querySelectorAll( 'a[href]' );
		for ( var i = 0; i < enlaces.length; i++ ) {
			if ( esEnlaceWhatsApp( enlaces[ i ].getAttribute( 'href' ) ) ) marcarRel( enlaces[ i ] );
		}
	}

	/**
	 * Un solo escuchador en el documento en vez de uno por enlace: cubre los
	 * botones que Elementor inserta despues (popups, carruseles) sin vigilar
	 * el DOM entero, que en paginas con animaciones re-escaneaba sin parar.
	 * Fase de captura: corre aunque otro script detenga la propagacion.
	 */
	function alClic( ev ) {
		var nodo = ev.target;
		var enlace = nodo && nodo.closest ? nodo.closest( 'a[href]' ) : null;
		if ( ! enlace || ! esEnlaceWhatsApp( enlace.getAttribute( 'href' ) ) ) return;
		marcarRel( enlace );
		// Cookie de 1 minuto: viaja en la peticion al endpoint, que corre
		// justo despues de este manejador.
		escribirCookie( 'wlg_btn', identificarBoton( enlace ), 60 );
		enviarEventos( enlace, fuente );
	}

	function arrancar() {
		fuente = fuenteActual();
		publicarContexto();
		marcarTodos();
		// Segunda pasada cuando termina de cargar todo, para lo que Elementor pinta tarde.
		window.addEventListener( 'load', marcarTodos );
	}

	document.addEventListener( 'click', alClic, true );

	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', arrancar );
	} else {
		arrancar();
	}
} )();
