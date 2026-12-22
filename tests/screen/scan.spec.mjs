/**
 * A scanned paper read in the browser: paper 9 of the made-up New York case,
 * which the site could not read when the folder was added.
 */
import { existsSync } from 'node:fs';
import { dirname, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';
import { test, expect, picture } from './site.mjs';

const vendor = resolve( dirname( fileURLToPath( import.meta.url ) ), '../../assets/vendor' );
/** How long the page may take to say it is reading, and to finish. */
const OCR_START_MS = 60 * 1000;
const OCR_WAIT_MS = 4 * 60 * 1000;

test( 'A scanned paper is read in the browser (OCR) with nothing asked of another site, and search finds its words', async ( { page, site, signedIn, addCase, visitCase } ) => {
	expect( existsSync( resolve( vendor, 'tesseract/worker.min.js' ) ), 'The OCR engine is in assets/vendor/ (npm run vendor puts it there)' ).toBe( true );
	// Every address the page and its workers ask for, from before the case is first shown.
	const asked = [];
	page.context().on( 'request', ( request ) => asked.push( request.url() ) );
	const id = await addCase( 'nyscef' );
	await visitCase( id );

	const line = page.locator( '.lexbunker-reading' );
	await expect( line, 'the line that says a scan is being read' ).toHaveText( /./, { timeout: OCR_START_MS } );
	const start = Date.now();
	const said = await line.textContent();
	const flag = await page.$eval( '.lexbunker-flag.is-unread', ( n ) => n.textContent ).catch( () => '' );
	await picture( page, 'ocr' );
	await page.waitForFunction( () => ! document.querySelector( '.lexbunker-reading' ).textContent && ! document.querySelector( '.lexbunker-flag.is-unread' ), undefined, { timeout: OCR_WAIT_MS } );
	test.info().annotations.push( { type: 'read in', description: `${ ( ( Date.now() - start ) / 1000 ).toFixed( 1 ) } s` } );
	expect( { said, flag }, 'while the scan was read' ).toEqual( { said: 'Reading scanned pages, 1 of 1', flag: 'reading' } );

	const record = await page.evaluate( async () => {
		const { rest, nonce } = window.lexbunker;
		const ask = async ( query ) => ( await fetch( `${ rest }/papers${ rest.includes( '?' ) ? '&' : '?' }case=${ document.querySelector( '.lexbunker-case' ).value }${ query }`, { headers: { 'X-WP-Nonce': nonce } } ) ).json();
		const papers = ( await ask( '' ) ).papers;
		const nine = papers.find( ( paper ) => paper.number === 9 );
		const found = await ask( '&q=' + encodeURIComponent( 'order of the court' ) );
		// Paper 5 has a text layer: the site must refuse to put OCR's words over it.
		const five = papers.find( ( paper ) => paper.number === 5 );
		const over = await fetch( `${ rest }/papers/${ five.id }/pages/1`, { method: 'POST', headers: { 'X-WP-Nonce': nonce, 'Content-Type': 'application/json' }, body: JSON.stringify( { words: 'quokka' } ) } );
		const kept = await ask( '&q=quokka' );
		return { unread: nine.unread, filed: nine.filed, cited: found.passages.map( ( hit ) => hit.cite ).includes( 'NYSCEF Doc. No. 9 at 1' ), over: over.status, kept: kept.passages.length };
	} );
	expect( { over: record.over, kept: record.kept }, 'words sent for a page that has its own text: how they were answered, and the pages they are now on' ).toEqual( { over: 409, kept: 0 } );
	expect( { unread: record.unread, filed: record.filed, cited: record.cited }, 'paper 9 after reading' ).toEqual( { unread: 0, filed: '2024-07-01', cited: true } );
	// The language data is asked for by the worker, so seeing it shows the workers' requests are in the list.
	expect( asked.some( ( url ) => url.includes( 'eng.traineddata' ) ), "the worker's requests were watched" ).toBe( true );
	expect( asked.filter( ( url ) => /^https?:/.test( url ) && new URL( url ).origin !== site.url ), 'asked of another site' ).toEqual( [] );
} );
