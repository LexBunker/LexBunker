/**
 * Papers read before, waiting for an updated reader: what the screen shows
 * and says while they are read again.
 */
import { test, expect, scansRead, STEP_MS, OLDER_READER } from './site.mjs';

/** How long the case's papers may take to be read again, the scan among them in the browser. */
const OCR_WAIT_MS = 4 * 60 * 1000;
/** Milliseconds between two lines of progress said aloud (assets/speak.js). */
const PROGRESS_PAUSE_MS = 10000;

test( 'A paper read before that waits for an updated reader says it is being read again and that its words can be searched, in its row, its name and the line under the list; none says "not read", and the end is said as papers read again', async ( { page, site, roe } ) => {
	// What the page says aloud, written down from before anything is drawn.
	await page.addInitScript( () => {
		window.spoken = [];
		new MutationObserver( ( changes ) => {
			for ( const change of changes ) {
				for ( const node of change.addedNodes ) {
					if ( ( node.nodeType === 1 ? node : node.parentElement )?.closest( '[role="alert"], [role="status"]' ) && node.textContent ) {
						window.spoken.push( node.textContent );
					}
				}
			}
		} ).observe( document, { childList: true, subtree: true } );
	} );
	// Every request to read a paper again is kept from the site until the screen has been looked at with every paper still waiting.
	const held = [];
	let holding = true;
	await page.route( ( url ) => decodeURIComponent( url.href ).includes( '/lexbunker/v1/import/read' ), ( route ) => ( holding && route.request().method() === 'POST' ? held.push( route ) : route.continue() ) );
	// The case's scan is read in the browser by the page that first shows it. Opened again before that is over, the scan would be a paper not read yet, and not one read before that waits to be read again.
	await scansRead( page, OCR_WAIT_MS );
	const began = Date.now();
	await page.goto( `${ site.url }/?${ OLDER_READER }=${ roe.id }`, { waitUntil: 'domcontentloaded' } );
	await page.waitForSelector( '.lexbunker-row', { timeout: STEP_MS } );
	await page.selectOption( '.lexbunker-case', String( roe.id ) );
	await page.waitForFunction( () => [ ...document.querySelectorAll( '.lexbunker-flag' ) ].some( ( flag ) => flag.textContent === 'rereading' ), undefined, { timeout: STEP_MS } );
	await expect.poll( () => held.length, { timeout: STEP_MS } ).toBeGreaterThan( 0 );
	const waiting = await page.evaluate( () => {
		const rows = [ ...document.querySelectorAll( '.lexbunker-row:not(.is-mail)' ) ];
		const flags = rows.map( ( row ) => row.querySelector( '.lexbunker-flag' )?.textContent || '' );
		return {
			again: flags.filter( ( flag ) => flag === 'rereading' ).length > 0,
			unread: flags.filter( ( flag ) => flag === 'not read' ).length,
			name: rows.find( ( row ) => row.querySelector( '.lexbunker-flag' )?.textContent === 'rereading' )?.ariaLabel || '',
			line: document.querySelector( '.lexbunker-reading' ).textContent,
		};
	} );
	const hit = await page.evaluate( async ( id ) => ( await ( await fetch( `${ window.lexbunker.rest }/papers${ window.lexbunker.rest.includes( '?' ) ? '&' : '?' }case=${ id }&q=custody`, { headers: { 'X-WP-Nonce': window.lexbunker.nonce } } ) ).json() ).passages.length, roe.id );
	holding = false;
	await Promise.all( held.map( ( route ) => route.continue() ) );
	// While they wait: flagged as being read again, never as not read, and still found by a search.
	expect( waiting.again, 'a row is flagged "rereading"' ).toBe( true );
	expect( waiting.unread, 'rows flagged "not read"' ).toBe( 0 );
	expect( waiting.name ).toMatch( /, read, and being read again after an update; its words can be searched meanwhile$/ );
	expect( waiting.line ).toMatch( /^Rereading after an update/ );
	expect( hit, 'pages a search finds meanwhile' ).toBeGreaterThan( 0 );

	await page.waitForFunction( () => ! document.querySelector( '.lexbunker-reading' ).textContent && ! [ ...document.querySelectorAll( '.lexbunker-flag' ) ].some( ( flag ) => flag.textContent === 'rereading' ), undefined, { timeout: OCR_WAIT_MS } );
	const said = await page.evaluate( () => window.spoken );
	// Progress is said as it starts and then only every so often, not once a paper: the first line, and one more for each pause the reading outlasted.
	const progress = said.filter( ( one ) => /^Rereading after an update/.test( one ) ).length;
	const heard = `Said while the papers were read again: ${ said.join( ' | ' ) || 'nothing' }.`;
	expect( said.filter( ( one ) => one === 'The papers have been read again.' ), heard ).toHaveLength( 1 );
	expect( said, heard ).not.toContain( 'The folder has been read.' );
	expect( progress >= 1 && progress <= 1 + Math.ceil( ( Date.now() - began ) / PROGRESS_PAUSE_MS ), heard ).toBe( true );
} );
