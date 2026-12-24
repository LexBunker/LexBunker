/**
 * What a paper is (assets/kinds.js): the control over the list that keeps it
 * to the papers of one kind, and the one under the open paper that says
 * what it is and lets a person say otherwise, each worked by the keyboard
 * alone on the made-up New York case.
 */
import { test, expect, STEP_MS } from './site.mjs';

const FILTER = '.lexbunker-filter select';
const SETTER = '.lexbunker-kind-of';
/** The most presses of Tab it may take to reach a control from the top of the page. */
const TAB_STOPS = 40;
/** How long a select goes on taking typed letters as one word: after it, a letter begins a new one. */
const TYPED_WORD_MS = 1500;

/** Walks the keyboard to a control with Tab, from the top of the page, and fails if Tab never reaches it. */
const tabTo = async ( page, selector ) => {
	await page.evaluate( () => {
		document.activeElement.blur();
		window.getSelection().removeAllRanges();
	} );
	for ( let presses = 0; presses < TAB_STOPS; presses++ ) {
		await page.keyboard.press( 'Tab' );
		if ( await page.evaluate( ( wanted ) => document.activeElement.matches( wanted ), selector ) ) {
			return;
		}
	}
	throw new Error( `Tab did not reach ${ selector } in ${ TAB_STOPS } presses.` );
};
/** The words of the choice a select shows. */
const shown = ( page, selector ) => page.$eval( selector, ( select ) => select.selectedOptions[ 0 ].textContent );
/** What the screen has said aloud. */
const said = ( page ) => page.$eval( '.lexbunker-hidden [role="status"]', ( node ) => node.textContent );

test( 'The list is kept to one kind by the keyboard, says how many papers it shows, and gives every paper back with the open paper still open', async ( { page, roe } ) => {
	await page.evaluate( () => [ ...document.querySelectorAll( '.lexbunker-row' ) ].find( ( row ) => row.querySelector( '.lexbunker-no' ).textContent === '5' ).click() );
	await page.waitForFunction( () => document.querySelector( '.lexbunker-viewer' ).src.includes( '/file/' ), undefined, { timeout: STEP_MS } );
	const open = await page.$eval( '.lexbunker-viewer', ( frame ) => frame.src );

	const offered = await page.$$eval( `${ FILTER } option`, ( options ) => options.map( ( option ) => option.textContent ) );
	expect( offered[ 0 ] ).toBe( 'All papers (11)' );
	const orders = Number( offered.find( ( option ) => option.startsWith( 'Order (' ) )?.match( /\((\d+)\)/ )[ 1 ] );
	expect( orders, `The kinds offered were ${ offered.join( ', ' ) }` ).toBeGreaterThan( 0 );
	expect( await page.$eval( FILTER, ( select ) => select.getAttribute( 'aria-label' ) ) ).toBe( 'Papers shown' );

	// On either control an arrow key is the control's own: it does not walk the list or open another paper.
	for ( const control of [ FILTER, SETTER ] ) {
		await page.focus( control );
		await page.keyboard.press( 'ArrowDown' );
		await page.keyboard.press( 'Escape' );
		await expect( page.locator( '.lexbunker-row.is-chosen .lexbunker-no' ) ).toHaveText( '5' );
		expect( await page.$eval( '.lexbunker-viewer', ( frame ) => frame.src ), `after the down arrow on ${ control }` ).toBe( open );
	}
	// Whatever the arrow chose on the control under the paper is put back, so the test goes on from the court's kind.
	await page.selectOption( SETTER, 'court' );
	await page.selectOption( FILTER, '' );
	await expect( page.locator( '.lexbunker-count' ) ).toHaveText( '11 files' );

	await tabTo( page, FILTER );
	await page.keyboard.type( 'Order (' );
	await expect( page.locator( '.lexbunker-row' ) ).toHaveCount( orders );
	await expect( page.locator( '.lexbunker-count' ) ).toHaveText( `Order: ${ orders } of 11 files` );
	expect( await said( page ) ).toContain( `Order: ${ orders } of 11 files` );
	// The open paper is an order, so it is still the chosen row; the reader has not moved.
	await expect( page.locator( '.lexbunker-row.is-chosen .lexbunker-no' ) ).toHaveText( '5' );
	expect( await page.$eval( '.lexbunker-viewer', ( frame ) => frame.src ) ).toBe( open );

	const kept = await page.$$eval( '.lexbunker-row .lexbunker-no', ( cells ) => cells.map( ( cell ) => cell.textContent ) );
	// A search made while the list is kept to a kind looks only in that kind's papers.
	await page.locator( '.lexbunker-search' ).pressSequentially( 'the' );
	await page.waitForFunction( () => /^Order: \d+ pages?$/.test( document.querySelector( '.lexbunker-count' ).textContent ), undefined, { timeout: STEP_MS } );
	const cited = await page.$$eval( '.lexbunker-hit', ( hits ) => hits.map( ( hit ) => hit.textContent.match( /Doc\. No\. (\d+) / )?.[ 1 ] ) );
	expect( cited.length ).toBeGreaterThan( 0 );
	expect( cited.filter( ( number ) => ! kept.includes( number ) ), `The passages were of documents ${ cited.join( ', ' ) } and the orders are ${ kept.join( ', ' ) }` ).toEqual( [] );
	await page.fill( '.lexbunker-search', '' );
	await expect( page.locator( '.lexbunker-count' ) ).toHaveText( `Order: ${ orders } of 11 files` );
	await expect( page.locator( '.lexbunker-row' ) ).toHaveCount( orders );

	await tabTo( page, FILTER );
	await page.keyboard.type( 'All papers' );
	await expect( page.locator( '.lexbunker-row' ) ).toHaveCount( 11 );
	await expect( page.locator( '.lexbunker-count' ) ).toHaveText( '11 files' );
	await expect( page.locator( '.lexbunker-row.is-chosen .lexbunker-no' ) ).toHaveText( '5' );
	expect( await page.$eval( '.lexbunker-viewer', ( frame ) => frame.src ) ).toBe( open );
} );

test( 'The open paper says what it is and where that came from, and a person sets it, and goes back to the court\'s, by the keyboard', async ( { page, roe } ) => {
	await page.click( '.lexbunker-row' );
	await page.waitForFunction( () => document.querySelector( '.lexbunker-viewer' ).src.includes( '/file/' ), undefined, { timeout: STEP_MS } );
	await expect( page.locator( SETTER ) ).toBeVisible();
	expect( await page.$eval( SETTER, ( select ) => select.getAttribute( 'aria-label' ) ) ).toBe( 'What this paper is' );
	// A summons is none of the kinds, and nothing is guessed for it.
	expect( await shown( page, SETTER ) ).toBe( 'No kind' );

	await tabTo( page, SETTER );
	await page.keyboard.type( 'Trial exhibit' );
	await page.waitForFunction( ( selector ) => document.querySelector( selector ).selectedOptions[ 0 ].textContent === 'Trial exhibit list (set by you)', SETTER, { timeout: STEP_MS } );
	expect( await said( page ) ).toContain( 'NYSCEF Doc. No. 1: Trial exhibit list, set by you.' );
	// The keyboard is where it was, the row says what the title does not, and the list can now be kept to the kind.
	expect( await page.evaluate( ( selector ) => document.activeElement.matches( selector ), SETTER ) ).toBe( true );
	await expect( page.locator( '.lexbunker-row' ).first().locator( '.lexbunker-tag' ) ).toHaveText( 'Trial exhibit list' );
	expect( await page.$eval( '.lexbunker-row', ( row ) => row.getAttribute( 'aria-label' ) ) ).toContain( 'Trial exhibit list, set by you' );
	expect( await page.$$eval( `${ FILTER } option`, ( options ) => options.map( ( option ) => option.textContent ) ) ).toContain( 'Trial exhibit list (1)' );

	// It is kept: the page opened afresh says the same.
	await roe.open( 11 );
	await page.click( '.lexbunker-row' );
	await page.waitForFunction( ( selector ) => document.querySelector( selector )?.selectedOptions[ 0 ]?.textContent === 'Trial exhibit list (set by you)', SETTER, { timeout: STEP_MS } );

	await tabTo( page, SETTER );
	await page.keyboard.type( 'None of' );
	await page.waitForFunction( ( selector ) => document.querySelector( selector ).selectedOptions[ 0 ].textContent === 'No kind (set by you)', SETTER, { timeout: STEP_MS } );
	await page.waitForTimeout( TYPED_WORD_MS );
	await page.keyboard.type( 'Go back' );
	await page.waitForFunction( ( selector ) => document.querySelector( selector ).selectedOptions[ 0 ].textContent === 'No kind', SETTER, { timeout: STEP_MS } );
	await expect( page.locator( '.lexbunker-row' ).first().locator( '.lexbunker-tag' ) ).toHaveCount( 0 );

	// The order's kind is the court's, and says so.
	await page.evaluate( () => [ ...document.querySelectorAll( '.lexbunker-row' ) ].find( ( row ) => row.querySelector( '.lexbunker-no' ).textContent === '5' ).click() );
	await page.waitForFunction( ( selector ) => /^Order \((court’s list|file’s name)\)$/.test( document.querySelector( selector ).selectedOptions[ 0 ].textContent ), SETTER, { timeout: STEP_MS } );
} );
