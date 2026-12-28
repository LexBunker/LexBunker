/**
 * What the screen asks of the site, counted, and how the site serves a PDF.
 */
import { test, expect, scansRead, STEP_MS } from './site.mjs';

/** How long the scan in the made-up case may take to be read in the browser, after which the page asks for nothing by itself. */
const OCR_WAIT_MS = 4 * 60 * 1000;

test( 'A search is one request, and clearing it asks for nothing', async ( { page, site, roe, quiet } ) => {
	// What the site answered, without what the screen asks of its own accord every few seconds: what an agent has read (assets/reads.js).
	const answered = [];
	const ownAsk = ( url ) => /[/=]lexbunker\/v1\/reads(?:[?&]|$)/.test( decodeURIComponent( url ) );
	page.on( 'response', ( response ) => response.url().startsWith( site.url ) && ! ownAsk( response.url() ) && answered.push( decodeURIComponent( response.url().slice( site.url.length ) ) ) );
	const type = ( words ) => page.$eval( '.lexbunker-search', ( input, value ) => {
		input.value = value;
		input.dispatchEvent( new Event( 'input' ) );
	}, words );
	// The case's scan is read in the browser as the page opens, and what was read is sent to the site: counting begins once that is over,
	// including a reading that waits its turn and asks the site what is unread when the turn comes.
	await scansRead( page, OCR_WAIT_MS );
	await quiet();

	const from = answered.length;
	await type( 'temporary custody' );
	await page.waitForSelector( '.lexbunker-hit', { timeout: STEP_MS } );
	await quiet();
	const made = answered.slice( from );
	expect( made, 'what the search asked for' ).toHaveLength( 1 );
	expect( made[ 0 ] ).toMatch( /[?&]q=temporary custody/ );

	const cleared = answered.length;
	await type( '' );
	await page.waitForFunction( () => ! document.querySelector( '.lexbunker-hit' ) && document.querySelectorAll( '.lexbunker-row' ).length === 11, undefined, { timeout: STEP_MS } );
	await quiet();
	expect( answered.slice( cleared ), 'what clearing the search asked for' ).toEqual( [] );
} );

test( 'A PDF is served in the byte ranges a viewer asks for: 206 with those bytes, and 416 for bytes the file does not hold', async ( { page, roe } ) => {
	await page.click( '.lexbunker-row:nth-child(3)' );
	await page.waitForFunction( () => document.querySelector( '.lexbunker-viewer' ).src.includes( '/file/' ), undefined, { timeout: STEP_MS } );
	const file = await page.$eval( '.lexbunker-viewer', ( frame ) => frame.src.split( '#' )[ 0 ] );
	const got = await page.evaluate( async ( url ) => {
		const ask = async ( range ) => {
			const response = await fetch( url, { cache: 'no-store', headers: range ? { Range: range } : {} } );
			return { status: response.status, range: response.headers.get( 'content-range' ), accepts: response.headers.get( 'accept-ranges' ), kept: response.headers.get( 'cache-control' ), tag: response.headers.get( 'etag' ), bytes: [ ...new Uint8Array( await response.arrayBuffer() ) ].join( ' ' ) };
		};
		const whole = await ask( '' );
		const all = whole.bytes.split( ' ' );
		const size = all.length;
		const unchanged = await fetch( url, { cache: 'no-store', headers: { 'If-None-Match': whole.tag } } );
		return { whole, size, all, middle: await ask( 'bytes=10-29' ), tail: await ask( 'bytes=-7' ), rest: await ask( `bytes=${ size - 5 }-` ), past: await ask( `bytes=${ size }-` ), unchanged: unchanged.status };
	}, file );
	const { whole, size, all } = got;
	// The whole file: served as bytes that can be asked for in part, kept by this browser alone, and not sent again to one that has it.
	expect( { status: whole.status, accepts: whole.accepts, kept: /private/.test( whole.kept || '' ), tagged: !! whole.tag, unchanged: got.unchanged } ).toEqual( { status: 200, accepts: 'bytes', kept: true, tagged: true, unchanged: 304 } );
	for ( const [ asked, part, first, last ] of [
		[ 'bytes=10-29', got.middle, 10, 29 ],
		[ 'bytes=-7', got.tail, size - 7, size - 1 ],
		[ `bytes=${ size - 5 }-`, got.rest, size - 5, size - 1 ],
	] ) {
		expect( { status: part.status, range: part.range }, asked ).toEqual( { status: 206, range: `bytes ${ first }-${ last }/${ size }` } );
		expect( part.bytes, `the bytes of ${ asked }` ).toBe( all.slice( first, last + 1 ).join( ' ' ) );
	}
	expect( { status: got.past.status, range: got.past.range }, 'bytes past the end' ).toEqual( { status: 416, range: `bytes */${ size }` } );
} );

test( 'Choosing a paper asks the site for its PDF and nothing else, and choosing it a second time transfers nothing: the browser shows the copy it kept', async ( { page, site, roe, quiet } ) => {
	// What the site answered, as Chrome itself reports it, with whether the browser had the answer already. The screen's own ask for what an agent has read is not counted.
	const chrome = await page.context().newCDPSession( page );
	await chrome.send( 'Network.enable' );
	const answered = [];
	const kept = new Set();
	chrome.on( 'Network.requestServedFromCache', ( event ) => kept.add( event.requestId ) );
	chrome.on( 'Network.responseReceived', ( { requestId, response } ) => {
		const path = decodeURIComponent( response.url.split( '#' )[ 0 ] );
		if ( path.startsWith( site.url ) && ! /[/=]lexbunker\/v1\/reads(?:[?&]|$)/.test( path ) ) {
			answered.push( { id: requestId, path: path.slice( site.url.length ), status: response.status, disk: response.fromDiskCache } );
		}
	} );
	const choose = async ( number ) => {
		await page.click( `.lexbunker-row:nth-child(${ number })` );
		await page.waitForFunction( ( wanted ) => document.querySelector( '.lexbunker-opened' ).textContent.includes( `NYSCEF Doc. No. ${ wanted } ·` ), number, { timeout: STEP_MS } );
		await quiet();
	};
	/** Where the reader's PDF comes from, without the site's address or the page it is opened at. */
	const readerFile = async () => decodeURIComponent( ( await page.$eval( '.lexbunker-viewer', ( frame ) => frame.src.split( '#' )[ 0 ] ) ).slice( site.url.length ) );
	/** Waits for the site's answer for a file, which the viewer asks for only once its frame has the new address: a page quiet before that ask begins is not done. */
	const answeredFor = async ( path, since ) => {
		for ( const until = Date.now() + STEP_MS; ! answered.slice( since ).some( ( answer ) => answer.path === path ) && Date.now() < until; ) {
			await page.waitForTimeout( 100 );
		}
		await quiet();
	};
	// The case's scan is read in the browser as the page opens, and what was read is sent to the site: counting begins once that is over.
	// A reading that waits its turn behind another case's asks the site what is unread when the turn comes, however long after: that too must be over.
	await scansRead( page, OCR_WAIT_MS );
	await quiet();

	let from = answered.length;
	await choose( 3 );
	const third = await readerFile();
	await answeredFor( third, from );
	expect( answered.slice( from ).map( ( answer ) => answer.path ), 'what choosing paper 3 asked for' ).toEqual( [ third ] );

	from = answered.length;
	await choose( 4 );
	const fourth = await readerFile();
	await answeredFor( fourth, from );
	from = answered.length;
	await choose( 3 );
	expect( await readerFile(), 'the reader after the second choosing' ).toBe( third );
	const again = answered.slice( from );
	// The browser's PDF reader can ask for more of the fourth paper's file after the paper is shown: an answer to that is the fourth choosing's, whenever it comes.
	expect( again.filter( ( answer ) => answer.path !== third && answer.path !== fourth ).map( ( answer ) => answer.path ), 'what else the second choosing asked for' ).toEqual( [] );
	expect( again.filter( ( answer ) => ! answer.disk && ! kept.has( answer.id ) && answer.status !== 304 ).map( ( answer ) => `${ answer.status } ${ answer.path }` ), 'what the second choosing was sent' ).toEqual( [] );
} );
