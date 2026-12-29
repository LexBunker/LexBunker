/**
 * Correcting what OCR read, by the mouse, on the scan of the made-up New York
 * case: one test from the offer to the page put back, since each step begins
 * from what the one before it left. By keys alone it is in keys.spec.mjs.
 */
import { test, expect, STEP_MS, picture, SET_ASIDE, SET_ASIDE_WORDS } from './site.mjs';
import { mcp } from './agent.mjs';

const WINDOW = { width: 1000, height: 560 };
/** How long the scan may take to be read in the browser. */
const OCR_WAIT_MS = 4 * 60 * 1000;
/** A word no paper uses. */
const MADE_UP = 'zyxquorvex';
/** Presses of "Shorter lines" from the longest line to the shortest. */
const SHORTER_PRESSES = 3;
/** The least height the words keep while the Text control is open above them, in CSS pixels. */
const WORDS_ROOM_PX = 150;
/** The least room between the two rows of the Text control's step buttons, in CSS pixels. */
const ROWS_APART_PX = 8;
/** The width of the pane's border, which is all that stands between the box of words and the pane's edge. */
const PANE_BORDER_PX = 1;

test( `A paper OCR read offers "Check the words" and a paper with the court's own text does not; the words open in the list's place, moving nothing, and fit a ${ WINDOW.width }×${ WINDOW.height } window; the Text control opens in a row of its own above the words, which stay in view, and Escape puts it away; the arrow keys and "/" type in them; a corrected word is saved as it is typed and found by search; the document tool quotes it and says a person made it; and "Put back what OCR read" asks first, keeps the correction on Escape, then restores the page`, async ( { page, roe, quiet, site } ) => {
	const text = ( selector ) => page.$eval( selector, ( n ) => n.textContent );
	const rows = () => page.$$eval( '.lexbunker-row', ( nodes ) => nodes.map( ( n ) => n.innerText.replace( /\s+/g, ' ' ) ) );
	/** Chooses a paper by its number and waits for the reader's line to name it. */
	const openPaper = async ( number ) => {
		await page.evaluate( ( wanted ) => [ ...document.querySelectorAll( '.lexbunker-row' ) ].find( ( row ) => row.querySelector( '.lexbunker-no' )?.textContent === wanted ).click(), String( number ) );
		await expect( page.locator( '.lexbunker-opened' ) ).toContainText( `NYSCEF Doc. No. ${ number } ·`, { timeout: STEP_MS } );
	};
	/** Whether a link of that name is offered, under the page or in the words pane. */
	const offers = ( within, name ) => page.evaluate( ( [ selector, wanted ] ) => [ ...document.querySelectorAll( `${ selector } .lexbunker-link` ) ].some( ( b ) => b.textContent === wanted && !! b.offsetParent && getComputedStyle( b ).visibility === 'visible' ), [ within, name ] );
	const pressLink = ( within, name ) => page.evaluate( ( [ selector, wanted ] ) => {
		const button = [ ...document.querySelectorAll( `${ selector } .lexbunker-link` ) ].find( ( b ) => b.textContent === wanted );
		button.focus();
		button.click();
	}, [ within, name ] );
	/** How the reader's line says the paper was read, then whether "Check the words" is offered beside it. */
	const readSaid = async () => `${ ( await text( '.lexbunker-opened' ) ).split( ' · ' )[ 0 ] }${ ( await offers( '.lexbunker-read', 'Check the words' ) ) ? ' + Check the words' : '' }`;
	const wordsOpen = () => page.waitForFunction( () => document.querySelector( '.lexbunker-words-box' ).offsetParent, undefined, { timeout: STEP_MS } );
	const wordsShut = () => page.waitForFunction( () => ! document.querySelector( '.lexbunker-words' ).offsetParent, undefined, { timeout: STEP_MS } );
	const box = () => page.$eval( '.lexbunker-words-box', ( n ) => n.value );
	/** Types into the search box and waits for the list to answer: passages, or the line that says there are none. */
	const searchFor = async ( query ) => {
		await page.$eval( '.lexbunker-search', ( input ) => {
			input.value = '';
		} );
		await page.evaluate( () => document.querySelector( '.lexbunker-list' ).replaceChildren() );
		if ( query ) {
			await page.locator( '.lexbunker-search' ).pressSequentially( query );
		} else {
			await page.$eval( '.lexbunker-search', ( input ) => input.dispatchEvent( new Event( 'input' ) ) );
		}
		await page.waitForFunction( () => document.querySelector( '.lexbunker-list' ).children.length, undefined, { timeout: STEP_MS } );
		await quiet();
		return rows();
	};
	const boxes = () => page.evaluate( () => [ '.lexbunker-bar', '.lexbunker-read', '.lexbunker-viewer' ].map( ( selector ) => {
		const { x, y, width, height } = document.querySelector( selector ).getBoundingClientRect();
		return [ selector, x, y, width, height ].join( ' ' );
	} ).join( '; ' ) );
	/** What the scan's page read before it was touched, and where the bar and the reader were. */
	let original = '';
	let before = '';

	// The scan is read in the browser as the page opens.
	await page.waitForFunction( () => ! document.querySelector( '.lexbunker-row .is-unread' ) && ! document.querySelector( '.lexbunker-reading' ).textContent, undefined, { timeout: OCR_WAIT_MS } );
	await quiet();

	await test.step( 'offered', async () => {
		await openPaper( 5 );
		expect( await offers( '.lexbunker-read', 'Check the words' ), 'paper 5, which has a text layer, offers to check the words' ).toBe( false );
		expect( await text( '.lexbunker-opened' ) ).toMatch( /^NYSCEF Doc\. No\. 5 · DECISION \+ ORDER ON MOTION · \d+ pages?$/ );
		await openPaper( 9 );
		expect( await readSaid() ).toBe( 'Read by OCR + Check the words' );
	} );

	await test.step( 'opened', async () => {
		before = await boxes();
		await pressLink( '.lexbunker-read', 'Check the words' );
		await wordsOpen();
		original = await box();
		const open = await page.evaluate( () => {
			const doc = document.scrollingElement;
			const place = ( selector ) => JSON.stringify( document.querySelector( selector ).getBoundingClientRect() );
			return {
				over: Math.max( 0, doc.scrollWidth - window.innerWidth, doc.scrollHeight - window.innerHeight ),
				same: place( '.lexbunker-words' ) === place( '.lexbunker-browse' ),
				head: document.querySelector( '.lexbunker-words-head' ).textContent,
				at: document.querySelector( '.lexbunker-viewer' ).src.split( '#' )[ 1 ],
				focused: document.activeElement === document.querySelector( '.lexbunker-words-box' ),
			};
		} );
		// The PDF takes a moment to draw in its frame.
		await page.waitForTimeout( 1500 );
		await picture( page, 'words' );
		expect( original, 'the words OCR read' ).toMatch( /order/i );
		expect( original, 'the words OCR read' ).toMatch( /court/i );
		expect( { over: open.over, same: open.same, focused: open.focused }, "how far the page overflows, whether the words are where the list was, and whether the box has the caret" ).toEqual( { over: 0, same: true, focused: true } );
		expect( await boxes(), 'the bar and the reader' ).toBe( before );
		expect( open.head ).toMatch( /^Words on page 1 of 1NYSCEF Doc\. No\. 9/ );
		expect( open.at ).toMatch( /^page=1\b/ );
	} );

	await test.step( 'the Text control', async () => {
		await page.click( '.lexbunker-text-open' );
		for ( let press = 0; press < SHORTER_PRESSES; press++ ) {
			await page.click( '.lexbunker-text-panel button[aria-label="Shorter lines"]' );
		}
		const shown = await page.evaluate( () => {
			const at = ( selector ) => document.querySelector( selector ).getBoundingClientRect();
			const [ pane, panel, area ] = [ '.lexbunker-words', '.lexbunker-text-panel', '.lexbunker-words-box' ].map( at );
			// The rows of step buttons, size and line length; the colours' row has a select.
			const rows = [ ...document.querySelectorAll( '.lexbunker-text-row' ) ].filter( ( row ) => row.querySelector( 'button' ) ).map( ( row ) => row.querySelector( 'button' ).getBoundingClientRect() );
			return {
				expanded: document.querySelector( '.lexbunker-text-open' ).ariaExpanded,
				boxed: parseFloat( getComputedStyle( document.querySelector( '.lexbunker-text-open' ) ).borderTopWidth ) > 0,
				under: area.top >= panel.bottom,
				room: area.height,
				edge: Math.round( pane.right - area.right ),
				apart: rows[ 1 ].top - rows[ 0 ].bottom,
				scrolls: [ ...document.querySelectorAll( '.lexbunker-words, .lexbunker-words *' ) ].filter( ( node ) => /auto|scroll/.test( getComputedStyle( node ).overflowY ) ).map( ( node ) => node.className ),
			};
		} );
		expect( { expanded: shown.expanded, boxed: shown.boxed, under: shown.under, scrolls: shown.scrolls }, 'the opener says it is open and has a box as the page buttons do, the words begin under the control, and only the box of words scrolls' ).toEqual( { expanded: 'true', boxed: true, under: true, scrolls: [ 'lexbunker-words-box' ] } );
		expect( shown.room, 'the height the words keep with the control open' ).toBeGreaterThanOrEqual( WORDS_ROOM_PX );
		expect( shown.edge, "how far the box of words, and so its scrollbar, stops short of the pane's right edge at the shortest line" ).toBeLessThanOrEqual( PANE_BORDER_PX );
		expect( shown.apart, 'the room between the two rows of step buttons' ).toBeGreaterThanOrEqual( ROWS_APART_PX );
		for ( let press = 0; press < SHORTER_PRESSES; press++ ) {
			await page.click( '.lexbunker-text-panel button[aria-label="Longer lines"]' );
		}
		// Back at the longest line the button is marked unavailable and keeps the keyboard, two frames on, so Escape is still the control's.
		const kept = await page.evaluate( () => new Promise( ( done ) => requestAnimationFrame( () => requestAnimationFrame( () => done( `${ document.activeElement.ariaLabel } ${ document.activeElement.getAttribute( 'aria-disabled' ) }` ) ) ) ) );
		expect( kept, 'the keyboard after the last "Longer lines"' ).toBe( 'Longer lines true' );
		await page.keyboard.press( 'Escape' );
		expect( await page.evaluate( () => `${ document.querySelector( '.lexbunker-text-panel' ).hidden ? 'shut' : 'open' } | ${ document.querySelector( '.lexbunker-words' ).hidden ? 'pane shut' : 'pane open' } | ${ document.activeElement.textContent }` ), 'after Escape' ).toBe( 'shut | pane open | Text' );
		await page.focus( '.lexbunker-words-box' );
	} );

	await test.step( 'keys', async () => {
		await page.keyboard.press( 'ArrowDown' );
		await page.keyboard.press( 'ArrowDown' );
		await page.keyboard.type( '/' );
		const now = await page.evaluate( () => ( {
			typed: document.querySelector( '.lexbunker-words-box' ).value.includes( '/' ),
			focused: document.activeElement.className,
			chosen: document.querySelector( '.lexbunker-row.is-chosen .lexbunker-no' )?.textContent,
		} ) );
		expect( now, 'after two arrows down and "/"' ).toEqual( { typed: true, focused: 'lexbunker-words-box', chosen: '9' } );
	} );

	await test.step( 'saved', async () => {
		// A word of the page is typed over: the box is given the new words and told it was typed in, as a keystroke does.
		await page.$eval( '.lexbunker-words-box', ( area, [ was, word ] ) => {
			area.value = was.replace( /[A-Za-z]{4,}/, word );
			area.dispatchEvent( new Event( 'input', { bubbles: true } ) );
		}, [ original, MADE_UP ] );
		await expect( page.locator( '.lexbunker-saved' ) ).toHaveText( 'Saved', { timeout: STEP_MS } );
		expect( await offers( '.lexbunker-words', 'Put back what OCR read' ), 'saved, the pane offers to put back what OCR read' ).toBe( true );
		const scroll = await page.$eval( '.lexbunker-list', ( n ) => n.scrollTop );
		await pressLink( '.lexbunker-words', 'Done' );
		await wordsShut();
		const back = await page.evaluate( () => ( {
			chosen: document.querySelector( '.lexbunker-row.is-chosen .lexbunker-no' )?.textContent,
			scroll: document.querySelector( '.lexbunker-list' ).scrollTop,
			search: document.querySelector( '.lexbunker-search' ).value,
			rows: document.querySelectorAll( '.lexbunker-row' ).length,
		} ) );
		expect( back, 'what Done came back to' ).toEqual( { chosen: '9', scroll, search: '', rows: 11 } );
		expect( await boxes(), 'the bar and the reader' ).toBe( before );
		expect( await readSaid() ).toBe( 'Corrected + Check the words' );
		const hits = await searchFor( MADE_UP );
		expect( hits, 'pages found for the corrected word' ).toHaveLength( 1 );
		expect( hits[ 0 ] ).toContain( 'NYSCEF Doc. No. 9 at 1' );
	} );

	await test.step( 'told to an agent', async () => {
		const [ , called ] = await mcp( page, [ [ 'tools/call', { name: 'lexbunker-document', arguments: { case: String( roe.id ), number: 9 } } ] ] );
		const said = JSON.stringify( called.body.result || called.body ).replace( /\\/g, '' );
		expect( said ).toContain( '"read_by":"edited"' );
		expect( said ).toContain( MADE_UP );
	} );

	await test.step( 'put back', async () => {
		await searchFor( '' );
		await openPaper( 9 );
		await pressLink( '.lexbunker-read', 'Check the words' );
		await wordsOpen();
		const question = () => page.evaluate( () => {
			const dialog = document.querySelector( '.lexbunker-ask' );
			return dialog.matches( ':modal' ) ? `${ dialog.querySelector( 'h2' ).textContent } | ${ dialog.querySelector( 'p' ).textContent } | ${ document.activeElement.textContent }` : 'no question';
		} );
		// The question first, with the keyboard on "Keep it": Escape leaves the correction as it was.
		await pressLink( '.lexbunker-words', 'Put back what OCR read' );
		expect( await question() ).toMatch( /^Put back what OCR read on this page\? \| The words you typed for page \d+ will be lost and cannot be brought back\. The page goes back to the words OCR read\. \| Keep it$/ );
		await page.keyboard.press( 'Escape' );
		expect( `${ await question() } | ${ ( await box() ).includes( MADE_UP ) ? 'kept' : 'gone' } | ${ await page.evaluate( () => document.activeElement.textContent ) }`, 'after Escape' ).toBe( 'no question | kept | Put back what OCR read' );
		await pressLink( '.lexbunker-words', 'Put back what OCR read' );
		await page.keyboard.press( 'Tab' );
		await page.keyboard.press( 'Enter' );
		await expect.poll( box, { message: 'the box after putting back', timeout: STEP_MS } ).toBe( original );
		expect( await offers( '.lexbunker-words', 'Put back what OCR read' ), 'put back, the pane still offers to' ).toBe( false );
		await page.keyboard.press( 'Escape' );
		await wordsShut();
		expect( await readSaid() ).toBe( 'Read by OCR + Check the words' );
		expect( await searchFor( MADE_UP ), 'pages found for the correction' ).toHaveLength( 0 );
	} );

	// A changed file read again without a correction sets it aside (bin/scorecard.php reads one); here one is set aside as that reading leaves it, and put back from the pane (WCAG 3.3.6).
	await test.step( 'a correction set aside', async () => {
		const id = await page.evaluate( async ( caseId ) => {
			const { rest, nonce } = window.lexbunker;
			const { papers } = await ( await fetch( `${ rest }/papers${ rest.includes( '?' ) ? '&' : '?' }case=${ caseId }`, { headers: { 'X-WP-Nonce': nonce } } ) ).json();
			return papers.find( ( paper ) => paper.number === 9 ).id;
		}, roe.id );
		await page.goto( `${ site.url }/?${ SET_ASIDE }=${ id }:1`, { waitUntil: 'domcontentloaded' } );
		await page.waitForSelector( '.lexbunker-row', { timeout: STEP_MS } );
		await quiet();
		expect( ( await rows() ).some( ( row ) => /^9 .*correction set aside/.test( row ) ), 'the list marks paper 9' ).toBe( true );
		await openPaper( 9 );
		expect( await text( '.lexbunker-opened' ), 'the reader\'s line' ).toMatch( /^Read by OCR · 1 correction set aside · NYSCEF Doc\. No\. 9 ·/ );
		await pressLink( '.lexbunker-read', 'Check the words' );
		await wordsOpen();
		expect( { box: await box(), said: await text( '.lexbunker-saved' ), restore: await offers( '.lexbunker-words', 'Put back my earlier correction' ), putBack: await offers( '.lexbunker-words', 'Put back what OCR read' ) }, 'the pane on the page whose correction was set aside' ).toEqual( { box: original, said: 'Your earlier correction is set aside.', restore: true, putBack: false } );
		await picture( page, 'words-set-aside' );
		await pressLink( '.lexbunker-words', 'Put back my earlier correction' );
		await expect.poll( box, { message: 'the box after the earlier correction is put back', timeout: STEP_MS } ).toBe( SET_ASIDE_WORDS );
		expect( { said: await text( '.lexbunker-saved' ), restore: await offers( '.lexbunker-words', 'Put back my earlier correction' ), putBack: await offers( '.lexbunker-words', 'Put back what OCR read' ), on: await page.evaluate( () => document.activeElement.className ) }, 'the pane after it is put back' ).toEqual( { said: 'Your earlier correction is back.', restore: false, putBack: true, on: 'lexbunker-words-box' } );
		await pressLink( '.lexbunker-words', 'Done' );
		await wordsShut();
		expect( await readSaid() ).toBe( 'Corrected + Check the words' );
		expect( await text( '.lexbunker-opened' ) ).not.toMatch( /set aside/ );
	} );
} );
