/**
 * What an agent has read, as the screen shows it: the mark lit while it
 * reads, the line beside it, and the list the line opens.
 *
 * The site keeps one list of what was read, for every case, so the test
 * clears it as it begins; tests of one worker run one after another.
 */
import { test, expect, STEP_MS } from './site.mjs';
import { mcp } from './agent.mjs';

/** The window the screen is measured in, and put back to after a narrower one. */
const WINDOW = { width: 1000, height: 560 };
/** Milliseconds between two of the screen's asks for what an agent has read (ASK_MS in assets/reads.js), and the longest the mark may stay lit after an answer: the reading's own seconds, one ask and the end of a pass. */
const READS_ASK_MS = 3000;
const READS_DARK_MS = 20 * 1000;
/** How long what is said after the list is cleared may take to settle. */
const QUIET_WAIT_MS = 30 * 1000;

test( "An answer given over MCP lights the mark's slots within one ask and writes what was read beside it; the slots are still for someone who asked for less movement and go dark when the reading stops; the line opens a named list whose page opens the paper at that page and which is cleared from inside it; what the screen itself reads lights nothing", async ( { page, roe, addCase }, testInfo ) => {
	const said = await ( async () => {
		const signed = ( method, query = '' ) => page.evaluate( async ( [ how, asked ] ) => {
			const { rest, nonce } = window.lexbunker;
			const response = await fetch( `${ rest }/reads${ asked ? ( rest.includes( '?' ) ? '&' : '?' ) + asked : '' }`, { method: how, headers: { 'X-WP-Nonce': nonce } } );
			return { status: response.status, body: await response.json() };
		}, [ method, query ] );
		// The slots are the mark's red, which is a lighter red on the dark screen: red is the most of the colour by a clear margin either way.
		const isRed = ( colour ) => {
			const [ r, g, b ] = ( colour.match( /\d+/g ) || [] ).map( Number );
			return r > 150 && r - g > 60 && r - b > 60;
		};
		const bar = () => page.evaluate( () => {
			const holder = document.querySelector( '.lexbunker-agent' );
			const line = holder.querySelector( '.lexbunker-agent-line' );
			const slots = [ ...holder.querySelectorAll( '.lexbunker-slot' ) ].map( ( slot ) => getComputedStyle( slot ) );
			return {
				reading: holder.classList.contains( 'is-reading' ),
				line: line.hidden ? null : line.textContent,
				sweeps: slots.map( ( style ) => style.animationName ).join( ' ' ),
				lit: slots.map( ( style ) => style.opacity ).join( ' ' ),
				red: slots[ 0 ].fill,
			};
		} );
		await signed( 'DELETE' );
		await roe.open( 11 );
		// What the screen itself reads is not an agent's reading: a paper opened and a search made here leave the bar as it was.
		await page.click( '.lexbunker-row' );
		await page.evaluate( async () => {
			const { rest, nonce } = window.lexbunker;
			await fetch( `${ rest }/papers${ rest.includes( '?' ) ? '&' : '?' }case=${ document.querySelector( '.lexbunker-case' ).value }&q=custody`, { headers: { 'X-WP-Nonce': nonce } } );
		} );
		await page.waitForTimeout( READS_ASK_MS + 500 );
		const idle = await bar();
		if ( idle.reading || idle.line !== null || idle.lit !== '0 0 0' || ( await signed( 'GET' ) ).body.kept !== 0 ) {
			return `With nothing read by an agent the bar is ${ JSON.stringify( idle ) }.`;
		}
		await page.screenshot( { path: testInfo.outputPath( 'reads-idle.png' ) } );
		// A paper of more than one page, so that opening it at its page can be told from opening it: in this test's case when it holds one, and otherwise in another of this test's own.
		const longIn = ( caseId ) => page.evaluate( async ( id ) => {
			const { rest, nonce } = window.lexbunker;
			const ask = async ( path ) => ( await fetch( rest + path, { headers: { 'X-WP-Nonce': nonce } } ) ).json();
			const mark = rest.includes( '?' ) ? '&' : '?';
			const held = ( await ask( '/cases' ) ).find( ( one ) => one.id === id );
			const paper = ( await ask( `/papers${ mark }case=${ id }` ) ).papers.find( ( one ) => one.pages > 1 && ! one.mail && ! one.missing );
			return paper ? { case: id, name: held.name, here: String( id ) === document.querySelector( '.lexbunker-case' ).value, id: paper.id, number: paper.number, file: paper.file, cite: paper.cite } : null;
		}, caseId );
		let long = await longIn( roe.id );
		if ( ! long ) {
			const other = await addCase( 'pacer' );
			await roe.open( 11 );
			long = await longIn( other );
		}
		if ( ! long ) {
			return 'No made-up case holds a paper of more than one page to read.';
		}
		const call = ( name, args ) => [ 'tools/call', { name, arguments: args } ];
		const answers = await mcp( page, [
			call( 'lexbunker-search', { case: String( long.case ), query: 'the' } ),
			call( 'lexbunker-document', { case: String( long.case ), page: 2, ...( long.number === null ? { file: long.file } : { number: long.number } ) } ),
		] );
		const page2 = JSON.parse( answers[ 2 ]?.body?.result?.content?.[ 0 ]?.text || '{}' );
		if ( ! page2.cite ) {
			return `The document tool answered ${ JSON.stringify( answers[ 2 ]?.body ).slice( 0, 160 ) }.`;
		}
		try {
			await page.waitForFunction( () => document.querySelector( '.lexbunker-agent.is-reading' ), undefined, { timeout: READS_ASK_MS + 2000 } );
		} catch ( e ) {
			return `${ ( READS_ASK_MS + 2000 ) / 1000 } s after an answer over MCP the bar is ${ JSON.stringify( await bar() ) }.`;
		}
		// The screen may have asked between the agent's two answers, and then says the search until it asks again.
		await page.waitForFunction( ( line ) => document.querySelector( '.lexbunker-agent-line' ).textContent === line, `Your agent is reading ${ page2.cite }`, { timeout: READS_ASK_MS + 2000 } ).catch( () => {} );
		const lit = await bar();
		if ( lit.line !== `Your agent is reading ${ page2.cite }` || lit.sweeps !== 'lexbunker-slot-1 lexbunker-slot-2 lexbunker-slot-3' || ! isRed( lit.red ) ) {
			return `While the agent reads the bar is ${ JSON.stringify( lit ) }.`;
		}
		// Mid-pass, with every slot lit.
		await page.waitForFunction( () => [ ...document.querySelectorAll( '.lexbunker-slot' ) ].every( ( slot ) => Number( getComputedStyle( slot ).opacity ) > 0.9 ), undefined, { timeout: STEP_MS } );
		await page.screenshot( { path: testInfo.outputPath( 'reads-active.png' ) } );
		await page.emulateMedia( { reducedMotion: 'reduce' } );
		const still = await bar();
		await page.emulateMedia( { reducedMotion: null } );
		if ( ! still.reading || still.sweeps !== 'none none none' || still.lit !== '1 1 1' ) {
			return `Asked for less movement, the bar is ${ JSON.stringify( still ) }.`;
		}
		try {
			await page.waitForFunction( () => ! document.querySelector( '.lexbunker-agent.is-reading' ), undefined, { timeout: READS_DARK_MS } );
		} catch ( e ) {
			return `${ READS_DARK_MS / 1000 } s after the answer the mark is still lit.`;
		}
		const dark = await bar();
		if ( dark.line !== 'Your agent last read less than a minute ago' || dark.lit !== '0 0 0' ) {
			return `After the reading stopped the bar is ${ JSON.stringify( dark ) }.`;
		}
		// The line is a button: Enter on it opens the list, named by its heading, with the keyboard on Close.
		await page.focus( '.lexbunker-agent-line' );
		await page.keyboard.press( 'Enter' );
		await page.waitForFunction( () => document.querySelector( '.lexbunker-reads[open] .lexbunker-reads-row' ), undefined, { timeout: STEP_MS } );
		const listed = await page.evaluate( () => {
			const dialog = document.querySelector( '.lexbunker-reads' );
			return {
				name: document.getElementById( dialog.getAttribute( 'aria-labelledby' ) )?.textContent,
				on: document.activeElement.textContent,
				rows: [ ...dialog.querySelectorAll( '.lexbunker-reads-row' ) ].map( ( row ) => `${ row.children[ 1 ].tagName } ${ row.children[ 1 ].textContent } | ${ row.children[ 2 ].textContent }` ),
				wide: dialog.scrollWidth > dialog.clientWidth || document.documentElement.scrollWidth > window.innerWidth,
			};
		} );
		// A line says what was done, under a heading that says whose doing it is, and names its case only when that is not the open one.
		const elsewhere = long.here ? '' : long.name;
		const rowsWanted = [ `BUTTON Read ${ page2.cite } | ${ elsewhere }`, `SPAN Searched “the” | ${ elsewhere }` ];
		if ( listed.name !== 'What your agent has read' || listed.on !== 'Close' || listed.wide || JSON.stringify( listed.rows ) !== JSON.stringify( rowsWanted ) ) {
			return `The list is ${ JSON.stringify( listed ) }.`;
		}
		await page.screenshot( { path: testInfo.outputPath( 'reads-panel.png' ) } );
		await page.setViewportSize( { width: 375, height: 667 } );
		const narrow = await page.evaluate( () => {
			const dialog = document.querySelector( '.lexbunker-reads' );
			const box = dialog.getBoundingClientRect();
			// The list itself, as the Mail dialog is judged: the screen under it was never made for a window this narrow.
			return dialog.scrollWidth > dialog.clientWidth || box.left < 0 || box.right > window.innerWidth;
		} );
		await page.setViewportSize( WINDOW );
		if ( narrow ) {
			return 'At 375 wide the list runs off its side.';
		}
		// The page the agent read opens at that page, in its own case.
		await page.click( '.lexbunker-read-link' );
		try {
			await page.waitForFunction( ( id ) => ! document.querySelector( '.lexbunker-reads' ).open && ( document.querySelector( '.lexbunker-viewer' ).getAttribute( 'src' ) || '' ).includes( `/file/${ id }` ) && /#page=2\b/.test( document.querySelector( '.lexbunker-viewer' ).getAttribute( 'src' ) ), long.id, { timeout: STEP_MS } );
		} catch ( e ) {
			return `Pressing the page the agent read left the reader on "${ await page.$eval( '.lexbunker-viewer', ( frame ) => frame.getAttribute( 'src' ) ) }" with the list ${ ( await page.$eval( '.lexbunker-reads', ( d ) => d.open ) ) ? 'open' : 'closed' }.`;
		}
		const shown = await page.evaluate( () => `${ document.querySelector( '.lexbunker-case' ).value } ${ document.activeElement.className }` );
		if ( shown !== `${ long.case } lexbunker-list` ) {
			return `The page opened with the case and the keyboard at "${ shown }".`;
		}
		// Cleared from inside the list, with the question asked in the buttons' place and no dialog of the browser's.
		let asked = '';
		page.once( 'dialog', ( box ) => {
			asked = box.message();
			box.dismiss();
		} );
		await page.click( '.lexbunker-agent-line' );
		await page.waitForFunction( () => document.querySelector( '.lexbunker-reads[open] .lexbunker-reads-row' ), undefined, { timeout: STEP_MS } );
		const buttons = () => page.$$eval( '.lexbunker-reads .lexbunker-dialog-row button', ( nodes ) => nodes.filter( ( node ) => ! node.hidden ).map( ( node ) => node.textContent ).join( ', ' ) );
		const before = await buttons();
		await page.click( '.lexbunker-reads .lexbunker-dialog-row button' );
		const question = `${ await buttons() } | ${ await page.$eval( '.lexbunker-reads .lexbunker-said', ( node ) => node.textContent ) } | ${ await page.evaluate( () => document.activeElement.textContent ) }`;
		if ( before !== 'Clear the list, Close' || question !== 'Keep it, Clear it, Close | Clear all 2 lines? This cannot be undone. | Keep it' || asked ) {
			return `Clearing offered "${ before }", then "${ question }"${ asked ? `, and the browser asked "${ asked }"` : '' }.`;
		}
		await page.keyboard.press( 'Tab' );
		await page.keyboard.press( 'Enter' );
		await page.waitForFunction( () => ! document.querySelector( '.lexbunker-reads .lexbunker-reads-row' ), undefined, { timeout: STEP_MS } );
		// The rows go first; what is said and where the keyboard is put follow, and are looked at once they have settled or the wait runs out.
		await page.waitForFunction( () => document.querySelector( '.lexbunker-reads .lexbunker-said' ).textContent === 'The list is cleared.' && document.activeElement.textContent === 'Close', undefined, { timeout: QUIET_WAIT_MS } ).catch( () => {} );
		const cleared = await page.evaluate( () => ( {
			none: ! document.querySelector( '.lexbunker-reads-none' ).hidden,
			said: document.querySelector( '.lexbunker-reads .lexbunker-said' ).textContent,
			on: document.activeElement.textContent,
			line: document.querySelector( '.lexbunker-agent-line' ).hidden,
		} ) );
		const kept = ( await signed( 'GET' ) ).body.kept;
		await page.keyboard.press( 'Escape' );
		return cleared.none && cleared.said === 'The list is cleared.' && cleared.on === 'Close' && cleared.line && kept === 0 ? true : `Cleared, the list is ${ JSON.stringify( cleared ) } and the site keeps ${ kept } lines.`;
	} )();
	expect( said ).toBe( true );
} );
