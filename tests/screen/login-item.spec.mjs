/**
 * "Start when this Mac starts" in the More menu (assets/login-item.js). The
 * test site is not PHP's built-in server on a Mac, so the item is absent
 * there; with a cookie, tests/screen/login-item.php shows the site as one,
 * with a LaunchAgents folder of the test's own and launchctl answered by it.
 */
import { test, expect, STEP_MS } from './site.mjs';

const MORE = '.lexbunker-more';
const ITEM = 'Start when this Mac starts';
const ASK = '.lexbunker-ask';
/** The cookie that makes the site a made-up Mac, and the window the dialog is judged in: the narrowest phone. */
const COOKIE = 'screen_login_item';
const NARROW = { width: 390, height: 844 };

/** The words of the More menu's items. */
const items = ( page ) => page.$$eval( '.lexbunker-menu [role="menuitem"]', ( nodes ) => nodes.map( ( node ) => node.textContent ) );
/** Opens the More menu and chooses the login item. */
const choose = async ( page ) => {
	await page.click( MORE );
	await page.click( `.lexbunker-menu [role="menuitem"]:text-matches("^${ ITEM }")` );
	await page.waitForSelector( `${ ASK }[open]`, { timeout: STEP_MS } );
};

test( 'The More menu offers "Start when this Mac starts" only where the site can start with the Mac, and the test site, which is not PHP\'s built-in server on a Mac, is not such a site', async ( { page, roe } ) => {
	void roe;
	const said = await page.evaluate( () => window.lexbunker.loginItem );
	const listed = await items( page );
	expect( { said, offered: listed.some( ( words ) => words.startsWith( ITEM ) ) } ).toEqual( { said: null, offered: false } );
} );

test( 'On a local php -S site on a Mac the item says whether the site starts with the Mac, and choosing it asks before writing, says what is written where and what it runs, keeps the keyboard on "Not now", and once chosen says On', async ( { page, site, roe }, testInfo ) => {
	await page.setViewportSize( NARROW );
	const mine = `t${ testInfo.workerIndex }${ testInfo.retry }${ Date.now() }`;
	await page.context().addCookies( [ { name: COOKIE, value: mine, url: site.url } ] );
	await roe.visit();
	const said = { before: ( await items( page ) ).find( ( words ) => words.startsWith( ITEM ) ) };

	await choose( page );
	const asked = await page.$eval( ASK, ( dialog ) => ( {
		title: dialog.querySelector( 'h2' ).textContent,
		about: [ ...dialog.querySelectorAll( 'p' ) ].map( ( paragraph ) => paragraph.textContent ).join( ' ' ),
		buttons: [ ...dialog.querySelectorAll( 'button' ) ].map( ( button ) => button.textContent ),
		focused: document.activeElement.textContent,
		// No line of it runs past its box, however long a path it names, and the box is inside the window.
		fits: [ ...dialog.querySelectorAll( 'p, h2' ) ].every( ( node ) => node.scrollWidth <= node.clientWidth ) && dialog.getBoundingClientRect().right <= window.innerWidth,
	} ) );
	said.title = asked.title;
	said.buttons = asked.buttons.join( ', ' );
	said.focused = asked.focused;
	said.fits = asked.fits;
	said.names = [
		`/screen-login-${ mine }/Library/LaunchAgents/org.lexbunker.site.8080.plist`,
		"/opt/example/Cellar/php/8.5.10/bin/php -c /opt/example/etc/php/8.5/php.ini -S localhost:8080 -t '/Users/you/Sites/Roe v. Roe case papers' /Users/you/Sites/router.php",
		`/screen-login-${ mine }/Library/Logs/LexBunker/site-8080.log`,
		'turn it off from this menu',
	].filter( ( words ) => ! asked.about.includes( words ) );
	if ( process.env.LOGIN_ITEM_PICTURE ) {
		await page.screenshot( { path: process.env.LOGIN_ITEM_PICTURE } );
	}

	await page.keyboard.press( 'Escape' );
	await page.waitForFunction( ( ask ) => ! document.querySelector( ask ).open, ASK );
	said.escaped = await page.evaluate( ( more ) => document.activeElement === document.querySelector( more ), MORE );
	said.afterEscape = ( await items( page ) ).find( ( words ) => words.startsWith( ITEM ) );

	await choose( page );
	await page.click( `${ ASK } button.is-primary` );
	await page.waitForFunction( ( item ) => [ ...document.querySelectorAll( '.lexbunker-menu [role="menuitem"]' ) ].some( ( node ) => node.textContent === `${ item }: On` ), ITEM, { timeout: STEP_MS } );
	said.after = `${ ITEM }: On`;

	expect( said ).toEqual( {
		before: `${ ITEM }: Off`,
		title: 'Start this site when this Mac starts?',
		buttons: 'Not now, Start it with the Mac',
		focused: 'Not now',
		fits: true,
		names: [],
		escaped: true,
		afterEscape: `${ ITEM }: Off`,
		after: `${ ITEM }: On`,
	} );
} );
