/**
 * Connecting an agent: what the MCP endpoint answers, the dialog that makes
 * an agent's settings, and those settings used as the agent's app uses them.
 *
 * The site keeps one list of application passwords for its one user, so the
 * test of the dialog clears it as it begins; tests of one worker run one
 * after another.
 */
import { test, expect, STEP_MS, PASSWORDS_OFF, picture } from './site.mjs';
import { mcp, overStdio, online, TOOL_NAMES } from './agent.mjs';

const WINDOW = { width: 1000, height: 560 };
const dialog = '.lexbunker-connect';
/** The name the application password goes by, and the names earlier releases gave it (LEXBUNKER_AGENT_PASSWORD_NAMES in includes/connect.php). */
const PASSWORD_NAME = 'Agent (LexBunker)';
const PASSWORD_NAMES_BEFORE = [ 'Assistant (LexBunker)', 'Claude (LexBunker)' ];
/** Where everything behind and inside the dialog sits, to show that nothing moved. */
const behind = [ '.lexbunker-bar', '.lexbunker-browse', '.lexbunker-read' ];
const inside = [ dialog, `${ dialog } h2`, `${ dialog } .lexbunker-settings`, `${ dialog } .lexbunker-dialog-row .lexbunker-button` ];
const copyRow = [ `${ dialog } .lexbunker-dialog-row .lexbunker-button`, `${ dialog } .lexbunker-dialog-row .is-primary` ];
const places = ( page, selectors ) => page.evaluate( ( wanted ) => wanted.map( ( selector ) => {
	const { x, y, width, height } = document.querySelector( selector ).getBoundingClientRect();
	return [ selector, x, y, width, height ].join( ' ' );
} ).join( '; ' ), selectors );
const openConnect = async ( page ) => {
	await page.click( '.lexbunker-more' );
	await page.evaluate( () => [ ...document.querySelectorAll( '.lexbunker-menu button' ) ].find( ( b ) => b.textContent === 'Connect an agent…' ).click() );
	await page.waitForSelector( `${ dialog }[open]` );
};
/** The buttons of the dialog that can be seen. */
const buttons = ( page ) => page.$$eval( `${ dialog } button`, ( nodes ) => nodes.filter( ( b ) => b.offsetParent && getComputedStyle( b ).visibility === 'visible' ).map( ( b ) => b.textContent ).join( ', ' ) );
const settings = ( page ) => page.$eval( `${ dialog } .lexbunker-settings-box`, ( box ) => box.value );
const makeSettings = async ( page ) => {
	await page.click( `${ dialog } .lexbunker-settings .is-primary` );
	await page.waitForFunction( ( selector ) => document.querySelector( `${ selector } .lexbunker-settings-box` ).value, dialog, { timeout: STEP_MS } );
	return settings( page );
};
/** The names of the user's application passwords. */
const passwords = ( page ) => page.evaluate( async () => ( await ( await fetch( window.lexbunker.connect.passwords, { headers: { 'X-WP-Nonce': window.lexbunker.nonce } } ) ).json() ).map( ( one ) => one.name ).sort().join( ', ' ) );
/** What a server answered to `tools/list` and to a call of the case-status tool, judged: true, or the sentence that says what is wrong. */
const answersWell = ( listed, called ) => {
	const names = ( listed?.tools || [] ).map( ( tool ) => tool.name ).sort().join( ', ' );
	if ( names !== TOOL_NAMES.join( ', ' ) ) {
		return `tools/list gave ${ names || JSON.stringify( listed ).slice( 0, 200 ) }.`;
	}
	const writes = listed.tools.filter( ( tool ) => tool.annotations?.readOnlyHint !== true ).map( ( tool ) => tool.name );
	if ( writes.length ) {
		return `tools/list does not mark ${ writes.join( ', ' ) } read-only.`;
	}
	return ! called?.isError && JSON.stringify( called?.content || '' ).includes( 'Jane Q Roe' ) ? true : `tools/call gave ${ JSON.stringify( called ).slice( 0, 200 ) }`;
};
const asks = ( id ) => [
	[ 'tools/list', {} ],
	[ 'tools/call', { name: 'lexbunker-case-status', arguments: { case: String( id ) } } ],
];

test( 'The MCP endpoint lists the ten read-only tools and answers a call', async ( { page, roe } ) => {
	const [ hello, listed, called ] = await mcp( page, asks( roe.id ) );
	expect( hello.status, `initialize: ${ JSON.stringify( hello.body ).slice( 0, 160 ) }` ).toBe( 200 );
	expect( answersWell( listed.body.result, called.body.result ) ).toBe( true );
} );

test( `"Connect an agent…" makes the settings on one press, fits a ${ WINDOW.width }×${ WINDOW.height } window and moves nothing; "Copy" puts them on the clipboard and says so in room kept for it; an agent connects with them; and closing forgets them, so that making them again replaces the password, and any made under its earlier names, instead of adding one`, async ( { page, site, roe } ) => {
	await page.evaluate( () => fetch( window.lexbunker.connect.passwords, { method: 'DELETE', headers: { 'X-WP-Nonce': window.lexbunker.nonce } } ) );
	expect( await passwords( page ), "the user's application passwords as the test begins" ).toBe( '' );
	/** The settings the dialog showed. */
	let block = '';

	await test.step( 'the settings are made', async () => {
		const before = await places( page, behind );
		await openConnect( page );
		const opened = await places( page, inside );
		expect( await buttons( page ), 'the buttons before anything is pressed' ).toBe( 'Make the settings for your agent, Close, Copy' );
		expect( await page.$eval( `${ dialog } .lexbunker-dialog-row .is-primary`, ( button ) => button.disabled ), 'whether "Copy" waits for settings to copy' ).toBe( true );
		block = await makeSettings( page );
		await picture( page, 'connect' );
		expect( await page.evaluate( async () => ( await ( await fetch( window.lexbunker.connect.passwords, { headers: { 'X-WP-Nonce': window.lexbunker.nonce } } ) ).json() ).map( ( one ) => one.app_id === window.lexbunker.connect.app ) ), 'whether the password carries the mark that keeps it to the MCP server' ).toEqual( [ true ] );
		const now = await page.evaluate( ( selector ) => {
			const doc = document.scrollingElement;
			const box = document.querySelector( `${ selector } .lexbunker-settings-box` );
			const frame = document.querySelector( selector ).getBoundingClientRect();
			return {
				over: Math.max( 0, doc.scrollWidth - window.innerWidth, doc.scrollHeight - window.innerHeight ),
				within: frame.left >= 0 && frame.top >= 0 && frame.right <= window.innerWidth && frame.bottom <= window.innerHeight,
				cut: Math.max( 0, box.scrollWidth - box.clientWidth, box.scrollHeight - box.clientHeight ),
				words: document.querySelector( selector ).innerText,
			};
		}, dialog );
		expect( { over: now.over, within: now.within, cut: now.cut }, 'how the page, the dialog and the settings fit' ).toEqual( { over: 0, within: true, cut: 0 } );
		expect( await places( page, behind ), 'what is behind the dialog' ).toBe( before );
		expect( await places( page, inside ), 'what is inside the dialog' ).toBe( opened );
		for ( const says of [ /MCP settings file \(the mcpServers section\)/, /restart the agent/, /only this once/, /Making them again ends the ones made before\./ ] ) {
			expect( now.words ).toMatch( says );
		}
	} );

	await test.step( 'Copy', async () => {
		await page.context().grantPermissions( [ 'clipboard-read', 'clipboard-write' ], { origin: site.url } );
		await page.bringToFront();
		const row = await places( page, copyRow );
		await page.click( `${ dialog } .lexbunker-dialog-row .is-primary` );
		await expect( page.locator( `${ dialog } .lexbunker-said` ) ).toHaveText( 'Copied' );
		expect( await page.evaluate( () => navigator.clipboard.readText() ), 'the clipboard' ).toBe( block );
		expect( await places( page, copyRow ), 'the buttons beside "Copied"' ).toBe( row );
	} );

	// The block's own command, with its own environment, asked what the agent's app asks.
	await test.step( 'an agent connects', async () => {
		const servers = Object.entries( JSON.parse( block ).mcpServers );
		expect( servers.map( ( [ key ] ) => key ).join( ', ' ), 'the servers the settings name' ).toMatch( /^lexbunker-[a-z0-9-]+$/ );
		const entry = servers[ 0 ][ 1 ];
		// The password reaches the MCP server alone: asked who it is, WordPress refuses it.
		const { WP_API_URL: address, WP_API_USERNAME: user, WP_API_PASSWORD: password } = entry.env;
		const elsewhere = await fetch( address.replace( 'lexbunker/mcp', 'wp/v2/users/me' ), { headers: { Authorization: `Basic ${ Buffer.from( `${ user }:${ password }` ).toString( 'base64' ) }` } } );
		expect( { status: elsewhere.status, code: ( await elsewhere.json() ).code }, 'the settings\' password asked for wp/v2/users/me' ).toEqual( { status: 403, code: 'lexbunker_agent_only' } );
		const { answers, failed, said } = await overStdio( entry, asks( roe.id ) );
		// Offline, npx cannot fetch the bridge: that is this machine's gap, not the plugin's.
		if ( failed && ! ( await online() ) ) {
			test.info().annotations.push( { type: 'not run', description: 'This machine is offline, so npx could not fetch the bridge.' } );
			return;
		}
		expect( failed, `${ entry.command } ${ entry.args.join( ' ' ) }: ${ said.trim().split( '\n' ).slice( -3 ).join( ' ' ).slice( 0, 200 ) }` ).toBe( '' );
		const [ hello, listed, called ] = answers;
		// The server's own mark comes through the bridge, for a client that shows one.
		const icon = hello.result?.serverInfo?.icons?.[ 0 ] || {};
		expect( { src: String( icon.src ).startsWith( 'data:image/svg+xml;base64,' ), type: icon.mimeType }, `the server's icon in ${ JSON.stringify( hello ).slice( 0, 200 ) }` ).toEqual( { src: true, type: 'image/svg+xml' } );
		expect( answersWell( listed.result, called.result ) ).toBe( true );
	} );

	await test.step( 'made again', async () => {
		await page.evaluate( ( selector ) => [ ...document.querySelectorAll( `${ selector } button` ) ].find( ( b ) => b.textContent === 'Close' ).click(), dialog );
		await openConnect( page );
		expect( await settings( page ), 'the settings the dialog holds when opened again' ).toBe( '' );
		// Passwords made by earlier releases, under the names they used, are replaced too: an upgrade leaves one password, not three.
		// One at a time: WordPress keeps a user's passwords in one field that each request reads and writes whole, so passwords made together undo one another.
		await page.evaluate( async ( names ) => {
			for ( const name of names ) {
				await fetch( window.lexbunker.connect.passwords, { method: 'POST', headers: { 'X-WP-Nonce': window.lexbunker.nonce, 'Content-Type': 'application/json' }, body: JSON.stringify( { name } ) } );
			}
		}, PASSWORD_NAMES_BEFORE );
		expect( await passwords( page ), 'the passwords before the settings are made again' ).toBe( [ PASSWORD_NAME, ...PASSWORD_NAMES_BEFORE ].sort().join( ', ' ) );
		// Settings made before would stop working, so the press asks first (WCAG 3.3.6), with the keyboard on keeping them; Escape keeps them and makes nothing.
		const question = async () => {
			await page.waitForSelector( '.lexbunker-ask[open]', { timeout: STEP_MS } );
			return page.evaluate( () => {
				const ask = document.querySelector( '.lexbunker-ask' );
				return `${ ask.querySelector( 'h2' ).textContent } | ${ ask.querySelector( '#lexbunker-ask-about' ).innerText.replace( /\s+/g, ' ' ) } | ${ [ ...ask.querySelectorAll( 'button' ) ].map( ( b ) => b.textContent ).join( ', ' ) } | ${ document.activeElement.textContent }`;
			} );
		};
		await page.click( `${ dialog } .lexbunker-settings .is-primary` );
		expect( await question(), 'what pressing the button again asks' ).toBe( 'End the settings you made before? | An agent that uses the settings made here before stops reading this site’s cases until you paste the new settings into its app. Your cases are not changed. | Keep them, Make new settings | Keep them' );
		await picture( page, 'connect-ask' );
		await page.keyboard.press( 'Escape' );
		await page.waitForFunction( () => ! document.querySelector( '.lexbunker-ask' ).open );
		await page.waitForFunction( ( selector ) => document.activeElement === document.querySelector( `${ selector } .lexbunker-settings .is-primary` ) && ! document.activeElement.disabled, dialog, { timeout: STEP_MS } );
		expect( { open: await page.$eval( dialog, ( d ) => d.open ), settings: await settings( page ), passwords: await passwords( page ) }, 'after Escape on the question' ).toEqual( { open: true, settings: '', passwords: [ PASSWORD_NAME, ...PASSWORD_NAMES_BEFORE ].sort().join( ', ' ) } );
		await page.click( `${ dialog } .lexbunker-settings .is-primary` );
		await question();
		await page.evaluate( () => [ ...document.querySelectorAll( '.lexbunker-ask button' ) ].find( ( b ) => b.textContent === 'Make new settings' ).click() );
		await page.waitForFunction( ( selector ) => document.querySelector( `${ selector } .lexbunker-settings-box` ).value, dialog, { timeout: STEP_MS } );
		const second = await settings( page );
		await page.keyboard.press( 'Escape' );
		await page.waitForFunction( ( selector ) => ! document.querySelector( selector ).open, dialog );
		expect( second, 'the second settings' ).not.toBe( block );
		expect( await passwords( page ), 'the passwords after the settings are made again' ).toBe( PASSWORD_NAME );
	} );
} );

test( 'Where application passwords are turned off, the dialog says so in place of the button', async ( { page, site, signedIn } ) => {
	await page.goto( `${ site.url }/?${ PASSWORDS_OFF }`, { waitUntil: 'domcontentloaded' } );
	await page.waitForSelector( '.lexbunker-row', { timeout: STEP_MS } );
	await openConnect( page );
	const seen = await page.evaluate( ( selector ) => {
		const frame = document.querySelector( selector );
		const { top, bottom } = frame.getBoundingClientRect();
		return { words: frame.querySelector( '.lexbunker-settings' ).innerText, within: top >= 0 && bottom <= window.innerHeight };
	}, dialog );
	expect( await buttons( page ) ).toBe( 'Close' );
	expect( seen.within, 'the dialog is wholly in the window' ).toBe( true );
	expect( seen.words ).toMatch( /application password/ );
	expect( seen.words ).toMatch( /turned off/ );
} );
