/**
 * Ejecuta las pruebas del JS de seguimiento en Chromium.
 * Uso: node tests/run-js.mjs
 */
import { chromium } from 'file:///C:/Users/Ideas/node_modules/playwright-core/index.mjs';
import { fileURLToPath } from 'url';

const paginaUrl = new URL( 'prueba-js.html', import.meta.url ).href;
const capturaEn = fileURLToPath( new URL( 'captura-js.png', import.meta.url ) );

const navegador = await chromium.launch( {
	executablePath: 'C:/Users/Ideas/AppData/Local/ms-playwright/chromium-1208/chrome-win64/chrome.exe'
} );
const pagina  = await navegador.newPage();
const errores = [];
pagina.on( 'pageerror', e => errores.push( String( e ) ) );
pagina.on( 'console', m => { if ( m.type() === 'error' ) errores.push( 'console: ' + m.text() ); } );

await pagina.goto( paginaUrl );
await pagina.waitForFunction( () => window.__resultado, { timeout: 10000 } );

const r = await pagina.evaluate( () => window.__resultado );
console.log( r.texto );
console.log( errores.length ? '\nERRORES DE JS:\n' + errores.join( '\n' ) : '\nSin errores de JavaScript.' );

await pagina.screenshot( { path: capturaEn, fullPage: true } );
await navegador.close();
process.exit( r.ko === 0 && errores.length === 0 ? 0 : 1 );
