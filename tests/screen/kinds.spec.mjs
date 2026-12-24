/**
 * What a paper is (assets/kinds.js): the control over the list that keeps it
 * to the papers of one kind, and the one under the open paper that says
 * what it is and lets a person say otherwise, each worked by the keyboard
 * alone on the made-up New York case.
 */
import { test, expect, STEP_MS } from './site.mjs';

const FILTER = '.lexbunker-filter select';
const SETTER = '.lexbunker-kind-of select';
const SET = '.lexbunker-kind-of button:not(.lexbunker-kind-back)';
const BACK = '.lexbunker-kind-back';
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
	// An arrow on the control over the list may have kept the list to a kind, as a browser that steps a closed select does.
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

test( 'The open paper says what it is and where that came from; a choice is kept only when "Set" is pressed, and a person sets a kind, sets none and goes back to the court\'s by the keyboard', async ( { page, roe } ) => {
	// Every request that would write a kind.
	const writes = [];
	page.on( 'request', ( request ) => request.method() === 'POST' && /\/papers\/\d+\/kind/.test( decodeURIComponent( request.url() ) ) && writes.push( request.postData() ) );
	const openFirst = async () => {
		await page.click( '.lexbunker-row' );
		await page.waitForFunction( () => document.querySelector( '.lexbunker-viewer' ).src.includes( '/file/' ), undefined, { timeout: STEP_MS } );
	};
	const settles = ( words ) => page.waitForFunction( ( [ selector, wanted ] ) => document.querySelector( selector )?.selectedOptions[ 0 ]?.textContent === wanted, [ SETTER, words ], { timeout: STEP_MS } );
	await openFirst();
	await expect( page.locator( SETTER ) ).toBeVisible();
	expect( await page.$eval( SETTER, ( select ) => select.getAttribute( 'aria-label' ) ) ).toBe( 'What this paper is' );
	// A summons is none of the kinds, and nothing is guessed for it; with nothing chosen there is nothing to set, and nothing to go back from.
	expect( await shown( page, SETTER ) ).toBe( 'No kind' );
	await expect( page.locator( SET ) ).toBeDisabled();
	await expect( page.locator( BACK ) ).toBeHidden();

	// Stepping through the choices keeps nothing. The arrows change a closed select's choice in some browsers and open its list in others, so letters, which change it in all of them, are typed as well.
	await tabTo( page, SETTER );
	for ( const key of [ 'ArrowDown', 'ArrowDown', 'ArrowUp' ] ) {
		await page.keyboard.press( key );
	}
	await page.keyboard.press( 'Escape' );
	await page.keyboard.type( 'Statement' );
	expect( await shown( page, SETTER ) ).toBe( 'Statement of net worth' );
	await expect( page.locator( SET ) ).toBeEnabled();
	// Escape puts the choice back.
	await page.keyboard.press( 'Escape' );
	expect( await shown( page, SETTER ) ).toBe( 'No kind' );
	await expect( page.locator( SET ) ).toBeDisabled();
	// So does the keyboard going elsewhere without "Set".
	await page.waitForTimeout( TYPED_WORD_MS );
	await page.keyboard.type( 'Notice' );
	expect( await shown( page, SETTER ) ).toBe( 'Notice of entry' );
	await page.focus( '.lexbunker-search' );
	expect( await shown( page, SETTER ) ).toBe( 'No kind' );
	await page.waitForTimeout( TYPED_WORD_MS );
	expect( writes, 'requests made by choosing without pressing Set' ).toEqual( [] );
	await expect( page.locator( '.lexbunker-row' ).first().locator( '.lexbunker-tag' ) ).toHaveCount( 0 );

	// Chosen, then set: Tab goes from the choice to the button, and Enter presses it.
	await tabTo( page, SETTER );
	await page.keyboard.type( 'Trial exhibit' );
	await page.keyboard.press( 'Tab' );
	expect( await page.evaluate( ( selector ) => document.activeElement.matches( selector ) && document.activeElement.textContent, SET ) ).toBe( 'Set' );
	await page.keyboard.press( 'Enter' );
	await settles( 'Trial exhibit list (set by you)' );
	expect( writes ).toEqual( [ '{"kind":"trial-exhibit-list"}' ] );
	expect( await said( page ) ).toContain( 'NYSCEF Doc. No. 1: Trial exhibit list, set by you.' );
	// The keyboard is on the choice, the row says what the title does not, and the list can now be kept to the kind.
	expect( await page.evaluate( ( selector ) => document.activeElement.matches( selector ), SETTER ) ).toBe( true );
	await expect( page.locator( SET ) ).toBeDisabled();
	await expect( page.locator( '.lexbunker-row' ).first().locator( '.lexbunker-tag' ) ).toHaveText( 'Trial exhibit list' );
	expect( await page.$eval( '.lexbunker-row', ( row ) => row.getAttribute( 'aria-label' ) ) ).toContain( 'Trial exhibit list, set by you' );
	expect( await page.$$eval( `${ FILTER } option`, ( options ) => options.map( ( option ) => option.textContent ) ) ).toContain( 'Trial exhibit list (1)' );

	// It is kept: the page opened afresh says the same.
	await roe.open( 11 );
	await openFirst();
	await settles( 'Trial exhibit list (set by you)' );

	await tabTo( page, SETTER );
	await page.keyboard.type( 'None of' );
	await page.keyboard.press( 'Tab' );
	await page.keyboard.press( 'Enter' );
	await settles( 'No kind (set by you)' );

	// Going back to the court's is a button of its own, there only for a paper a person has set.
	await tabTo( page, BACK );
	await page.keyboard.press( 'Enter' );
	await settles( 'No kind' );
	await expect( page.locator( BACK ) ).toBeHidden();
	expect( await page.evaluate( ( selector ) => document.activeElement.matches( selector ), SETTER ) ).toBe( true );
	await expect( page.locator( '.lexbunker-row' ).first().locator( '.lexbunker-tag' ) ).toHaveCount( 0 );
	expect( writes ).toEqual( [ '{"kind":"trial-exhibit-list"}', '{"kind":"none"}', '{"kind":"court"}' ] );

	// The order's kind is the court's, and says so.
	await page.evaluate( () => [ ...document.querySelectorAll( '.lexbunker-row' ) ].find( ( row ) => row.querySelector( '.lexbunker-no' ).textContent === '5' ).click() );
	await page.waitForFunction( ( selector ) => /^Order \((court’s list|file’s name)\)$/.test( document.querySelector( selector ).selectedOptions[ 0 ].textContent ), SETTER, { timeout: STEP_MS } );
} );
