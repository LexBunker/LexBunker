/**
 * "Turn off live updates" promises that the list's rows stay as they are
 * while something is read, and take what was read when the reading ends.
 */
import { test, expect, scansRead, STEP_MS, OLDER_READER, ONE_FILE_A_READ } from './site.mjs';

/** How long the case's papers may take to be read again, the scan among them in the browser. */
const OCR_WAIT_MS = 4 * 60 * 1000;
/** Milliseconds to let the screen draw after an answer of the reading, before the rows are looked at. */
const DRAW_MS = 300;
/** The key the screen keeps the choice under (LIVE_KEY in assets/explorer.js). */
const LIVE_KEY = 'lexbunker-live-reads';

test( 'With live updates off the rows, their flags and their places do not change while the folder is read again, one file an answer, and take what was read when it ends', async ( { page, site, roe } ) => {
	await page.addInitScript( ( key ) => localStorage.setItem( key, 'off' ), LIVE_KEY );
	await scansRead( page, OCR_WAIT_MS );
	await page.context().addCookies( [ { name: ONE_FILE_A_READ, value: '1', url: site.url } ] );
	const answers = [];
	page.on( 'response', ( response ) => {
		if ( decodeURIComponent( response.url() ).includes( '/lexbunker/v1/import/read' ) && 'POST' === response.request().method() ) {
			answers.push( response );
		}
	} );
	await page.goto( `${ site.url }/?${ OLDER_READER }=${ roe.id }`, { waitUntil: 'domcontentloaded' } );
	await page.waitForSelector( '.lexbunker-row', { timeout: STEP_MS } );
	await page.selectOption( '.lexbunker-case', String( roe.id ) );
	await page.waitForFunction( () => [ ...document.querySelectorAll( '.lexbunker-flag' ) ].some( ( flag ) => flag.textContent === 'rereading' ), undefined, { timeout: STEP_MS } );
	// The rows as the reader sees them: each one's words and where it stands.
	const rows = () => page.evaluate( () => [ ...document.querySelectorAll( '.lexbunker-row' ) ].map( ( row ) => `${ Math.round( row.getBoundingClientRect().top ) } ${ row.ariaLabel } ${ row.innerText.replace( /\s+/g, ' ' ) }` ) );
	const reading = () => page.evaluate( () => document.querySelector( '.lexbunker-reading' ).textContent );
	const before = await rows();
	const seen = [];
	let answered = 0;
	// Looked at after each answer the site gives, until the line under the list says nothing is being read.
	for ( const until = Date.now() + OCR_WAIT_MS; Date.now() < until && ( await reading() ); ) {
		if ( answers.length > answered ) {
			answered = answers.length;
			await page.waitForTimeout( DRAW_MS );
			if ( await reading() ) {
				seen.push( await rows() );
			}
		} else {
			await page.waitForTimeout( 50 );
		}
	}
	expect( answered, 'answers of the site while the folder was read' ).toBeGreaterThan( 1 );
	expect( seen.length, 'times the rows were looked at while a reading was under way' ).toBeGreaterThan( 0 );
	for ( const [ index, held ] of seen.entries() ) {
		expect( held, `rows after answer ${ index + 1 } of ${ answered }` ).toEqual( before );
	}
	// Once it ends the rows are what was read: no paper is flagged as read again.
	await page.waitForFunction( () => ! [ ...document.querySelectorAll( '.lexbunker-flag' ) ].some( ( flag ) => flag.textContent === 'rereading' ), undefined, { timeout: STEP_MS } );
	expect( await rows(), 'rows after the reading ended' ).not.toEqual( before );
} );
