/**
 * What a paper is (assets/kinds.js): the control over the list that keeps it
 * to the papers of one kind, and the one under the open paper that says
 * what it is and lets a person say otherwise, each worked by the keyboard
 * alone on the made-up New York case.
 */
import { test, expect, STEP_MS } from './site.mjs';
import { mcp } from './agent.mjs';
import { listenTo } from './keys.mjs';

/** How long an answer let go late is given to reach the list, in milliseconds, before the list is looked at. */
const LATE_ANSWER_MS = 1000;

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

/** Opens the paper with a document number by pressing its row. */
const openNumber = async ( page, number ) => {
	await page.evaluate( ( wanted ) => [ ...document.querySelectorAll( '.lexbunker-row' ) ].find( ( row ) => row.querySelector( '.lexbunker-no' )?.textContent === wanted ).click(), String( number ) );
	await page.waitForFunction( ( wanted ) => document.querySelector( '.lexbunker-opened' ).textContent.includes( `Doc. No. ${ wanted } ·` ), number, { timeout: STEP_MS } );
};
/** Whether a request would write a kind. */
const writesKind = ( request ) => request.method() === 'POST' && /\/papers\/\d+\/kind/.test( decodeURIComponent( request.url() ) );

test( 'While a kind is being kept the control takes nothing more, the keyboard is left where the person has put it meanwhile, and a paper shown again as it was keeps a choice not yet set', async ( { page, roe } ) => {
	const writes = [];
	page.on( 'request', ( request ) => writesKind( request ) && writes.push( request.postData() ) );
	// The site's answer to a kind being set is held until the test lets it go.
	let letGo;
	const held = new Promise( ( done ) => ( letGo = done ) );
	await page.route( ( url ) => /\/papers\/\d+\/kind/.test( decodeURIComponent( url.href ) ), async ( route ) => {
		await held;
		await route.continue();
	} );
	await openNumber( page, 1 );
	await tabTo( page, SETTER );
	await page.keyboard.type( 'Trial witness' );
	await page.keyboard.press( 'Tab' );
	await page.keyboard.press( 'Enter' );
	await expect( page.locator( SETTER ) ).toBeDisabled();
	await expect( page.locator( SET ) ).toBeDisabled();
	// A second press, by a script as by a hand, asks nothing more.
	await page.evaluate( ( selector ) => document.querySelector( selector ).click(), SET );
	// The person goes on to the search box while the site answers.
	await page.focus( '.lexbunker-search' );
	letGo();
	await page.waitForFunction( ( selector ) => document.querySelector( selector ).selectedOptions[ 0 ].textContent === 'Trial witness list (set by you)' && ! document.querySelector( selector ).disabled, SETTER, { timeout: STEP_MS } );
	expect( writes ).toEqual( [ '{"kind":"trial-witness-list"}' ] );
	expect( await page.evaluate( () => document.activeElement.className ) ).toBe( 'lexbunker-search' );
	await expect( page.locator( BACK ) ).toBeEnabled();
	await page.unroute( ( url ) => /\/papers\/\d+\/kind/.test( decodeURIComponent( url.href ) ) );

	// The control by itself, as the screen makes it: a paper shown again unchanged keeps what was chosen and not set; one whose kind has changed starts afresh.
	const kept = await page.evaluate( async () => {
		const map = JSON.parse( document.querySelector( 'script[type="importmap"]' ).textContent ).imports;
		const { kindSetter } = await import( Object.keys( map ).find( ( address ) => address.endsWith( '/kinds.js' ) ) );
		const setter = kindSetter( () => {} );
		document.body.append( setter.node );
		const [ select, set ] = [ setter.node.querySelector( 'select' ), setter.node.querySelector( 'button' ) ];
		const paper = { id: 7, paper_kind: '', kind_source: '' };
		setter.show( paper );
		select.value = 'net-worth';
		select.dispatchEvent( new Event( 'change' ) );
		setter.show( { ...paper } );
		const again = `${ select.value } ${ set.disabled }`;
		setter.show( { ...paper, paper_kind: 'transcript', kind_source: 'pages' } );
		const changed = `${ select.value } ${ set.disabled }`;
		setter.node.remove();
		return [ again, changed ];
	} );
	expect( kept ).toEqual( [ 'net-worth false', 'transcript true' ] );
} );

test( 'A list kept to a kind stays true to its control: a paper of another kind asked for gives the whole list back, a kind set during a search makes the search again, and a paper whose pages change into a transcript is offered as a kind', async ( { page, roe } ) => {
	// An agent reads paper 1, a summons, which is no order, and paper 5, which is one.
	await mcp( page, [ 1, 5 ].map( ( number ) => [ 'tools/call', { name: 'lexbunker-document', arguments: { case: String( roe.id ), number } } ] ) );
	await page.waitForSelector( '.lexbunker-agent-line:not([hidden])', { state: 'attached', timeout: STEP_MS } );
	/** Opens a paper from the list of what the agent has read. */
	const openRead = async ( number ) => {
		await page.evaluate( () => document.querySelector( '.lexbunker-agent-line' ).click() );
		await page.waitForFunction( ( wanted ) => [ ...document.querySelectorAll( '.lexbunker-reads[open] .lexbunker-read-link' ) ].some( ( link ) => link.textContent.includes( `Doc. No. ${ wanted }` ) ), number, { timeout: STEP_MS } );
		await page.evaluate( ( wanted ) => [ ...document.querySelectorAll( '.lexbunker-reads .lexbunker-read-link' ) ].find( ( link ) => link.textContent.includes( `Doc. No. ${ wanted }` ) ).click(), number );
		await page.waitForFunction( ( wanted ) => document.querySelector( '.lexbunker-opened' ).textContent.includes( `Doc. No. ${ wanted } ·` ), number, { timeout: STEP_MS } );
	};
	await page.selectOption( FILTER, 'order' );
	await expect( page.locator( '.lexbunker-count' ) ).toHaveText( /^Order: \d+ of 11 files$/ );
	// During a search, a paper of the kind asked for ends the search and leaves the list kept to the kind.
	await page.locator( '.lexbunker-search' ).pressSequentially( 'custody' );
	await page.waitForFunction( () => /^Order: \d+ pages?$/.test( document.querySelector( '.lexbunker-count' ).textContent ), undefined, { timeout: STEP_MS } );
	await openRead( 5 );
	expect( await page.$eval( FILTER, ( select ) => select.value ) ).toBe( 'order' );
	await expect( page.locator( '.lexbunker-count' ) ).toHaveText( /^Order: \d+ of 11 files$/ );
	await expect( page.locator( '.lexbunker-row.is-chosen .lexbunker-no' ) ).toHaveText( '5' );
	const { spokenSo, spoken } = await listenTo( page );
	const before = await spokenSo();
	await openRead( 1 );
	// The list given back whole is said.
	expect( await spoken( before ) ).toContain( '11 files' );
	expect( await page.$eval( FILTER, ( select ) => select.value ) ).toBe( '' );
	await expect( page.locator( '.lexbunker-count' ) ).toHaveText( '11 files' );
	await expect( page.locator( '.lexbunker-row.is-chosen .lexbunker-no' ) ).toHaveText( '1' );

	// Under the Order filter a search finds paper 5; said to be none of the kinds, it leaves what was found.
	await openNumber( page, 5 );
	await page.selectOption( FILTER, 'order' );
	await page.locator( '.lexbunker-search' ).pressSequentially( 'temporary custody granted' );
	await page.waitForFunction( () => /^Order: \d+ pages?$/.test( document.querySelector( '.lexbunker-count' ).textContent ) && document.querySelector( '.lexbunker-hit' ), undefined, { timeout: STEP_MS } );
	expect( ( await page.$$eval( '.lexbunker-hit', ( hits ) => hits.map( ( hit ) => hit.textContent ) ) ).some( ( hit ) => hit.includes( 'Doc. No. 5 ' ) ) ).toBe( true );
	await page.selectOption( SETTER, 'none' );
	await page.click( SET );
	await page.waitForFunction( () => ! [ ...document.querySelectorAll( '.lexbunker-hit' ) ].some( ( hit ) => hit.textContent.includes( 'Doc. No. 5 ' ) ), undefined, { timeout: STEP_MS } );
	await expect( page.locator( '.lexbunker-count' ) ).toHaveText( /^Order: \d+ pages?$|^No page/ );
	// The paper's line still names the paper and what it now is: no refusal is written over it.
	await page.waitForFunction( ( selector ) => document.querySelector( selector ).selectedOptions[ 0 ].textContent === 'No kind (set by you)', SETTER, { timeout: STEP_MS } );
	await expect( page.locator( '.lexbunker-opened' ) ).toContainText( 'Doc. No. 5 ·' );
	// The last paper of the kind set to another: no kind is left to keep the search to, and the control says so.
	const orders = await page.$$eval( `${ FILTER } option`, ( options ) => options.map( ( option ) => option.textContent ).find( ( text ) => text.startsWith( 'Order (' ) ) );
	expect( orders ).toBe( 'Order (1)' );
	await page.fill( '.lexbunker-search', '' );
	await expect( page.locator( '.lexbunker-count' ) ).toHaveText( 'Order: 1 of 11 files' );
	const last = await page.$eval( '.lexbunker-row .lexbunker-no', ( node ) => node.textContent );
	await openNumber( page, last );
	await page.locator( '.lexbunker-search' ).pressSequentially( 'the' );
	await page.waitForFunction( () => /^Order: \d+ pages?$/.test( document.querySelector( '.lexbunker-count' ).textContent ), undefined, { timeout: STEP_MS } );
	await page.selectOption( SETTER, 'none' );
	await page.click( SET );
	await page.waitForFunction( ( selector ) => document.querySelector( selector ).value === '' && /^[\d,]+ pages?$/.test( document.querySelector( '.lexbunker-count' ).textContent ), FILTER, { timeout: STEP_MS } );
	expect( await page.$$eval( `${ FILTER } option`, ( options ) => options.map( ( option ) => option.value ) ) ).not.toContain( 'order' );
	// Both go back to what the court gives.
	await page.click( BACK );
	await page.waitForFunction( ( selector ) => [ ...document.querySelectorAll( `${ selector } option` ) ].some( ( option ) => option.textContent === 'Order (1)' ), FILTER, { timeout: STEP_MS } );
	await page.fill( '.lexbunker-search', '' );
	await expect( page.locator( '.lexbunker-count' ) ).toHaveText( '11 files' );
	await openNumber( page, 5 );
	await page.click( BACK );
	await page.waitForFunction( ( selector ) => [ ...document.querySelectorAll( `${ selector } option` ) ].some( ( option ) => option.textContent === 'Order (2)' ), FILTER, { timeout: STEP_MS } );
	await expect( page.locator( '.lexbunker-count' ) ).toHaveText( '11 files' );

	// A paper's pages change, here by a word corrected in the scan, and the site's answer is made to say the paper is now a transcript, as the site says when a page's words show it.
	await page.waitForFunction( () => ! document.querySelector( '.lexbunker-row .is-unread' ) && ! document.querySelector( '.lexbunker-reading' ).textContent, undefined, { timeout: 4 * STEP_MS } );
	expect( await page.$$eval( `${ FILTER } option`, ( options ) => options.map( ( option ) => option.value ) ) ).not.toContain( 'transcript' );
	await page.route( ( url ) => /\/papers\/\d+\/words\/\d+/.test( decodeURIComponent( url.href ) ), async ( route ) => {
		const answer = await route.fetch();
		const body = await answer.json();
		await route.fulfill( { response: answer, json: { ...body, paper: { ...body.paper, paper_kind: 'transcript', kind_source: 'pages' } } } );
	} );
	await openNumber( page, 9 );
	await page.evaluate( () => [ ...document.querySelectorAll( '.lexbunker-read button' ) ].find( ( button ) => button.textContent === 'Check the words' ).click() );
	await page.waitForFunction( () => document.querySelector( '.lexbunker-words-box' ).offsetParent && document.querySelector( '.lexbunker-words-box' ).value, undefined, { timeout: STEP_MS } );
	await page.$eval( '.lexbunker-words-box', ( area ) => {
		area.value += ' Roe';
		area.dispatchEvent( new Event( 'input', { bubbles: true } ) );
	} );
	await page.waitForFunction( ( selector ) => [ ...document.querySelectorAll( `${ selector } option` ) ].some( ( option ) => option.textContent === 'Transcript (1)' ), FILTER, { timeout: STEP_MS } );
	expect( await page.$eval( FILTER, ( select ) => select.value ) ).toBe( '' );
} );

test( 'A message removed while the list is kept to a kind leaves the list kept to it', async ( { page, roe } ) => {
	const mail = '.lexbunker-mail';
	await page.click( '.lexbunker-mail-open' );
	await page.waitForSelector( `${ mail }[open]` );
	await page.keyboard.type( 'sam@poe-law.example' );
	await page.keyboard.press( 'Enter' );
	await page.waitForFunction( ( selector ) => /^6 messages/.test( document.querySelector( `${ selector } .lexbunker-mail-note` ).textContent ), mail, { timeout: STEP_MS } );
	await page.evaluate( ( selector ) => [ ...document.querySelectorAll( `${ selector } .lexbunker-found-row` ) ].find( ( row ) => row.querySelector( '.lexbunker-found-subject' ).textContent === 'Hearing on the motion' ).querySelector( 'input' ).click(), mail );
	await page.click( `${ mail } .is-primary` );
	await page.waitForFunction( ( selector ) => /1 message added to this case/.test( document.querySelector( `${ selector } .lexbunker-mail-note` ).textContent ), mail, { timeout: STEP_MS } );
	await page.keyboard.press( 'Escape' );
	await page.waitForFunction( ( selector ) => ! document.querySelector( selector ).open, mail );

	// The message is opened, and stays open when the list is kept to the orders.
	await page.click( '.lexbunker-row.is-mail' );
	await page.waitForFunction( () => document.querySelector( '.lexbunker-message-text' )?.textContent, undefined, { timeout: STEP_MS } );
	await page.selectOption( FILTER, 'order' );
	const kept = await page.locator( '.lexbunker-count' ).textContent();
	// The PDF that came with the message is a file of the case while the message is in it.
	expect( kept ).toMatch( /^Order: \d+ of 12 files$/ );
	const orders = await page.locator( '.lexbunker-row' ).count();

	await page.evaluate( () => [ ...document.querySelectorAll( '.lexbunker-message button' ) ].find( ( button ) => button.textContent === 'Remove from this case' ).click() );
	await page.waitForFunction( () => document.querySelector( '.lexbunker-ask' )?.matches( ':modal' ) );
	await page.evaluate( () => [ ...document.querySelectorAll( '.lexbunker-ask button' ) ].find( ( button ) => button.textContent === 'Remove it' ).click() );
	await page.waitForFunction( () => ! document.querySelector( '.lexbunker-message-text' )?.offsetParent, undefined, { timeout: STEP_MS } );
	// The control still says Order, and so do the list and its count.
	expect( await page.$eval( FILTER, ( select ) => select.value ) ).toBe( 'order' );
	await expect( page.locator( '.lexbunker-count' ) ).toHaveText( kept.replace( 'of 12 files', 'of 11 files' ) );
	await expect( page.locator( '.lexbunker-row' ) ).toHaveCount( orders );
} );

test( 'A kind refused after another paper is opened is said and not written over that paper, an older answer to the same search does not put back what a newer one found, and a paper that leaves the kept kind during a search makes the search again', async ( { page, roe } ) => {
	const isKind = ( url ) => /\/papers\/\d+\/kind/.test( decodeURIComponent( url.href ) );
	const isOrderSearch = ( url ) => /\/papers\b/.test( decodeURIComponent( url.href ) ) && /[?&]q=[^&]/.test( decodeURIComponent( url.href ) ) && url.href.includes( 'paper_kind=order' );
	const { spokenSo, hears } = await listenTo( page );

	// The site refuses a kind, and its answer is held until paper 2 has been opened.
	let letGo;
	let held = new Promise( ( done ) => ( letGo = done ) );
	await page.route( isKind, async ( route ) => {
		await held;
		await route.fulfill( { status: 500, json: { code: 'refused', message: 'The kind could not be kept.' } } );
	} );
	await openNumber( page, 1 );
	await page.selectOption( SETTER, 'net-worth' );
	await page.click( SET );
	await openNumber( page, 2 );
	const before = await spokenSo();
	letGo();
	await hears( before, /The kind could not be kept\./, STEP_MS );
	await expect( page.locator( '.lexbunker-opened' ) ).toContainText( 'Doc. No. 2 ·' );
	await expect( page.locator( '.lexbunker-opened' ) ).not.toContainText( 'could not be kept' );
	// Refused for the paper still open, it is written in that paper's line.
	held = Promise.resolve();
	await page.waitForFunction( ( selector ) => ! document.querySelector( selector ).disabled, SETTER, { timeout: STEP_MS } );
	await page.selectOption( SETTER, 'net-worth' );
	await page.click( SET );
	await expect( page.locator( '.lexbunker-opened' ) ).toHaveText( 'The kind could not be kept.', { timeout: STEP_MS } );
	await page.unroute( isKind );

	// A search kept to the orders finds paper 5. It is asked again, and that answer, made while paper 5 was an order, is held.
	await openNumber( page, 5 );
	await page.selectOption( FILTER, 'order' );
	await page.locator( '.lexbunker-search' ).pressSequentially( 'temporary custody granted' );
	const hasFive = () => [ ...document.querySelectorAll( '.lexbunker-hit' ) ].some( ( hit ) => hit.textContent.includes( 'Doc. No. 5 ' ) );
	await page.waitForFunction( hasFive, undefined, { timeout: STEP_MS } );
	let holding = true;
	let answered;
	const late = new Promise( ( done ) => ( answered = done ) );
	held = new Promise( ( done ) => ( letGo = done ) );
	await page.route( isOrderSearch, async ( route ) => {
		if ( ! holding ) {
			return route.continue();
		}
		holding = false;
		const answer = await route.fetch();
		await held;
		await route.fulfill( { response: answer } );
		answered();
	} );
	await page.selectOption( FILTER, '' );
	await page.selectOption( FILTER, 'order' );
	// Paper 5 is said to be no kind: the search made again does not find it, and the held answer, let go after, does not bring it back.
	await page.selectOption( SETTER, 'none' );
	await page.click( SET );
	await page.waitForFunction( () => ! [ ...document.querySelectorAll( '.lexbunker-hit' ) ].some( ( hit ) => hit.textContent.includes( 'Doc. No. 5 ' ) ), undefined, { timeout: STEP_MS } );
	expect( holding ).toBe( false );
	letGo();
	await late;
	await page.waitForTimeout( LATE_ANSWER_MS );
	expect( await page.evaluate( hasFive ) ).toBe( false );
	await page.unroute( isOrderSearch );
	await page.click( BACK );
	await page.waitForFunction( hasFive, undefined, { timeout: STEP_MS } );

	// Paper 9 is a scan and an order. Its pages change, here by a word corrected, and the site's answer is made to say it is no longer one: the search is made again without it.
	await page.fill( '.lexbunker-search', '' );
	await page.selectOption( FILTER, '' );
	await expect( page.locator( '.lexbunker-count' ) ).toHaveText( '11 files' );
	await page.waitForFunction( () => ! document.querySelector( '.lexbunker-row .is-unread' ) && ! document.querySelector( '.lexbunker-reading' ).textContent, undefined, { timeout: 4 * STEP_MS } );
	await openNumber( page, 9 );
	await expect( page.locator( `${ SETTER } option:checked` ) ).toHaveText( /^Order \(/ );
	await page.selectOption( FILTER, 'order' );
	await page.locator( '.lexbunker-search' ).pressSequentially( 'the' );
	await page.waitForFunction( () => /^Order: \d+ pages?$/.test( document.querySelector( '.lexbunker-count' ).textContent ), undefined, { timeout: STEP_MS } );
	const searches = [];
	page.on( 'request', ( request ) => isOrderSearch( new URL( request.url() ) ) && searches.push( request.url() ) );
	await page.route( ( url ) => /\/papers\/\d+\/words\/\d+/.test( decodeURIComponent( url.href ) ), async ( route ) => {
		const answer = await route.fetch();
		const body = await answer.json();
		await route.fulfill( { response: answer, json: { ...body, paper: { ...body.paper, paper_kind: '', kind_source: '' } } } );
	} );
	await page.evaluate( () => [ ...document.querySelectorAll( '.lexbunker-read button' ) ].find( ( button ) => button.textContent === 'Check the words' ).click() );
	await page.waitForFunction( () => document.querySelector( '.lexbunker-words-box' ).offsetParent && document.querySelector( '.lexbunker-words-box' ).value, undefined, { timeout: STEP_MS } );
	await page.$eval( '.lexbunker-words-box', ( area ) => {
		area.value += ' Roe';
		area.dispatchEvent( new Event( 'input', { bubbles: true } ) );
	} );
	await page.waitForFunction( ( selector ) => [ ...document.querySelectorAll( `${ selector } option` ) ].some( ( option ) => option.textContent === 'Order (1)' ), FILTER, { timeout: STEP_MS } );
	await expect.poll( () => searches.length, { timeout: STEP_MS } ).toBe( 1 );
	expect( await page.$eval( FILTER, ( select ) => select.value ) ).toBe( 'order' );
} );
