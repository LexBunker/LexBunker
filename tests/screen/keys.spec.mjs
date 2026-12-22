/**
 * The screen driven by keys alone, and what the accessibility tree says of
 * it. Each test opens the made-up New York case afresh, with everything said
 * aloud from then on written down.
 */
import { test as base, expect, STEP_MS } from './site.mjs';
import { keysOf, listenTo, isOption, onSelector, onText } from './keys.mjs';

const MORE = '.lexbunker-more';
const dialog = '.lexbunker-connect';
/** The parts of the screen a dialog or a menu must leave where they were. */
const behind = [ '.lexbunker-bar', '.lexbunker-browse', '.lexbunker-read' ];
/** A word Help explains, the start of what it says of it, and the most presses of the down arrow that may be needed to reach it. */
const HELP_WORD = 'OCR';
const HELP_MEANS = /^Optical character recognition/;
const HELP_SCROLLS = 200;

/** A test here is given `keyed`: the page on this test's case, the keyboard's helpers and what has been said. */
const test = base.extend( {
	keyed: async ( { page, roe, quiet }, use ) => {
		await quiet();
		const heard = await listenTo( page );
		const keys = await keysOf( page );
		await use( {
			...keys,
			...heard,
			/** Where parts of the screen are, to tell whether something moved them. */
			places: ( selectors ) => page.evaluate( ( wanted ) => wanted.map( ( selector ) => {
				const { x, y, width, height } = document.querySelector( selector ).getBoundingClientRect();
				return [ selector, x, y, width, height ].join( ' ' );
			} ).join( '; ' ), selectors ),
			/** The list as it stands: which paper is chosen and what is in the reader. */
			listNow: () => page.evaluate( () => `${ document.querySelector( '.lexbunker-list' ).getAttribute( 'aria-activedescendant' ) } ${ document.querySelector( '.lexbunker-viewer' ).getAttribute( 'src' ) }` ),
			/** The row the list names as the one the keyboard is at: its spoken name, or why there is none. */
			activeRow: () => page.evaluate( () => {
				const id = document.querySelector( '.lexbunker-list' ).getAttribute( 'aria-activedescendant' );
				const row = id && document.getElementById( id );
				return row ? { name: row.ariaLabel || '', at: row.ariaRowIndex, of: document.querySelector( '.lexbunker-list' ).ariaRowCount } : { name: '', missing: id || 'no row' };
			} ),
			frameTitle: () => page.$eval( '.lexbunker-viewer', ( frame ) => frame.title ),
		} );
	},
} );

test( "A screen reader finds a main landmark headed by the case, the search, the papers and the document as named parts, and every paper as an option that names its parts", async ( { page, keyed } ) => {
	const { tree, frameTitle } = keyed;
	const said = await ( async () => {
		const nodes = await tree();
		const has = ( role, name ) => nodes.some( ( node ) => node.role === role && ( name === undefined || ( name instanceof RegExp ? name.test( node.name || '' ) : node.name === name ) ) );
		const lacks = [ [ 'main' ], [ 'search' ], [ 'region', 'Papers' ], [ 'region', 'Document' ], [ 'heading', /^Jane Q Roe/ ], [ 'grid', 'Papers' ] ].filter( ( [ role, name ] ) => ! has( role, name ) );
		if ( lacks.length ) {
			return `The accessibility tree has no ${ lacks.map( ( [ role, name ] ) => `${ role }${ name ? ` named ${ name }` : '' }` ).join( ', ' ) }.`;
		}
		if ( nodes.filter( ( node ) => node.role === 'heading' && node.level === 1 ).length !== 1 ) {
			return 'The page does not have exactly one level-1 heading.';
		}
		const options = ( await tree( '.lexbunker-list' ) ).filter( isOption ).map( ( node ) => node.name );
		const drawn = await page.$$eval( '.lexbunker-row', ( rows ) => rows.map( ( row ) => ( {
			name: row.ariaLabel || '',
			number: row.querySelector( '.lexbunker-no' ).textContent,
			filed: row.querySelector( '.lexbunker-filed' ).textContent,
			title: row.querySelector( '.lexbunker-title-text' ).textContent,
			pages: parseInt( row.querySelector( '.lexbunker-pages' ).textContent, 10 ) || 0,
			place: `${ row.ariaRowIndex } of ${ document.querySelector( '.lexbunker-list' ).ariaRowCount }`,
		} ) ) );
		if ( options.length !== 11 || options.join( '|' ) !== drawn.map( ( row ) => row.name ).join( '|' ) ) {
			return `The list's 11 papers are ${ options.length } options in the accessibility tree: ${ options.join( ' | ' ).slice( 0, 160 ) }`;
		}
		const unlabelled = drawn.filter( ( row, index ) =>
			row.place !== `${ index + 1 } of 11` ||
			! row.name.includes( row.title ) ||
			( row.number && ! row.name.startsWith( `Document ${ row.number }, ` ) ) ||
			( row.filed && ( row.name.includes( row.filed ) || ! /, filed [A-Z][a-z]+ \d{1,2}, \d{4}/.test( row.name ) ) ) ||
			( row.pages && ! new RegExp( `, ${ row.pages } pages?(,|$)` ).test( row.name ) )
		);
		if ( unlabelled.length ) {
			return `A row is said as "${ unlabelled[ 0 ].name }", ${ unlabelled[ 0 ].place }.`;
		}
		if ( ! drawn[ 4 ].name.startsWith( 'Document 5, DECISION + ORDER ON MOTION, filed May 20, 2024, ' ) ) {
			return `Paper 5 is said as "${ drawn[ 4 ].name }".`;
		}
		return ( await frameTitle() ) === 'No paper is open' ? true : `With nothing open the frame is titled "${ await frameTitle() }".`;
	} )();
	expect( said ).toBe( true );
} );

test( "By keys alone: \"/\" goes to search, the settled count is said once, the down arrow opens a found page, and the frame is titled with it", async ( { page, keyed, quiet } ) => {
	const { on, tree, spokenSo, spoken, hears, activeRow, frameTitle } = keyed;
	const said = await ( async () => {
		const from = await spokenSo();
		await page.keyboard.press( '/' );
		await on( 'After "/"', 'Search every page of this case' );
		await page.keyboard.type( 'temporary custody granted' );
		await page.waitForSelector( '.lexbunker-hit', { timeout: STEP_MS } );
		await quiet();
		const counts = ( await spoken( from ) ).filter( ( said ) => /^\d+ pages?$/.test( said ) );
		const shown = await page.$eval( '.lexbunker-count', ( n ) => n.textContent );
		if ( counts.length !== 1 || counts[ 0 ] !== shown ) {
			return `The list says "${ shown }"; said aloud while it was typed for: ${ ( await spoken( from ) ).join( ' | ' ) || 'nothing' }.`;
		}
		await page.keyboard.press( 'ArrowDown' );
		await page.waitForFunction( () => /#page=\d+/.test( document.querySelector( '.lexbunker-viewer' ).src ), undefined, { timeout: STEP_MS } );
		await on( 'With a found page opened by the down arrow', 'Search every page of this case' );
		const row = await activeRow();
		const title = await frameTitle();
		if ( ! /^NYSCEF Doc\. No\. \d+, page \d+, .+: .*(temporary|custody|granted)/i.test( row.name ) ) {
			return `The found page is said as "${ row.name }"${ row.missing ? ` (the list names ${ row.missing }, which is not in the page)` : '' }.`;
		}
		if ( ! /^NYSCEF Doc\. No\. \d+, page \d+$/.test( title ) || ! row.name.startsWith( `${ title }, ` ) ) {
			return `With "${ row.name.slice( 0, 60 ) }" open, the frame is titled "${ title }".`;
		}
		const found = ( await tree( '.lexbunker-list' ) ).filter( isOption );
		if ( ! found.length || found.some( ( node ) => ! / page \d+.*: /.test( node.name ) ) ) {
			return `The found pages are ${ found.length } options, said as: ${ found.map( ( node ) => node.name ).join( ' | ' ).slice( 0, 160 ) }`;
		}
		const cleared = await spokenSo();
		for ( let press = 0; press < 'temporary custody granted'.length; press++ ) {
			await page.keyboard.press( 'Backspace' );
		}
		await hears( cleared, /^11 files$/ );
		await on( 'With the search cleared', 'Search every page of this case' );
		return true;
	} )();
	expect( said ).toBe( true );
} );

test( "The More menu is a menu button: Enter opens it on its first item, the arrows, Home and End move among its items and not the list, Escape goes back to the button, and Tab closes it", async ( { page, keyed } ) => {
	const { on, pressTo, tree, places, listNow } = keyed;
	const said = await ( async () => {
		const still = await places( behind );
		await page.keyboard.press( 'ArrowDown' );
		await page.keyboard.press( 'ArrowDown' );
		const list = await listNow();
		await pressTo( 'Tab', onSelector, MORE );
		await on( 'Tabbed to the menu button', 'More' );
		const wired = await page.$eval( MORE, ( button ) => `${ button.getAttribute( 'aria-haspopup' ) } ${ button.getAttribute( 'aria-expanded' ) } ${ document.getElementById( button.getAttribute( 'aria-controls' ) )?.getAttribute( 'role' ) }` );
		if ( wired !== 'menu false menu' ) {
			return `The button's aria-haspopup, aria-expanded and what aria-controls names are "${ wired }".`;
		}
		await page.keyboard.press( 'Enter' );
		const walked = [ ( await on( 'With the menu opened by Enter' ) ).name ];
		for ( const key of [ 'ArrowDown', 'End', 'ArrowDown', 'ArrowUp', 'Home' ] ) {
			await page.keyboard.press( key );
			walked.push( ( await on( `After ${ key } in the menu` ) ).name );
		}
		if ( walked.join( ' > ' ) !== 'Read this folder again > Add a case… > Sign out > Read this folder again > Sign out > Read this folder again' ) {
			return `Enter, then down, End, down, up, Home went: ${ walked.join( ' > ' ) }.`;
		}
		const parts = ( await tree( '.lexbunker-menu' ) ).map( ( node ) => node.role );
		const open = await page.$eval( MORE, ( button ) => button.getAttribute( 'aria-expanded' ) );
		if ( open !== 'true' || parts[ 0 ] !== 'menu' || parts.filter( ( role ) => role === 'menuitem' ).length !== 7 || parts.filter( ( role ) => /separator|splitter/i.test( role ) ).length !== 2 ) {
			return `Open, the button says aria-expanded="${ open }" and the accessibility tree has: ${ parts.join( ', ' ) }.`;
		}
		if ( ( await listNow() ) !== list || ( await places( behind ) ) !== still ) {
			return `The menu's keys moved the list (${ list } became ${ await listNow() }) or the screen (${ still } became ${ await places( behind ) }).`;
		}
		await page.keyboard.press( 'Escape' );
		await on( 'After Escape', 'More' );
		if ( ! ( await page.$eval( '.lexbunker-menu', ( menu ) => menu.hidden ) ) ) {
			return 'Escape left the menu open.';
		}
		await page.keyboard.press( 'ArrowDown' );
		await on( 'With the menu opened by the down arrow', 'Read this folder again' );
		await page.keyboard.press( 'Tab' );
		const after = await on( 'After Tab in the menu' );
		const shut = await page.$eval( '.lexbunker-menu', ( menu ) => menu.hidden );
		return shut && after.name === 'Papers' && ( await listNow() ) === list ? true : `Tab left the menu ${ shut ? 'closed' : 'open' } with the keyboard on "${ after.name }", and the list at ${ await listNow() } (was ${ list }).`;
	} )();
	expect( said ).toBe( true );
} );

test( "By keys alone: \"Connect an agent…\" opens a dialog named by its heading with the keyboard on its one button, moves nothing, and Escape returns to the menu button", async ( { page, keyed } ) => {
	const { on, pressTo, dialogName, places } = keyed;
	const said = await ( async () => {
		const still = await places( behind );
		// Forward, round the end of the page to its start: back from the reader's line lies the PDF viewer's own toolbar.
		await pressTo( 'Tab', onSelector, MORE );
		await page.keyboard.press( 'Enter' );
		await pressTo( 'ArrowDown', onText, 'Connect an agent…' );
		await page.keyboard.press( 'Enter' );
		await page.waitForSelector( `${ dialog }[open]` );
		const named = await dialogName( dialog );
		if ( named.role !== 'dialog' || named.name !== 'Connect an agent' ) {
			return `The dialog is a ${ named.role } named "${ named.name }".`;
		}
		await on( 'With the dialog open', 'Make the settings for your agent' );
		if ( ( await places( behind ) ) !== still ) {
			return `The dialog moved the screen: ${ still } became ${ await places( behind ) }.`;
		}
		await page.keyboard.press( 'Escape' );
		await page.waitForFunction( ( selector ) => ! document.querySelector( selector ).open, dialog );
		await on( 'After Escape', 'More' );
		return true;
	} )();
	expect( said ).toBe( true );
} );

test( "By keys alone: \"Help…\" opens a dialog named by its heading with the keyboard on its text, the keys that scroll bring a word and what it means into view, and Escape returns to the menu button", async ( { page, keyed } ) => {
	const { on, pressTo, dialogName, places } = keyed;
	const said = await ( async () => {
		const still = await places( behind );
		const helpDialog = '.lexbunker-help';
		await pressTo( 'Tab', onSelector, MORE );
		await page.keyboard.press( 'Enter' );
		await pressTo( 'ArrowDown', onText, 'Help…' );
		await page.keyboard.press( 'Enter' );
		await page.waitForSelector( `${ helpDialog }[open]` );
		const named = await dialogName( helpDialog );
		if ( named.role !== 'dialog' || named.name !== 'Help' ) {
			return `The dialog is a ${ named.role } named "${ named.name }".`;
		}
		await on( 'With help open', 'Help' );
		if ( ( await places( behind ) ) !== still ) {
			return `The dialog moved the screen: ${ still } became ${ await places( behind ) }.`;
		}
		// The word and the whole of what it means, inside the part of the text that shows.
		const shown = () => page.evaluate( ( word ) => {
			const box = document.querySelector( '.lexbunker-help-box' ).getBoundingClientRect();
			const term = [ ...document.querySelectorAll( '.lexbunker-help-terms dt' ) ].find( ( dt ) => dt.textContent === word );
			const meaning = term?.nextElementSibling;
			const within = ( node ) => node.getBoundingClientRect().top >= box.top && node.getBoundingClientRect().bottom <= box.bottom;
			return term && meaning && within( term ) && within( meaning ) ? meaning.textContent : '';
		}, HELP_WORD );
		if ( await shown() ) {
			return `"${ HELP_WORD }" shows before any key is pressed, so the keys were not tried.`;
		}
		let meaning = '';
		for ( let press = 0; press < HELP_SCROLLS && ! meaning; press++ ) {
			await page.keyboard.press( 'ArrowDown' );
			await page.evaluate( () => new Promise( requestAnimationFrame ) );
			meaning = await shown();
		}
		if ( ! HELP_MEANS.test( meaning ) ) {
			return `After ${ HELP_SCROLLS } presses of the down arrow, "${ HELP_WORD }" and what it means ${ meaning ? `read "${ meaning }"` : 'are not in view' }.`;
		}
		await page.keyboard.press( 'Tab' );
		await on( 'After Tab from the text', 'Close' );
		await page.keyboard.press( 'Escape' );
		await page.waitForFunction( ( selector ) => ! document.querySelector( selector ).open, helpDialog );
		await on( 'After Escape', 'More' );
		return true;
	} )();
	expect( said ).toBe( true );
} );
