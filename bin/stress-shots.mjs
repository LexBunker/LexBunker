#!/usr/bin/env node
/**
 * Pictures of every part of the screen with the large made-up case open, so
 * the screen is looked at as it is after months of a real case and not as
 * fifteen short papers leave it. Against a site from
 * `node bin/try.mjs --stress`:
 *
 *   node bin/stress-shots.mjs http://127.0.0.1:9472/ ./shots
 *   node bin/stress-shots.mjs http://127.0.0.1:9472/ ./shots reads mail-found     # only these
 *   SHOTS_WIDTHS=1288 SHOTS_THEMES=light node bin/stress-shots.mjs …              # only this window
 *   SHOTS_WIDTHS=320x640,1720x1300 node bin/stress-shots.mjs … kept                # windows of other sizes
 *   SHOTS_COLOURS=cream node bin/stress-shots.mjs … list search help               # in a reader's colours (Text and colours…)
 *   SHOTS_SIZE=4 node bin/stress-shots.mjs … list search                           # at a reader's text size, by its place in the list of sizes
 *
 * and, against a site from `node bin/try.mjs --bare`, the first visit:
 *
 *   node bin/stress-shots.mjs http://127.0.0.1:9472/ ./shots --bare
 *
 * Each picture is <part>-<width>-<light|dark>.png: the whole window, and for
 * a dialog, the bar and the two status lines a second picture of that part
 * alone (…-crop.png), since a window 1720 wide is shown small and a cut-off
 * word in it cannot be read. Prints one line per picture.
 */
import { mkdirSync } from 'node:fs';
import { resolve } from 'node:path';
import puppeteer from 'puppeteer-core';
import { chromePath } from './lib/playground-browser.mjs';

const [ url, outDir = './shots', ...asked ] = process.argv.slice( 2 );
if ( ! url ) {
	console.error( 'Say which site: node bin/stress-shots.mjs <url> [folder] [part ...]' );
	process.exit( 1 );
}
const bare = asked.includes( '--bare' );
const parts = asked.filter( ( word ) => ! word.startsWith( '--' ) );

/** The windows: a phone, the width where the bar's parts crowd, the smallest laptop the screen is built for, an ordinary laptop, and a wide desktop. */
const WINDOWS = { 390: 844, 700: 800, 1000: 700, 1288: 900, 1720: 1000 };
// A width may name a height of its own, "1720x1300", for a window not among these.
const widths = ( process.env.SHOTS_WIDTHS || Object.keys( WINDOWS ).join( ',' ) ).split( ',' ).map( ( asked ) => {
	const [ width, height ] = asked.split( 'x' ).map( Number );
	if ( height ) {
		WINDOWS[ width ] = height;
	}
	return width;
} );
const themes = ( process.env.SHOTS_THEMES || 'light,dark' ).split( ',' );
/** The reader's colours to draw the screen in, by the name the stylesheet knows, kept as assets/text-control.js keeps them; none is the screen's own. */
const COLOUR_NAMES = [ '', 'cream', 'dusk', 'black' ];
const colours = process.env.SHOTS_COLOURS || '';
/** The reader's text size, by its place in assets/text-control.js's list of sizes; none is the first. */
const size = process.env.SHOTS_SIZE || '';
const SETTLE_MS = 1200;
const BOOT_MS = 120000;
/** How long the one scanned paper may take to be read in the browser before its words can be opened. */
const OCR_MS = 120000;
/** A word of the large case's name, and an address its made-up mail is from (bin/lib/stress-seed.php). */
const CASE_WORD = 'MONTGOMERY';
const ADDRESS = 'morgan.poe@poe-doe-and-example-llp.example';
const wait = ( ms ) => new Promise( ( done ) => setTimeout( done, ms ) );

mkdirSync( outDir, { recursive: true } );

/** Presses the first button, menu item or link whose words hold `words`. */
const press = ( page, words ) => page.evaluate( ( wanted ) => {
	[ ...document.querySelectorAll( '.lexbunker button, .lexbunker [role="menuitem"]' ) ].find( ( node ) => node.textContent.includes( wanted ) && node.getClientRects().length )?.click();
}, words );

/** Writes what the search box holds, as typing does. */
const searchFor = async ( page, words ) => {
	await page.evaluate( ( typed ) => {
		const box = document.querySelector( '.lexbunker-search' );
		box.value = typed;
		box.dispatchEvent( new Event( 'input', { bubbles: true } ) );
	}, words );
	await wait( SETTLE_MS * 2 );
};

/** Opens the first row in the page whose words hold `words`. */
const openRow = async ( page, words ) => {
	await page.evaluate( ( wanted ) => [ ...document.querySelectorAll( '.lexbunker-row' ) ].find( ( row ) => row.textContent.includes( wanted ) )?.click(), words );
	await wait( SETTLE_MS );
};

const closeDialogs = async ( page ) => {
	await page.evaluate( () => document.querySelectorAll( 'dialog[open]' ).forEach( ( dialog ) => dialog.close() ) );
	await page.keyboard.press( 'Escape' );
};

/** Opens the Mail dialog, unless it is open, and in it the kept addresses. */
const openKept = async ( page ) => {
	if ( ! await page.$( '.lexbunker-mail[open]' ) ) {
		await page.click( '.lexbunker-mail-open' );
	}
	await press( page, 'Kept addresses' );
	await page.waitForSelector( '.lexbunker-kept-row', { timeout: BOOT_MS } );
};

/** Leaves a request to update an address unanswered, and lets every other go on. */
const holdUpdate = ( request ) => ( /mail(\/|%2F)update/.test( request.url() ) ? null : request.continue() );

/**
 * Each part: how to get to it from the list with nothing open, and what to
 * photograph by itself as well as the window. They are taken in this order
 * on one page, and each puts away what it opened.
 */
const PARTS = {
	list: { go: async () => {}, crops: { bar: '.lexbunker-bar', 'list-status': '.lexbunker-browse .lexbunker-status' } },
	menu: { go: ( page ) => page.click( '.lexbunker-more' ), after: ( page ) => page.keyboard.press( 'Escape' ) },
	paper: { go: ( page ) => openRow( page, 'OPPOSITION TO MOTION' ), crops: { 'paper-status': '.lexbunker-read > .lexbunker-status' } },
	// The list kept to one kind, with a paper of it open: the control over the list, and under the paper the one that says what it is.
	kinds: {
		go: async ( page ) => {
			await page.select( '.lexbunker-filter select', 'order-to-show-cause' );
			await wait( SETTLE_MS );
			await page.click( '.lexbunker-row' );
			await wait( SETTLE_MS );
		},
		crops: { 'kinds-filter': '.lexbunker-filter', 'kinds-paper': '.lexbunker-read > .lexbunker-status' },
		after: ( page ) => page.select( '.lexbunker-filter select', '' ),
	},
	// The list kept to the Trial set, with a paper of it open: under the paper, its kind and the button that takes it out.
	trial: {
		go: async ( page ) => {
			await page.select( '.lexbunker-filter select', ':trial' );
			await wait( SETTLE_MS );
			await page.click( '.lexbunker-row' );
			await wait( SETTLE_MS );
		},
		crops: { 'trial-filter': '.lexbunker-filter', 'trial-paper': '.lexbunker-read > .lexbunker-status' },
		after: ( page ) => page.select( '.lexbunker-filter select', '' ),
	},
	// The kind with the longest name, open: what the control under the paper must fit in a narrow window.
	'kinds-long': {
		go: async ( page ) => {
			await page.select( '.lexbunker-filter select', 'proposed-order-to-show-cause' );
			await wait( SETTLE_MS );
			await page.click( '.lexbunker-row' );
			await wait( SETTLE_MS );
		},
		crops: { 'kinds-long-paper': '.lexbunker-read > .lexbunker-status' },
		after: ( page ) => page.select( '.lexbunker-filter select', '' ),
	},
	search: { go: ( page ) => searchFor( page, 'maintenance pendente lite' ) },
	'search-none': { go: ( page ) => searchFor( page, 'zzqqxx' ), after: ( page ) => searchFor( page, '' ) },
	message: {
		go: async ( page ) => {
			// Mail is listed after the papers, and only the rows in view are in the page.
			await page.evaluate( () => ( document.querySelector( '.lexbunker-list' ).scrollTop = 1e7 ) );
			await wait( SETTLE_MS );
			await page.evaluate( () => [ ...document.querySelectorAll( '.lexbunker-row.is-mail' ) ].at( -3 )?.click() );
			await wait( SETTLE_MS );
		},
		after: ( page ) => page.evaluate( () => ( document.querySelector( '.lexbunker-list' ).scrollTop = 0 ) ),
	},
	words: {
		go: async ( page ) => {
			await page.evaluate( () => ( document.querySelector( '.lexbunker-list' ).scrollTop = 0 ) );
			await wait( SETTLE_MS );
			// The one scan: its row is the only one that says how it was read.
			await page.evaluate( () => [ ...document.querySelectorAll( '.lexbunker-row' ) ].find( ( row ) => row.querySelector( '.lexbunker-no' )?.textContent === '12' )?.click() );
			try {
				await page.waitForFunction( () => [ ...document.querySelectorAll( '.lexbunker-read button' ) ].some( ( button ) => /Check the words/.test( button.textContent ) && button.getClientRects().length ), { timeout: OCR_MS } );
			} catch ( e ) {
				console.log( 'The scan was not read in time; the words pane is not in this picture.' );
			}
			await press( page, 'Check the words' );
			await wait( SETTLE_MS );
		},
		after: ( page ) => page.keyboard.press( 'Escape' ),
	},
	reads: {
		go: async ( page ) => {
			await page.evaluate( () => document.querySelector( '.lexbunker-agent-line' ).click() );
			await page.waitForSelector( '.lexbunker-reads[open] .lexbunker-reads-row', { timeout: BOOT_MS } );
		},
		crops: { reads: '.lexbunker-reads' },
		after: closeDialogs,
	},
	help: { go: async ( page ) => {
		await page.click( '.lexbunker-more' );
		await press( page, 'Help' );
		await wait( SETTLE_MS );
	}, crops: { help: 'dialog[open]' }, after: closeDialogs },
	text: { go: async ( page ) => {
		await page.click( '.lexbunker-more' );
		await press( page, 'Text and colours' );
		await wait( SETTLE_MS );
	}, crops: { text: 'dialog[open]' }, after: closeDialogs },
	mail: { go: ( page ) => page.click( '.lexbunker-mail-open' ), crops: { mail: '.lexbunker-mail' }, after: closeDialogs },
	'mail-found': {
		go: async ( page ) => {
			await page.click( '.lexbunker-mail-open' );
			await page.type( '#lexbunker-mail-address', ADDRESS );
			await press( page, 'Find messages' );
			await page.waitForSelector( '.lexbunker-found-row', { timeout: BOOT_MS } );
		},
		crops: { 'mail-found': '.lexbunker-mail' },
	},
	kept: {
		go: async ( page ) => {
			await openKept( page );
		},
		crops: { kept: '.lexbunker-mail' },
		after: closeDialogs,
	},
	// One address in the middle of its update: the site's answer is held back while the picture is taken, then let go.
	'kept-updating': {
		go: async ( page ) => {
			await openKept( page );
			await page.setRequestInterception( true );
			page.on( 'request', holdUpdate );
			await page.evaluate( () => document.querySelectorAll( '.lexbunker-kept-row' )[ 2 ].querySelector( 'button' ).click() );
			await page.waitForSelector( '.lexbunker-kept-row[aria-busy]', { timeout: BOOT_MS } );
			await page.$eval( '.lexbunker-kept-row[aria-busy]', ( row ) => row.scrollIntoView( { block: 'center' } ) );
		},
		crops: { 'kept-updating': '.lexbunker-mail' },
		after: async ( page ) => {
			page.off( 'request', holdUpdate );
			await page.setRequestInterception( false );
			await closeDialogs( page );
		},
	},
	chooser: {
		go: async ( page ) => {
			await page.click( '.lexbunker-more' );
			await press( page, 'Add a case' );
			await wait( SETTLE_MS );
		},
		crops: { chooser: 'dialog[open]' },
		after: closeDialogs,
	},
	connect: {
		go: async ( page ) => {
			await page.click( '.lexbunker-more' );
			await press( page, 'Connect an agent' );
			await wait( SETTLE_MS );
		},
		crops: { connect: '.lexbunker-connect' },
	},
	'connect-made': {
		go: async ( page ) => {
			await press( page, 'Make the settings' );
			await page.waitForSelector( '.lexbunker-settings-box:not([hidden])', { timeout: BOOT_MS } );
		},
		crops: { 'connect-made': '.lexbunker-connect' },
		after: closeDialogs,
	},
};

/** The first visit, on a site with no case: the one line and the one button, and the folder chooser it opens. */
const BARE = {
	first: { go: async () => {} },
	'first-chooser': {
		go: async ( page ) => {
			await press( page, 'Choose a folder' );
			await wait( SETTLE_MS );
		},
		crops: { 'first-chooser': 'dialog[open]' },
		after: closeDialogs,
	},
};

const browser = await puppeteer.launch( { executablePath: chromePath(), headless: true } );
try {
	for ( const theme of themes ) {
		for ( const width of widths ) {
			const page = await browser.newPage();
			await page.emulateMediaFeatures( [ { name: 'prefers-color-scheme', value: theme } ] );
			await page.setViewport( { width, height: WINDOWS[ width ] || 800, deviceScaleFactor: 1 } );
			if ( colours ) {
				await page.evaluateOnNewDocument( ( at ) => localStorage.setItem( 'lexbunker-words-colours', String( at ) ), COLOUR_NAMES.indexOf( colours ) );
			}
			if ( size ) {
				await page.evaluateOnNewDocument( ( at ) => localStorage.setItem( 'lexbunker-words-size', at ), size );
			}
			// The list of what the agent read is written anew, so "2 hours ago" is the same in every picture.
			await page.goto( url + ( bare ? '' : '?stress-reads=1' ), { waitUntil: 'networkidle2', timeout: BOOT_MS } );
			if ( ! bare ) {
				await page.goto( url, { waitUntil: 'networkidle2', timeout: BOOT_MS } );
				await page.waitForSelector( '.lexbunker-row', { timeout: BOOT_MS } );
				await page.evaluate( ( word ) => {
					const pick = document.querySelector( 'select.lexbunker-case' );
					const option = [ ...pick.options ].find( ( one ) => one.textContent.includes( word ) );
					if ( option && pick.value !== option.value ) {
						pick.value = option.value;
						pick.dispatchEvent( new Event( 'change', { bubbles: true } ) );
					}
				}, CASE_WORD );
				await page.waitForFunction( () => /\d{3} files/.test( document.querySelector( '.lexbunker-count' )?.textContent || '' ), { timeout: BOOT_MS } );
				await page.waitForSelector( '.lexbunker-agent-line:not([hidden])', { timeout: BOOT_MS } );
			}
			await wait( SETTLE_MS );
			for ( const [ name, part ] of Object.entries( bare ? BARE : PARTS ) ) {
				if ( parts.length && ! parts.includes( name ) ) {
					continue;
				}
				const file = ( of ) => resolve( outDir, `${ of }-${ width }-${ theme }${ colours ? `-${ colours }` : '' }${ size ? `-size${ size }` : '' }.png` );
				try {
					await part.go( page );
					await wait( SETTLE_MS / 2 );
					await page.screenshot( { path: file( name ) } );
					for ( const [ crop, selector ] of Object.entries( part.crops || {} ) ) {
						const target = await page.$( selector );
						if ( target ) {
							await target.screenshot( { path: file( `${ crop }-crop` ) } );
						}
					}
					console.log( `${ name } -> ${ file( name ) }` );
				} catch ( error ) {
					console.log( `${ name } at ${ width } ${ theme } could not be taken: ${ error.message.split( '\n' )[ 0 ] }` );
				}
				await part.after?.( page );
				await wait( SETTLE_MS / 2 );
			}
			await page.close();
		}
	}
} finally {
	await browser.close();
}
