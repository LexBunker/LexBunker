/**
 * The list of a case's papers and the reader beside it, by the mouse and the
 * arrow keys: the made-up New York case, opened afresh for each test.
 */
import { test, expect, STEP_MS, picture } from './site.mjs';

/** The rows of the list, each as its text. */
const rows = ( page ) => page.$$eval( '.lexbunker-row', ( nodes ) => nodes.map( ( n ) => n.innerText.replace( /\s+/g, ' ' ) ) );

test( "Lists a case's files in the court's order, with no error of the page's scripts", async ( { page, roe } ) => {
	const errors = [];
	page.on( 'pageerror', ( e ) => errors.push( String( e ).slice( 0, 120 ) ) );
	await roe.open( 11 );
	const listed = await rows( page );
	expect( errors, 'script errors' ).toEqual( [] );
	expect( listed ).toHaveLength( 11 );
	expect( listed[ 4 ] ).toMatch( /^5 2024-05-20 DECISION \+ ORDER ON MOTION/ );
} );

test( 'The arrow keys walk the list without a click first', async ( { page, roe } ) => {
	// As on a page just opened: the keyboard on nothing.
	await page.evaluate( () => document.activeElement.blur() );
	for ( const key of [ 'ArrowDown', 'ArrowDown', 'ArrowDown', 'ArrowUp' ] ) {
		await page.keyboard.press( key );
	}
	// Down three times and up once is paper 2.
	await expect( page.locator( '.lexbunker-row.is-chosen .lexbunker-no' ) ).toHaveText( '2' );
} );

test( 'Fits the window with no page scroll', async ( { page, roe } ) => {
	const over = await page.evaluate( () => {
		const doc = document.scrollingElement;
		// The element reaching furthest right, to name what to fix.
		let widest = null;
		for ( const node of document.querySelectorAll( '#lexbunker *' ) ) {
			if ( ! widest || node.getBoundingClientRect().right > widest.getBoundingClientRect().right ) {
				widest = node;
			}
		}
		return { x: doc.scrollWidth - window.innerWidth, y: doc.scrollHeight - window.innerHeight, widest: `${ widest.tagName.toLowerCase() }.${ widest.className }` };
	} );
	expect( over.x <= 0 && over.y <= 0 ? true : `The page overflows ${ Math.max( 0, over.x ) }px sideways (furthest right: ${ over.widest }) and ${ Math.max( 0, over.y ) }px down.` ).toBe( true );
} );

test( 'Opens the PDF beside the list on one click', async ( { page, roe } ) => {
	await page.click( '.lexbunker-row:nth-child(5)' );
	await page.waitForFunction( () => document.querySelector( '.lexbunker-viewer' ).src.includes( '/file/' ), undefined, { timeout: STEP_MS } );
	const src = await page.$eval( '.lexbunker-viewer', ( frame ) => frame.src );
	expect( await page.evaluate( async ( url ) => ( await fetch( url ) ).headers.get( 'content-type' ), src ) ).toBe( 'application/pdf' );
} );

test( 'Search shows the passage and opens the PDF at its page', async ( { page, roe } ) => {
	await page.locator( '.lexbunker-search' ).pressSequentially( 'temporary custody granted' );
	await page.waitForSelector( '.lexbunker-hit', { timeout: STEP_MS } );
	const hits = await rows( page );
	await picture( page, 'explorer' );
	expect( hits.some( ( hit ) => hit.includes( 'NYSCEF Doc. No. 5 at 1' ) && hit.includes( 'ORDERED that the motion' ) ), `The hits read: ${ hits.join( ' | ' ).slice( 0, 160 ) }` ).toBe( true );
	await page.click( '.lexbunker-hit' );
	await page.waitForFunction( () => /#page=\d+/.test( document.querySelector( '.lexbunker-viewer' ).src ), undefined, { timeout: STEP_MS } );
} );
