/**
 * A case made from a folder of mixed downloads, as a person's Downloads folder
 * is: the papers of several cases and PDFs that are no court's. The chooser
 * asks which case, the case is only the PDFs that carry its index number, and
 * what NYSCEF's Document List names that the folder lacks is counted in the
 * list's foot and listed in a dialog of its own.
 */
import { copyFileSync, readdirSync, rmSync } from 'node:fs';
import { basename, resolve } from 'node:path';
import { test, expect, STEP_MS, picture } from './site.mjs';
import { toCases, inCases, openFolder, addIt } from './folders.mjs';
import { listenTo } from './keys.mjs';

/** The PDFs the Downloads folder (bin/lib/generated-case.mjs) holds directly, the one inside "Case papers" not counted. */
const DIRECT_PDFS = 17;
/** What each choice of the question reads as, in the order the question gives them: the most papers first. */
const CHOICES = [
	'Jane Q Roe v. John Q Public I2099000123, 6 papers',
	'Acme Widgets v. Sam Sample I2099000222, 4 papers',
	'Lee Example v. Kim Example I2099000444, 1 paper',
	'The whole folder Every PDF in it and in every folder inside it, however deep, as one case',
];

/** The path of a made-up case's paper, by its document number, in the folders the worker's site was given. */
const paperOf = ( site, folder, number ) => resolve( site.cases, folder, readdirSync( resolve( site.cases, folder ) ).find( ( one ) => one.startsWith( `${ number }_` ) ) );

/** What the chooser says and shows while it asks which case. */
const question = ( page ) => page.evaluate( () => {
	const dialog = document.querySelector( '.lexbunker-dialog[open]' );
	return {
		title: dialog.querySelector( '#lexbunker-chooser-title' ).textContent,
		about: dialog.querySelector( '#lexbunker-chooser-about' ).textContent,
		choices: [ ...dialog.querySelectorAll( '.lexbunker-which-list .lexbunker-folder' ) ].map( ( button ) => button.innerText.replace( /\s+/g, ' ' ).trim() ),
		note: dialog.querySelector( '.lexbunker-which-note' ).textContent,
		on: document.activeElement.innerText.replace( /\s+/g, ' ' ).trim(),
		buttons: [ ...dialog.querySelectorAll( '.lexbunker-dialog-row button' ) ].filter( ( button ) => ! button.hidden ).map( ( button ) => button.textContent ),
		folders: dialog.querySelector( '.lexbunker-folders:not(.lexbunker-which-list)' ).getClientRects().length > 0,
	};
} );
/** Waits for the question. */
const asked = ( page ) => page.waitForFunction( () => document.querySelector( '#lexbunker-chooser-title' ).textContent === 'Which case is this?' && document.querySelector( '.lexbunker-which-list .lexbunker-folder' ), undefined, { timeout: STEP_MS } );
/** The link in the list's foot, as the page shows it now. */
const footLink = ( page ) => page.evaluate( () => {
	const link = document.querySelector( '.lexbunker-missing-link' );
	return link && ! link.hidden ? link.textContent : '';
} );

/** Adds the first case the question of the Downloads folder gives, Roe's, and waits for the foot to count the papers its list names that the folder lacks. */
const addRoe = async ( page, quiet, folder ) => {
	await toCases( page );
	await openFolder( page, folder );
	await addIt( page, DIRECT_PDFS );
	await asked( page );
	await page.keyboard.press( 'Enter' );
	await page.waitForFunction( () => ! document.querySelector( '.lexbunker-dialog' ).open && document.querySelector( '.lexbunker-count' ).textContent === '7 files', undefined, { timeout: STEP_MS } );
	await quiet();
	await page.waitForFunction( () => document.querySelector( '.lexbunker-missing-link' ) && ! document.querySelector( '.lexbunker-missing-link' ).hidden, undefined, { timeout: STEP_MS } );
};
/** How long a state the screen reaches at once is waited for, so that a screen that does not reach it fails soon. */
const SOON_MS = 15 * 1000;
/** How long an answer that comes late is given to do what it should not. */
const LATE_MS = 3 * 1000;

/** Whether a request adds a folder as a case (POST /import, not the reading that follows it, /import/read). */
const addsFolder = ( request ) => 'POST' === request.method() && /lexbunker\/v1\/import(?!\/read)/.test( decodeURIComponent( request.url() ) );
/** A request held until it is let go. */
const holding = () => {
	let release;
	const held = new Promise( ( done ) => ( release = done ) );
	return { held, release };
};
/** Whether a request is for what is not here yet, the list's foot (GET /missing). */
const asksMissing = ( url ) => /lexbunker\/v1\/missing/.test( decodeURIComponent( url.href ) );
/** Chooses an item of the More menu by its words. */
const fromMenu = async ( page, words ) => {
	await page.click( '.lexbunker-more' );
	await page.evaluate( ( text ) => [ ...document.querySelectorAll( '.lexbunker-menu button' ) ].find( ( b ) => b.textContent === text ).click(), words );
};
/** Puts the three papers the list names that the folder lacks into the folder, as they come from NYSCEF. */
const downloadTheRest = ( site, home ) => {
	for ( const number of [ 6, 7, 8 ] ) {
		copyFileSync( paperOf( site, 'nyscef', number ), resolve( home, basename( paperOf( site, 'nyscef', number ) ) ) );
	}
};
/** Whether a request is for a case's papers (GET /papers). */
const asksPapers = ( url ) => /lexbunker\/v1\/papers/.test( decodeURIComponent( url.href ) );
test( 'A folder that holds several cases asks which, as a list walked with the keys; the case chosen is its own PDFs and its Document List, and the foot counts what the list names that the folder lacks', async ( { page, site, roe, quiet, copyFolder } ) => {
	const mine = { name: copyFolder( 'downloads' ) };
	mine.home = resolve( site.cases, mine.name );
	expect( roe.id, 'another case, so that the bar and its menu are on the page' ).toBeGreaterThan( 0 );
	const ear = await listenTo( page );

	await test.step( 'the question names each case, with the choice of the whole folder, and takes the keys', async () => {
		await toCases( page );
		await openFolder( page, mine.name );
		await addIt( page, DIRECT_PDFS );
		await asked( page );
		const first = await question( page );
		await picture( page, 'downloads-which' );
		// What a screen reader is told as the question comes up: what is asked, and of which folder.
		await ear.hears( 0, /^Which case is this\? “.*” holds the papers of 3 cases, and 7 other PDFs\. Choose the case to add\./ );
		expect( first.title, 'the heading' ).toBe( 'Which case is this?' );
		expect( first.choices, 'the choices' ).toEqual( CHOICES );
		expect( first.about, 'what it says of the folder' ).toBe( `“${ mine.name }” holds the papers of 3 cases, and 7 other PDFs. Choose the case to add. A case chosen by its index number is read from the PDFs whose NYSCEF names carry it, with its Document List; every other PDF is passed over.` );
		expect( first.note, 'how far a case chosen by its number is looked for' ).toBe( 'A case chosen by its index number is looked for in this folder and the folders directly inside it, among no more than 10,000 files.' );
		expect( first.on, 'the keyboard is on the first choice' ).toBe( CHOICES[ 0 ] );
		expect( first.buttons, 'the buttons' ).toEqual( [ 'Back to the folders', 'Cancel' ] );
		expect( first.folders, 'the folders are put away' ).toBe( false );
		// One stop for Tab, then the arrows, Home and End.
		await page.keyboard.press( 'ArrowDown' );
		expect( ( await question( page ) ).on, 'the second choice' ).toBe( CHOICES[ 1 ] );
		// The keys put the keyboard there, so the choice shows it: one solid ring, and no other control drawn as focused.
		const ring = await page.evaluate( () => {
			const style = getComputedStyle( document.activeElement );
			return { style: style.outlineStyle, width: parseFloat( style.outlineWidth ), drawn: document.querySelectorAll( ':focus-visible' ).length };
		} );
		expect( ring.style, 'the ring of the choice the keys reached' ).toBe( 'solid' );
		expect( ring.width, 'its width' ).toBeGreaterThanOrEqual( 2 );
		expect( ring.drawn, 'controls drawn as focused' ).toBe( 1 );
		await page.keyboard.press( 'End' );
		expect( ( await question( page ) ).on, 'the last choice' ).toBe( CHOICES[ 3 ] );
		await page.keyboard.press( 'Home' );
		expect( ( await question( page ) ).on, 'back at the first' ).toBe( CHOICES[ 0 ] );
		const stops = await page.$$eval( '.lexbunker-which-list .lexbunker-folder', ( buttons ) => buttons.filter( ( button ) => button.tabIndex === 0 ).length );
		expect( stops, 'choices Tab stops at' ).toBe( 1 );
	} );

	await test.step( 'Back goes to the folders, and asking again asks again', async () => {
		await page.click( '.lexbunker-dialog-row >> text=Back to the folders' );
		const folders = await page.evaluate( () => ( { title: document.querySelector( '#lexbunker-chooser-title' ).textContent, which: ! document.querySelector( '.lexbunker-which' ).hidden, go: document.querySelector( '.lexbunker-dialog .is-primary' ).textContent } ) );
		expect( folders, 'the chooser after Back' ).toEqual( { title: 'Add a case', which: false, go: `Add this folder · ${ DIRECT_PDFS } PDFs` } );
		await addIt( page, DIRECT_PDFS );
		await asked( page );
	} );

	await test.step( 'choosing a case adds only its PDFs, and the foot counts the papers its Document List names that the folder lacks', async () => {
		// Enter on the first choice: Roe's.
		await page.keyboard.press( 'Enter' );
		await page.waitForFunction( () => ! document.querySelector( '.lexbunker-dialog' ).open && document.querySelector( '.lexbunker-count' ).textContent === '7 files', undefined, { timeout: STEP_MS } );
		await quiet();
		const added = await page.evaluate( () => ( { id: Number( document.querySelector( '.lexbunker-case' ).value ), label: document.querySelector( '.lexbunker-case' ).selectedOptions[ 0 ].textContent, on: document.activeElement.className } ) );
		expect( added.id, 'a case of its own' ).not.toBe( roe.id );
		expect( added.label, 'its name' ).toBe( 'Jane Q Roe v. John Q Public (I2099000123)' );
		expect( added.on, 'the keyboard is on the list' ).toBe( 'lexbunker-list' );
		await page.waitForFunction( () => document.querySelector( '.lexbunker-missing-link' ) && ! document.querySelector( '.lexbunker-missing-link' ).hidden, undefined, { timeout: STEP_MS } );
		expect( await footLink( page ), 'the foot' ).toBe( '3 papers not here yet' );
		await picture( page, 'downloads-foot' );
		// What a screen reader is told once the case is read: how far the case was taken, and what its Document List names that the folder lacks.
		// Said where the page is heard once the chooser has closed: a line said into the chooser's own place, as it closes, is not heard.
		await ear.hearsInPage( 0, /^Only the PDFs that carry I2099000123 are read\. 11 other PDFs were passed over\.$/ );
		await ear.hears( 0, /^NYSCEF’s Document List names 3 papers that are not in this case’s folder\.$/ );
	} );

	await test.step( 'the link opens the list of what is not here yet, with how to add it', async () => {
		await page.click( '.lexbunker-missing-link' );
		await page.waitForSelector( '.lexbunker-missing[open]', { timeout: STEP_MS } );
		const opened = await page.evaluate( () => {
			const dialog = document.querySelector( '.lexbunker-missing' );
			return {
				title: dialog.querySelector( 'h2' ).textContent,
				about: dialog.querySelector( '#lexbunker-missing-about' ).textContent,
				rows: [ ...dialog.querySelectorAll( '.lexbunker-missing-row' ) ].map( ( row ) => row.innerText.replace( /\s+/g, ' ' ).trim() ),
				how: [ ...dialog.querySelectorAll( 'p' ) ].map( ( p ) => p.textContent ).filter( Boolean ),
				buttons: [ ...dialog.querySelectorAll( '.lexbunker-dialog-row button' ) ].map( ( button ) => button.textContent ),
				on: document.activeElement.className,
				named: document.activeElement.getAttribute( 'aria-label' ),
			};
		} );
		await picture( page, 'downloads-missing' );
		expect( opened.title, 'its heading' ).toBe( 'Not here yet' );
		expect( opened.about, 'what it says' ).toBe( 'NYSCEF’s Document List names 3 papers that are not in this case’s folder.' );
		expect( opened.rows, 'each paper' ).toEqual( [
			'NYSCEF Doc. No. 6 NOTICE OF MOTION Received June 3, 2024 · Motion 2',
			'NYSCEF Doc. No. 7 AFFIDAVIT IN SUPPORT Received June 3, 2024 · Motion 2',
			'NYSCEF Doc. No. 8 EXHIBIT Received June 3, 2024 · Motion 2',
		] );
		expect( opened.how[ 1 ], 'what to do' ).toBe( `Sign in to NYSCEF yourself and download each as a PDF into /cases/${ mine.name } or a folder directly inside it, keeping the name NYSCEF gives the file. LexBunker never connects to NYSCEF. Then read the folder again, and the papers appear in the case.` );
		expect( opened.how[ 2 ], 'what the case is' ).toBe( 'This case is the PDFs in that folder whose names carry I2099000123, with its Document List. 11 other PDFs were passed over when the folder was last read.' );
		expect( opened.buttons, 'its buttons' ).toEqual( [ 'Close', 'Read this folder again' ] );
		expect( { on: opened.on, named: opened.named }, 'the keyboard is on the list, which has a name' ).toEqual( { on: 'lexbunker-missing-box', named: 'Papers not here yet' } );
		// Escape puts it away and the keyboard goes back to the link.
		await page.keyboard.press( 'Escape' );
		await page.waitForFunction( () => ! document.querySelector( '.lexbunker-missing' ).open );
		expect( await page.evaluate( () => document.activeElement.className ), 'the keyboard after Escape' ).toContain( 'lexbunker-missing-link' );
	} );

	await test.step( 'a paper downloaded into the folder is read when the folder is read again, and leaves the list; another case\'s paper is not read', async () => {
		copyFileSync( paperOf( site, 'nyscef', 6 ), resolve( mine.home, basename( paperOf( site, 'nyscef', 6 ) ) ) );
		// Another case's paper came into the folder too: this case is still only its own number's.
		copyFileSync( paperOf( site, 'hearings', 1 ), resolve( mine.home, '5_I2099000222_Acme_Widgets_v_Sam_Sample_EXHIBIT_5.pdf' ) );
		const spoken = await ear.spokenSo();
		await page.click( '.lexbunker-missing-link' );
		await page.waitForSelector( '.lexbunker-missing[open]', { timeout: STEP_MS } );
		await page.click( '.lexbunker-missing >> text=Read this folder again' );
		await page.waitForFunction( () => ! document.querySelector( '.lexbunker-missing' ).open && document.querySelector( '.lexbunker-count' ).textContent === '8 files' && ! document.querySelector( '.lexbunker-reading' ).textContent && document.querySelector( '.lexbunker-missing-link' ).textContent === '2 papers not here yet', undefined, { timeout: STEP_MS } );
		await quiet();
		expect( await footLink( page ), 'the foot after the folder is read again' ).toBe( '2 papers not here yet' );
		await ear.hears( spoken, /^NYSCEF’s Document List names 2 papers that are not in this case’s folder\.$/ );
		// From the menu too: the case keeps its number.
		await page.click( '.lexbunker-more' );
		await page.evaluate( () => [ ...document.querySelectorAll( '.lexbunker-menu button' ) ].find( ( b ) => b.textContent === 'Read this folder again' ).click() );
		await quiet();
		await page.waitForFunction( () => ! document.querySelector( '.lexbunker-reading' ).textContent, undefined, { timeout: STEP_MS } );
		expect( await page.evaluate( () => document.querySelector( '.lexbunker-count' ).textContent ), 'the papers after the menu read the folder again' ).toBe( '8 files' );
	} );
} );

test( 'A folder of one case, with a few other PDFs, is added at once, without a question, and with no foot link when it has no Document List', async ( { page, roe, copyFolder } ) => {
	expect( roe.id, 'another case, so that the bar and its menu are on the page' ).toBeGreaterThan( 0 );
	const mine = copyFolder( 'hearings' );
	await toCases( page );
	await openFolder( page, mine );
	await addIt( page, 6 );
	await page.waitForFunction( () => ! document.querySelector( '.lexbunker-dialog' ).open && document.querySelectorAll( '.lexbunker-row' ).length === 6, undefined, { timeout: STEP_MS } );
	expect( await page.evaluate( () => document.querySelector( '#lexbunker-chooser-title' ).textContent ), 'the chooser was never asked which case' ).toBe( 'Add a case' );
	expect( await footLink( page ), 'the foot of a case with no Document List' ).toBe( '' );
} );

test( 'On a first visit, with no case yet, the folder of several cases asks which, and the case chosen is shown with what is not here yet', async ( { page, site, signedIn, quiet, copyFolder } ) => {
	const mine = copyFolder( 'downloads' );
	// The site is shown as a first visit until a case is added: the list of cases is empty, as it is for a site that has none.
	let bare = true;
	await page.route( ( url ) => /lexbunker\/v1\/cases/.test( decodeURIComponent( url.href ) ), ( route ) => bare && route.request().method() === 'GET' ? route.fulfill( { contentType: 'application/json', body: '[]' } ) : route.continue() );
	await page.goto( `${ site.url }/`, { waitUntil: 'networkidle' } );
	expect( await page.evaluate( () => !! document.querySelector( '.lexbunker-bar' ).offsetParent ), 'the bar of a case is not on a first visit' ).toBe( false );
	await page.click( '.lexbunker-first .is-primary' );
	await page.waitForSelector( '.lexbunker-dialog[open]', { timeout: STEP_MS } );
	await inCases( page );
	await openFolder( page, mine );
	await addIt( page, DIRECT_PDFS );
	await asked( page );
	expect( ( await question( page ) ).choices, 'the choices on a first visit' ).toEqual( CHOICES );
	bare = false;
	await page.keyboard.press( 'Enter' );
	await page.waitForFunction( () => ! document.querySelector( '.lexbunker-dialog' ).open && document.querySelector( '.lexbunker-count' ).textContent === '7 files', undefined, { timeout: STEP_MS } );
	await quiet();
	await page.waitForFunction( () => document.querySelector( '.lexbunker-missing-link' ) && ! document.querySelector( '.lexbunker-missing-link' ).hidden, undefined, { timeout: STEP_MS } );
	expect( await footLink( page ), 'the foot of the first case' ).toBe( '3 papers not here yet' );
	expect( await page.evaluate( () => !! document.querySelector( '.lexbunker-bar' ).offsetParent ), 'the bar is shown once there is a case' ).toBe( true );
} );

test( 'A folder with no folder in it asks which case without the line that says it holds no folders', async ( { page, site, roe, copyFolder } ) => {
	expect( roe.id, 'another case, so that the bar and its menu are on the page' ).toBeGreaterThan( 0 );
	const name = copyFolder( 'downloads' );
	rmSync( resolve( site.cases, name, 'Case papers' ), { recursive: true } );
	await toCases( page );
	await openFolder( page, name );
	await addIt( page, DIRECT_PDFS );
	await asked( page );
	const shown = await question( page );
	expect( shown.folders, 'the folders, which are none, are put away' ).toBe( false );
	expect( await page.evaluate( () => [ ...document.querySelectorAll( '.lexbunker-dialog .lexbunker-empty' ) ].filter( ( line ) => line.getClientRects().length ).length ), 'lines of the chooser on screen that say a list is empty' ).toBe( 0 );
	expect( shown.choices, 'the choices, with one paper fewer for the case whose fourth paper was in the folder inside' ).toEqual( [ CHOICES[ 0 ].replace( '6 papers', '5 papers' ), ...CHOICES.slice( 1 ) ] );
} );

test( 'The whole folder can be chosen, and is then every PDF under it, as a folder always was', async ( { page, roe, copyFolder } ) => {
	expect( roe.id, 'another case, so that the bar and its menu are on the page' ).toBeGreaterThan( 0 );
	const mine = { name: copyFolder( 'downloads' ) };
	await toCases( page );
	await openFolder( page, mine.name );
	await addIt( page, DIRECT_PDFS );
	await asked( page );
	await page.click( '.lexbunker-which-list >> text=The whole folder' );
	// The seventeen PDFs in the folder and the one inside it.
	await page.waitForFunction( () => ! document.querySelector( '.lexbunker-dialog' ).open && document.querySelector( '.lexbunker-count' ).textContent === '18 files', undefined, { timeout: STEP_MS } );
} );

test( 'A folder that already has a case for one number asks which case again, without the whole folder, which the folder cannot be as well', async ( { page, site, roe, quiet, copyFolder } ) => {
	expect( roe.id, 'another case, so that the bar and its menu are on the page' ).toBeGreaterThan( 0 );
	const mine = { name: copyFolder( 'downloads' ) };
	await addRoe( page, quiet, mine.name );
	await toCases( page );
	await openFolder( page, mine.name );
	await addIt( page, DIRECT_PDFS );
	await asked( page );
	const again = await question( page );
	expect( again.choices, 'the choices once a case for one number keeps the folder' ).toEqual( CHOICES.slice( 0, 3 ) );
	expect( again.about, 'what it says' ).toBe( `“${ mine.name }” holds the papers of 3 cases, and 7 other PDFs. Choose the case to add. A case chosen by its index number is read from the PDFs whose NYSCEF names carry it, with its Document List; every other PDF is passed over.` );
	// A second case of the folder, and the first read again, are each a choice that is made.
	await page.click( '.lexbunker-which-list >> text=Acme Widgets' );
	await page.waitForFunction( () => ! document.querySelector( '.lexbunker-dialog' ).open && /Acme/.test( document.querySelector( '.lexbunker-case' ).selectedOptions[ 0 ].textContent ), undefined, { timeout: STEP_MS } );
	await quiet();
} );

test( 'One case with a few other PDFs asks, as a case already kept by its number, and says what it reads and what it passes over without contradicting itself', async ( { page, site, roe, quiet, copyFolder } ) => {
	expect( roe.id, 'another case, so that the bar and its menu are on the page' ).toBeGreaterThan( 0 );
	// Roe's papers beside six other PDFs: asked about, one more than a folder of one case allows.
	const name = copyFolder( 'hearings' );
	const home = resolve( site.cases, name );
	for ( const paper of readdirSync( home ) ) {
		rmSync( resolve( home, paper ), { recursive: true } );
	}
	const nyscef = resolve( site.cases, 'nyscef' );
	for ( const paper of readdirSync( nyscef ).filter( ( one ) => /^[123]_I2099000123/.test( one ) ) ) {
		copyFileSync( resolve( nyscef, paper ), resolve( home, paper ) );
	}
	for ( let at = 1; at <= 6; at++ ) {
		copyFileSync( resolve( nyscef, 'notes.pdf' ), resolve( home, `Other ${ at }.pdf` ) );
	}
	await toCases( page );
	await openFolder( page, name );
	await addIt( page, 9 );
	await asked( page );
	const first = await question( page );
	expect( first.choices, 'the choices' ).toEqual( [ 'Jane Q Roe v. John Q Public I2099000123, 3 papers', CHOICES[ 3 ] ] );
	expect( first.about, 'what it says' ).toBe( `“${ name }” holds the papers of one case, Jane Q Roe v. John Q Public, beside 6 other PDFs. Add that case alone, or every PDF in the folder as one case. A case chosen by its index number is read from the PDFs whose NYSCEF names carry it, with its Document List; every other PDF is passed over.` );
	await page.keyboard.press( 'Enter' );
	await page.waitForFunction( () => ! document.querySelector( '.lexbunker-dialog' ).open && /I2099000123/.test( document.querySelector( '.lexbunker-case' ).selectedOptions[ 0 ].textContent ), undefined, { timeout: STEP_MS } );
	await quiet();
	// Two of the other PDFs are put away: the folder is now one case with few others, and it is asked about again, since the case for its number keeps it.
	rmSync( resolve( home, 'Other 1.pdf' ) );
	rmSync( resolve( home, 'Other 2.pdf' ) );
	await toCases( page );
	await openFolder( page, name );
	await addIt( page, 7 );
	await asked( page );
	const second = await question( page );
	expect( second.choices, 'the one case, and not the whole folder' ).toEqual( [ 'Jane Q Roe v. John Q Public I2099000123, 3 papers' ] );
	expect( second.about, 'what it says' ).toBe( `“${ name }” holds the papers of one case, Jane Q Roe v. John Q Public, beside 4 other PDFs. Choose the case to add. A case chosen by its index number is read from the PDFs whose NYSCEF names carry it, with its Document List; every other PDF is passed over.` );
	await page.keyboard.press( 'Enter' );
	await page.waitForFunction( () => ! document.querySelector( '.lexbunker-dialog' ).open, undefined, { timeout: STEP_MS } );
	await quiet();
} );

test( 'While a case is being added the question holds still: Back does nothing, and a question that comes after the chooser has closed is dropped without an alert', async ( { page, site, roe, quiet, copyFolder } ) => {
	expect( roe.id, 'another case, so that the bar and its menu are on the page' ).toBeGreaterThan( 0 );
	const mine = { name: copyFolder( 'downloads' ) };
	const ear = await listenTo( page );
	let gate = null;
	await page.route( ( url ) => /lexbunker\/v1\/import(?!\/read)/.test( decodeURIComponent( url.href ) ), async ( route ) => {
		if ( gate && addsFolder( route.request() ) ) {
			await gate.held;
		}
		await route.continue();
	} );
	await toCases( page );
	await openFolder( page, mine.name );
	await addIt( page, DIRECT_PDFS );
	await asked( page );
	// A case is chosen, and its answer is on the way: Back is held, and pressing it changes nothing.
	gate = holding();
	await page.keyboard.press( 'Enter' );
	const back = page.locator( '.lexbunker-dialog-row >> text=Back to the folders' );
	await expect( back, 'Back while the case is added' ).toHaveAttribute( 'aria-disabled', 'true', { timeout: SOON_MS } );
	// It is held, not disabled, so the keyboard can be on it, and pressing it from there changes nothing.
	expect( await back.evaluate( ( button ) => button.disabled ), 'Back disabled, which would take the keyboard from it' ).toBe( false );
	await back.focus();
	expect( await page.evaluate( () => document.activeElement.textContent ), 'where the keyboard is after it is sent to Back' ).toBe( 'Back to the folders' );
	await page.keyboard.press( 'Enter' );
	expect( await page.evaluate( () => document.querySelector( '#lexbunker-chooser-title' ).textContent ), 'the dialog after Back was pressed' ).toBe( 'Which case is this?' );
	expect( await page.evaluate( () => document.activeElement.textContent ), 'where the keyboard is after Back was pressed' ).toBe( 'Back to the folders' );
	gate.release();
	await page.waitForFunction( () => ! document.querySelector( '.lexbunker-dialog' ).open && document.querySelector( '.lexbunker-count' ).textContent === '7 files', undefined, { timeout: STEP_MS } );
	await quiet();
	// A folder is added, the chooser is closed before the question comes, and the question is not asked of a dialog that is gone.
	await toCases( page );
	await openFolder( page, mine.name );
	gate = holding();
	const from = await ear.spokenSo();
	await addIt( page, DIRECT_PDFS );
	await page.keyboard.press( 'Escape' );
	await page.waitForFunction( () => ! document.querySelector( '.lexbunker-dialog' ).open );
	gate.release();
	await quiet();
	await page.waitForTimeout( LATE_MS );
	expect( await ear.alerts( from ), 'failures said aloud' ).toEqual( [] );
	expect( await page.evaluate( () => document.querySelector( '.lexbunker-dialog' ).open ), 'the chooser, which was closed' ).toBe( false );
} );

test( 'A question for what is not here yet that cannot be answered leaves the foot as it was and never says every paper is here', async ( { page, site, roe, quiet, copyFolder } ) => {
	expect( roe.id, 'another case, so that the bar and its menu are on the page' ).toBeGreaterThan( 0 );
	const mine = { name: copyFolder( 'downloads' ) };
	mine.home = resolve( site.cases, mine.name );
	const ear = await listenTo( page );
	await addRoe( page, quiet, mine.name );
	expect( await footLink( page ), 'the foot before' ).toBe( '3 papers not here yet' );
	// The folder gets a paper and is read again, and what is not here yet can no longer be asked.
	copyFileSync( paperOf( site, 'nyscef', 6 ), resolve( mine.home, basename( paperOf( site, 'nyscef', 6 ) ) ) );
	await page.route( asksMissing, ( route ) => route.fulfill( { status: 500, contentType: 'application/json', body: JSON.stringify( { code: 'lexbunker_test', message: 'This cannot be answered.' } ) } ) );
	const from = await ear.spokenSo();
	await fromMenu( page, 'Read this folder again' );
	await page.waitForFunction( () => document.querySelector( '.lexbunker-count' ).textContent === '8 files' && ! document.querySelector( '.lexbunker-reading' ).textContent, undefined, { timeout: STEP_MS } );
	await quiet();
	expect( await footLink( page ), 'the foot, which could not be asked' ).toBe( '3 papers not here yet' );
	expect( ( await ear.spoken( from ) ).filter( ( line ) => /Every paper/.test( line ) ), 'lines that say every paper is here' ).toEqual( [] );
	expect( await ear.alerts( from ), 'failures said aloud' ).toEqual( [] );
} );

test( 'When every paper the list names has come into the folder, the link goes, the keyboard goes from it to the list, and it is said that every paper is here', async ( { page, site, roe, quiet, copyFolder } ) => {
	expect( roe.id, 'another case, so that the bar and its menu are on the page' ).toBeGreaterThan( 0 );
	const mine = { name: copyFolder( 'downloads' ) };
	mine.home = resolve( site.cases, mine.name );
	const ear = await listenTo( page );
	await addRoe( page, quiet, mine.name );
	downloadTheRest( site, mine.home );
	// The keyboard is on the link, which opens the dialog, whose button reads the folder again.
	await page.focus( '.lexbunker-missing-link' );
	await page.keyboard.press( 'Enter' );
	await page.waitForSelector( '.lexbunker-missing[open]', { timeout: STEP_MS } );
	const from = await ear.spokenSo();
	await page.click( '.lexbunker-missing >> text=Read this folder again' );
	await ear.hearsInPage( from, /^Every paper NYSCEF’s Document List names is in the folder\.$/, SOON_MS * 4 );
	await page.waitForFunction( () => document.querySelector( '.lexbunker-count' ).textContent === '10 files' && ! document.querySelector( '.lexbunker-reading' ).textContent, undefined, { timeout: STEP_MS } );
	await quiet();
	expect( await footLink( page ), 'the foot once every paper is here' ).toBe( '' );
	expect( await page.evaluate( () => document.activeElement.id ), 'the keyboard, which was on the link' ).toBe( 'lexbunker-papers' );
	expect( ( await ear.spoken( from ) ).filter( ( line ) => /Every paper/.test( line ) ), 'the line said once' ).toHaveLength( 1 );
} );

test( 'A foot that goes while its dialog is open closes the dialog, says why, and puts the keyboard on the list, not on a link that is gone', async ( { page, site, roe, quiet, copyFolder } ) => {
	expect( roe.id, 'another case, so that the bar and its menu are on the page' ).toBeGreaterThan( 0 );
	const mine = { name: copyFolder( 'downloads' ) };
	mine.home = resolve( site.cases, mine.name );
	const ear = await listenTo( page );
	await addRoe( page, quiet, mine.name );
	downloadTheRest( site, mine.home );
	// The folder is read again from the menu; what is not here yet is asked for after it is listed, and the answer is held while the dialog is opened.
	const gate = holding();
	await page.route( asksMissing, async ( route ) => {
		await gate.held;
		await route.continue();
	} );
	await fromMenu( page, 'Read this folder again' );
	await page.click( '.lexbunker-missing-link' );
	await page.waitForSelector( '.lexbunker-missing[open]', { timeout: STEP_MS } );
	const from = await ear.spokenSo();
	gate.release();
	await page.waitForFunction( () => ! document.querySelector( '.lexbunker-missing' ).open, undefined, { timeout: SOON_MS } );
	await ear.hearsInPage( from, /^Every paper NYSCEF’s Document List names is in the folder\.$/, SOON_MS );
	expect( await footLink( page ), 'the foot' ).toBe( '' );
	expect( await page.evaluate( () => document.activeElement.id ), 'the keyboard' ).toBe( 'lexbunker-papers' );
} );

test( 'The foot of a case is gone as another case is opened, not left under it while its papers are fetched', async ( { page, roe, quiet, copyFolder } ) => {
	expect( roe.id, 'another case, so that the bar and its menu are on the page' ).toBeGreaterThan( 0 );
	const mine = { name: copyFolder( 'downloads' ) };
	await addRoe( page, quiet, mine.name );
	expect( await footLink( page ), 'the foot of the case just added' ).toBe( '3 papers not here yet' );
	const gate = holding();
	await page.route( asksPapers, async ( route ) => {
		await gate.held;
		await route.continue();
	} );
	await page.selectOption( '.lexbunker-case', String( roe.id ) );
	// Its papers have not come, and what the other case lacks is not shown under it.
	await page.waitForFunction( () => document.querySelector( '.lexbunker-missing-link' ).hidden, undefined, { timeout: SOON_MS } );
	gate.release();
	await quiet();
} );

test( 'An account that may read a case but not add a folder is told that an administrator reads the folder again, in the dialog and in Help, and is not offered the button', async ( { page, site, roe, quiet, copyFolder } ) => {
	expect( roe.id, 'another case, so that the bar and its menu are on the page' ).toBeGreaterThan( 0 );
	const mine = { name: copyFolder( 'downloads' ) };
	await addRoe( page, quiet, mine.name );
	// The screen as the site gives it to an account that cannot add: the same page, with the right to add taken away.
	await page.addInitScript( () => {
		let held;
		Object.defineProperty( window, 'lexbunker', {
			configurable: true,
			get: () => held,
			set: ( value ) => {
				held = { ...value, canImport: false };
			},
		} );
	} );
	await page.reload( { waitUntil: 'domcontentloaded' } );
	await page.waitForFunction( () => document.querySelector( '.lexbunker-missing-link' ) && ! document.querySelector( '.lexbunker-missing-link' ).hidden, undefined, { timeout: STEP_MS } );
	await page.click( '.lexbunker-missing-link' );
	await page.waitForSelector( '.lexbunker-missing[open]', { timeout: STEP_MS } );
	const dialog = await page.evaluate( () => ( {
		how: [ ...document.querySelectorAll( '.lexbunker-missing p' ) ].map( ( p ) => p.textContent ).find( ( text ) => /^Sign in to NYSCEF/.test( text ) ),
		buttons: [ ...document.querySelectorAll( '.lexbunker-missing .lexbunker-dialog-row button' ) ].filter( ( button ) => button.getClientRects().length ).map( ( button ) => button.textContent ),
	} ) );
	expect( dialog.how, 'what to do' ).toMatch( /LexBunker never connects to NYSCEF\. Then an administrator of this site reads the folder again, and the papers appear in the case\.$/ );
	expect( dialog.buttons, 'its buttons' ).toEqual( [ 'Close' ] );
	await page.keyboard.press( 'Escape' );
	await fromMenu( page, 'Help…' );
	await page.waitForSelector( '.lexbunker-help[open]', { timeout: STEP_MS } );
	const help = await page.evaluate( () => [ ...document.querySelectorAll( '.lexbunker-help dt' ) ].find( ( term ) => term.textContent === 'See what is not here yet' ).nextElementSibling.textContent );
	expect( help, 'Help' ).toBe( 'Once a case is added, and its folder holds NYSCEF’s Document List, a line under the list says how many papers that list names that the folder lacks. Choose it to see which. Sign in to NYSCEF yourself and download them into the folder. An administrator of this site then reads the folder again. LexBunker never connects to NYSCEF.' );
} );

test( 'The link in the foot reaches the foot\'s edges without making it taller, its ring stands off its words, and the notice of added mail ends where the link begins and is read whole', async ( { page, roe, quiet, copyFolder } ) => {
	expect( roe.id, 'another case, so that the bar and its menu are on the page' ).toBeGreaterThan( 0 );
	const mine = { name: copyFolder( 'downloads' ) };
	await addRoe( page, quiet, mine.name );
	// The longest sentence the notice says (askKept() in explorer.js): messages added, and attachments added to messages.
	const NOTICE = 'Mail: 12 added, attachments added to 3 messages';
	// The words the foot says of what is being read, none, and as many as it says (reading in explorer.js); with them the link has a line of its own in a narrow foot.
	const READING = [ '', 'Reading scanned pages, 12 of 340' ];
	let sharing = 0;
	// At 320 wide the longest sentence needs more lines than the foot has: it is cut at the notice's edge, and the foot is not made taller for it.
	for ( const [ width, height, whole ] of [ [ 1288, 900, true ], [ 1000, 560, true ], [ 390, 844, true ], [ 320, 568, false ] ] ) {
		await page.setViewportSize( { width, height } );
		await page.waitForTimeout( 300 );
		for ( const words of READING ) {
			const found = await page.evaluate( ( [ sentence, reads ] ) => {
				const link = document.querySelector( '.lexbunker-missing-link' );
				const bar = link.parentElement;
				const notice = bar.querySelector( '.lexbunker-mailed' );
				const reading = bar.querySelector( '.lexbunker-reading' );
				const list = document.querySelector( '#lexbunker-papers' );
				const at = ( box ) => ( { left: box.left, right: box.right, top: box.top, bottom: box.bottom, height: box.height } );
				const was = reading.textContent;
				reading.textContent = reads;
				// The foot without the link, and with it.
				link.hidden = true;
				const without = bar.getBoundingClientRect().height;
				link.hidden = false;
				const withLink = bar.getBoundingClientRect().height;
				// The foot and the list as they stand, and as they stand with the notice shown.
				const stand = () => JSON.stringify( [ at( bar.getBoundingClientRect() ), at( list.getBoundingClientRect() ) ] );
				const before = stand();
				notice.textContent = sentence;
				const after = stand();
				const one = link.getBoundingClientRect();
				const style = getComputedStyle( link );
				// What the pointer finds just inside each edge of the link and at its centre, while the notice shows.
				const middle = ( one.top + one.bottom ) / 2;
				const centre = ( one.left + one.right ) / 2;
				const hits = [ [ one.left + 2, middle ], [ centre, middle ], [ one.right - 2, middle ], [ centre, one.top + 2 ], [ centre, one.bottom - 2 ] ].map( ( [ x, y ] ) => document.elementFromPoint( x, y ) === link );
				// Whether anything else in the foot stands on the link's line: with no room beside it, the link has a line of its own.
				const shares = [ ...bar.children ].some( ( child ) => child !== link && child.getClientRects().length && child.getBoundingClientRect().bottom > one.top + 1 );
				// Where each line of the notice's words stands, and the part of the foot that is seen.
				const range = document.createRange();
				range.selectNodeContents( notice );
				const barBox = bar.getBoundingClientRect();
				const seen = { left: barBox.left + bar.clientLeft, right: barBox.left + bar.clientLeft + bar.clientWidth, top: barBox.top + bar.clientTop, bottom: barBox.top + bar.clientTop + bar.clientHeight };
				const got = { shares, without, withLink, before, after, bar: at( barBox ), seen, link: at( one ), notice: at( notice.getBoundingClientRect() ), lines: [ ...range.getClientRects() ].map( at ), hits, target: parseFloat( style.minHeight ), padding: [ parseFloat( style.paddingLeft ), parseFloat( style.paddingRight ) ] };
				notice.textContent = '';
				reading.textContent = was;
				return got;
			}, [ NOTICE, words ] );
			const where = `at ${ width } wide, ${ words ? 'with' : 'without' } what is being read`;
			sharing += found.shares ? 1 : 0;
			if ( found.shares ) {
				expect( found.withLink, `the foot's height with the link, as it is without it ${ where }` ).toBe( found.without );
				expect( Math.abs( found.link.right - found.bar.right ), `the link reaches the foot's end ${ where }` ).toBeLessThanOrEqual( 1 );
			} else {
				expect( found.withLink - found.without, `what the foot grows by when the link has a line of its own ${ where }, no more than that line` ).toBeLessThanOrEqual( found.link.height );
			}
			expect( found.link.height, `the link's height ${ where }` ).toBeGreaterThanOrEqual( found.target );
			expect( Math.abs( found.link.bottom - found.bar.bottom ), `the link reaches the foot's lower edge ${ where }` ).toBeLessThanOrEqual( 1 );
			expect( found.hits, `what is at the link's edges and centre while the notice shows ${ where }` ).toEqual( [ true, true, true, true, true ] );
			expect( found.after, `the foot and the list with the notice shown, as they stand without it ${ where }: the foot does not grow and the list does not move` ).toBe( found.before );
			const apart = found.notice.right <= found.link.left + 0.5 || found.notice.left >= found.link.right - 0.5 || found.notice.bottom <= found.link.top + 0.5 || found.notice.top >= found.link.bottom - 0.5;
			expect( apart, `the notice's box ${ JSON.stringify( found.notice ) } ends before the link's ${ JSON.stringify( found.link ) } begins ${ where }` ).toBe( true );
			// Every line of the notice is inside its box and inside what the foot shows, so none of it is cut.
			const cut = found.lines.filter( ( line ) => line.left < Math.max( found.notice.left, found.seen.left ) - 0.5 || line.right > Math.min( found.notice.right, found.seen.right ) + 0.5 || line.top < Math.max( found.notice.top, found.seen.top ) - 0.5 || line.bottom > Math.min( found.notice.bottom, found.seen.bottom ) + 0.5 );
			if ( whole ) {
				expect( cut, `the lines of the notice that stand outside its box or the foot ${ where }, of ${ found.lines.length }` ).toEqual( [] );
			}
			expect( Math.min( ...found.padding ), `the room between the link's edge and its words ${ where }, which the ring's width must not pass` ).toBeGreaterThanOrEqual( 3 );
		}
		// The keys put the keyboard on the link, so that its ring is drawn.
		await page.focus( '.lexbunker-missing-link' );
		await page.keyboard.press( 'ArrowLeft' );
		const ring = await page.evaluate( () => ( { drawn: document.activeElement.matches( ':focus-visible' ), offset: getComputedStyle( document.activeElement ).outlineOffset, width: parseFloat( getComputedStyle( document.activeElement ).outlineWidth ), room: parseFloat( getComputedStyle( document.activeElement ).paddingLeft ) } ) );
		expect( ring.drawn, `the link shows the keyboard on it at ${ width } wide` ).toBe( true );
		expect( parseFloat( ring.offset ), `the link's ring is drawn inside it at ${ width } wide` ).toBeLessThan( 0 );
		expect( ring.room, `the room between the link's edge and its words at ${ width } wide, which the ring's width must not pass` ).toBeGreaterThanOrEqual( ring.width );
	}
	expect( sharing, 'the widths at which the link shares the foot\'s line, where its height is the foot\'s' ).toBeGreaterThan( 0 );
} );
