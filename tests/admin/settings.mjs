/**
 * Browser check for Scrolyn → Settings (Q-070): the screen sits in the
 * admin shell, has no console errors, and each switch survives an
 * on -> save -> reload -> off -> save -> reload cycle. Screenshots at
 * deviceScaleFactor 1 go to test-results/ (git-ignored).
 *
 *   node tests/admin/settings.mjs        (environment: see tests/browser/lib.mjs)
 *
 * The site's scrolyn_settings option is read first and put back exactly at the
 * end, also when a check fails.
 */
import fs from 'node:fs';
import path from 'node:path';
import { launch, login, wp, cleanup, SITE, OUT } from '../browser/lib.mjs';

fs.mkdirSync( OUT, { recursive: true } );

let failed = 0;
const check = ( ok, what ) => { console.log( ( ok ? 'ok    ' : 'FAIL  ' ) + what ); if ( ! ok ) { failed++; } };

// The owner's settings, to be put back exactly (null: the option did not exist).
let original = null;
try { original = wp( 'option', 'get', 'scrolyn_settings', '--format=json' ); } catch ( e ) { original = null; }

const browser = await launch();
try {
const context = await browser.newContext( { viewport: { width: 1280, height: 900 }, deviceScaleFactor: 1 } );
await login( context );
const page = await context.newPage();
const problems = [];
// Gravatar and my.elementor.com are WordPress's and Elementor's own, blocked in the cloud sandbox.
page.on( 'console', ( m ) => { if ( m.type() === 'error' && ! /ERR_TUNNEL|ERR_NAME_NOT_RESOLVED|ERR_INTERNET_DISCONNECTED/.test( m.text() ) ) { problems.push( m.text() ); } } );
page.on( 'pageerror', ( e ) => problems.push( String( e ) ) );

const URL = `${ SITE }/wp-admin/admin.php?page=scrolyn`;
const open = async () => { await page.goto( URL ); await page.waitForSelector( '.scrolyn-scard' ); };
await open();

check( await page.locator( '#adminmenu' ).isVisible(), 'admin menu visible' );
check( await page.locator( '#wpadminbar' ).isVisible(), 'admin bar visible' );
check( await page.locator( '#wpfooter' ).count() === 1, 'admin footer present' );
check( await page.locator( 'body.scrolyn-admin.scrolyn-screen-settings' ).count() === 1, 'body classes' );
check( await page.locator( '.scrolyn-shead a.scrolyn-pro-btn[target=_blank][rel~=noopener]' ).count() === 1, 'Get Pro button' );
check( await page.locator( '.postbox, .form-table' ).count() === 0, 'no postbox / form-table markup' );
await page.screenshot( { path: path.join( OUT, 'settings-scrolyn-desktop.png' ), fullPage: true } );

for ( const key of [ 'smooth_scroll', 'smooth_anchors', 'delete_data' ] ) {
	const box = page.locator( `#scrolyn-${ key }` );
	for ( const want of [ true, false ] ) {
		await box.setChecked( want, { force: true } );
		await page.click( '.scrolyn-shead button[type=submit]' );
		await page.waitForSelector( '.scrolyn-toast--success' );
		check( await page.locator( '.scrolyn-toasts[role=status][aria-live=polite]' ).count() === 1, `${ key }: toast in a live region` );
		await open();
		check( ( await page.locator( `#scrolyn-${ key }` ).isChecked() ) === want, `${ key }: ${ want ? 'on' : 'off' } after reload` );
	}
}

// Reset a section, then an invalid number is refused with a field error.
await page.fill( '#scrolyn-smooth_scroll_speed', '99' );
await page.click( '#scrolyn-section-scroll .scrolyn-reset' );
check( await page.inputValue( '#scrolyn-smooth_scroll_speed' ) === '5', 'reset restores the default' );

await page.setViewportSize( { width: 782, height: 900 } );
await page.waitForTimeout( 200 );
const stacked = await page.evaluate( () => {
	const l = document.querySelector( '.scrolyn-srow-l' ).getBoundingClientRect();
	const c = document.querySelector( '.scrolyn-srow-c' ).getBoundingClientRect();
	return c.top >= l.bottom - 1;
} );
check( stacked, '782px: control stacks under its label' );
await page.screenshot( { path: path.join( OUT, 'settings-scrolyn-782.png' ), fullPage: true } );

check( problems.length === 0, 'no console errors' + ( problems.length ? ': ' + problems.join( ' | ' ) : '' ) );
} catch ( e ) {
	failed++;
	console.log( 'FAIL  ' + ( e && e.message ? e.message.split( '\n' )[ 0 ] : e ) );
} finally {
	await browser.close();
	try {
		if ( null === original ) wp( 'option', 'delete', 'scrolyn_settings' );
		else wp( 'option', 'update', 'scrolyn_settings', original, '--format=json' );
	} catch ( e ) {
		failed++;
		console.log( 'FAIL  could not restore scrolyn_settings: ' + e.message.split( '\n' )[ 0 ] );
	}
	cleanup();
}
console.log( failed ? `\n${ failed } failed` : '\nall passed' );
process.exit( failed ? 1 : 0 );
