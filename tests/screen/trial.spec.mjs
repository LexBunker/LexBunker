/**
 * The Trial set on the screen (assets/trial.js): the button beside the open
 * paper's kind that adds the paper or takes it out, the words that say where
 * the paper stands, and the choice over the list that keeps it to the set,
 * each worked by the keyboard alone on the made-up New York case.
 */
import { test, expect, STEP_MS } from './site.mjs';
import { mcp } from './agent.mjs';

const FILTER = '.lexbunker-filter select';
const BUTTON = '.lexbunker-trial-of button';
/** The most presses of Tab it may take to reach a control from the top of the page. */
const TAB_STOPS = 40;

/** Walks the keyboard to a control with Tab, from the top of the page, and fails if Tab never reaches it. */
const tabTo = async ( page, selector ) => {
	await page.evaluate( () => document.activeElement.blur() );
	for ( let presses = 0; presses < TAB_STOPS; presses++ ) {
		await page.keyboard.press( 'Tab' );
		if ( await page.evaluate( ( wanted ) => document.activeElement.matches( wanted ), selector ) ) {
			return;
		}
	}
	throw new Error( `Tab did not reach ${ selector } in ${ TAB_STOPS } presses.` );
};
/** Opens the paper with a document number from the list. */
const openNumber = async ( page, number ) => {
	await page.evaluate( ( wanted ) => [ ...document.querySelectorAll( '.lexbunker-row' ) ].find( ( row ) => row.querySelector( '.lexbunker-no' ).textContent === String( wanted ) ).click(), number );
	await page.waitForFunction( ( wanted ) => document.querySelector( '.lexbunker-opened' ).textContent.includes( `Doc. No. ${ wanted } ·` ), number, { timeout: STEP_MS } );
};
/** What the screen has said aloud. */
const said = ( page ) => page.$eval( '.lexbunker-hidden [role="status"]', ( node ) => node.textContent );
/** The trial tool's answer, as an agent gets it: the document numbers in each part of the set. */
const trialParts = async ( page, id ) => {
	const [ , called ] = await mcp( page, [ [ 'tools/call', { name: 'lexbunker-trial', arguments: { case: String( id ) } } ] ] );
	const answer = called.body.result.structuredContent || JSON.parse( called.body.result.content[ 0 ].text );
	return Object.fromEntries( [ 'orders', 'added', 'taken_out' ].map( ( part ) => [ part, answer[ part ].map( ( row ) => row.number ) ] ) );
};

test( 'A paper is added to the Trial set and taken out again by the keyboard, says so in its line and its row, and the list is kept to the set by the keyboard', async ( { page, roe } ) => {
	// A summons is in the set by no kind.
	await openNumber( page, 1 );
	await expect( page.locator( BUTTON ) ).toHaveText( 'Add to Trial set' );
	await expect( page.locator( '.lexbunker-opened' ) ).not.toContainText( 'Trial set' );

	await tabTo( page, BUTTON );
	await page.keyboard.press( 'Enter' );
	await expect( page.locator( BUTTON ) ).toHaveText( 'Take out of Trial set' );
	await expect( page.locator( '.lexbunker-opened' ) ).toContainText( 'In the Trial set, added by you' );
	await expect( page.locator( '.lexbunker-row.is-chosen .lexbunker-tag' ) ).toHaveText( 'Added to Trial set' );
	expect( await said( page ) ).toContain( 'NYSCEF Doc. No. 1: In the Trial set, added by you.' );
	// The keyboard is still on the button, so a second press needs no Tab.
	expect( await page.evaluate( ( selector ) => document.activeElement.matches( selector ), BUTTON ) ).toBe( true );
	expect( ( await trialParts( page, roe.id ) ).added ).toEqual( [ 1 ] );

	// The list kept to the set holds the paper added and the orders.
	const offered = await page.$$eval( `${ FILTER } option`, ( options ) => options.map( ( option ) => option.textContent ) );
	const members = Number( offered.find( ( option ) => option.startsWith( 'Trial set (' ) )?.match( /\((\d+)\)/ )[ 1 ] );
	expect( members, `The choices offered were ${ offered.join( ', ' ) }` ).toBeGreaterThan( 1 );
	await tabTo( page, FILTER );
	await page.keyboard.type( 'Trial set' );
	await expect( page.locator( '.lexbunker-count' ) ).toHaveText( `Trial set: ${ members } of 11 files` );
	await expect( page.locator( '.lexbunker-row' ) ).toHaveCount( members );
	await expect( page.locator( '.lexbunker-row.is-chosen .lexbunker-no' ) ).toHaveText( '1' );

	// Taken out again with Space, it leaves the list kept to the set and nothing of the person's word is left.
	await tabTo( page, BUTTON );
	await page.keyboard.press( 'Space' );
	await expect( page.locator( BUTTON ) ).toHaveText( 'Add to Trial set' );
	await expect( page.locator( '.lexbunker-row' ) ).toHaveCount( members - 1 );
	await expect( page.locator( '.lexbunker-opened' ) ).not.toContainText( 'Trial set' );
	expect( await said( page ) ).toContain( 'NYSCEF Doc. No. 1: Not in the Trial set.' );
	expect( await trialParts( page, roe.id ) ).toMatchObject( { added: [], taken_out: [] } );
} );

test( 'An order taken out by the keyboard stays out, is said to be taken out by you, and goes back in by its kind', async ( { page, roe } ) => {
	await openNumber( page, 5 );
	// In by its kind, which the kind says: the line adds nothing of its own.
	await expect( page.locator( BUTTON ) ).toHaveText( 'Take out of Trial set' );
	await expect( page.locator( '.lexbunker-opened' ) ).not.toContainText( 'Trial set' );

	await tabTo( page, BUTTON );
	await page.keyboard.press( 'Enter' );
	await expect( page.locator( '.lexbunker-opened' ) ).toContainText( 'Taken out of the Trial set by you' );
	await expect( page.locator( BUTTON ) ).toHaveText( 'Add to Trial set' );
	const out = await trialParts( page, roe.id );
	expect( out.taken_out ).toEqual( [ 5 ] );
	expect( out.orders ).not.toContain( 5 );

	// The page loaded afresh asks the site again, which still has the person's word.
	await page.reload();
	await page.waitForSelector( '.lexbunker-row' );
	await openNumber( page, 5 );
	await expect( page.locator( '.lexbunker-opened' ) ).toContainText( 'Taken out of the Trial set by you' );

	await tabTo( page, BUTTON );
	await page.keyboard.press( 'Enter' );
	await expect( page.locator( BUTTON ) ).toHaveText( 'Take out of Trial set' );
	await expect( page.locator( '.lexbunker-opened' ) ).not.toContainText( 'Trial set' );
	expect( await said( page ) ).toContain( 'NYSCEF Doc. No. 5: In the Trial set.' );
	expect( ( await trialParts( page, roe.id ) ).orders ).toContain( 5 );
} );
