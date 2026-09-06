/**
 * Ejecuta las pruebas del JS de seguimiento en Chromium.
 * Uso: node tests/run-js.mjs
 */
import { chromium } from 'file:///C:/Users/Ideas/node_modules/playwright-core/index.mjs';
import { fileURLToPath } from 'url';
import { readFileSync } from 'fs';

const aqui       = fileURLToPath( new URL( '.', import.meta.url ) );
const capturaEn  = aqui + 'captura-js.png';
// Se sirve por http simulado: en file:// el navegador no permite cookies,
// y la atribucion ahora viaja justamente en una cookie.
const ORIGEN     = 'http://wlg-prueba.local/';

const navegador = await chromium.launch( {
	executablePath: 'C:/Users/Ideas/AppData/Local/ms-playwright/chromium-1208/chrome-win64/chrome.exe'
} );
const pagina  = await navegador.newPage();

await pagina.route( '**/*', ( ruta ) => {
	const url = ruta.request().url();
	if ( url === ORIGEN || url.endsWith( 'prueba-js.html' ) || url.startsWith( ORIGEN + '?' ) ) {
		return ruta.fulfill( { contentType: 'text/html; charset=utf-8', body: readFileSync( aqui + 'prueba-js.html', 'utf8' ) } );
	}
	if ( url.endsWith( 'wlg-tracking.js' ) ) {
		return ruta.fulfill( { contentType: 'application/javascript; charset=utf-8', body: readFileSync( aqui + 'wlg-tracking.js', 'utf8' ) } );
	}
	return ruta.continue();
} );
const errores = [];
pagina.on( 'pageerror', e => errores.push( String( e ) ) );
pagina.on( 'console', m => { if ( m.type() === 'error' ) errores.push( 'console: ' + m.text() ); } );

await pagina.goto( ORIGEN );
await pagina.waitForFunction( () => window.__resultado, { timeout: 10000 } );

const r = await pagina.evaluate( () => window.__resultado );
console.log( r.texto );
console.log( errores.length ? '\nERRORES DE JS:\n' + errores.join( '\n' ) : '\nSin errores de JavaScript.' );

await pagina.screenshot( { path: capturaEn, fullPage: true } );
await navegador.close();
process.exit( r.ko === 0 && errores.length === 0 ? 0 : 1 );
