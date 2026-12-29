#!/usr/bin/env node
/**
 * Checks WCAG 1.4.4 Resize Text, 1.4.10 Reflow and 1.4.12 Text Spacing on a
 * running explorer, and prints one line per check, PASS or FAIL.
 *
 *   node bin/reflow-check.mjs http://127.0.0.1:9492/ [shot-folder]
 *
 * The page is the explorer as `node bin/try.mjs` opens it. For each viewport
 * (the laptop, the desktop, and the 320px width that is 1280px at 400% zoom)
 * and for each condition (as it is; with the text-spacing overrides of
 * 1.4.12; with the text at 200%) it asserts that the page does not scroll
 * sideways and that no text is cut off, in the list, with Help, the Mail dialog,
 * the question a folder of several cases asks and the list of what is not here
 * yet open, and with a paper open. A pane that scrolls inside itself is allowed;
 * text that an ellipsis shortens is not, unless it is said whole in the
 * element's tip (its data-tip). The document viewer is the court's PDF and is not measured.
 *
 * With a folder it also saves two screenshots: the list at 320px wide and
 * the explorer at 1000x560. The exit code is 1 if any check fails.
 *
 * CHROME names the browser; the macOS Chrome is the default.
 */
import { createRequire } from 'node:module';
import { dirname, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';

const here = dirname( fileURLToPath( import.meta.url ) );
const puppeteer = createRequire( resolve( here, '../package.json' ) )( 'puppeteer-core' );
const chrome = process.env.CHROME || '/Applications/Google Chrome.app/Contents/MacOS/Google Chrome';
const [ url, shots ] = process.argv.slice( 2 );
if ( ! url ) {
	console.error( 'Usage: node bin/reflow-check.mjs <url> [shot-folder]' );
	process.exit( 2 );
}

const VIEWPORTS = [
	[ 1000, 560 ],
	[ 1280, 720 ],
	[ 320, 256 ],
	[ 320, 568 ],
];
const NARROW = 320;
const SETTLE_MS = 400;
const BOOT_MS = 120000;
const SLACK = 1; // Sub-pixel rounding.

// WCAG 1.4.12's user overrides, as the criterion states them.
const SPACING = `.lexbunker, .lexbunker * {
	line-height: 1.5 !important;
	letter-spacing: 0.12em !important;
	word-spacing: 0.16em !important;
}
.lexbunker p { margin-block-end: 2em !important; }`;
const ZOOM = 'html { font-size: 200% !important; }';
const CONDITIONS = [
	[ 'as it is', '' ],
	[ 'text spacing', SPACING ],
	[ 'text at 200%', ZOOM ],
];

/** A made-up address nobody writes from, kept for a moment so the list of kept addresses has a row to measure. */
const KEPT_ADDRESS = 'nobody@kept.example';
/** The made-up Downloads folder (bin/lib/generated-case.mjs) this check adds a case from: the papers of three cases among PDFs that are no court's. bin/a11y-check.mjs runs beside this check on one site and adds one from its own. */
const DOWNLOADS = 'downloads-reflow';
/** The case in it whose papers are read, so that its Document List names papers the folder lacks. */
const DOWNLOADS_NUMBER = 'I2099000123';
const wait = ( ms ) => new Promise( ( done ) => setTimeout( done, ms ) );

/** Runs in the page: what sideways scroll and what cut-off text there is inside `.lexbunker`. */
const measure = () => {
	const root = document.querySelector( '.lexbunker' );
	const cut = [];
	for ( const node of root.querySelectorAll( '*' ) ) {
		const box = node.getBoundingClientRect();
		const style = getComputedStyle( node );
		const own = [ ...node.childNodes ].some( ( child ) => child.nodeType === 3 && child.textContent.trim() );
		const shown = box.width && box.height && style.visibility !== 'hidden' && ! node.closest( '[hidden], .lexbunker-hidden, .lexbunker-sr-only, dialog:not([open])' ) && ! node.closest( '.lexbunker-viewer' );
		if ( ! own || ! shown ) {
			continue;
		}
		const scrolls = ( axis ) => /auto|scroll/.test( axis );
		const wide = node.scrollWidth > node.clientWidth + 1;
		const tall = node.scrollHeight > node.clientHeight + 1;
		// An ellipsis says what it hides in its tip; a pane that scrolls hides nothing.
		const said = style.textOverflow === 'ellipsis' && node.dataset.tip && node.dataset.tip.length >= node.textContent.trim().length;
		const lines = node.getClientRects().length;
		const clamped = style.webkitLineClamp !== 'none' && tall;
		// Text that spills out of a box that does not clip it is cut off only where an ancestor clips it, and spoils only what it runs into.
		const spills = wide && style.overflowX === 'visible';
		let ran = false;
		if ( spills ) {
			const range = document.createRange();
			range.selectNodeContents( node );
			const right = range.getBoundingClientRect().right;
			const clip = [ ...( function* () { for ( let up = node.parentElement; up; up = up.parentElement ) { yield up; } }() ) ].find( ( up ) => getComputedStyle( up ).overflowX !== 'visible' );
			const next = node.nextElementSibling;
			ran = ( clip && right > clip.getBoundingClientRect().right + 1 ) || ( next && next.getBoundingClientRect().width && right > next.getBoundingClientRect().left + 1 );
		}
		const hiddenWide = wide && ! scrolls( style.overflowX ) && ! said && ( ! spills || ran );
		const hiddenTall = tall && ! scrolls( style.overflowY ) && style.overflowY !== 'visible' && ! said && ! clamped;
		if ( hiddenWide || hiddenTall || ( clamped && ! said && ! node.dataset.tip ) ) {
			cut.push( `${ node.className || node.tagName }:"${ node.textContent.trim().slice( 0, 24 ) }" ${ node.scrollWidth }x${ node.scrollHeight}>${ node.clientWidth }x${ node.clientHeight }${ lines > 1 ? ' wrapped' : '' }` );
		}
	}
	const edge = Math.max( document.documentElement.scrollWidth, root.scrollWidth );
	const pageWidth = document.documentElement.clientWidth;
	const spill = [ ...root.querySelectorAll( '*' ) ].filter( ( node ) => ! node.closest( '[hidden], .lexbunker-hidden, .lexbunker-viewer, .lexbunker-list, .lexbunker-folders, .lexbunker-crumbs' ) && node.getBoundingClientRect().width && node.getBoundingClientRect().right > pageWidth + 1 && getComputedStyle( node ).position !== 'absolute' ).map( ( node ) => `${ node.className || node.tagName }:"${ node.textContent.trim().slice( 0, 20 ) }" to ${ Math.round( node.getBoundingClientRect().right ) } in ${ node.parentElement.className }` );
	return { sideways: edge > pageWidth + 1 ? `${ edge }>${ pageWidth }` : '', cut, spill: spill.slice( 0, 4 ) };
};

let failed = 0;
const report = ( name, result ) => {
	const ok = ! result.sideways && ! result.cut.length && ! result.spill.length;
	failed += ok ? 0 : 1;
	const why = [ result.sideways && `sideways ${ result.sideways }`, ...result.cut.slice( 0, 3 ), ...result.spill.map( ( s ) => `past edge: ${ s }` ) ].filter( Boolean ).join( '; ' );
	console.log( `${ ok ? 'PASS' : 'FAIL' } ${ name }${ why ? ` -- ${ why }` : '' }` );
};

const browser = await puppeteer.launch( { executablePath: chrome, headless: true } );
/** The case made of the Downloads folder for the length of the run, taken off the site again at its end. */
let downloadsCase = 0;
try {
	// A page of the site, signed in as the scorecard's browser is, on the explorer.
	const open = async () => {
		const page = await browser.newPage();
		if ( process.env.LEXBUNKER_COOKIES ) {
			await browser.setCookie( ...JSON.parse( process.env.LEXBUNKER_COOKIES ) );
		}
		await page.goto( url, { waitUntil: 'networkidle2', timeout: BOOT_MS } );
		await page.waitForSelector( '.lexbunker-row', { timeout: BOOT_MS } );
		return page;
	};
	/** Asks the site something as the page does, and answers with what it said. */
	const ask = ( page, method, path, body ) => page.evaluate( async ( how, where, what ) => {
		const { rest, nonce } = window.lexbunker;
		const answer = await fetch( rest + where, { method: how, headers: { 'X-WP-Nonce': nonce, 'Content-Type': 'application/json' }, body: what ? JSON.stringify( what ) : undefined } );
		return answer.ok ? answer.json() : { failed: answer.status };
	}, method, path, body );
	{
		// The case read from the Downloads folder, as the screen reads one: until nothing is left.
		const page = await open();
		const listed = await ask( page, 'POST', '/import', { folder: `/cases/${ DOWNLOADS }`, number: DOWNLOADS_NUMBER } );
		downloadsCase = listed.case || 0;
		if ( ! downloadsCase ) {
			report( 'the case made of the Downloads folder', { sideways: '', cut: [ `the folder was not added: ${ JSON.stringify( listed ).slice( 0, 120 ) }` ], spill: [] } );
		}
		for ( let left = Infinity; downloadsCase; ) {
			const batch = await ask( page, 'POST', '/import/read', { case: downloadsCase } );
			if ( batch.failed || ! batch.left || batch.left >= left ) {
				break;
			}
			left = batch.left;
		}
		await page.close();
	}
	for ( const [ width, height ] of VIEWPORTS ) {
		const page = await browser.newPage();
		// The scorecard hands over the sign-in of its own page, as the cookies of its browser.
		if ( process.env.LEXBUNKER_COOKIES ) {
			await browser.setCookie( ...JSON.parse( process.env.LEXBUNKER_COOKIES ) );
		}
		await page.setViewport( { width, height } );
		await page.goto( url, { waitUntil: 'networkidle2', timeout: BOOT_MS } );
		await page.waitForSelector( '.lexbunker-row', { timeout: BOOT_MS } );
		await wait( SETTLE_MS );
		if ( shots && width === NARROW && height === 568 ) {
			await page.screenshot( { path: resolve( shots, 'reflow-320.png' ) } );
		}
		if ( shots && width === 1000 ) {
			await page.screenshot( { path: resolve( shots, 'reflow-1000x560.png' ) } );
		}
		for ( const [ label, css ] of CONDITIONS ) {
			const style = await page.addStyleTag( { content: css || '/* as it is */' } );
			await wait( SETTLE_MS );
			const at = `${ width }x${ height } ${ label }`;
			report( `${ at }, list`, await page.evaluate( measure ) );

			const reachable = await page.evaluate( () => {
				const inside = ( selector ) => {
					const node = document.querySelector( selector );
					if ( ! node ) {
						return false;
					}
					const box = node.getBoundingClientRect();
					return box.width > 0 && box.height > 0 && box.left >= 0 && box.right <= document.documentElement.clientWidth + 1;
				};
				return [ '.lexbunker-picker, .lexbunker-case', '.lexbunker-search', '.lexbunker-mail-open', '.lexbunker-more', '.lexbunker-browse', '.lexbunker-read' ].filter( ( selector ) => ! inside( selector ) );
			} );
			report( `${ at }, bar and panes reachable`, { sideways: '', cut: reachable.map( ( s ) => `not in view: ${ s }` ), spill: [] } );

			// Help, opened from the More menu: its text wraps inside the dialog, and the dialog is within the width.
			const more = await page.$( '.lexbunker-more' );
			await more.evaluate( ( node ) => node.scrollIntoView() );
			await more.click();
			await page.evaluate( () => [ ...document.querySelectorAll( '.lexbunker-menu [role="menuitem"]' ) ].find( ( item ) => item.textContent === 'Help…' )?.click() );
			await wait( SETTLE_MS );
			const help = await page.evaluate( () => {
				const open = document.querySelector( 'dialog.lexbunker-help[open]' );
				const box = open && open.getBoundingClientRect();
				return { fits: Boolean( box && box.left >= 0 && box.right <= document.documentElement.clientWidth + 1 ) };
			} );
			const helpResult = await page.evaluate( measure );
			helpResult.cut.push( ...( help.fits ? [] : [ 'dialog not open or not within the width' ] ) );
			report( `${ at }, Help dialog`, helpResult );
			await page.keyboard.press( 'Escape' );
			await wait( SETTLE_MS );

			const mail = await page.$( '.lexbunker-mail-open' );
			if ( mail ) {
				await mail.evaluate( ( node ) => node.scrollIntoView() );
				await mail.click();
				await wait( SETTLE_MS );
				const dialog = await page.evaluate( () => {
					const open = document.querySelector( 'dialog[open]' );
					const box = open && open.getBoundingClientRect();
					return { fits: Boolean( box && box.left >= 0 && box.right <= document.documentElement.clientWidth + 1 ) };
				} );
				const result = await page.evaluate( measure );
				result.cut.push( ...( dialog.fits ? [] : [ 'dialog not within the width' ] ) );
				report( `${ at }, Mail dialog`, result );
				// The kept addresses, in the same dialog: one made-up address is kept while they are measured, so the list holds a row, and is let go after.
				const row = '.lexbunker-kept-row';
				await page.$$eval( '.lexbunker-mail-update button', ( buttons ) => buttons.find( ( button ) => button.textContent === 'Kept addresses' ).click() );
				await page.waitForSelector( '#lexbunker-kept-field', { visible: true } );
				await page.type( '#lexbunker-kept-field', KEPT_ADDRESS );
				await page.keyboard.press( 'Enter' );
				// Kept, looked for at once, and done: its row says what that came to, and its buttons can be pressed again.
				await page.waitForFunction( ( selector, address ) => [ ...document.querySelectorAll( selector ) ].some( ( one ) => one.textContent.startsWith( address ) && one.querySelector( '.lexbunker-kept-did' ).textContent && ! one.querySelector( 'button:disabled' ) ), {}, row, KEPT_ADDRESS );
				const kept = await page.evaluate( measure );
				kept.cut.push( ...( await page.$eval( 'dialog[open]', ( open ) => open.getBoundingClientRect().right <= document.documentElement.clientWidth + 1 ) ? [] : [ 'dialog not within the width' ] ) );
				report( `${ at }, Mail dialog, kept addresses`, kept );
				const rows = await page.$$eval( row, ( all ) => all.length );
				await page.$$eval( row, ( all, address ) => all.find( ( one ) => one.textContent.startsWith( address ) ).querySelector( '.lexbunker-kept-stop' ).click(), KEPT_ADDRESS );
				// Stop keeping asks first; the answer that lets the address go is the dialog's second button.
				await page.waitForFunction( () => document.querySelector( '.lexbunker-ask' )?.matches( ':modal' ) );
				await page.$$eval( '.lexbunker-ask button', ( buttons ) => buttons.find( ( button ) => button.textContent === 'Stop keeping it' ).click() );
				await page.waitForFunction( ( selector, before ) => document.querySelectorAll( selector ).length < before, {}, row, rows );
				await page.keyboard.press( 'Escape' );
				await wait( SETTLE_MS );
			}

			// A folder that holds the papers of several cases asks which one; the dialog is within the width, and its choices wrap inside it.
			await more.evaluate( ( node ) => node.scrollIntoView() );
			await more.click();
			await page.evaluate( () => [ ...document.querySelectorAll( '.lexbunker-menu [role="menuitem"]' ) ].find( ( item ) => item.textContent.startsWith( 'Add a case' ) )?.click() );
			await page.waitForSelector( '.lexbunker-crumbs button', { visible: true } );
			await page.$eval( '.lexbunker-crumbs button', ( node ) => node.click() );
			for ( const folder of [ 'cases', DOWNLOADS ] ) {
				await page.waitForFunction( ( wanted ) => [ ...document.querySelectorAll( '.lexbunker-folder span' ) ].some( ( node ) => node.textContent === wanted ), { timeout: BOOT_MS }, folder );
				await page.evaluate( ( wanted ) => [ ...document.querySelectorAll( '.lexbunker-folder' ) ].find( ( node ) => node.firstChild.textContent === wanted ).click(), folder );
			}
			await page.waitForFunction( () => /^Add this folder · \d+ PDFs$/.test( document.querySelector( '.lexbunker-dialog .is-primary' ).textContent ), { timeout: BOOT_MS } );
			await page.$eval( '.lexbunker-dialog .is-primary', ( node ) => node.click() );
			const asked = await page.waitForFunction( () => document.querySelector( '.lexbunker-which-list .lexbunker-folder' ), { timeout: SETTLE_MS * 40 } ).then( () => true, () => false );
			await wait( SETTLE_MS );
			const question = await page.evaluate( measure );
			question.cut.push( ...( asked ? [] : [ 'the question of which case was not asked' ] ), ...( await page.evaluate( () => {
				const open = document.querySelector( 'dialog[open]' );
				const box = open && open.getBoundingClientRect();
				return box && box.left >= 0 && box.right <= document.documentElement.clientWidth + 1 ? [] : [ 'dialog not within the width' ];
			} ) ) );
			report( `${ at }, the question of which case`, question );
			await page.keyboard.press( 'Escape' );
			await wait( SETTLE_MS );

			// The case made of that folder lacks papers its Document List names: the foot says how many, and a dialog lists them.
			if ( downloadsCase ) {
				const mine = await page.$eval( 'select.lexbunker-case', ( select ) => select.value );
				await page.select( 'select.lexbunker-case', String( downloadsCase ) );
				const counted = await page.waitForFunction( () => document.querySelector( '.lexbunker-missing-link' ) && ! document.querySelector( '.lexbunker-missing-link' ).hidden, { timeout: SETTLE_MS * 40 } ).then( () => true, () => false );
				await wait( SETTLE_MS );
				const foot = await page.evaluate( measure );
				foot.cut.push( ...( counted ? [] : [ 'the foot does not count the papers that are not here yet' ] ) );
				report( `${ at }, the list with the papers not here yet in its foot`, foot );
				if ( counted ) {
					await page.$eval( '.lexbunker-missing-link', ( node ) => node.scrollIntoView() );
					await page.click( '.lexbunker-missing-link' );
					await wait( SETTLE_MS );
					const missing = await page.evaluate( measure );
					missing.cut.push( ...( await page.evaluate( () => {
						const open = document.querySelector( '.lexbunker-missing[open]' );
						const box = open && open.getBoundingClientRect();
						return box && box.left >= 0 && box.right <= document.documentElement.clientWidth + 1 ? [] : [ 'dialog not open or not within the width' ];
					} ) ) );
					report( `${ at }, the list of what is not here yet`, missing );
					await page.keyboard.press( 'Escape' );
					await wait( SETTLE_MS );
				}
				await page.select( 'select.lexbunker-case', mine );
				await page.waitForFunction( () => document.querySelector( '.lexbunker-row' ), { timeout: BOOT_MS } );
				await wait( SETTLE_MS );
			}

			const row = await page.$( '.lexbunker-row' );
			if ( row ) {
				await row.evaluate( ( node ) => node.scrollIntoView() );
				await row.click();
				await wait( SETTLE_MS );
				await page.$eval( '.lexbunker-read', ( node ) => node.scrollIntoView() );
				report( `${ at }, paper open`, await page.evaluate( measure ) );
			}
			await style.evaluate( ( node ) => node.remove() );
		}
		await page.close();
	}
} finally {
	if ( downloadsCase ) {
		const page = await browser.newPage();
		if ( process.env.LEXBUNKER_COOKIES ) {
			await browser.setCookie( ...JSON.parse( process.env.LEXBUNKER_COOKIES ) );
		}
		await page.goto( url, { waitUntil: 'networkidle2', timeout: BOOT_MS } );
		const gone = await page.evaluate( async ( id ) => {
			const { rest, nonce } = window.lexbunker;
			const answer = await fetch( `${ rest }/cases/${ id }`, { method: 'DELETE', headers: { 'X-WP-Nonce': nonce } } );
			return answer.ok ? '' : `the site answered ${ answer.status }`;
		}, downloadsCase );
		report( 'the case made of the Downloads folder is taken off the site again', { sideways: '', cut: gone ? [ gone ] : [], spill: [] } );
	}
	await browser.close();
}
console.log( failed ? `${ failed } check(s) failed` : 'all checks passed' );
process.exit( failed ? 1 : 0 );
