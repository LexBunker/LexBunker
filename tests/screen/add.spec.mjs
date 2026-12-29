/**
 * Adding a case on the screen, by opening its folder: a federal folder, one
 * saved under names of the person's own, one read a file at a time, and the
 * site as it is before any case is added.
 */
import { readdirSync } from 'node:fs';
import { resolve } from 'node:path';
import { test, expect, STEP_MS, ONE_FILE_A_READ, picture } from './site.mjs';

/** How long a scan may take to be read in the browser. */
const OCR_WAIT_MS = 4 * 60 * 1000;

/** Opens "Add a case…" from the More menu and goes to the folder the made-up cases are in. */
const toCases = async ( page ) => {
	await page.click( '.lexbunker-more' );
	await page.evaluate( () => [ ...document.querySelectorAll( '.lexbunker-menu button' ) ].find( ( b ) => b.textContent.startsWith( 'Add a case' ) ).click() );
	await page.waitForSelector( '.lexbunker-crumbs button' );
	// To the top of the path, unless the chooser opened there, where that part of the path cannot be pressed.
	await page.evaluate( () => document.querySelector( '.lexbunker-crumbs button' ).click() );
	await openFolder( page, 'cases' );
};
/** Opens a folder the chooser lists, by its name. */
const openFolder = async ( page, name ) => {
	await page.waitForFunction( ( wanted ) => [ ...document.querySelectorAll( '.lexbunker-folder span' ) ].some( ( n ) => n.textContent === wanted ), name, { timeout: STEP_MS } );
	await page.evaluate( ( wanted ) => [ ...document.querySelectorAll( '.lexbunker-folder' ) ].find( ( n ) => n.firstChild.textContent === wanted ).click(), name );
};
/** Waits for the button that adds the open folder to count its PDFs, and presses it. */
const addIt = async ( page, pdfs ) => {
	await page.waitForFunction( ( n ) => new RegExp( `Add this folder · ${ n } PDFs` ).test( document.querySelector( '.lexbunker-dialog .is-primary' ).textContent ), pdfs, { timeout: STEP_MS } );
	await page.click( '.lexbunker-dialog .is-primary' );
};
/** Types into the search box as a keystroke does. */
const search = ( page, words ) => page.$eval( '.lexbunker-search', ( input, value ) => {
	input.value = value;
	input.dispatchEvent( new Event( 'input' ) );
}, words );

test( 'A case is added by opening its folder, with nothing typed', async ( { page, roe, copyFolder } ) => {
	const mine = copyFolder( 'pacer' );
	await toCases( page );
	await page.waitForFunction( () => [ ...document.querySelectorAll( '.lexbunker-folder' ) ].some( ( n ) => n.firstChild.textContent === 'nyscef' && n.textContent.includes( '11 PDFs' ) ), undefined, { timeout: STEP_MS } );
	await picture( page, 'add' );
	await openFolder( page, mine );
	await addIt( page, 8 );
	await page.waitForFunction( () => ! document.querySelector( '.lexbunker-dialog' ).open && document.querySelectorAll( '.lexbunker-row' ).length === 8, undefined, { timeout: STEP_MS } );
} );

test( 'A case added by mistake comes out again from "Remove this case…" in the menu, after a question that names what goes and what stays, with the keyboard on keeping it; Escape keeps it; removed, its PDFs are still in their folder, and an application password may not remove a case', async ( { page, roe, site, copyFolder } ) => {
	expect( roe.id, 'another case, for the screen to open once this one is removed' ).toBeGreaterThan( 0 );
	const mine = copyFolder( 'pacer' );
	const pdfs = readdirSync( resolve( site.cases, mine ) ).sort().join( ', ' );
	await toCases( page );
	await openFolder( page, mine );
	await addIt( page, 8 );
	await page.waitForFunction( () => ! document.querySelector( '.lexbunker-dialog' ).open && document.querySelectorAll( '.lexbunker-row' ).length === 8, undefined, { timeout: STEP_MS } );
	const added = await page.evaluate( () => ( { id: Number( document.querySelector( '.lexbunker-case' ).value ), name: document.querySelector( '.lexbunker-case' ).selectedOptions[ 0 ].textContent } ) );
	const removeIt = async () => {
		await page.click( '.lexbunker-more' );
		await page.evaluate( () => [ ...document.querySelectorAll( '.lexbunker-menu button' ) ].find( ( b ) => b.textContent === 'Remove this case…' ).click() );
		await page.waitForSelector( '.lexbunker-ask[open]', { timeout: STEP_MS } );
		return page.evaluate( () => {
			const ask = document.querySelector( '.lexbunker-ask' );
			return { title: ask.querySelector( 'h2' ).textContent, about: ask.querySelector( '#lexbunker-ask-about' ).innerText.replace( /\s+/g, ' ' ), buttons: [ ...ask.querySelectorAll( 'button' ) ].map( ( b ) => b.textContent ).join( ', ' ), on: document.activeElement.textContent };
		} );
	};
	const asked = await removeIt();
	await picture( page, 'remove-case-ask' );
	expect( { title: asked.title, buttons: asked.buttons, on: asked.on }, 'the question' ).toEqual( { title: `Remove “${ added.name.replace( / \(.*\)$/, '' ) }” from this site?`, buttons: 'Keep it, Remove the case', on: 'Keep it' } );
	expect( asked.about, 'what the question says goes and stays' ).toMatch( /^Its 8 papers and their words leave this site, and so do any mail added to the case and the list of what an agent has read of it\. The PDFs stay in \/.+, and nothing in Apple Mail changes\. Adding the folder again brings the papers back\.$/ );
	await page.keyboard.press( 'Escape' );
	await page.waitForFunction( () => ! document.querySelector( '.lexbunker-ask' ).open );
	expect( await page.$$eval( '.lexbunker-case option', ( options, id ) => options.some( ( o ) => Number( o.value ) === id ), added.id ), 'the case after Escape' ).toBe( true );
	// An agent's application password may not remove a case: only the screen's own signed requests may.
	const byPassword = await page.evaluate( async ( id ) => {
		const { rest, nonce } = window.lexbunker;
		const made = await ( await fetch( window.lexbunker.connect.passwords, { method: 'POST', headers: { 'X-WP-Nonce': nonce, 'Content-Type': 'application/json' }, body: JSON.stringify( { name: 'Remove test' } ) } ) ).json();
		const user = window.lexbunker.connect.user;
		const answer = await fetch( `${ rest }/cases/${ id }`, { method: 'DELETE', credentials: 'omit', headers: { Authorization: `Basic ${ btoa( `${ user }:${ made.password }` ) }` } } );
		await fetch( `${ window.lexbunker.connect.passwords }/${ made.uuid }`, { method: 'DELETE', headers: { 'X-WP-Nonce': nonce } } );
		return answer.status;
	}, added.id );
	expect( byPassword, 'what removing the case with an application password answered' ).toBe( 403 );
	await removeIt();
	await page.evaluate( () => [ ...document.querySelectorAll( '.lexbunker-ask button' ) ].find( ( b ) => b.textContent === 'Remove the case' ).click() );
	await page.waitForFunction( ( id ) => ! [ ...document.querySelectorAll( '.lexbunker-case option' ) ].some( ( o ) => Number( o.value ) === id ), added.id, { timeout: STEP_MS } );
	// The new list is drawn first; the keyboard is put on the case picker once the case shown is loaded.
	await page.waitForFunction( () => document.activeElement === document.querySelector( '.lexbunker-case' ), undefined, { timeout: STEP_MS } ).catch( () => {} );
	const after = await page.evaluate( ( id ) => ( { on: document.activeElement.className, another: Number( document.querySelector( '.lexbunker-case' ).value ) > 0 && Number( document.querySelector( '.lexbunker-case' ).value ) !== id } ), added.id );
	expect( after, 'the screen after the case is removed' ).toEqual( { on: 'lexbunker-case', another: true } );
	expect( readdirSync( resolve( site.cases, mine ) ).sort().join( ', ' ), 'the PDFs in the folder after the case is removed' ).toBe( pdfs );
} );

test( 'A federal folder saved as "Doc 34.pdf", added on screen and read, is named with the case number on its headers, lists each paper by its number and filed date, and cites it as a federal case; its scan the court stamped is read in the browser, and search finds what its picture says; an attachment is listed under its own number after its entry, in a column wide enough for the number, opens as a paper of its own, and is found and cited by its number', async ( { page, roe, copyFolder } ) => {
	const mine = copyFolder( 'saved' );
	const NUMBERS = '1 1-1 5 5-1 8-1 9 12 12-2 12-10 20 34 -';
	await test.step( 'added, read and named', async () => {
		await toCases( page );
		await openFolder( page, mine );
		await addIt( page, 12 );
		// The dialog closes on the list with the reading begun, so a list with nothing left to read is the folder read to its end: its papers, and then the two pages of the scan the court stamped, which wait for OCR.
		await page.waitForFunction( () => ! document.querySelector( '.lexbunker-dialog' ).open && document.querySelectorAll( '.lexbunker-row' ).length === 12 && ! document.querySelector( '.lexbunker-reading' ).textContent && ! document.querySelector( '.lexbunker-row .lexbunker-flag' ), undefined, { timeout: OCR_WAIT_MS } );
		// Paper 12 is a scan whose only text is the court's header. Its first page's picture has words, which OCR read under the header; its second's has none, and is its header and no more.
		const scan = await page.evaluate( async () => {
			const { rest, nonce } = window.lexbunker;
			const ask = async ( query ) => ( await fetch( `${ rest }/papers${ rest.includes( '?' ) ? '&' : '?' }case=${ document.querySelector( '.lexbunker-case' ).value }${ query }`, { headers: { 'X-WP-Nonce': nonce } } ) ).json();
			const twelve = ( await ask( '' ) ).papers.find( ( paper ) => paper.number === 12 );
			const found = await ask( '&q=' + encodeURIComponent( 'order of the court' ) );
			return { unread: twelve.unread, ocr: twelve.ocr, filed: twelve.filed, cited: found.passages.map( ( hit ) => hit.cite ).includes( 'ECF No. 12 at 1' ) };
		} );
		expect( scan, 'the stamped scan, read' ).toEqual( { unread: 0, ocr: 1, filed: '2031-03-10', cited: true } );
		const read = await page.evaluate( () => ( {
			label: document.querySelector( '.lexbunker-case' ).selectedOptions[ 0 ]?.textContent,
			heading: document.querySelector( 'h1.lexbunker-hidden' ).textContent,
			numbers: [ ...document.querySelectorAll( '.lexbunker-row .lexbunker-no' ) ].map( ( n ) => n.textContent || '-' ).join( ' ' ),
			filed: [ ...document.querySelectorAll( '.lexbunker-row .lexbunker-filed' ) ].map( ( n ) => n.textContent || '-' ).join( ' ' ),
			tip: document.querySelector( '.lexbunker-tip' ).textContent,
		} ) );
		// No name in the folder states the case: its number is the one on its papers' headers.
		expect( read.label ).toBe( `${ mine } (3-31-40125-abc)` );
		expect( read.heading, "the page's heading" ).toBe( read.label );
		expect( read.numbers ).toBe( NUMBERS );
		expect( read.filed ).toBe( '2031-03-03 2031-03-03 2031-03-04 2031-03-04 - - 2031-03-10 2031-03-10 2031-03-10 2031-03-17 2031-03-24 -' );
		// Only a federal case is told what its docket sheet would add.
		expect( read.tip ).toContain( 'docket sheet' );
		// The paper saved under a name of the person's own, which only its header numbers.
		await page.evaluate( () => [ ...document.querySelectorAll( '.lexbunker-row' ) ].find( ( row ) => row.querySelector( '.lexbunker-no' ).textContent === '20' ).click() );
		await expect( page.locator( '.lexbunker-opened' ) ).toHaveText( 'ECF No. 20 · Order on fees · 1 page' );
	} );

	await test.step( 'an attachment', async () => {
		const seen = await page.evaluate( () => {
			const cells = [ ...document.querySelectorAll( '.lexbunker-row .lexbunker-no' ) ];
			const words = document.createRange();
			// A number wider than its column is drawn over the date beside it.
			const over = cells.filter( ( cell ) => {
				words.selectNodeContents( cell );
				return words.getBoundingClientRect().width > cell.getBoundingClientRect().width;
			} );
			return { over: over.map( ( cell ) => cell.textContent ).join( ', ' ), said: cells.find( ( cell ) => cell.textContent === '5-1' )?.parentNode.ariaLabel };
		} );
		expect( seen.over, 'numbers too wide for their column' ).toBe( '' );
		expect( seen.said ).toMatch( /^Document 5-1, / );
		await page.evaluate( () => [ ...document.querySelectorAll( '.lexbunker-row' ) ].find( ( row ) => row.querySelector( '.lexbunker-no' ).textContent === '5-1' ).click() );
		await expect( page.locator( '.lexbunker-opened' ) ).toHaveText( 'ECF No. 5-1 · Doc 5-1 · 1 page' );
		// The paper whose file the reader holds, by the number the record gives it.
		const holds = await page.evaluate( async () => {
			const { rest, nonce } = window.lexbunker;
			const { papers } = await ( await fetch( `${ rest }/papers${ rest.includes( '?' ) ? '&' : '?' }case=${ document.querySelector( '.lexbunker-case' ).value }`, { headers: { 'X-WP-Nonce': nonce } } ) ).json();
			const file = decodeURIComponent( document.querySelector( '.lexbunker-viewer' ).src );
			return papers.filter( ( paper ) => new RegExp( `/file/${ paper.id }(\\D|$)` ).test( file ) ).map( ( paper ) => paper.number ).join( ', ' );
		} );
		expect( holds, 'the paper in the reader' ).toBe( '5-1' );
		// Its number is on its page, in the court's header, so the search box finds it by the number.
		await search( page, '5-1' );
		await page.waitForSelector( '.lexbunker-hit', { timeout: STEP_MS } );
		expect( await page.$$eval( '.lexbunker-hit .lexbunker-cite', ( nodes ) => nodes.map( ( n ) => n.textContent ).join( ', ' ) ) ).toBe( 'ECF No. 5-1 at 1' );
	} );
} );

test( 'A site with no case shows one line, one primary button, quiet Help and Text and colours buttons, and no bar', async ( { page, site, signedIn } ) => {
	await page.route( ( url ) => /lexbunker\/v1\/cases/.test( decodeURIComponent( url.href ) ), ( route ) => route.fulfill( { contentType: 'application/json', body: '[]' } ) );
	await page.goto( `${ site.url }/`, { waitUntil: 'networkidle' } );
	await picture( page, 'first-run' );
	const seen = await page.evaluate( () => ( {
		buttons: [ ...document.querySelectorAll( '#lexbunker button' ) ].filter( ( b ) => b.offsetParent ).map( ( b ) => b.textContent + ( b.classList.contains( 'is-primary' ) ? ' (primary)' : '' ) ),
		bar: !! document.querySelector( '.lexbunker-bar' ).offsetParent,
	} ) );
	expect( seen ).toEqual( { buttons: [ 'Choose a folder… (primary)', 'Help…', 'Text and colours…' ], bar: false } );
} );

test( 'A folder added on screen is listed whole at once, answers a search while it is still being read, and ends as the same folder read in one go', async ( { page, site, signedIn, addCase, copyFolder } ) => {
	// The same folder read in one go, to compare with.
	const whole = await addCase( 'pacer' );
	const mine = copyFolder( 'pacer' );
	// From here one request reads one file, so the screen can be looked at between two of them.
	await page.context().addCookies( [ { name: ONE_FILE_A_READ, value: '1', url: site.url } ] );
	// Each request to read more of the folder; the one numbered `hold` is kept from the site until it is let go.
	const reads = [];
	let hold = 1;
	let held = null;
	await page.route( ( url ) => decodeURIComponent( url.href ).includes( '/lexbunker/v1/import/read' ), async ( route ) => {
		if ( route.request().method() === 'POST' ) {
			reads.push( route );
			if ( reads.length === hold ) {
				held = route;
				return;
			}
		}
		await route.continue();
	} );
	const heldAt = ( number ) => expect.poll( () => !! held && reads.length, { message: `read ${ number } of the folder is asked for and held`, timeout: STEP_MS } ).toBe( number );
	const letGo = async ( next ) => {
		const route = held;
		held = null;
		hold = next;
		await route.continue();
	};
	const look = () => page.evaluate( () => ( {
		dialog: document.querySelector( '.lexbunker-dialog' ).open,
		count: document.querySelector( '.lexbunker-count' ).textContent,
		line: document.querySelector( '.lexbunker-reading' ).textContent,
		numbers: [ ...document.querySelectorAll( '.lexbunker-row .lexbunker-no' ) ].map( ( n ) => n.textContent ).join( ' ' ),
		untitled: [ ...document.querySelectorAll( '.lexbunker-row .lexbunker-title-text' ) ].filter( ( n ) => /^ECF \d+$/.test( n.textContent ) ).length,
		waiting: [ ...document.querySelectorAll( '.lexbunker-row .lexbunker-flag' ) ].filter( ( n ) => n.textContent === 'not read' ).length,
		chosen: document.querySelector( '.lexbunker-row.is-chosen .lexbunker-no' )?.textContent,
		top: document.querySelector( '.lexbunker-list' ).scrollTop,
	} ) );

	await page.goto( `${ site.url }/`, { waitUntil: 'domcontentloaded' } );
	await page.waitForSelector( '.lexbunker-row', { timeout: STEP_MS } );
	await toCases( page );
	await openFolder( page, mine );
	await addIt( page, 8 );

	// Before a single file has been opened.
	await heldAt( 1 );
	await expect( page.locator( '.lexbunker-reading' ) ).toHaveText( 'Reading the folder…' );
	const listed = await look();
	expect( { dialog: listed.dialog, count: listed.count, numbers: listed.numbers, waiting: listed.waiting }, 'with no file read yet' ).toEqual( { dialog: false, count: '8 files', numbers: '1 5 6 7 10 14 15 ', waiting: 8 } );
	await page.click( '.lexbunker-row:nth-child(2)' );

	// Three files in: the docket sheet and two papers.
	await letGo( 4 );
	await heldAt( 4 );
	await expect( page.locator( '.lexbunker-reading' ) ).toHaveText( 'Reading the folder, 3 of 8', { timeout: STEP_MS } );
	const midway = await look();
	expect( { untitled: midway.untitled, waiting: midway.waiting, chosen: midway.chosen, top: midway.top }, 'with three files read' ).toEqual( { untitled: 0, waiting: 5, chosen: '5', top: listed.top } );
	await search( page, 'voluntary petition' );
	await page.waitForSelector( '.lexbunker-hit', { timeout: STEP_MS } );
	expect( await page.$$eval( '.lexbunker-hit .lexbunker-cite', ( nodes ) => nodes.map( ( n ) => n.textContent ) ), 'found during the reading' ).toContain( 'ECF No. 1 at 1' );
	expect( ( await look() ).line ).toBe( 'Reading the folder, 3 of 8' );
	await search( page, '' );
	await page.waitForFunction( () => ! document.querySelector( '.lexbunker-hit' ) && document.querySelectorAll( '.lexbunker-row' ).length === 8, undefined, { timeout: STEP_MS } );

	// To the end.
	await letGo( 0 );
	await page.waitForFunction( () => ! document.querySelector( '.lexbunker-reading' ).textContent.startsWith( 'Reading the folder' ) && ! document.querySelector( '.lexbunker-row .lexbunker-flag' ), undefined, { timeout: STEP_MS } );
	expect( reads, "the requests that read the folder's 8 files" ).toHaveLength( 8 );
	const [ batched, inOneGo ] = await page.evaluate( async ( other ) => {
		const { rest, nonce } = window.lexbunker;
		// What each paper's row says, without the id that differs between two copies of one folder.
		const said = async ( id ) => JSON.stringify( ( await ( await fetch( `${ rest }/papers${ rest.includes( '?' ) ? '&' : '?' }case=${ id }`, { headers: { 'X-WP-Nonce': nonce } } ) ).json() ).papers.map( ( paper ) => ( { ...paper, id: 0 } ) ) );
		return [ await said( document.querySelector( '.lexbunker-case' ).value ), await said( other ) ];
	}, whole );
	expect( batched ).toBe( inOneGo );
} );
