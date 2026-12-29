#!/usr/bin/env node
/**
 * Accessibility check of the explorer, against a site from `node bin/try.mjs`:
 *
 *   node bin/a11y-check.mjs http://127.0.0.1:9472/
 *
 * Two parts. axe-core (WCAG 2.0 to 2.2, A to AAA, and its best practices)
 * is run on the screen in each state a reader can reach: the list, a paper
 * open, the words pane with its text control, the More menu, each dialog, the
 * question a folder of several cases asks, and the list of what is not here yet.
 * Then a walk by keyboard: Tab reaches every control and comes back round
 * with focus showing at each stop, each dialog opens from the keyboard,
 * keeps focus inside, and closes with Escape with focus back where it was.
 * Prints PASS or FAIL for each; exits 1 if any failed.
 *
 * CHROME names the browser; the macOS Chrome is the default.
 */
import { createRequire } from 'node:module';
import { readdirSync, readFileSync } from 'node:fs';
import { dirname, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';

const here = dirname( fileURLToPath( import.meta.url ) );
const require = createRequire( resolve( here, '../package.json' ) );
const puppeteer = require( 'puppeteer-core' );
const axeSource = readFileSync( require.resolve( 'axe-core/axe.min.js' ), 'utf8' );
const chrome = process.env.CHROME || '/Applications/Google Chrome.app/Contents/MacOS/Google Chrome';
const [ url ] = process.argv.slice( 2 );
if ( ! url ) {
	console.error( 'Usage: node bin/a11y-check.mjs <url>' );
	process.exit( 2 );
}

const VIEWPORT = { width: 1000, height: 560 };
const BOOT_MS = 120000;
const SETTLE_MS = 400;
/** Longer than the pause before a tip shows. */
const TIP_WAIT = 700;
const NARROW = { width: 320, height: 568 };
/** The most presses of "Larger text" there can be, from the first size to the last. */
const MAX_TEXT_STEPS = 8;
/** The most Tab presses a walk may take before the screen is called a trap: far more than the screen has controls. */
const MAX_TABS = 80;
/** Presses of Tab inside an open dialog to prove focus stays in it. */
const DIALOG_TABS = 30;
/** What axe is asked to check: every level of WCAG 2.x it has rules for, and its own best practices. */
const AXE_TAGS = [ 'wcag2a', 'wcag2aa', 'wcag2aaa', 'wcag21a', 'wcag21aa', 'wcag22aa', 'best-practice' ];
/** Rules left out, each for a reason. The PDF frame is the browser's, and the court's pages are not ours. */
const AXE_OFF = {};

/**
 * A made-up address nobody writes from, kept for a moment so the list of kept
 * addresses has a row to look at. It is not the one bin/reflow-check.mjs keeps:
 * the two run side by side on the same case, and one letting go of an address
 * the other still looks at took the other's row away.
 */
const KEPT_ADDRESS = 'nobody-a11y@kept.example';
const wait = ( ms ) => new Promise( ( done ) => setTimeout( done, ms ) );
const results = [];
const report = ( name, problem ) => {
	results.push( ! problem );
	console.log( `${ problem ? 'FAIL' : 'PASS' } ${ name }${ problem ? ` -- ${ problem }` : '' }` );
};

/** Rules axe keeps out of its default sets, or that wcag tags do not cover, run for 2.5.3 (a name holds the visible words) and 2.4.9 (links of one name go to one place). */
const AXE_CRITERION_RULES = [ 'label-content-name-mismatch', 'identical-links-same-purpose', 'link-name' ];
/** What each state showed, for the criteria that are judged over every state: its words, links and the order of its text and of its Tab stops. */
const samples = [];
/** What axe found for the criteria rules, over every state. */
const extras = [];
/** Link names that say nothing of where the link goes. */
const VAGUE_LINK = /^(click here|here|link|this|more|read more|learn more|go|click)\.?$/i;
/** Words that point at a thing by where it lies, its shape or its colour (1.3.3). */
const SENSORY = /\b(above|below|to the (left|right)|on the (left|right)|at the (top|bottom)|(red|green|blue|yellow|orange)\b|round (button|icon)|square (button|icon)|circle[ds]?\b)/i;
/** How far, in pixels, a block may sit above the one before it in the source and still be the same line of the layout. */
const SAME_LINE = 4;

/** Runs in the page: the headings a screen reader lists now, outside any dialog, as "h2 Papers". A heading kept off screen for a screen reader is listed too. */
const headingsNow = () => [ ...document.querySelectorAll( 'h1, h2, h3, h4, h5, h6, [role="heading"]' ) ]
	.filter( ( node ) => ! node.closest( '[hidden], [inert], dialog' ) && node.getClientRects().length )
	.map( ( node ) => `h${ node.ariaLevel || node.tagName.slice( 1 ) } ${ node.textContent.replace( /\s+/g, ' ' ).trim() }` );
/** What the headings list of a state lacks: one h1 first, no level skipped, and a heading of each section named. */
const outlineFault = ( headings, wanted ) => {
	const levels = headings.map( ( heading ) => Number( heading[ 1 ] ) );
	const skipped = levels.findIndex( ( level, at ) => at > 0 && level > levels[ at - 1 ] + 1 );
	return [
		levels[ 0 ] !== 1 || levels.filter( ( level ) => level === 1 ).length !== 1 ? 'not one h1 first' : '',
		skipped > 0 ? `${ headings[ skipped ] } skips a level` : '',
		...wanted.filter( ( pattern ) => ! headings.some( ( heading ) => pattern.test( heading ) ) ).map( ( pattern ) => `no heading like ${ pattern }` ),
	].filter( Boolean ).join( ', ' );
};
/** Each state's headings, and what is wrong with them, for the 2.4.10 item. */
const outlines = [];
const outline = async ( page, state, wanted ) => {
	const headings = await page.evaluate( headingsNow );
	const fault = outlineFault( headings, wanted );
	outlines.push( fault ? `${ state }: ${ fault } (${ headings.join( ' | ' ).slice( 0, 160 ) })` : '' );
};

/** Runs in the page: what is on screen now, for the checks that read every state. */
const sampleScreen = ( SAME_LINE ) => {
	const shown = ( node ) => {
		const box = node.getBoundingClientRect();
		const style = getComputedStyle( node );
		return box.width > 0 && box.height > 0 && style.visibility !== 'hidden' && ! node.closest( '[hidden], [inert], dialog:not([open])' ) && ! node.closest( '.lexbunker-tip-popup' );
	};
	const named = ( node ) => ( node.getAttribute( 'aria-label' ) || node.textContent || '' ).replace( /\s+/g, ' ' ).trim();
	const all = [ ...document.querySelectorAll( 'body *' ) ].filter( shown );
	const top = [ ...document.querySelectorAll( 'dialog[open]' ) ].pop();
	const inScope = ( node ) => ! top || top.contains( node );
	// A menu or panel opens beside its button and lies over the page, so where it sits is not its place in the reading order: it follows its button in the source, which is its place in the Tab order.
	const scoped = all.filter( ( node ) => inScope( node ) && ! node.closest( '.lexbunker-menu, .lexbunker-text-panel, [popover]' ) );
	// Words: text nodes' own text, and the names and tips the screen carries.
	const words = scoped.flatMap( ( node ) => [
		...[ ...node.childNodes ].filter( ( n ) => n.nodeType === 3 ).map( ( n ) => n.textContent.trim() ),
		node.getAttribute( 'aria-label' ) || '',
		node.getAttribute( 'data-tip' ) || '',
	] ).filter( Boolean );
	const links = scoped.filter( ( node ) => node.matches( 'a[href], [role="link"]' ) ).map( ( node ) => ( { name: named( node ), href: node.getAttribute( 'href' ) || '' } ) );
	// Reading order: the blocks that hold text, in source order; each must lie after the one before it, below it or in a column further right.
	// A block scrolled out of a box that scrolls is not where it is read: it lies beyond the box's edge until the box is scrolled to it.
	const inView = ( node ) => {
		const box = node.getBoundingClientRect();
		for ( let up = node.parentElement; up && up !== document.body; up = up.parentElement ) {
			if ( /(auto|scroll|hidden)/.test( getComputedStyle( up ).overflowY ) ) {
				const edge = up.getBoundingClientRect();
				if ( box.bottom <= edge.top || box.top >= edge.bottom ) {
					return false;
				}
			}
		}
		return true;
	};
	const blocks = scoped.filter( ( node ) => [ ...node.childNodes ].some( ( n ) => n.nodeType === 3 && n.textContent.trim() ) && ! node.closest( 'iframe, [aria-hidden="true"]' ) && getComputedStyle( node ).position !== 'fixed' && inView( node ) );
	const misordered = [];
	for ( let i = 1; i < blocks.length; i++ ) {
		const a = blocks[ i - 1 ].getBoundingClientRect();
		const b = blocks[ i ].getBoundingClientRect();
		if ( b.top < a.top - SAME_LINE && b.left < a.right - SAME_LINE && ! blocks[ i - 1 ].contains( blocks[ i ] ) && ! blocks[ i ].contains( blocks[ i - 1 ] ) ) {
			misordered.push( `"${ named( blocks[ i ] ).slice( 0, 25 ) }" (${ Math.round( b.left ) },${ Math.round( b.top ) }) after "${ named( blocks[ i - 1 ] ).slice( 0, 25 ) }" (${ Math.round( a.left ) },${ Math.round( a.top ) }) in ${ top ? 'a dialog' : 'the page' }` );
		}
	}
	// Tab order: no positive tabindex, and the stops in source order lie in reading order too.
	const stops = scoped.filter( ( node ) => node.matches( 'a[href], button, input, select, textarea, [tabindex]' ) && node.tabIndex >= 0 && ! node.disabled );
	const positive = stops.filter( ( node ) => node.tabIndex > 0 ).map( named );
	// Two stops in one box that scrolls are compared where they lie, scrolled out or not. A stop scrolled out of a box that the other stop is not in is met at that box's edge, where the box is, and not where it would lie were the box as tall as what it holds: its place is kept within each such box.
	const placed = ( node, other ) => {
		const box = node.getBoundingClientRect();
		let top = box.top;
		for ( let up = node.parentElement; up && up !== document.body && ! up.contains( other ); up = up.parentElement ) {
			if ( /(auto|scroll|hidden)/.test( getComputedStyle( up ).overflowY ) ) {
				const edge = up.getBoundingClientRect();
				top = Math.min( Math.max( top, edge.top ), edge.bottom );
			}
		}
		return { top, left: box.left, right: box.right };
	};
	const backwards = [];
	for ( let i = 1; i < stops.length; i++ ) {
		const a = placed( stops[ i - 1 ], stops[ i ] );
		const b = placed( stops[ i ], stops[ i - 1 ] );
		if ( b.top < a.top - SAME_LINE && b.left < a.right - SAME_LINE ) {
			backwards.push( `"${ named( stops[ i ] ).slice( 0, 25 ) }" (${ Math.round( b.left ) },${ Math.round( b.top ) }) after "${ named( stops[ i - 1 ] ).slice( 0, 25 ) }" (${ Math.round( a.left ) },${ Math.round( a.top ) })` );
		}
	}
	return { words, links, misordered, positive, backwards, dialog: !! top };
};

/** Runs axe on the page as it is, and says what it found in one line, or nothing. */
const axeFinds = async ( page ) => {
	await page.evaluate( axeSource );
	samples.push( await page.evaluate( sampleScreen, SAME_LINE ) );
	const extra = await page.evaluate( async ( rules ) => {
		const { violations } = await window.axe.run( document, { runOnly: { type: 'rule', values: rules }, iframes: false } );
		return violations.map( ( v ) => `${ v.id } on ${ v.nodes.length }: ${ v.nodes[ 0 ].target.join( ' ' ).slice( 0, 70 ) }` );
	}, AXE_CRITERION_RULES );
	if ( extra.length ) {
		extras.push( ...extra );
	}
	const found = await page.evaluate(
		async ( tags, off ) => {
			const rules = Object.fromEntries( Object.keys( off ).map( ( id ) => [ id, { enabled: false } ] ) );
			const { violations } = await window.axe.run( document, { runOnly: { type: 'tag', values: tags }, rules, iframes: false } );
			return violations.map( ( v ) => `${ v.id } (${ v.impact }) on ${ v.nodes.length }: ${ v.nodes[ 0 ].target.join( ' ' ).slice( 0, 70 ) }` );
		},
		AXE_TAGS,
		AXE_OFF
	);
	return found.join( '; ' );
};

/** What the keyboard is on, and whether it shows: a ring, or the caret of a text box. The PDF's frame is the browser's own viewer, which shows focus itself. */
const focusNow = () => {
	const node = document.activeElement;
	if ( ! node || node === document.body ) {
		return { name: '', ring: true, body: true };
	}
	const style = getComputedStyle( node );
	const ring = node.tagName === 'IFRAME' || ( style.outlineStyle !== 'none' && parseFloat( style.outlineWidth ) > 0 ) || /^(INPUT|TEXTAREA)$/.test( node.tagName ) || style.boxShadow !== 'none';
	return { name: `${ node.tagName.toLowerCase() }${ node.className ? `.${ String( node.className ).split( ' ' )[ 0 ] }` : '' }${ node.id }`, ring };
};

const browser = await puppeteer.launch( { executablePath: chrome, headless: true } );
try {
	const page = await browser.newPage();
	// The scorecard hands over the sign-in of its own page, as the cookies of its browser.
	if ( process.env.LEXBUNKER_COOKIES ) {
		await browser.setCookie( ...JSON.parse( process.env.LEXBUNKER_COOKIES ) );
	}
	await page.setViewport( VIEWPORT );
	await page.goto( url, { waitUntil: 'networkidle2', timeout: BOOT_MS } );
	await page.waitForSelector( '.lexbunker-row', { timeout: BOOT_MS } );
	await wait( SETTLE_MS );

	/** Presses a key and lets the screen answer. */
	const press = async ( key ) => {
		await page.keyboard.press( key );
		await wait( SETTLE_MS / 4 );
	};
	/** Puts the keyboard on a thing by a selector, and presses Enter there. */
	const activate = async ( selector ) => {
		await page.$eval( selector, ( node ) => node.focus() );
		await press( 'Enter' );
		await wait( SETTLE_MS );
	};
	const dialogOpen = () => page.evaluate( () => [ ...document.querySelectorAll( 'dialog' ) ].some( ( d ) => d.open ) );
	const openItem = async ( words ) => {
		await activate( '.lexbunker-more-wrap > button' );
		await page.evaluate( ( w ) => [ ...document.querySelectorAll( '.lexbunker-menu [role="menuitem"]' ) ].find( ( i ) => i.textContent.includes( w ) )?.focus(), words );
		await press( 'Enter' );
		await wait( SETTLE_MS );
	};

	// --- axe, state by state ---
	report( 'axe: the list', await axeFinds( page ) );
	await outline( page, 'the list', [ /^h2 Papers$/ ] );

	await page.evaluate( () => document.querySelector( '.lexbunker-row' ).click() );
	await wait( SETTLE_MS * 2 );
	report( 'axe: a paper open', await axeFinds( page ) );
	await outline( page, 'a paper open', [ /^h2 Papers$/, /^h2 (?!Papers$)\S/ ] );
	// The found passages, from a word every made-up case uses.
	await page.evaluate( () => {
		const box = document.querySelector( '.lexbunker-search' );
		box.value = 'court';
		box.dispatchEvent( new Event( 'input', { bubbles: true } ) );
	} );
	await page.waitForSelector( '.lexbunker-hit', { timeout: SETTLE_MS * 20 } ).catch( () => {} );
	await outline( page, 'pages found', [ /^h2 Pages found$/ ] );
	await page.evaluate( () => {
		const box = document.querySelector( '.lexbunker-search' );
		box.value = '';
		box.dispatchEvent( new Event( 'input', { bubbles: true } ) );
	} );
	await page.waitForSelector( '.lexbunker-row:not(.lexbunker-hit)', { timeout: SETTLE_MS * 20 } ).catch( () => {} );

	// The list kept to one kind, in the first case that has one (a federal case has none): the control over the list and the one under the open paper are both in the page.
	const firstCase = await page.$eval( 'select.lexbunker-case', ( select ) => select.value ).catch( () => null );
	const keepToKind = () => page.evaluate( () => {
		const select = document.querySelector( '.lexbunker-filter select' );
		// A kind's own choice: the Trial set's begins with a colon, which no kind's name does.
		const kind = [ ...( select?.options || [] ) ].find( ( option ) => option.value && ! option.value.startsWith( ':' ) )?.value;
		if ( kind ) {
			select.value = kind;
			select.dispatchEvent( new Event( 'change' ) );
		}
		return Boolean( kind );
	} );
	/** Shows another case, and waits until its list and what it asked the site for are in. */
	const chooseCase = async ( value ) => {
		await page.select( 'select.lexbunker-case', value );
		await page.waitForNetworkIdle( { idleTime: SETTLE_MS * 2, timeout: SETTLE_MS * 40 } ).catch( () => {} );
		await page.waitForSelector( '.lexbunker-row', { timeout: BOOT_MS } ).catch( () => {} );
		await wait( SETTLE_MS );
	};
	let keptTo = await keepToKind();
	if ( ! keptTo && firstCase !== null ) {
		for ( const value of await page.$$eval( 'select.lexbunker-case option', ( options ) => options.map( ( option ) => option.value ) ) ) {
			if ( value === firstCase ) {
				continue;
			}
			await chooseCase( value );
			if ( await keepToKind() ) {
				keptTo = true;
				break;
			}
		}
	}
	await wait( SETTLE_MS );
	if ( keptTo ) {
		await page.evaluate( () => document.querySelector( '.lexbunker-row' )?.click() );
		await wait( SETTLE_MS * 2 );
		keptTo = await page.evaluate( () => Boolean( document.querySelector( '.lexbunker-kind-of' )?.getClientRects().length ) );
	}
	report( 'axe: the list kept to one kind', keptTo ? await axeFinds( page ) : 'no case has a kind to keep the list to, or the open paper does not say what it is' );
	// The same case's list kept to the Trial set, with the button beside the open paper's kind that adds it or takes it out.
	const keptToTrial = keptTo && await page.evaluate( () => {
		const select = document.querySelector( '.lexbunker-filter select' );
		if ( ! [ ...select.options ].some( ( option ) => option.value === ':trial' ) ) {
			return false;
		}
		select.value = ':trial';
		select.dispatchEvent( new Event( 'change' ) );
		return true;
	} );
	await wait( SETTLE_MS );
	report( 'axe: the list kept to the Trial set', keptToTrial && await page.evaluate( () => Boolean( document.querySelector( '.lexbunker-trial-of' )?.getClientRects().length ) ) ? await axeFinds( page ) : 'the case has no Trial set, or the open paper has no button for it' );
	await page.evaluate( () => {
		const select = document.querySelector( '.lexbunker-filter select' );
		if ( select ) {
			select.value = '';
			select.dispatchEvent( new Event( 'change' ) );
		}
	} );
	if ( firstCase !== null && await page.$eval( 'select.lexbunker-case', ( select ) => select.value ) !== firstCase ) {
		await chooseCase( firstCase );
		await page.evaluate( () => document.querySelector( '.lexbunker-row' )?.click() );
		await wait( SETTLE_MS * 2 );
	}
	await wait( SETTLE_MS );

	await activate( '.lexbunker-more-wrap > button' );
	report( 'axe: the More menu open', await axeFinds( page ) );
	await press( 'Escape' );

	for ( const [ label, words, close ] of [
		[ 'the folder chooser', 'Add a case', true ],
		[ 'the Connect dialog', 'Connect an agent', true ],
		[ 'the Help dialog', 'Help…', true ],
	] ) {
		await openItem( words );
		const open = await dialogOpen();
		report( `axe: ${ label }`, open ? await axeFinds( page ) : 'the dialog did not open' );
		if ( open && close ) {
			await press( 'Escape' );
		}
	}
	await activate( '.lexbunker-mail-open' );
	report( 'axe: the Mail dialog', ( await dialogOpen() ) ? await axeFinds( page ) : 'the dialog did not open' );
	// The kept addresses are a view of their own in the same dialog. One made-up address is kept while it is looked at, so the list holds a row, and is let go after.
	if ( await dialogOpen() ) {
		const row = '.lexbunker-kept-row';
		await page.$$eval( '.lexbunker-mail-update button', ( buttons ) => buttons.find( ( button ) => button.textContent === 'Kept addresses' ).click() );
		await page.waitForSelector( '#lexbunker-kept-field', { visible: true } );
		await page.type( '#lexbunker-kept-field', KEPT_ADDRESS );
		await press( 'Enter' );
		// Kept, looked for at once, and done: its row says what that came to, and its buttons can be pressed again.
		await page.waitForFunction( ( selector, address ) => [ ...document.querySelectorAll( selector ) ].some( ( one ) => one.textContent.startsWith( address ) && one.querySelector( '.lexbunker-kept-did' ).textContent && ! one.querySelector( 'button:disabled' ) ), {}, row, KEPT_ADDRESS );
		// What the update said aloud stays in the page for a few seconds, out of sight; it is read for what it is once it has gone.
		await page.waitForFunction( () => ! [ ...document.querySelectorAll( 'dialog[open] [role="status"], dialog[open] [role="alert"]' ) ].some( ( voice ) => voice.textContent ), { timeout: 30000 } );
		report( 'axe: the Mail dialog, kept addresses', await axeFinds( page ) );
		await page.$$eval( row, ( rows, address ) => rows.find( ( one ) => one.textContent.startsWith( address ) ).querySelector( '.lexbunker-kept-stop' ).click(), KEPT_ADDRESS );
		// Stop keeping asks first: "Keep it" leaves the address kept, "Stop keeping it" lets it go.
		const ownRow = ( selector, address ) => [ ...document.querySelectorAll( selector ) ].some( ( one ) => one.textContent.startsWith( address ) );
		await page.waitForFunction( () => document.querySelector( '.lexbunker-ask' )?.matches( ':modal' ) );
		report( 'axe: the question before an address is no longer kept', await axeFinds( page ) );
		await page.$$eval( '.lexbunker-ask button', ( buttons ) => buttons.find( ( button ) => button.textContent === 'Keep it' ).click() );
		report( 'Keep it leaves the address kept', ( await page.evaluate( ownRow, row, KEPT_ADDRESS ) ) ? '' : 'the address was let go' );
		await page.$$eval( row, ( rows, address ) => rows.find( ( one ) => one.textContent.startsWith( address ) ).querySelector( '.lexbunker-kept-stop' ).click(), KEPT_ADDRESS );
		await page.waitForFunction( () => document.querySelector( '.lexbunker-ask' )?.matches( ':modal' ) );
		await page.$$eval( '.lexbunker-ask button', ( buttons ) => buttons.find( ( button ) => button.textContent === 'Stop keeping it' ).click() );
		// Its own row gone, whatever the other check keeps meanwhile.
		await page.waitForFunction( ( selector, address ) => ! [ ...document.querySelectorAll( selector ) ].some( ( one ) => one.textContent.startsWith( address ) ), {}, row, KEPT_ADDRESS );
	}
	await press( 'Escape' );

	/** Opens the words pane on a paper that offers it, in whichever case has one; false when none does. */
	const openWords = async () => {
		const cases = await page.$$eval( 'select.lexbunker-case option', ( options ) => options.map( ( option ) => option.value ) );
		for ( const value of cases ) {
			await page.select( 'select.lexbunker-case', value );
			await wait( SETTLE_MS * 4 );
			const rowCount = await page.$$eval( '.lexbunker-row', ( rows ) => rows.length );
			for ( let at = 0; at < rowCount; at++ ) {
				await page.evaluate( ( i ) => document.querySelectorAll( '.lexbunker-row' )[ i ].click(), at );
				await wait( SETTLE_MS * 2 );
				const check = await page.evaluate( () => !! [ ...document.querySelectorAll( 'button' ) ].find( ( b ) => /check the words/i.test( b.textContent ) && ! b.hidden && b.offsetParent ) );
				if ( check ) {
					// A real pointer on the button, then the keyboard has the pane.
					const at = await page.evaluate( () => {
						const box = [ ...document.querySelectorAll( 'button' ) ].find( ( b ) => /check the words/i.test( b.textContent ) ).getBoundingClientRect();
						return [ box.x + box.width / 2, box.y + box.height / 2 ];
					} );
					await page.mouse.click( ...at );
					// The list can still be moving while a case is read, and a pointer that lands as it moves misses: the pane counts as open only once it shows.
					const shown = () => page.$eval( '.lexbunker-words', ( pane ) => ! pane.hidden ).catch( () => false );
					for ( let tries = 0; tries < 10 && ! ( await shown() ); tries++ ) {
						await wait( SETTLE_MS / 2 );
					}
					if ( ! ( await shown() ) ) {
						await page.evaluate( () => [ ...document.querySelectorAll( 'button' ) ].find( ( b ) => /check the words/i.test( b.textContent ) && ! b.hidden && b.offsetParent )?.click() );
						await page.waitForFunction( () => ! document.querySelector( '.lexbunker-words' )?.hidden, { timeout: SETTLE_MS * 10 } ).catch( () => {} );
					}
					await wait( SETTLE_MS * 2 );
					// A pane that would not open is not this paper's to judge: the next paper that offers the words is tried.
					if ( await shown() ) {
						return true;
					}
				}
			}
		}
		return false;
	};
	const wordsFound = await openWords();
	if ( wordsFound ) {
		await outline( page, 'the words pane', [ /^h2 Words on page \d+ of \d+$/ ] );
		await activate( '.lexbunker-text-open' );
		report( 'axe: the words pane with its Text control open', await axeFinds( page ) );
		// Each of the colours the words may be shown in, judged as drawn (1.4.6 and 1.4.8), then back to the screen's own.
		const colourNames = await page.$$eval( '#lexbunker-text-colours option', ( options ) => options.map( ( option ) => option.textContent ) );
		const colourFaults = [];
		for ( const [ at, name ] of colourNames.entries() ) {
			await page.select( '#lexbunker-text-colours', String( at ) );
			await wait( SETTLE_MS );
			const found = await axeFinds( page );
			colourFaults.push( found ? `${ name }: ${ found }` : '' );
		}
		await page.select( '#lexbunker-text-colours', '0' );
		report( `axe: the words in each of their ${ colourNames.length } colours`, colourNames.length < 2 ? 'the Text control offers no colours' : colourFaults.filter( Boolean ).join( '; ' ) );
		// Escape puts away the control first, then the pane.
		await press( 'Escape' );
		const stillPane = await page.$eval( '.lexbunker-words', ( pane ) => ! pane.hidden );
		report( 'keys: Escape puts away the Text control and leaves the words pane', stillPane ? '' : 'the pane closed with the control' );
		await press( 'Escape' );
		report( 'keys: a second Escape closes the words pane', ( await page.$eval( '.lexbunker-words', ( pane ) => pane.hidden ) ) ? '' : 'the pane is still open' );
	} else {
		report( 'axe: the words pane', 'no paper of the made-up cases offers the words to check' );
		outlines.push( 'the words pane: no paper offers the words to check' );
	}
	report( `2.4.10: in ${ outlines.length } states (the list, a paper open, pages found, the words pane) the headings list has one h1, skips no level, and holds a heading for each section`, outlines.filter( Boolean ).join( '; ' ) );

	// --- the keyboard walk: the list alone, with a paper open, and with the words pane open ---
	/** Tab from the top of the page round to where it began, with focus showing at each stop and every control reached. */
	const walk = async ( label ) => {
		const reached = new Set();
		const unringed = [];
		let cycle = false;
		// Blur leaves Tab starting where focus was; a stop put first in the page and taken away starts the walk at the top.
		await page.evaluate( () => {
			document.activeElement?.blur();
			const top = document.createElement( 'div' );
			top.tabIndex = -1;
			document.body.prepend( top );
			top.focus();
			top.remove();
		} );
		for ( let tabs = 0; tabs < MAX_TABS; tabs++ ) {
			await press( 'Tab' );
			const now = await page.evaluate( focusNow );
			if ( now.body || ( tabs > 0 && reached.has( now.name ) && now.name.startsWith( 'a.lexbunker-skip' ) ) ) {
				cycle = true;
				break;
			}
			reached.add( now.name );
			if ( ! now.ring ) {
				unringed.push( now.name );
			}
		}
		report( `keys: ${ label }: Tab comes round to the start without a trap`, cycle ? '' : `still going after ${ MAX_TABS } presses` );
		report( `keys: ${ label }: focus shows at every stop`, unringed.length ? `no ring on ${ unringed.join( ', ' ) }` : '' );
		const everyone = await page.evaluate( () => {
			const TAB = 'a[href], button, input, select, textarea, iframe, [tabindex]:not([tabindex="-1"])';
			return [ ...document.querySelectorAll( TAB ) ]
				.filter( ( node ) => ! node.disabled && node.tabIndex >= 0 && node.getBoundingClientRect().width > 0 && ! node.closest( '[hidden], [inert], .lexbunker-hidden, dialog:not([open])' ) && getComputedStyle( node ).visibility !== 'hidden' )
				.map( ( node ) => `${ node.tagName.toLowerCase() }${ node.className ? `.${ String( node.className ).split( ' ' )[ 0 ] }` : '' }${ node.id }` );
		} );
		const missed = everyone.filter( ( name ) => ! reached.has( name ) );
		report( `keys: ${ label }: Tab reaches every control on screen`, missed.length ? `not reached: ${ missed.slice( 0, 5 ).join( ', ' ) }` : '' );
	};
	const fresh = async () => {
		await page.reload( { waitUntil: 'networkidle2', timeout: BOOT_MS } );
		await page.waitForSelector( '.lexbunker-row', { timeout: BOOT_MS } );
		await wait( SETTLE_MS );
	};
	await fresh();
	await walk( 'the list' );
	await fresh();
	// A real key, as the reader's: the arrow opens the first paper.
	await page.$eval( '.lexbunker-list', ( list ) => list.focus() );
	await press( 'ArrowDown' );
	await wait( SETTLE_MS * 3 );
	await walk( 'a paper open' );
	await fresh();
	if ( await openWords() ) {
		await walk( 'the words pane' );
	} else {
		report( 'keys: the words pane: Tab walk', 'no paper offers the words to check' );
	}
	await fresh();

	// --- a reader's colours (Text and colours…), over the list, the found passages, Help and a message, judged as drawn (1.4.6 and 1.4.8) ---
	{
		const ground = () => page.$eval( '.lexbunker-browse', ( pane ) => getComputedStyle( pane ).backgroundColor );
		const theme = await ground();
		const choose = async ( at ) => {
			await openItem( 'Text and colours…' );
			await page.select( '#lexbunker-text-colours-dialog', String( at ) );
			await press( 'Escape' );
			await wait( SETTLE_MS );
		};
		const searchFor = async ( words ) => {
			await page.evaluate( ( typed ) => {
				const box = document.querySelector( '.lexbunker-search' );
				box.value = typed;
				box.dispatchEvent( new Event( 'input', { bubbles: true } ) );
			}, words );
			await wait( SETTLE_MS * 3 );
		};
		const names = await page.$$eval( '#lexbunker-text-colours-dialog option', ( options ) => options.map( ( option ) => option.textContent ) );
		const faults = [];
		const unchanged = [];
		for ( const [ at, name ] of names.entries() ) {
			if ( ! at ) {
				continue;
			}
			await choose( at );
			if ( ( await ground() ) === theme ) {
				unchanged.push( name );
			}
			const found = [ [ 'the list', await axeFinds( page ) ] ];
			await searchFor( 'court' );
			await page.evaluate( () => document.querySelector( '.lexbunker-hit' )?.click() );
			await wait( SETTLE_MS );
			found.push( [ 'pages found, one chosen', await axeFinds( page ) ] );
			await searchFor( '' );
			await openItem( 'Help…' );
			found.push( [ 'Help', await axeFinds( page ) ] );
			await press( 'Escape' );
			await page.evaluate( () => [ ...document.querySelectorAll( '.lexbunker-row.is-mail' ) ][ 0 ]?.click() );
			await wait( SETTLE_MS );
			if ( await page.$( '.lexbunker-message:not([hidden])' ) ) {
				found.push( [ 'a message', await axeFinds( page ) ] );
			}
			faults.push( ...found.filter( ( [ , got ] ) => got ).map( ( [ where, got ] ) => `${ name }, ${ where }: ${ got }` ) );
		}
		await choose( 0 );
		report( `axe: the list, pages found, Help and a message in each of the ${ names.length - 1 } reader's colours`, names.length < 2 ? 'Text and colours… offers no colours' : faults.join( '; ' ) );
		report( "1.4.8: the list takes each of the reader's colours", unchanged.length ? `the list kept the theme's ground in ${ unchanged.join( ', ' ) }` : '' );
	}

	// --- 1.4.8: Help's paragraphs are set apart by half a line or more, so a paragraph's first line is 1.5 lines or more below the last line of the one before ---
	await openItem( 'Help…' );
	{
		const close = await page.evaluate( () => {
			const blocks = [ ...document.querySelectorAll( '.lexbunker-help-box p, .lexbunker-help-box dt' ) ];
			return blocks.slice( 1 ).map( ( block, at ) => {
				const before = blocks[ at ].tagName === 'DT' ? blocks[ at ].nextElementSibling : blocks[ at ];
				const apart = block.getBoundingClientRect().top - before.getBoundingClientRect().bottom;
				const line = parseFloat( getComputedStyle( block ).lineHeight );
				return apart >= 0 && apart < line / 2 - 0.5 ? `"${ block.textContent.slice( 0, 20 ) }" is ${ Math.round( apart ) }px under the paragraph before, of a ${ Math.round( line ) }px line` : '';
			} ).filter( Boolean );
		} );
		report( "1.4.8: Help's paragraphs are half a line or more apart", close.slice( 0, 3 ).join( '; ' ) );
	}
	await press( 'Escape' );

	// --- each dialog by keyboard: opens with focus inside, keeps it there, closes with Escape and gives focus back ---
	for ( const [ label, words ] of [
		[ 'the folder chooser', 'Add a case' ],
		[ 'the Connect dialog', 'Connect an agent' ],
		[ 'the Help dialog', 'Help…' ],
		[ 'the Text and colours dialog', 'Text and colours…' ],
	] ) {
		await openItem( words );
		const opened = await dialogOpen();
		let inside = opened;
		for ( let tabs = 0; tabs < DIALOG_TABS && inside; tabs++ ) {
			await press( 'Tab' );
			// A modal dialog's last Tab goes out to the browser's own bar, which leaves nothing on the page in focus; the page behind is out of reach.
			inside = await page.evaluate( () => document.activeElement === document.body || !! document.activeElement.closest( 'dialog[open]' ) );
		}
		await press( 'Escape' );
		const closed = ! ( await dialogOpen() );
		const back = await page.evaluate( () => document.activeElement && document.activeElement !== document.body );
		// 2.4.3: it is the button that opened it, the More button, that has the keyboard again.
		const opener = await page.evaluate( () => document.activeElement.matches( '.lexbunker-more-wrap > button' ) );
		report( `2.4.3: after ${ label } closes, focus is on the button that opened it`, opener ? '' : 'it is elsewhere' );
		report( `keys: ${ label } opens, keeps focus, closes with Escape`, ! opened ? 'did not open' : ! inside ? 'focus left the dialog' : ! closed ? 'Escape did not close it' : ! back ? 'focus was lost on closing' : '' );
	}
	await activate( '.lexbunker-mail-open' );
	{
		const opened = await dialogOpen();
		await press( 'Escape' );
		report( '2.4.3: after the Mail dialog closes, focus is on the Mail button', ( await page.evaluate( () => document.activeElement.matches( '.lexbunker-mail-open' ) ) ) ? '' : 'it is elsewhere' );
		report( 'keys: the Mail dialog opens and closes with Escape', opened && ! ( await dialogOpen() ) ? '' : 'it did not open or did not close' );
	}

	// --- tips: put away with Escape, moved onto, and out of the way of a click ---
	const popupOpen = () => page.$eval( '.lexbunker-tip-popup', ( popup ) => popup.matches( ':popover-open' ) );
	const centreOf = ( selector ) => page.$eval( selector, ( node ) => {
		const box = node.getBoundingClientRect();
		return [ box.x + box.width / 2, box.y + box.height / 2 ];
	} );
	await activate( '.lexbunker-mail-open' );
	{
		const update = '.lexbunker-mail-update button';
		await page.$eval( update, ( node ) => node.scrollIntoView() );
		const visible = await page.$( update ).then( ( node ) => node?.boundingBox() );
		if ( visible ) {
			await page.mouse.move( 0, 0 );
			await page.mouse.move( ...( await centreOf( update ) ) );
			await wait( TIP_WAIT );
			const shown = await popupOpen();
			await page.mouse.move( ...( await centreOf( '.lexbunker-tip-popup' ) ), { steps: 6 } );
			await wait( TIP_WAIT );
			const stays = await popupOpen();
			await press( 'Escape' );
			const hidden = ! ( await popupOpen() );
			const dialogStays = await dialogOpen();
			await press( 'Escape' );
			report( 'tips: in a dialog a tip shows, stays under the pointer, and Escape puts it away before the dialog', ! shown ? 'not shown' : ! stays ? 'went when the pointer moved onto it' : ! hidden ? 'Escape did not put it away' : ! dialogStays ? 'Escape closed the dialog too' : ( await dialogOpen() ) ? 'a second Escape did not close the dialog' : '' );
		} else {
			report( 'tips: in a dialog', 'the Mail dialog has no tipped button on screen' );
			await press( 'Escape' );
		}
	}
	await page.mouse.move( 0, 0 );
	{
		// Rest on a cut-short title, then press the row below: the tip lies over it and must let the press through.
		const cut = await page.evaluate( () => {
			const titles = [ ...document.querySelectorAll( '.lexbunker-title-text[data-tip]' ) ];
			const at = titles.findIndex( ( node ) => node.scrollWidth > node.clientWidth );
			return at;
		} );
		if ( cut < 0 ) {
			report( 'tips: a click goes through a tip to the row under it', 'no title is cut short here' );
		} else {
			await page.mouse.move( ...( await centreOf( `.lexbunker-row:nth-child(${ cut + 1 }) .lexbunker-title-text` ) ) );
			await wait( TIP_WAIT );
			const [ x, y ] = await page.$eval( '.lexbunker-tip-popup', ( popup ) => {
				const box = popup.getBoundingClientRect();
				return [ box.x + box.width / 2, box.y + box.height / 2 ];
			} );
			const under = await page.evaluate( ( px, py ) => {
				const popup = document.querySelector( '.lexbunker-tip-popup' );
				popup.hidden = true;
				const row = document.elementsFromPoint( px, py ).find( ( node ) => node.matches?.( '.lexbunker-row' ) );
				popup.hidden = false;
				return row ? row.id : '';
			}, x, y );
			await page.mouse.click( x, y );
			await wait( SETTLE_MS * 2 );
			const chosen = await page.$eval( '.lexbunker-list', ( list ) => list.getAttribute( 'aria-activedescendant' ) );
			report( 'tips: a click goes through a tip to the row under it', ! under ? 'no row under the tip to try' : chosen === under ? '' : `the row under the tip is ${ under }; the list chose ${ chosen }` );
		}
	}

	// --- the Text control: kept across a reload, and inside the window when narrow ---
	if ( await openWords() ) {
		await activate( '.lexbunker-text-open' );
		await page.click( '.lexbunker-text-panel button[aria-label="Larger text"]' );
		await page.click( '.lexbunker-text-panel button[aria-label="Shorter lines"]' );
		await page.select( '#lexbunker-text-colours', '1' );
		const size = () => page.$eval( '#lexbunker', ( root ) => `${ root.style.getPropertyValue( '--lexbunker-reading-scale' ) } ${ root.style.getPropertyValue( '--lexbunker-reading-measure' ) } ${ root.dataset.colours || '' }` );
		const chosen = await size();
		await page.setViewport( NARROW );
		await wait( SETTLE_MS );
		const edge = await page.$eval( '.lexbunker-text-panel', ( panel ) => {
			const box = panel.getBoundingClientRect();
			return box.left >= 0 && box.right <= document.documentElement.clientWidth;
		} );
		report( 'text: the Text control stays inside the window at 320px', edge ? '' : 'it runs past the window' );
		await page.setViewport( VIEWPORT );
		await fresh();
		await openWords();
		report( 'text: the size, line length and colours chosen are kept across a reload', ( await size() ) === chosen && ! chosen.startsWith( '1 calc(72 ' ) && ! chosen.endsWith( ' ' ) ? '' : `chose "${ chosen }", then had "${ await size() }"` );
		// At the largest size the rows, the words and the bar still fit a 320px window: nothing scrolls sideways.
		await activate( '.lexbunker-text-open' );
		for ( let step = 0; step < MAX_TEXT_STEPS && ! ( await page.$eval( '.lexbunker-text-panel button[aria-label="Larger text"]', ( button ) => button.getAttribute( 'aria-disabled' ) === 'true' ) ); step++ ) {
			await page.click( '.lexbunker-text-panel button[aria-label="Larger text"]' );
		}
		await page.setViewport( NARROW );
		await wait( SETTLE_MS );
		const sideways = await page.evaluate( () => document.documentElement.scrollWidth - document.documentElement.clientWidth );
		report( 'text: at the largest text size nothing scrolls sideways at 320px', sideways <= 1 ? '' : `the page is ${ sideways }px too wide` );
		await page.setViewport( VIEWPORT );
		await page.evaluate( () => localStorage.clear() );
	} else {
		report( 'text: the Text control', 'no paper offers the words to check' );
	}

	// --- the folder chooser's folders fill the list ---
	await fresh();
	await openItem( 'Add a case' );
	{
		await page.waitForSelector( '.lexbunker-crumbs button' );
		await page.$eval( '.lexbunker-crumbs button', ( node ) => node.click() );
		await wait( SETTLE_MS * 4 );
		const fill = await page.evaluate( () => {
			const list = document.querySelector( '.lexbunker-folders' );
			const buttons = [ ...list.querySelectorAll( '.lexbunker-folder' ) ];
			return buttons.length ? buttons.every( ( b ) => Math.abs( b.getBoundingClientRect().width - ( list.clientWidth ) ) <= 1 ) : null;
		} );
		report( 'lists: the folders fill the width of their list', fill === null ? 'the chooser shows no folder' : fill ? '' : 'a folder button is narrower than its list' );
		await press( 'Escape' );
	}

	// --- a folder that holds the papers of several cases asks which, and the case chosen lists what NYSCEF's Document List names that its folder lacks ---
	await fresh();
	await openItem( 'Add a case' );
	{
		await page.waitForSelector( '.lexbunker-crumbs button' );
		await page.$eval( '.lexbunker-crumbs button', ( node ) => node.click() );
		for ( const name of [ 'cases', 'downloads' ] ) {
			await page.waitForFunction( ( wanted ) => [ ...document.querySelectorAll( '.lexbunker-folder span' ) ].some( ( node ) => node.textContent === wanted ), { timeout: BOOT_MS }, name );
			await page.evaluate( ( wanted ) => [ ...document.querySelectorAll( '.lexbunker-folder' ) ].find( ( node ) => node.firstChild.textContent === wanted ).click(), name );
			await wait( SETTLE_MS );
		}
		await page.waitForFunction( () => /^Add this folder · \d+ PDFs$/.test( document.querySelector( '.lexbunker-dialog .is-primary' ).textContent ), { timeout: BOOT_MS } );
		// The cases there are before one is added, so that only the one this check adds is taken off again: bin/reflow-check.mjs runs beside it on one site, with a case of its own.
		const before = await page.$$eval( 'select.lexbunker-case option', ( options ) => options.map( ( option ) => option.value ) );
		await page.$eval( '.lexbunker-dialog .is-primary', ( node ) => node.click() );
		const asked = await page.waitForFunction( () => document.querySelector( '#lexbunker-chooser-title' )?.textContent === 'Which case is this?' && document.querySelector( '.lexbunker-which-list .lexbunker-folder' ), { timeout: BOOT_MS } ).then( () => true, () => false );
		report( 'axe: the folder chooser asking which case', asked ? await axeFinds( page ) : 'a folder of three cases did not ask which' );
		if ( asked ) {
			// The keyboard is on the first choice, which is a stop of the list's own: the arrows walk the choices, and Tab stays inside the dialog.
			const first = await page.evaluate( () => document.activeElement.closest( '.lexbunker-which-list' ) !== null && document.activeElement === document.querySelector( '.lexbunker-which-list .lexbunker-folder' ) );
			await press( 'ArrowDown' );
			const second = await page.evaluate( () => document.activeElement === document.querySelectorAll( '.lexbunker-which-list .lexbunker-folder' )[ 1 ] );
			let inside = true;
			for ( let tabs = 0; tabs < DIALOG_TABS && inside; tabs++ ) {
				await press( 'Tab' );
				inside = await page.evaluate( () => document.activeElement === document.body || !! document.activeElement.closest( 'dialog[open]' ) );
			}
			const names = await page.$$eval( '.lexbunker-which-list .lexbunker-folder', ( buttons ) => buttons.filter( ( button ) => ! ( button.textContent || '' ).trim() ).length );
			report( 'keys: the question of which case starts on its first choice, the arrow keys walk the choices, and Tab stays in the dialog', ! first ? 'the keyboard did not start on the first choice' : ! second ? 'ArrowDown did not move to the second' : ! inside ? 'focus left the dialog' : names ? `${ names } choices have no name` : '' );
			// Back to the folders, and the question again, then the first case.
			await page.evaluate( () => [ ...document.querySelectorAll( '.lexbunker-dialog-row button' ) ].find( ( button ) => button.textContent === 'Back to the folders' ).click() );
			await wait( SETTLE_MS );
			report( 'the question of which case goes Back to the folders', ( await page.evaluate( () => document.querySelector( '#lexbunker-chooser-title' ).textContent === 'Add a case' && ! document.querySelector( '.lexbunker-folders:not(.lexbunker-which-list)' ).hidden ) ) ? '' : 'the folders were not shown again' );
			await page.$eval( '.lexbunker-dialog .is-primary', ( node ) => node.click() );
			await page.waitForSelector( '.lexbunker-which-list .lexbunker-folder', { timeout: BOOT_MS } );
			await wait( SETTLE_MS );
			await page.$eval( '.lexbunker-which-list .lexbunker-folder', ( node ) => node.click() );
			await page.waitForFunction( () => ! document.querySelector( '.lexbunker-dialog' ).open, { timeout: BOOT_MS } );
			// The foot says how many papers the case's Document List names that its folder lacks, once the case is shown.
			const linked = await page.waitForFunction( () => document.querySelector( '.lexbunker-missing-link' ) && ! document.querySelector( '.lexbunker-missing-link' ).hidden, { timeout: BOOT_MS } ).then( () => true, () => false );
			await wait( SETTLE_MS * 3 );
			report( 'axe: the list with the papers not here yet in its foot', linked ? await axeFinds( page ) : 'the foot has no link to what is not here yet' );
			if ( linked ) {
				await activate( '.lexbunker-missing-link' );
				const opened = await dialogOpen();
				report( 'axe: the list of what is not here yet', opened ? await axeFinds( page ) : 'the dialog did not open' );
				let kept = opened;
				for ( let tabs = 0; tabs < DIALOG_TABS && kept; tabs++ ) {
					await press( 'Tab' );
					kept = await page.evaluate( () => document.activeElement === document.body || !! document.activeElement.closest( 'dialog[open]' ) );
				}
				await press( 'Escape' );
				report( 'keys: the list of what is not here yet opens from the keyboard, keeps focus and closes with Escape', ! opened ? 'did not open' : ! kept ? 'focus left the dialog' : ( await dialogOpen() ) ? 'Escape did not close it' : '' );
				report( '2.4.3: after the list of what is not here yet closes, focus is on the link that opened it', ( await page.evaluate( () => document.activeElement.matches( '.lexbunker-missing-link' ) ) ) ? '' : 'it is elsewhere' );
			}
			// The case added for this is taken off the site again, so the states after it are the ones they were; only a case that was not there before is taken.
			const added = await page.$eval( 'select.lexbunker-case', ( select ) => select.value );
			report( 'the case chosen from the question is a case of its own', before.includes( added ) ? 'the picker shows a case that was there before' : '' );
			if ( ! before.includes( added ) ) {
				const gone = await page.evaluate( async ( id ) => {
					const { rest, nonce } = window.lexbunker;
					const answer = await fetch( `${ rest }/cases/${ id }`, { method: 'DELETE', headers: { 'X-WP-Nonce': nonce } } );
					return answer.ok ? '' : `the site answered ${ answer.status }`;
				}, added );
				report( 'the case added for this check is taken off the site again', gone );
			}
		} else {
			await press( 'Escape' );
		}
	}
	await fresh();

	// --- the arrows walk the list, and Escape puts a tip away ---
	await page.$eval( '.lexbunker-list', ( list ) => list.focus() );
	await press( 'ArrowDown' );
	await press( 'ArrowDown' );
	const chosen = await page.$eval( '.lexbunker-list', ( list ) => list.getAttribute( 'aria-activedescendant' ) );
	report( 'keys: the arrow keys walk the papers', chosen === 'lexbunker-row-1' ? '' : `the active row is ${ chosen }` );

	// --- criteria read over every state the run reached above ---
	const one = ( list ) => [ ...new Set( list ) ];
	report( `3.1.1: the page's language is set to a valid tag (axe finds ${ extras.filter( ( e ) => /lang/.test( e ) ).length } faults)`, /^[a-z]{2,3}(-[A-Za-z0-9]+)*$/.test( await page.evaluate( () => document.documentElement.lang ) ) ? '' : 'the page has no valid lang' );
	report( `2.5.3: every control's name holds its visible words, in ${ samples.length } states`, one( extras.filter( ( e ) => e.startsWith( 'label-content' ) ) ).join( '; ' ) );
	{
		const links = samples.flatMap( ( sample ) => sample.links );
		const bad = one( links.filter( ( link ) => ! link.name || VAGUE_LINK.test( link.name ) ).map( ( link ) => `"${ link.name }" to ${ link.href.slice( 0, 40 ) }` ) );
		const again = one( extras.filter( ( e ) => /^(identical-links|link-name)/.test( e ) ) );
		report( `2.4.4 and 2.4.9: each of ${ links.length } links seen has a name that says where it goes without its context, and links of one name go to one place`, [ ...bad, ...again ].join( '; ' ) );
	}
	report( '1.3.3: no word on screen points at a thing by where it lies, its shape or its colour', one( samples.flatMap( ( sample ) => sample.words.filter( ( word ) => SENSORY.test( word ) ) ) ).join( '; ' ) );
	report( '1.3.2: in every state the text blocks come in the order they are read, down the page and across its columns', one( samples.flatMap( ( sample ) => sample.misordered ) ).slice( 0, 8 ).join( '; ' ) );
	report( '2.4.3: Tab stops follow the source, which follows the layout, and none has a tabindex above 0', one( samples.flatMap( ( sample ) => [ ...sample.positive.map( ( name ) => `tabindex above 0 on ${ name }` ), ...sample.backwards ] ) ).slice( 0, 8 ).join( '; ' ) );

	// 2.1.3: whatever a pointer can press, the keyboard can reach: an element that listens for a click is a control the keys can focus, or lies in a list or menu that the arrows walk.
	{
		await fresh();
		const cdp = await page.createCDPSession();
		const { result } = await cdp.send( 'Runtime.evaluate', { expression: 'Array.from(document.querySelectorAll("body *"))' } );
		const { result: items } = await cdp.send( 'Runtime.getProperties', { objectId: result.objectId, ownProperties: true } );
		const stuck = [];
		for ( const item of items.filter( ( one ) => /^\d+$/.test( one.name ) ) ) {
			const { listeners } = await cdp.send( 'DOMDebugger.getEventListeners', { objectId: item.value.objectId } );
			if ( listeners.some( ( l ) => /^(click|mousedown|mouseup|pointerdown|pointerup)$/.test( l.type ) ) ) {
				const { result: verdict } = await cdp.send( 'Runtime.callFunctionOn', {
					objectId: item.value.objectId,
					functionDeclaration: `function () {
						if ( this.matches( 'a[href], button, input, select, textarea, summary, label, [tabindex]:not([tabindex="-1"])' ) || this.closest( '[role="listbox"], [role="menu"], dialog, [popover]' ) && this.closest( '[role="listbox"], [role="menu"]' ) ) {
							return '';
						}
						return this.closest( '.lexbunker-tip-popup' ) ? '' : this.tagName.toLowerCase() + '.' + String( this.className ).split( ' ' )[ 0 ];
					}`,
					returnByValue: true,
				} );
				if ( verdict.value ) {
					stuck.push( verdict.value );
				}
			}
		}
		await cdp.detach();
		report( '2.1.3: every element that listens for a pointer press can take the keyboard, or lies in a list or menu the arrows walk', one( stuck ).join( ', ' ) );
	}

	// 2.5.7: nothing here is dragged; the source holds no drag and the page offers none.
	{
		const SOURCE = resolve( here, '../assets' );
		const found = readdirSync( SOURCE ).filter( ( name ) => name.endsWith( '.js' ) && ! name.startsWith( 'vendor' ) ).filter( ( name ) => /dragstart|draggable|ondrag|touchmove|pointermove|mousemove/.test( readFileSync( resolve( SOURCE, name ), 'utf8' ) ) );
		const onPage = await page.evaluate( () => document.querySelectorAll( '[draggable="true"], input[type="range"], [role="slider"]' ).length );
		report( '2.5.7: no script listens for a drag or a move of the pointer, and the page has no slider or draggable thing', found.length || onPage ? `${ found.join( ', ' ) } ${ onPage } on the page` : '' );
	}

	// 3.2.5: a page left alone for longer than the screen asks the site for news changes nothing about the view.
	{
		await fresh();
		let windows = 0;
		// Only a page is a window: the workers that read scanned pages are targets too, and come and go as they please.
		browser.on( 'targetcreated', ( target ) => {
			if ( target.type() === 'page' ) {
				windows++;
			}
		} );
		const before = await page.evaluate( () => `${ location.href } ${ document.activeElement.tagName }.${ document.activeElement.className }` );
		await wait( 4000 );
		const after = await page.evaluate( () => `${ location.href } ${ document.activeElement.tagName }.${ document.activeElement.className } ${ [ ...document.querySelectorAll( 'dialog' ) ].filter( ( d ) => d.open ).length }` );
		report( '3.2.5: left alone for four seconds, no dialog opens, no window opens, the address and the focus stay', windows || after !== `${ before } 0` ? `before "${ before }", after "${ after }", ${ windows } windows` : '' );
	}

	// 3.2.2: changing a field moves neither focus nor view beyond what the field says.
	{
		await fresh();
		const cases = await page.$$eval( 'select.lexbunker-case option', ( options ) => options.map( ( option ) => option.value ) );
		const from = await page.evaluate( () => location.href );
		await page.focus( 'select.lexbunker-case' );
		await page.select( 'select.lexbunker-case', cases[ cases.length - 1 ] );
		await wait( SETTLE_MS * 3 );
		const now = await page.evaluate( () => ( { href: location.href, on: document.activeElement.className, dialogs: [ ...document.querySelectorAll( 'dialog' ) ].filter( ( d ) => d.open ).length, said: document.querySelector( '[role="status"]' )?.textContent.trim() || '' } ) );
		report( '3.2.2: choosing a case keeps focus on the picker, opens nothing, stays on the page, and says which case is shown', ! now.on.includes( 'lexbunker-case' ) || now.dialogs || now.href !== from || ! now.said ? JSON.stringify( now ) : '' );
	}

	// 2.5.2: a press on a row or a control does nothing until it is released over it; moved off, it does nothing at all.
	{
		await fresh();
		const state = () => page.evaluate( () => `${ document.querySelector( '.lexbunker-list' ).getAttribute( 'aria-activedescendant' ) } ${ document.querySelector( '.lexbunker-more-wrap > button' ).getAttribute( 'aria-expanded' ) } ${ [ ...document.querySelectorAll( 'dialog' ) ].filter( ( d ) => d.open ).length }` );
		const rest = await state();
		const tried = [];
		for ( const selector of [ '.lexbunker-row:nth-child(3)', '.lexbunker-more-wrap > button', '.lexbunker-mail-open' ] ) {
			const box = await page.$eval( selector, ( node ) => {
				const r = node.getBoundingClientRect();
				return [ r.x + r.width / 2, r.y + r.height / 2 ];
			} );
			await page.mouse.move( ...box );
			await page.mouse.down();
			await wait( SETTLE_MS / 2 );
			const pressed = await state();
			await page.mouse.move( 2, 2, { steps: 4 } );
			await page.mouse.up();
			await wait( SETTLE_MS / 2 );
			const released = await state();
			tried.push( pressed !== rest ? `${ selector } acts on the press` : released !== rest ? `${ selector } acts when released elsewhere` : '' );
			// A whole press does act, so the control is not simply dead.
			await page.mouse.move( ...box );
			await page.mouse.down();
			await page.mouse.up();
			await wait( SETTLE_MS );
			if ( ( await state() ) === rest ) {
				tried.push( `${ selector } does nothing when pressed and released` );
			}
			await press( 'Escape' );
			await fresh();
		}
		// A menu item the same.
		await activate( '.lexbunker-more-wrap > button' );
		const item = await page.evaluate( () => {
			const r = document.querySelector( '.lexbunker-menu [role="menuitem"]' ).getBoundingClientRect();
			return [ r.x + r.width / 2, r.y + r.height / 2 ];
		} );
		await page.mouse.move( ...item );
		await page.mouse.down();
		await wait( SETTLE_MS / 2 );
		const openedOnPress = await dialogOpen();
		await page.mouse.move( 2, 2, { steps: 4 } );
		await page.mouse.up();
		await wait( SETTLE_MS );
		if ( openedOnPress || ( await dialogOpen() ) ) {
			tried.push( 'a menu item acts on the press or when released elsewhere' );
		}
		report( '2.5.2: rows, the Mail and More buttons and a menu item act only on release over them, and a press moved off does nothing', tried.filter( Boolean ).join( '; ' ) );
		await fresh();
	}

	// 1.4.1: the chosen row differs from the others by something besides colour.
	{
		await fresh();
		await page.evaluate( () => document.querySelector( '.lexbunker-row:nth-child(2)' ).click() );
		await wait( SETTLE_MS * 2 );
		const differs = await page.evaluate( () => {
			const chosen = document.querySelector( '.lexbunker-row.is-chosen' );
			const other = [ ...document.querySelectorAll( '.lexbunker-row' ) ].find( ( row ) => row !== chosen );
			if ( ! chosen ) {
				return 'no row is chosen';
			}
			const props = [ 'fontWeight', 'fontStyle', 'textDecorationLine', 'borderLeftWidth', 'borderTopWidth', 'borderBottomWidth', 'outlineWidth', 'boxShadow', 'backgroundImage' ];
			const a = getComputedStyle( chosen );
			const b = getComputedStyle( other );
			const marks = props.filter( ( prop ) => a[ prop ] !== b[ prop ] );
			const before = getComputedStyle( chosen, '::before' ).content !== getComputedStyle( other, '::before' ).content;
			return marks.length || before ? '' : 'the chosen row differs from the rest only in colour';
		} );
		report( '1.4.1: the chosen row is marked by more than its colour', differs );
	}
	// --- the first visit: a site with no case has one main landmark, a primary button, and a way to Help and to the Text control ---
	await page.setRequestInterception( true );
	page.on( 'request', ( request ) => ( /lexbunker\/v1\/cases/.test( decodeURIComponent( request.url() ) ) && request.method() === 'GET' ? request.respond( { contentType: 'application/json', body: '[]' } ) : request.continue() ) );
	await page.reload( { waitUntil: 'networkidle2', timeout: BOOT_MS } );
	await page.waitForSelector( '.lexbunker-first:not([hidden])', { timeout: BOOT_MS } );
	await wait( SETTLE_MS );
	report( 'axe: the first visit', await axeFinds( page ) );
	const first = await page.evaluate( () => ( {
		mains: [ ...document.querySelectorAll( 'main' ) ].filter( ( m ) => m.offsetParent ).length,
		buttons: [ ...document.querySelectorAll( '#lexbunker button' ) ].filter( ( b ) => b.offsetParent ).map( ( b ) => `${ b.textContent }:${ Math.round( b.getBoundingClientRect().height ) }` ),
	} ) );
	report( 'first visit: one main landmark and three buttons, each at least 44px tall', first.mains === 1 && first.buttons.length === 3 && first.buttons.every( ( b ) => Number( b.split( ':' ).pop() ) >= 44 ) ? '' : JSON.stringify( first ) );
	for ( const [ name, selector ] of [ [ 'Help…', '.lexbunker-help' ], [ 'Text and colours…', '.lexbunker-text-dialog' ] ] ) {
		await page.evaluate( ( label ) => [ ...document.querySelectorAll( '.lexbunker-first-links button' ) ].find( ( b ) => b.textContent === label ).focus(), name );
		await page.keyboard.press( 'Enter' );
		await wait( SETTLE_MS );
		const opened = await page.evaluate( ( sel ) => !! document.querySelector( `dialog[open]${ sel }` ), selector );
		await page.keyboard.press( 'Escape' );
		await wait( SETTLE_MS );
		const back = await page.evaluate( () => document.activeElement.textContent );
		report( `first visit: "${ name }" opens its dialog from the keyboard and Escape returns to it`, opened && back === name ? '' : `opened ${ opened }, focus back on "${ back }"` );
	}
} finally {
	await browser.close();
}

const failed = results.filter( ( ok ) => ! ok ).length;
console.log( `\n${ results.length - failed } of ${ results.length } passed` );
process.exit( failed ? 1 : 0 );
