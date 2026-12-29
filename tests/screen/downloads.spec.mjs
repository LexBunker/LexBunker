/**
 * A case made from a folder of mixed downloads, as a person's Downloads folder
 * is: the papers of several cases and PDFs that are no court's. The chooser
 * asks which case, the case is only the PDFs that carry its index number, and
 * what NYSCEF's Document List names that the folder lacks is counted in the
 * list's foot and listed in a dialog of its own.
 */
import { copyFileSync, mkdirSync, readdirSync } from 'node:fs';
import { basename, dirname, resolve } from 'node:path';
import { test, expect, STEP_MS, picture } from './site.mjs';

/** The PDFs the Downloads folder holds directly, the one inside "Case papers" not counted. */
const DIRECT_PDFS = 17;
/** What each choice of the question reads as, in the order the question gives them: the most papers first. */
const CHOICES = [
	'Jane Q Roe v. John Q Public I2099000123, 6 papers',
	'Acme Widgets v. Sam Sample I2099000222, 4 papers',
	'Lee Example v. Kim Example I2099000444, 1 paper',
	'The whole folder Every PDF in it and in the folders inside it, as one case',
];

/**
 * Makes a folder of the test's own that holds what a Downloads folder may:
 * five of Roe's papers, the sixth in a folder inside, her Document List
 * under a name that says nothing of her, Acme's four papers, one of Lee's,
 * and six PDFs that are no court's.
 *
 * @param {{ cases: string }}                                       site     The worker's site.
 * @param {import('@playwright/test').TestInfo}                      testInfo The test.
 * @return {{ name: string, home: string, paper: Function }} The folder's name and path, and the path of a made-up case's paper by its number.
 */
const downloads = ( site, testInfo ) => {
	const name = `downloads-${ testInfo.workerIndex }-${ testInfo.testId.replace( /\W/g, '' ) }-${ testInfo.retry }`;
	const home = resolve( site.cases, name );
	const paper = ( folder, number ) => {
		const file = readdirSync( resolve( site.cases, folder ) ).find( ( one ) => one.startsWith( `${ number }_` ) );
		return resolve( site.cases, folder, file );
	};
	const put = ( from, to ) => {
		mkdirSync( dirname( resolve( home, to ) ), { recursive: true } );
		copyFileSync( from, resolve( home, to ) );
	};
	[ 1, 2, 3, 5, 9 ].forEach( ( number ) => put( paper( 'nyscef', number ), basename( paper( 'nyscef', number ) ) ) );
	put( paper( 'nyscef', 4 ), `Case papers/${ basename( paper( 'nyscef', 4 ) ) }` );
	put( resolve( site.cases, 'nyscef/Document List.pdf' ), 'NYSCEF Document List (1).pdf' );
	[ 1, 2, 3, 4 ].forEach( ( number ) => put( paper( 'hearings', number ), basename( paper( 'hearings', number ) ) ) );
	put( paper( 'loose', 1 ), basename( paper( 'loose', 1 ) ) );
	put( resolve( site.cases, 'nyscef/notes.pdf' ), 'notes.pdf' );
	put( resolve( site.cases, 'hearings/Transcript request.pdf' ), 'Transcript request.pdf' );
	put( resolve( site.cases, 'hearings/Trial volume 2.pdf' ), 'Trial volume 2.pdf' );
	[ 1, 2, 3 ].forEach( ( at ) => put( resolve( site.cases, 'nyscef/notes.pdf' ), `Bank statement ${ at }.pdf` ) );
	return { name, home, paper, put };
};

/** Opens "Add a case…" from the More menu and goes to the folder the made-up cases are in. */
const toCases = async ( page ) => {
	await page.click( '.lexbunker-more' );
	await page.evaluate( () => [ ...document.querySelectorAll( '.lexbunker-menu button' ) ].find( ( b ) => b.textContent.startsWith( 'Add a case' ) ).click() );
	await page.waitForSelector( '.lexbunker-crumbs button' );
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
		folders: ! dialog.querySelector( '.lexbunker-folders:not(.lexbunker-which-list)' ).hidden,
	};
} );
/** Waits for the question. */
const asked = ( page ) => page.waitForFunction( () => document.querySelector( '#lexbunker-chooser-title' ).textContent === 'Which case is this?' && document.querySelector( '.lexbunker-which-list .lexbunker-folder' ), undefined, { timeout: STEP_MS } );
/** The link in the list's foot, as the page shows it now. */
const footLink = ( page ) => page.evaluate( () => {
	const link = document.querySelector( '.lexbunker-missing-link' );
	return link && ! link.hidden ? link.textContent : '';
} );

test( 'A folder that holds several cases asks which, as a list walked with the keys; the case chosen is its own PDFs and its Document List, and the foot counts what the list names that the folder lacks', async ( { page, site, roe, quiet }, testInfo ) => {
	const mine = downloads( site, testInfo );
	expect( roe.id, 'another case, so that the bar and its menu are on the page' ).toBeGreaterThan( 0 );

	await test.step( 'the question names each case, with the choice of the whole folder, and takes the keys', async () => {
		await toCases( page );
		await openFolder( page, mine.name );
		await addIt( page, DIRECT_PDFS );
		await asked( page );
		const first = await question( page );
		await picture( page, 'downloads-which' );
		expect( first.title, 'the heading' ).toBe( 'Which case is this?' );
		expect( first.choices, 'the choices' ).toEqual( CHOICES );
		expect( first.about, 'what it says of the folder' ).toBe( `“${ mine.name }” holds the papers of 3 cases, and 7 other PDFs. Choose the case to add. Only the PDFs whose NYSCEF names carry the case’s index number are read, with its Document List. Every other PDF is passed over.` );
		expect( first.note, 'how far it looks' ).toBe( 'LexBunker looks in this folder and the folders directly inside it, at no more than 10,000 files and folders.' );
		expect( first.on, 'the keyboard is on the first choice' ).toBe( CHOICES[ 0 ] );
		expect( first.buttons, 'the buttons' ).toEqual( [ 'Back to the folders', 'Cancel' ] );
		expect( first.folders, 'the folders are put away' ).toBe( false );
		// One stop for Tab, then the arrows, Home and End.
		await page.keyboard.press( 'ArrowDown' );
		expect( ( await question( page ) ).on, 'the second choice' ).toBe( CHOICES[ 1 ] );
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
		copyFileSync( mine.paper( 'nyscef', 6 ), resolve( mine.home, basename( mine.paper( 'nyscef', 6 ) ) ) );
		// Another case's paper came into the folder too: this case is still only its own number's.
		copyFileSync( mine.paper( 'hearings', 1 ), resolve( mine.home, '5_I2099000222_Acme_Widgets_v_Sam_Sample_EXHIBIT_5.pdf' ) );
		await page.click( '.lexbunker-missing-link' );
		await page.waitForSelector( '.lexbunker-missing[open]', { timeout: STEP_MS } );
		await page.click( '.lexbunker-missing >> text=Read this folder again' );
		await page.waitForFunction( () => ! document.querySelector( '.lexbunker-missing' ).open && document.querySelector( '.lexbunker-count' ).textContent === '8 files' && ! document.querySelector( '.lexbunker-reading' ).textContent && document.querySelector( '.lexbunker-missing-link' ).textContent === '2 papers not here yet', undefined, { timeout: STEP_MS } );
		await quiet();
		expect( await footLink( page ), 'the foot after the folder is read again' ).toBe( '2 papers not here yet' );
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

test( 'The whole folder can be chosen, and is then every PDF under it, as a folder always was', async ( { page, site, roe }, testInfo ) => {
	expect( roe.id, 'another case, so that the bar and its menu are on the page' ).toBeGreaterThan( 0 );
	const mine = downloads( site, testInfo );
	await toCases( page );
	await openFolder( page, mine.name );
	await addIt( page, DIRECT_PDFS );
	await asked( page );
	await page.click( '.lexbunker-which-list >> text=The whole folder' );
	// The seventeen PDFs in the folder and the one inside it.
	await page.waitForFunction( () => ! document.querySelector( '.lexbunker-dialog' ).open && document.querySelector( '.lexbunker-count' ).textContent === '18 files', undefined, { timeout: STEP_MS } );
} );
