/**
 * The size of every control a pointer presses (WCAG 2.5.5): measured in each
 * state of the screen, in a laptop's window and a phone's.
 */
import { test, expect, STEP_MS } from './site.mjs';
import { mcp } from './agent.mjs';
import { toCases, openFolder, addIt } from './folders.mjs';
import { smallTargets, TARGET_PX, TARGET_WINDOWS } from '../../bin/lib/targets.mjs';

/** The window the screen is measured in by the other tests, and put back to between states. */
const WINDOW = { width: 1000, height: 560 };
/** How long the screen is given to lay itself out again in a window of another size. */
const SETTLE_MS = 400;
/** How long the scan of the made-up case may take to be read in the browser. */
const OCR_WAIT_MS = 4 * 60 * 1000;
const mailDialog = '.lexbunker-mail';
/** The PDFs the made-up Downloads folder holds directly (bin/lib/generated-case.mjs). */
const DOWNLOADS_PDFS = 17;

test( `Every control a pointer presses measures ${ TARGET_PX } by ${ TARGET_PX } CSS pixels or more in each state of the screen (the list, passages found, a paper open, the list kept to one kind, the list kept to the Trial set, the words pane and its Text control, the More menu, each dialog, messages found, the kept addresses and their question, a message open, the bar after an agent has read and the list of what it read), at ${ TARGET_WINDOWS.map( ( size ) => size.width ).join( ' and ' ) } wide; a link among a sentence's words is not measured, and a checkbox is measured as its label`, async ( { page, roe, quiet, copyFolder } ) => {
	const small = [];
	const counted = [];
	/** Measures the state the screen is in, in each window; `holds` is what must still be in sight there for the state to be the one named. */
	const measure = async ( state, holds ) => {
		for ( const size of TARGET_WINDOWS ) {
			await page.setViewportSize( size );
			await page.waitForTimeout( SETTLE_MS );
			if ( ! ( await page.locator( holds ).first().isVisible() ) ) {
				small.push( `${ state } at ${ size.width }: the state did not last the change of window (${ holds } is not in sight)` );
				continue;
			}
			const found = await page.evaluate( smallTargets, TARGET_PX );
			counted.push( `${ state } at ${ size.width }: ${ found.measured }` );
			small.push( ...found.small.map( ( one ) => `${ state } at ${ size.width }: ${ one }` ) );
		}
		await page.setViewportSize( WINDOW );
		await page.waitForTimeout( SETTLE_MS );
	};
	const item = async ( words ) => {
		await page.click( '.lexbunker-more-wrap > button' );
		await page.evaluate( ( wanted ) => [ ...document.querySelectorAll( '.lexbunker-menu [role="menuitem"]' ) ].find( ( one ) => one.textContent.includes( wanted ) ).click(), words );
		await page.waitForSelector( 'dialog[open]' );
	};
	const shut = async () => {
		await page.keyboard.press( 'Escape' );
		await page.waitForFunction( () => ! document.querySelector( 'dialog[open]' ) );
	};
	const pressNamed = ( within, name ) => page.evaluate( ( [ selector, wanted ] ) => [ ...document.querySelectorAll( `${ selector } button` ) ].find( ( button ) => button.textContent === wanted && button.getClientRects().length ).click(), [ within, name ] );

	// The scan is read in the browser as the page opens, and then offers its words.
	await page.waitForFunction( () => ! document.querySelector( '.lexbunker-row .is-unread' ) && ! document.querySelector( '.lexbunker-reading' ).textContent, undefined, { timeout: OCR_WAIT_MS } );
	await quiet();
	await measure( 'the list', '.lexbunker-row' );

	await page.locator( '.lexbunker-search' ).pressSequentially( 'custody' );
	await page.waitForSelector( '.lexbunker-hit', { timeout: STEP_MS } );
	await measure( 'passages found', '.lexbunker-hit' );
	await page.fill( '.lexbunker-search', '' );
	await page.waitForFunction( () => ! document.querySelector( '.lexbunker-hit' ) && document.querySelector( '.lexbunker-row' ), undefined, { timeout: STEP_MS } );

	// The paper that offers its words, so the reader's line holds a button.
	const rows = await page.locator( '.lexbunker-row' ).count();
	let offered = false;
	for ( let at = 0; at < rows && ! offered; at++ ) {
		await page.evaluate( ( i ) => document.querySelectorAll( '.lexbunker-row' )[ i ].click(), at );
		await quiet();
		offered = await page.evaluate( () => [ ...document.querySelectorAll( '.lexbunker-read .lexbunker-link' ) ].some( ( button ) => button.textContent === 'Check the words' && button.getClientRects().length ) );
	}
	expect( offered, 'a paper of the made-up case offers "Check the words"' ).toBe( true );
	await measure( 'a paper open', '.lexbunker-opened' );
	// The list kept to one kind, under the control that keeps it, with the control that says what the open paper is.
	await page.selectOption( '.lexbunker-filter select', 'order' );
	await page.waitForFunction( () => /^Order: /.test( document.querySelector( '.lexbunker-count' ).textContent ), undefined, { timeout: STEP_MS } );
	await measure( 'the list kept to one kind', '.lexbunker-kind-of' );
	// The list kept to the Trial set, with the button that adds the open paper to it or takes it out.
	await page.selectOption( '.lexbunker-filter select', ':trial' );
	await page.waitForFunction( () => /^Trial set: /.test( document.querySelector( '.lexbunker-count' ).textContent ), undefined, { timeout: STEP_MS } );
	await measure( 'the list kept to the Trial set', '.lexbunker-trial-of' );
	await page.selectOption( '.lexbunker-filter select', '' );
	await pressNamed( '.lexbunker-read', 'Check the words' );
	await page.waitForFunction( () => document.querySelector( '.lexbunker-words-box' ).offsetParent, undefined, { timeout: STEP_MS } );
	await measure( 'the words pane', '.lexbunker-words-box' );
	await page.click( '.lexbunker-text-open' );
	await measure( 'the words pane with its Text control open', '.lexbunker-text-panel' );
	await page.keyboard.press( 'Escape' );
	await page.keyboard.press( 'Escape' );

	await page.click( '.lexbunker-more-wrap > button' );
	await measure( 'the More menu', '.lexbunker-menu [role="menuitem"]' );
	await page.keyboard.press( 'Escape' );
	for ( const [ state, words ] of [
		[ 'the folder chooser', 'Add a case' ],
		[ 'the Connect dialog', 'Connect an agent' ],
		[ 'the Help dialog', 'Help…' ],
		[ 'the Text and colours dialog', 'Text and colours…' ],
	] ) {
		await item( words );
		await measure( state, 'dialog[open]' );
		await shut();
	}

	await page.click( '.lexbunker-mail-open' );
	await page.waitForSelector( `${ mailDialog }[open]` );
	await measure( 'the Mail dialog', `${ mailDialog }[open]` );
	await page.keyboard.type( 'sam@poe-law.example' );
	await page.keyboard.press( 'Enter' );
	await page.waitForFunction( ( selector ) => /^6 messages/.test( document.querySelector( `${ selector } .lexbunker-mail-note` ).textContent ), mailDialog, { timeout: STEP_MS } );
	await measure( 'the Mail dialog with messages found', `${ mailDialog } .lexbunker-found-row` );
	// One message is added, to be opened below.
	await page.evaluate( ( selector ) => [ ...document.querySelectorAll( `${ selector } .lexbunker-found-row` ) ].find( ( row ) => row.querySelector( '.lexbunker-found-subject' ).textContent === 'Hearing on the motion' ).querySelector( 'input' ).click(), mailDialog );
	await page.click( `${ mailDialog } .is-primary` );
	await page.waitForFunction( ( selector ) => /1 message added to this case/.test( document.querySelector( `${ selector } .lexbunker-mail-note` ).textContent ), mailDialog, { timeout: STEP_MS } );
	await pressNamed( `${ mailDialog } .lexbunker-mail-update`, 'Kept addresses' );
	await page.waitForSelector( '.lexbunker-kept-row', { state: 'visible', timeout: STEP_MS } );
	await quiet();
	await measure( 'the kept addresses', '.lexbunker-kept-row' );
	await page.click( '.lexbunker-kept-row .lexbunker-kept-stop' );
	await page.waitForFunction( () => document.querySelector( '.lexbunker-ask' )?.matches( ':modal' ) );
	await measure( 'the question before an address is no longer kept', '.lexbunker-ask' );
	await pressNamed( '.lexbunker-ask', 'Keep it' );
	await page.keyboard.press( 'Escape' );
	await page.waitForFunction( ( selector ) => ! document.querySelector( selector ).open, mailDialog );

	await page.waitForSelector( '.lexbunker-row.is-mail', { timeout: STEP_MS } );
	await page.click( '.lexbunker-row.is-mail' );
	await page.waitForFunction( () => document.querySelector( '.lexbunker-message-text' )?.textContent, undefined, { timeout: STEP_MS } );
	await measure( 'a message open', '.lexbunker-message-text' );

	// An agent reads over MCP, and the bar then says so in a line that opens the list of what was read.
	await mcp( page, [ [ 'tools/call', { name: 'lexbunker-search', arguments: { case: String( roe.id ), query: 'the' } } ] ] );
	await page.waitForSelector( '.lexbunker-agent-line:not([hidden])', { state: 'attached', timeout: STEP_MS } );
	await measure( 'the bar after an agent has read', '.lexbunker-agent' );
	await page.evaluate( () => document.querySelector( '.lexbunker-agent-line' ).click() );
	await page.waitForSelector( '.lexbunker-reads[open]' );
	await measure( 'the list of what an agent read', '.lexbunker-reads[open]' );

	await page.keyboard.press( 'Escape' );
	await page.waitForFunction( () => ! document.querySelector( 'dialog[open]' ) );

	// A folder that holds the papers of several cases asks which; the case chosen has papers its Document List names that the folder lacks, counted in the list's foot and listed in a dialog.
	await toCases( page );
	await openFolder( page, copyFolder( 'downloads' ) );
	await addIt( page, DOWNLOADS_PDFS );
	await page.waitForSelector( '.lexbunker-which-list .lexbunker-folder', { timeout: STEP_MS } );
	await measure( 'the question of which case', '.lexbunker-which-list .lexbunker-folder' );
	await page.keyboard.press( 'Enter' );
	await page.waitForFunction( () => document.querySelector( '.lexbunker-missing-link' ) && ! document.querySelector( '.lexbunker-missing-link' ).hidden, undefined, { timeout: STEP_MS } );
	await quiet();
	await measure( 'the list with the papers not here yet counted in its foot', '.lexbunker-missing-link' );
	await page.click( '.lexbunker-missing-link' );
	await page.waitForSelector( '.lexbunker-missing[open]' );
	await measure( 'the list of what is not here yet', '.lexbunker-missing[open] .lexbunker-missing-row' );

	console.log( `Controls measured: ${ counted.join( '; ' ) }.` );
	expect( small, `controls under ${ TARGET_PX } by ${ TARGET_PX }` ).toEqual( [] );
} );
