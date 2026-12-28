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
const chooserDialog = '.lexbunker-dialog:not(.lexbunker-connect)';
/** The most presses of the down arrow that may be needed to reach a folder among those every test has copied. */
const FOLDER_PRESSES = 200;
/** The most presses of Tab that may be needed to pass through the PDF viewer's own toolbar. */
const VIEWER_PRESSES = 24;
/** How long the scan in the made-up case may take to be read in the browser. */
const OCR_WAIT_MS = 4 * 60 * 1000;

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
		if ( open !== 'true' || parts[ 0 ] !== 'menu' || parts.filter( ( role ) => role === 'menuitem' ).length !== 10 || parts.filter( ( role ) => /separator|splitter/i.test( role ) ).length !== 2 ) {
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
		// What follows the menu is the control over the list, which keeps it to one kind of paper.
		return shut && after.name === 'Papers shown' && ( await listNow() ) === list ? true : `Tab left the menu ${ shut ? 'closed' : 'open' } with the keyboard on "${ after.name }", and the list at ${ await listNow() } (was ${ list }).`;
	} )();
	expect( said ).toBe( true );
} );

test( "Which LexBunker this is shows at the foot of the More menu and of Help as quiet text, not an item: the arrows and Tab pass it by, a screen reader does not list it among the items, and it does not widen the menu", async ( { page, keyed } ) => {
	const { pressTo, tree } = keyed;
	const said = await ( async () => {
		const version = await page.evaluate( () => window.lexbunker.version );
		if ( ! /^LexBunker \d+\.\d+\.\d+(?: \([0-9a-f]{7}\))?$/.test( version || '' ) ) {
			return `The page was given "${ version }" as the version.`;
		}
		await pressTo( 'Tab', onSelector, MORE );
		await page.keyboard.press( 'Enter' );
		const line = await page.$eval( '.lexbunker-menu', ( menu ) => {
			const last = menu.lastElementChild;
			return { text: last.textContent, shown: !! last.getClientRects().length, plain: ! last.matches( '[role], [tabindex], a, button' ) && last.tabIndex < 0 };
		} );
		if ( line.text !== version || ! line.shown || ! line.plain ) {
			return `The menu's last part says "${ line.text }", is ${ line.shown ? '' : 'not ' }shown and is ${ line.plain ? '' : 'not ' }plain text.`;
		}
		// Round the whole menu and once more, by the arrows and by Tab from each place: the keyboard never rests on the line.
		const items = await page.$$eval( '.lexbunker-menu [role="menuitem"]', ( all ) => all.length );
		for ( let step = 0; step <= items; step++ ) {
			await page.keyboard.press( 'ArrowDown' );
			if ( await page.evaluate( () => document.activeElement.matches( '.lexbunker-version' ) ) ) {
				return 'The down arrow reached the version line.';
			}
		}
		await page.keyboard.press( 'End' );
		await page.keyboard.press( 'Tab' );
		if ( await page.evaluate( () => document.activeElement.matches( '.lexbunker-version' ) || ! document.querySelector( '.lexbunker-menu' ).hidden ) ) {
			return 'Tab from the last item went to the version line or left the menu open.';
		}
		await page.focus( MORE );
		await page.keyboard.press( 'Enter' );
		const itemNames = ( await tree( '.lexbunker-menu' ) ).filter( ( node ) => node.role === 'menuitem' ).map( ( node ) => node.name );
		if ( itemNames.some( ( name ) => name.includes( 'LexBunker' ) ) ) {
			return `A screen reader lists the version among the items: ${ itemNames.join( ', ' ) }.`;
		}
		const widths = await page.$eval( '.lexbunker-menu', ( menu ) => {
			const shown = menu.getBoundingClientRect().width;
			menu.lastElementChild.hidden = true;
			const without = menu.getBoundingClientRect().width;
			menu.lastElementChild.hidden = false;
			return { shown, without };
		} );
		if ( widths.shown !== widths.without ) {
			return `The version line widens the menu from ${ widths.without } to ${ widths.shown }.`;
		}
		await pressTo( 'ArrowDown', onText, 'Help…' );
		await page.keyboard.press( 'Enter' );
		await page.waitForSelector( '.lexbunker-help[open]' );
		const foot = await page.$eval( '.lexbunker-help .lexbunker-dialog-row .lexbunker-version', ( node ) => ( { text: node.textContent, shown: !! node.getClientRects().length } ) );
		if ( foot.text !== version || ! foot.shown ) {
			return `Help's foot says "${ foot.text }" and is ${ foot.shown ? '' : 'not ' }shown.`;
		}
		// From the text Tab goes on to Close, past the line.
		await page.keyboard.press( 'Tab' );
		const next = await page.evaluate( () => document.activeElement.textContent );
		await page.keyboard.press( 'Escape' );
		return next === 'Close' ? true : `Tab from Help's text went to "${ next }", not Close.`;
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

test( "By keys alone: \"Add a case…\" opens a named dialog on the folder list, the path and each folder say what they are, opening a folder says what it holds, and the added case takes the keyboard to its papers", async ( { page, keyed, copyFolder } ) => {
	const { on, pressTo, tree, dialogName, spokenSo, spoken, hears, places } = keyed;
	const said = await ( async () => {
		// A folder of this test's own to add, a copy of the made-up federal case's.
		const mine = copyFolder( 'pacer' );
		const still = await places( behind );
		// Forward, round the end of the page to its start: back from the reader's line lies the PDF viewer's own toolbar.
		await pressTo( 'Tab', onSelector, MORE );
		await page.keyboard.press( 'Enter' );
		await pressTo( 'ArrowDown', onText, 'Add a case…' );
		const opening = await spokenSo();
		await page.keyboard.press( 'Enter' );
		await page.waitForSelector( `${ chooserDialog }[open]` );
		const named = await dialogName( chooserDialog );
		if ( named.role !== 'dialog' || named.name !== 'Add a case' ) {
			return `The dialog is a ${ named.role } named "${ named.name }".`;
		}
		await hears( opening, / folders?, [\d,]+ PDFs? here$/ );
		await on( 'With the chooser open', /^Folders in |, folder$/ );
		// To the folder the made-up cases are in: a part of the path when the chooser opened below it, and a folder of the list when it opened above.
		const up = await spokenSo();
		await pressTo( 'Shift+Tab', onText, 'cases' );
		await on( 'Shift+Tabbed to "cases"', /^cases(, folder)?$/ );
		await page.keyboard.press( 'Enter' );
		await hears( up, /^cases: \d+ folders, 0 PDFs here$/ );
		const first = await on( 'With "cases" opened from the path', /, folder$/ );
		const path = await page.$eval( '.lexbunker-crumbs', ( crumbs ) => crumbs.ariaLabel );
		const listed = ( await tree( '.lexbunker-folders' ) );
		if ( path !== 'You are in: Computer, cases' || first.role !== 'button' || listed[ 0 ].role !== 'list' || listed[ 0 ].name !== 'Folders in cases' || ! listed.some( ( node ) => node.role === 'button' && node.name === 'nyscef, 11 PDFs, folder' ) ) {
			return `The path says "${ path }"; the keyboard is on a ${ first.role }; the folders are a ${ listed[ 0 ].role } named "${ listed[ 0 ].name }" holding: ${ listed.filter( ( node ) => node.role === 'button' ).map( ( node ) => node.name ).join( ' | ' ) }.`;
		}
		if ( ( await places( behind ) ) !== still ) {
			return `The dialog moved the screen: ${ still } became ${ await places( behind ) }.`;
		}
		const into = await spokenSo();
		await pressTo( 'ArrowDown', ( name ) => document.activeElement.ariaLabel?.startsWith( name ), mine, FOLDER_PRESSES );
		await on( 'Arrowed down the folders', `${ mine }, 8 PDFs, folder` );
		await page.keyboard.press( 'Enter' );
		await hears( into, new RegExp( `^${ mine }: 0 folders, 8 PDFs here$` ) );
		await on( 'With a folder that holds no folders open', `Folders in ${ mine }` );
		await pressTo( 'Tab', onSelector, `${ chooserDialog } .is-primary` );
		await on( 'Tabbed to the button', 'Add this folder · 8 PDFs' );
		const adding = await spokenSo();
		await page.keyboard.press( 'Enter' );
		await page.waitForFunction( ( selector ) => ! document.querySelector( selector ).open && document.querySelectorAll( '.lexbunker-row' ).length === 8, chooserDialog, { timeout: STEP_MS } );
		await on( 'With the case added', 'Papers' );
		await hears( adding, /^The folder has been read\.$/ );
		const said = await spoken( adding );
		const heading = await page.evaluate( () => [ document.querySelector( 'h1.lexbunker-hidden' ).textContent, document.querySelector( '.lexbunker-case' ).selectedOptions[ 0 ].textContent ] );
		if ( ! said.includes( '8 files' ) || ! said.some( ( line ) => line.startsWith( 'Reading the folder' ) ) || said.filter( ( line ) => line.startsWith( 'Reading the folder' ) ).length > 2 ) {
			return `While the case was added and read, this was said: ${ said.join( ' | ' ) }.`;
		}
		if ( ! heading[ 0 ] || heading[ 0 ] !== heading[ 1 ] ) {
			return `The page's heading is "${ heading[ 0 ] }" and the open case is "${ heading[ 1 ] }".`;
		}
		return ( await places( behind ) ) === still ? true : `Adding the case moved the screen: ${ still } became ${ await places( behind ) }.`;
	} )();
	expect( said ).toBe( true );
} );

test( "A failure is said at once: a folder that cannot be opened interrupts with the reason", async ( { page, keyed } ) => {
	const { on, pressTo, spokenSo, places } = keyed;
	const said = await ( async () => {
		const still = await places( behind );
		const from = await spokenSo();
		// The site refuses the next folder asked for, as it does a folder that has gone.
		await page.route( ( url ) => /lexbunker\/v1\/folders/.test( decodeURIComponent( url.href ) ), ( route ) => route.fulfill( { status: 404, contentType: 'application/json', body: JSON.stringify( { message: 'That folder cannot be opened.' } ) } ) );
		await pressTo( 'Tab', onSelector, MORE );
		await page.keyboard.press( 'Enter' );
		await pressTo( 'ArrowDown', onText, 'Add a case…' );
		await page.keyboard.press( 'Enter' );
		await page.waitForFunction( ( at ) => window.spoken.slice( at ).some( ( one ) => one.urgent ), from, { timeout: STEP_MS } );
		const urgent = await page.evaluate( ( at ) => window.spoken.slice( at ).filter( ( one ) => one.urgent ).map( ( one ) => one.text ), from );
		await on( 'With the refusal showing' );
		await page.keyboard.press( 'Escape' );
		await page.waitForFunction( ( selector ) => ! document.querySelector( selector ).open, chooserDialog );
		await on( 'After Escape', 'More' );
		return urgent.join( ' | ' ) === 'That folder cannot be opened.' ? true : `Said at once: ${ urgent.join( ' | ' ) || 'nothing' }.`;
	} )();
	expect( said ).toBe( true );
} );

test( "By keys alone: a scanned paper is opened, \"Check the words\" puts the keyboard in the words, \"Saved\" is said, and Done or Escape returns to \"Check the words\"", async ( { page, keyed, quiet } ) => {
	const { on, pressTo, tree, spokenSo, hears, activeRow, frameTitle } = keyed;
	const said = await ( async () => {
		// The reader's frame says when a PDF has loaded in it, so that Tab is pressed through a viewer that has all of its toolbar.
		await page.$eval( '.lexbunker-viewer', ( frame ) => frame.addEventListener( 'load', () => ( frame.dataset.loaded = frame.getAttribute( 'src' ) ) ) );
		// The scan is read in the browser as the page opens; its row then says so.
		await page.waitForFunction( () => ! document.querySelector( '.lexbunker-row .is-unread' ) && ! document.querySelector( '.lexbunker-reading' ).textContent, undefined, { timeout: OCR_WAIT_MS } );
		await quiet();
		// Tab to the papers, where nine presses of the down arrow are paper 9.
		await pressTo( 'Tab', onSelector, '.lexbunker-list' );
		for ( let press = 0; press < 9; press++ ) {
			await page.keyboard.press( 'ArrowDown' );
		}
		await page.waitForFunction( () => document.querySelector( '.lexbunker-opened' ).textContent.includes( 'NYSCEF Doc. No. 9 ·' ), undefined, { timeout: STEP_MS } );
		await page.waitForFunction( () => {
			const frame = document.querySelector( '.lexbunker-viewer' );
			return frame.dataset.loaded === frame.getAttribute( 'src' );
		}, undefined, { timeout: STEP_MS } );
		await quiet();
		const row = await activeRow();
		if ( ( await frameTitle() ) !== 'NYSCEF Doc. No. 9, page 1' || ! /^Document 9, .*, read by OCR$/.test( row.name ) ) {
			return `With paper 9 open the frame is titled "${ await frameTitle() }" and its row is said as "${ row.name }".`;
		}
		await on( 'With paper 9 chosen by the arrows', 'Papers' );
		await pressTo( 'Tab', onText, 'Check the words', VIEWER_PRESSES );
		await on( 'Tabbed to the reader\'s line', 'Check the words' );
		await page.keyboard.press( 'Enter' );
		await page.waitForFunction( () => document.querySelector( '.lexbunker-words-box' ).offsetParent, undefined, { timeout: STEP_MS } );
		await on( 'With the words open', 'The words on this page' );
		const nodes = await tree();
		if ( ! nodes.some( ( node ) => node.role === 'region' && node.name === 'Words' ) || ! nodes.some( ( node ) => node.role === 'heading' && /^Words on page 1 of 1$/.test( node.name ) ) ) {
			return 'The words pane is not a region named Words with a heading that says which page it holds.';
		}
		const from = await spokenSo();
		await page.keyboard.type( 'zz ' );
		await hears( from, /^Saved$/ );
		await pressTo( 'Tab', onText, 'Done' );
		await on( 'Tabbed to Done', 'Done' );
		await page.keyboard.press( 'Enter' );
		await page.waitForFunction( () => ! document.querySelector( '.lexbunker-words' ).offsetParent, undefined, { timeout: STEP_MS } );
		await on( 'After Done', 'Check the words' );
		const corrected = await activeRow();
		if ( ! /, corrected$/.test( corrected.name ) ) {
			return `After a correction paper 9 is said as "${ corrected.name }".`;
		}
		await page.keyboard.press( 'Enter' );
		await page.waitForFunction( () => document.querySelector( '.lexbunker-words-box' ).offsetParent, undefined, { timeout: STEP_MS } );
		await on( 'With the words open again', 'The words on this page' );
		await page.keyboard.press( 'Escape' );
		await page.waitForFunction( () => ! document.querySelector( '.lexbunker-words' ).offsetParent, undefined, { timeout: STEP_MS } );
		await on( 'After Escape', 'Check the words' );
		return true;
	} )();
	expect( said ).toBe( true );
} );

test( "By keys alone, what the screen shows is also said, once it has settled and never as a failure: a page put back as OCR read it and saved again, how many pages a search found, that no page uses the words, and how many files the case holds when the search is cleared", async ( { page, keyed, quiet } ) => {
	const { on, pressTo, spokenSo, spoken, hears } = keyed;
	const said = await ( async () => {
		/** How many times a line was said since a place in the list of what was. */
		const times = async ( since, line ) => ( await spoken( since ) ).filter( ( said ) => said === line ).length;
		// The scan, once it has been read in the browser, opened by keys and corrected, so that there is a correction to put back.
		await page.waitForFunction( () => ! document.querySelector( '.lexbunker-row .is-unread' ) && ! document.querySelector( '.lexbunker-reading' ).textContent, undefined, { timeout: OCR_WAIT_MS } );
		await quiet();
		await page.$eval( '.lexbunker-viewer', ( frame ) => frame.addEventListener( 'load', () => ( frame.dataset.loaded = frame.getAttribute( 'src' ) ) ) );
		await pressTo( 'Tab', onSelector, '.lexbunker-list' );
		for ( let press = 0; press < 9; press++ ) {
			await page.keyboard.press( 'ArrowDown' );
		}
		await page.waitForFunction( () => {
			const frame = document.querySelector( '.lexbunker-viewer' );
			return document.querySelector( '.lexbunker-opened' ).textContent.includes( 'NYSCEF Doc. No. 9 ·' ) && frame.dataset.loaded === frame.getAttribute( 'src' );
		}, undefined, { timeout: STEP_MS } );
		await quiet();
		await pressTo( 'Tab', onText, 'Check the words', VIEWER_PRESSES );
		await page.keyboard.press( 'Enter' );
		await page.waitForFunction( () => document.querySelector( '.lexbunker-words-box' ).offsetParent, undefined, { timeout: STEP_MS } );
		const first = await spokenSo();
		await page.keyboard.type( 'zz ' );
		await hears( first, /^Saved$/ );
		await quiet();
		const from = await spokenSo();
		await pressTo( 'Tab', onText, 'Put back what OCR read' );
		await page.keyboard.press( 'Enter' );
		// Putting back asks first, with the keyboard on "Keep it": the answer that puts it back is the next button.
		await page.waitForFunction( () => document.querySelector( '.lexbunker-ask' )?.matches( ':modal' ), undefined, { timeout: STEP_MS } );
		await page.keyboard.press( 'Tab' );
		await on( 'With the question asked', 'Put it back' );
		await page.keyboard.press( 'Enter' );
		await hears( from, /^Put back as OCR read it$/ );
		await on( 'With the page put back', 'The words on this page' );
		// The correction is made again, so the paper is left as it was found.
		const again = await spokenSo();
		await page.keyboard.type( 'zz ' );
		await hears( again, /^Saved$/ );
		await quiet();
		if ( ( await times( from, 'Put back as OCR read it' ) ) !== 1 || ( await times( again, 'Saved' ) ) !== 1 ) {
			return `In the words pane this was said: ${ ( await spoken( from ) ).join( ' | ' ) }.`;
		}
		await page.keyboard.press( 'Escape' );
		await page.waitForFunction( () => ! document.querySelector( '.lexbunker-words' ).offsetParent, undefined, { timeout: STEP_MS } );

		const finding = await spokenSo();
		await page.keyboard.press( '/' );
		await on( 'After "/"', 'Search every page of this case' );
		await page.keyboard.type( 'temporary custody' );
		await page.waitForSelector( '.lexbunker-hit', { timeout: STEP_MS } );
		await quiet();
		const found = await page.$eval( '.lexbunker-count', ( n ) => n.textContent );
		const counts = ( await spoken( finding ) ).filter( ( said ) => /^[\d,]+ pages?$/.test( said ) );
		if ( counts.length !== 1 || counts[ 0 ] !== found ) {
			return `The list says "${ found }"; said while it was searched: ${ ( await spoken( finding ) ).join( ' | ' ) || 'nothing' }.`;
		}

		/** Empties the search box a key at a time, as a reader would. */
		const empty = async ( typed ) => {
			for ( let press = 0; press < typed.length; press++ ) {
				await page.keyboard.press( 'Backspace' );
			}
		};
		await empty( 'temporary custody' );
		const none = await spokenSo();
		await page.keyboard.type( 'zzqxv' );
		await page.waitForSelector( '.lexbunker-list .lexbunker-empty', { timeout: STEP_MS } );
		await quiet();
		if ( ( await times( none, 'No page uses those words.' ) ) !== 1 ) {
			return `With no page found this was said: ${ ( await spoken( none ) ).join( ' | ' ) || 'nothing' }.`;
		}

		const cleared = await spokenSo();
		await empty( 'zzqxv' );
		await page.waitForFunction( () => document.querySelector( '.lexbunker-search' ).value === '' && document.querySelector( '.lexbunker-row' ), undefined, { timeout: STEP_MS } );
		await quiet();
		const files = await page.$eval( '.lexbunker-count', ( n ) => n.textContent );
		if ( ! /^[\d,]+ files?/.test( files ) || ( await times( cleared, files ) ) !== 1 ) {
			return `With the search cleared the list says "${ files }"; said: ${ ( await spoken( cleared ) ).join( ' | ' ) || 'nothing' }.`;
		}
		const urgent = await page.evaluate( ( at ) => window.spoken.slice( at ).filter( ( one ) => one.urgent ).map( ( one ) => one.text ), from );
		if ( urgent.length ) {
			return `Said as a failure, which interrupts: ${ urgent.join( ' | ' ) }.`;
		}
		return true;
	} )();
	expect( said ).toBe( true );
} );
