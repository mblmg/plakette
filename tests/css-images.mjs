// Browser part of the CSS background test: clicks „Ladezeit messen“ and compares the findings with what Chromium loads on a phone.
// Usage (from wordpress/): node ../plakette/tests/css-images.mjs <signed-in admin address of admin.php?page=plakette>
import { createRequire } from 'node:module';
import { execFileSync } from 'node:child_process';
const { chromium } = createRequire( import.meta.url )( process.env.PLAYWRIGHT || '/usr/local/lib/node_modules/playwright' );
const wp = ( s ) => execFileSync( 'wp', [ 'eval-file', '../plakette/tests/css-images.php', s ], { encoding: 'utf8' } ).trim();
const page = wp( 'setup' );
let result = '';
const loaded = new Set();
const browser = await chromium.launch();
try {
	const phone = await ( await browser.newContext( { viewport: { width: 390, height: 780 }, ignoreHTTPSErrors: true } ) ).newPage();
	phone.on( 'request', ( r ) => ( r.url().match( /plkcss-([a-z-]+)\.jpg/ ) || [] )[ 1 ] && loaded.add( r.url().match( /plkcss-([a-z-]+)\.jpg/ )[ 1 ] ) );
	await phone.goto( page );
	for ( let y = 0; y < 6000; y += 500 ) {
		await phone.evaluate( ( v ) => scrollTo( 0, v ), y );
		await phone.waitForTimeout( 60 );
	}
	const admin = await ( await browser.newContext( { viewport: { width: 1300, height: 1000 }, ignoreHTTPSErrors: true } ) ).newPage();
	admin.on( 'pageerror', ( e ) => console.log( 'JS-FEHLER', e.message ) );
	await admin.goto( process.argv[ 2 ] );
	await admin.waitForSelector( '#plakette-app .plk-panel' );
	await admin.evaluate( () => { location.hash = '#messungen'; } );
	const t = Date.now();
	await admin.locator( '[data-action=measure]' ).first().click();
	await admin.waitForFunction( () => /Messung abgeschlossen|nicht/.test( document.querySelector( '#plk-toast span' )?.textContent || '' ), null, { timeout: 120000 } );
	console.log( 'Meldung:', await admin.locator( '#plk-toast span' ).first().innerText(), `(${ Math.round( ( Date.now() - t ) / 1000 ) } s)` );
} finally {
	await browser.close();
	result = wp( 'result' );
}
const hits = result.match( /Befunde: (.*)/ )[ 1 ];
const want = [ ...loaded ].sort().join( ' ' );
console.log( `Chromium lädt: ${ want }\n${ result }` );
console.log( hits === want ? 'ok   Befunde = geladene Bilder' : 'FAIL Befunde weichen ab' );
process.exit( hits === want ? 0 : 1 );
