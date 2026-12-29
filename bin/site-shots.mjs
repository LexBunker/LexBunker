#!/usr/bin/env node
/**
 * Takes the pictures the plugin's website shows, from the made-up case only.
 *
 *   node bin/lib/shot-case.mjs /tmp/shots/roe          # the made-up case the pictures are of
 *   node bin/try.mjs /tmp/shots/roe &                  # the throwaway site with it, in another terminal
 *   node bin/site-shots.mjs                            # writes build/site/img/*.webp
 *   node bin/site-shots.mjs http://127.0.0.1:9472 ../site/img   # straight into a website's own folder
 *
 * Each picture is the real screen in headless Chrome: nothing is drawn,
 * composed or filled in. The case is the one bin/lib/shot-case.mjs writes,
 * and the mail is the made-up mailbox it writes beside the papers
 * (Roe-mail.mbox), so no real person or matter can be in a picture.
 *
 * Every picture is taken twice, in the light and the dark appearance, the
 * dark one named with -dark. A figure is cropped to the one thing its
 * section talks about and taken at twice the density, so the site can show
 * it at its own size and its words stay readable; it is never the whole
 * screen shrunk. A phone gets its own pictures, taken on a phone-wide screen
 * at three times the density.
 *
 * Chrome draws a PDF in a frame of its own process, which a page's emulated
 * density does not reach: at an emulated density of 2 in a browser running
 * at 1, the viewer drew at half size in a corner of a dark slab. So there is
 * one browser for each density, started at that density
 * (--force-device-scale-factor), and a picture with the viewer in it is
 * refused when the viewer's part of it is mostly the viewer's dark ground.
 *
 * Order matters: the agent's line needs an answer given over MCP, and
 * the Mail dialog is left with messages found, so those come last.
 * The share images are composed from case.webp by bin/site-card.mjs.
 */
import { mkdirSync } from 'node:fs';
import { dirname, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';
import puppeteer from 'puppeteer-core';
import { chromePath, wait } from './lib/playground-browser.mjs';

const here = dirname( fileURLToPath( import.meta.url ) );
const site = ( process.argv[ 2 ] || 'http://127.0.0.1:9472' ).replace( /\/$/, '' );
const out = resolve( process.argv[ 3 ] || resolve( here, '../build/site/img' ) );
mkdirSync( out, { recursive: true } );

/** How long the PDF viewer is given to draw a page after its frame has loaded. */
const VIEWER_SETTLE_MS = 2500;
/** How long a search, a dialog or the agent's line is given to draw. */
const SETTLE_MS = 2500;
/** The made-up case the pictures are of, as the switcher names it. */
const CASE = 'Jane Q Roe v. Richard R Roe';
/**
 * The case's scanned order: the day it was filed, which names its row, and
 * words OCR must have read from its sheet before the words picture is taken,
 * so a page read badly, or not yet, is never the picture.
 */
const SCANNED = { row: '2024-06-10', reads: [ 'CONFERENCE ORDER', 'statement of net worth', 'compliance conference', 'HON. PAT EXAMPLE' ] };
/** How long OCR is given to read the scanned order in the browser. */
const OCR_MS = 240000;
/** How much of the laptop screen the words picture keeps, from under the bar: the words OCR read, with the scanned sheet beside them down to its first orders. */
const WORDS_HEIGHT = 430;
/** How much of a phone's screen the words picture keeps, from the top: the bar, and the words down to the first orders. */
const PHONE_WORDS_HEIGHT = 600;
/** A pixel of the PDF viewer's dark ground or toolbar: each of its channels is under this (a sheet of paper is far over it, in either appearance). */
const VIEWER_DARK_UNDER = 96;
/**
 * The most of the viewer's part of a picture that may be dark. With a page
 * drawn, it is the toolbar and the margins, about a fifth; with the page at
 * half size in a corner, it was about nine tenths.
 */
const VIEWER_DARK_MOST = 0.5;
/** What the search picture searches for, and the paper whose passage it opens. */
const SEARCH = { words: 'school week', open: 'DECISION + ORDER ON MOTION' };
/** The made-up mailbox shot-case.mjs's folder holds, as the site sees it, and whose mail is found in it. */
const MAILBOX = { path: '/own/roe/Roe-mail.mbox', address: 'alex@doe-law.example' };
/** What the agent asks for, in turn: where the case stands, two searches, and papers by the court's number, so its list has lines that differ. */
const ASKED = [
	[ 'lexbunker-case-status', {} ],
	[ 'lexbunker-search', { query: 'attendance record' } ],
	[ 'lexbunker-document', { number: 8 } ],
	[ 'lexbunker-document', { number: 6 } ],
	[ 'lexbunker-document', { number: 9 } ],
	[ 'lexbunker-search', { query: 'alternate weekends' } ],
	[ 'lexbunker-document', { number: 13, page: 3 } ],
	[ 'lexbunker-document', { number: 15 } ],
	[ 'lexbunker-document', { number: 12 } ],
];
/** What the agent asks for in a phone's picture: fewer, since a phone gives each line more height, with a search, a paper and the paper the picture's cite names among them. */
const PHONE_ASKED = [
	[ 'lexbunker-case-status', {} ],
	[ 'lexbunker-search', { query: 'attendance record' } ],
	[ 'lexbunker-document', { number: 8 } ],
	[ 'lexbunker-search', { query: 'alternate weekends' } ],
	[ 'lexbunker-document', { number: 13, page: 3 } ],
	[ 'lexbunker-document', { number: 12 } ],
];
/** How many of the messages found a phone's Mail picture keeps: the newest conversation, a message by itself, and the first of the next conversation with its "Tick all". */
const PHONE_FOUND = 4;
/** How many times a window's height is changed to fit a list before the picture is taken as it is. */
const FIT_TRIES = 4;
/** How many of the messages found are ticked, so the picture shows Add messages ready to press. */
const TICKED = 2;
/** The MCP protocol the agent's question is asked in. */
const MCP_PROTOCOL = '2025-11-25';
/**
 * The screens: the whole window, a laptop for the figures, and a phone. A
 * picture whose list would end part way down a row, or short of its box, is
 * taken in a window made as tall as shows whole rows (fitRows): still the real screen, in a window of that height.
 */
const WHOLE = { width: 1200, height: 750, deviceScaleFactor: 2 };
const LAPTOP = { width: 1000, height: 620, deviceScaleFactor: 2 };
const PHONE = { width: 390, height: 844, deviceScaleFactor: 3, isMobile: true, hasTouch: true };
/** A phone tall enough that a dialog opens whole; the agent's list and Mail are then each given the height that fits them. */
const PHONE_TALL = { ...PHONE, height: 1245 };
/** A laptop screen tall enough that a dialog opens whole, and that the list shows every paper. */
const TALL = { width: 1000, height: 900, deviceScaleFactor: 2 };
/**
 * How many rows of the list a phone's picture keeps. A phone's pictures begin
 * at the top of the screen, so its bar (the case, the search with its words,
 * then Mail and the menu) is in them, and keep these rows, or the passages a
 * search found down to the last one.
 */
const PHONE_ROWS = 9;
/** How much of the laptop screen the search picture keeps, from the top. */
const SEARCH_HEIGHT = 400;
/** Space left round a cropped control, in CSS pixels. */
const MARGIN = 12;
/** Space left over the messages in a phone's Mail picture: less than the gap to the button above them, so no edge of that button is in the picture. */
const PHONE_MAIL_MARGIN = 8;

/** The browsers, one for each density a screen is taken at, each started at that density so the PDF viewer's own frame draws at it too. */
const browsers = new Map();
const browserAt = async ( density ) => {
	if ( ! browsers.has( density ) ) {
		browsers.set( density, await puppeteer.launch( { executablePath: chromePath(), headless: 'new', args: [ '--no-sandbox', `--force-device-scale-factor=${ density }` ] } ) );
	}
	return browsers.get( density );
};

/**
 * What share of the PDF viewer's part of a picture is dark: the part is
 * photographed by itself and its pixels counted on a canvas in a blank page.
 * `clip` is the picture's own box, when it is not the whole screen.
 */
const viewerDark = async ( page, clip ) => {
	const { width, height } = page.viewport();
	const within = clip || { x: 0, y: 0, width, height };
	const viewer = await page.$eval( '.lexbunker-viewer', ( frame ) => {
		const box = frame.getBoundingClientRect();
		return { left: box.left, top: box.top, right: box.right, bottom: box.bottom };
	} );
	const x = Math.max( viewer.left, within.x );
	const y = Math.max( viewer.top, within.y );
	const part = { x, y, width: Math.min( viewer.right, within.x + within.width ) - x, height: Math.min( viewer.bottom, within.y + within.height ) - y };
	const png = await page.screenshot( { type: 'png', encoding: 'base64', clip: part } );
	const counter = await page.browser().newPage();
	try {
		return await counter.evaluate( async ( data, under ) => {
			const bitmap = await createImageBitmap( await ( await fetch( `data:image/png;base64,${ data }` ) ).blob() );
			const canvas = new OffscreenCanvas( bitmap.width, bitmap.height );
			const context = canvas.getContext( '2d' );
			context.drawImage( bitmap, 0, 0 );
			const pixels = context.getImageData( 0, 0, bitmap.width, bitmap.height ).data;
			let dark = 0;
			for ( let i = 0; i < pixels.length; i += 4 ) {
				if ( pixels[ i ] < under && pixels[ i + 1 ] < under && pixels[ i + 2 ] < under ) {
					dark++;
				}
			}
			return dark / ( pixels.length / 4 );
		}, png, VIEWER_DARK_UNDER );
	} finally {
		await counter.close();
	}
};

/**
 * Writes the picture and says its size in pixels and the CSS size the site
 * shows it at. A picture with the PDF viewer in it (`viewer`) is refused,
 * and the run with it, when the viewer has not drawn its page across its frame.
 */
const shoot = async ( page, name, clip, { viewer = false } = {} ) => {
	let drawn = '';
	if ( viewer ) {
		const dark = await viewerDark( page, clip );
		if ( dark > VIEWER_DARK_MOST ) {
			throw new Error( `${ name }: ${ Math.round( dark * 100 ) }% of the PDF viewer's part is its dark ground, so it has not drawn the page across its frame. No picture written.` );
		}
		drawn = `, viewer ${ Math.round( dark * 100 ) }% dark`;
	}
	await page.screenshot( { path: resolve( out, `${ name }.webp` ), type: 'webp', quality: 88, ...( clip ? { clip } : {} ) } );
	const { width, height, deviceScaleFactor: density } = page.viewport();
	const box = clip || { width, height };
	console.log( `wrote ${ name }.webp  ${ Math.round( box.width * density ) } by ${ Math.round( box.height * density ) } (css ${ Math.round( box.width ) } by ${ Math.round( box.height ) })${ drawn }` );
};

/** The box round these elements, with a margin, kept inside the screen. */
const around = ( page, selectors, margin = MARGIN ) => page.evaluate( ( wanted, m ) => {
	const boxes = wanted.map( ( s ) => document.querySelector( s )?.getBoundingClientRect() ).filter( Boolean );
	const left = Math.max( 0, Math.min( ...boxes.map( ( b ) => b.left ) ) - m );
	const top = Math.max( 0, Math.min( ...boxes.map( ( b ) => b.top ) ) - m );
	const right = Math.min( innerWidth, Math.max( ...boxes.map( ( b ) => b.right ) ) + m );
	const bottom = Math.min( innerHeight, Math.max( ...boxes.map( ( b ) => b.bottom ) ) + m );
	return { x: Math.floor( left ), y: Math.floor( top ), width: Math.ceil( right - left ), height: Math.ceil( bottom - top ) };
}, selectors, margin );

/** The box of the open dialog, drawn in to whole pixels, so no row of the dimmed screen behind it is in the picture. */
const dialogBox = ( page ) => page.evaluate( () => {
	const box = document.querySelector( 'dialog[open]' ).getBoundingClientRect();
	const x = Math.ceil( box.left );
	const y = Math.ceil( box.top );
	return { x, y, width: Math.floor( box.right ) - x, height: Math.floor( box.bottom ) - y };
} );

/** The screen from its top, bar and all, to the rule under the list's last row (or under row `rows`). */
const phoneList = ( page, rows = Infinity ) => page.evaluate( ( wanted ) => {
	const list = document.querySelector( '.lexbunker-list' ).getBoundingClientRect();
	const shown = [ ...document.querySelectorAll( '.lexbunker-list .lexbunker-row' ) ].slice( 0, wanted );
	const bottom = Math.min( list.bottom, shown[ shown.length - 1 ].getBoundingClientRect().bottom + 1 );
	return { x: 0, y: 0, width: innerWidth, height: Math.ceil( bottom ) };
}, Number.isFinite( rows ) ? rows : undefined );

/** The part of an open dialog from the top of `from` (less the margin) to the dialog's foot, across its whole width: the dialog cropped to what it found. */
const dialogFrom = ( page, from, margin = MARGIN ) => page.evaluate( ( selector, m ) => {
	const dialog = document.querySelector( 'dialog[open]' ).getBoundingClientRect();
	const top = Math.max( dialog.top, document.querySelector( selector ).getBoundingClientRect().top - m );
	return { x: Math.floor( dialog.left ), y: Math.floor( top ), width: Math.ceil( dialog.width ), height: Math.ceil( dialog.bottom - top ) };
}, from, margin );

/** Makes the window this much taller (or, below nought, shorter) and waits for the screen to settle in it. */
const taller = async ( page, by ) => {
	if ( by ) {
		await page.setViewport( { ...page.viewport(), height: page.viewport().height + Math.round( by ) } );
		await wait( SETTLE_MS );
	}
};

/**
 * Makes the window as tall as ends a list's box (`box`) on a whole row
 * (`row`): on its last row, or on row `rows` when the picture keeps fewer.
 * A box in a dialog is as tall as the window leaves it, whatever it holds,
 * so the window is what is changed, and asked again until the box fits. An
 * open dialog is then scrolled to its foot, where its picture ends.
 */
const fitRows = async ( page, box, row, rows = Infinity ) => {
	for ( let tries = 0; tries < FIT_TRIES; tries++ ) {
		const by = await page.evaluate( ( boxed, rowed, wanted ) => {
			const within = document.querySelector( boxed );
			// A window made shorter can leave the box scrolled a little; it is measured, and photographed, from its first row.
			within.scrollTop = 0;
			const top = within.getBoundingClientRect().top + within.clientTop;
			// A row ends where the next begins, which keeps a conversation's "Tick all" with the message over it.
			const all = within.querySelectorAll( rowed );
			const next = all[ wanted ];
			// With no next row the list ends at its own length when that is more than the box shows, and under its last row when the box has room left over.
			const end = next ? next.getBoundingClientRect().top - top : within.scrollHeight > within.clientHeight ? within.scrollHeight : all[ all.length - 1 ].getBoundingClientRect().bottom - top;
			return Math.ceil( end - within.clientHeight );
		}, box, row, Number.isFinite( rows ) ? rows : -1 );
		if ( ! by ) {
			break;
		}
		await taller( page, by );
	}
	await page.evaluate( () => {
		const dialog = document.querySelector( 'dialog[open]' );
		if ( dialog ) {
			dialog.scrollTop = dialog.scrollHeight;
		}
	} );
};
const fitList = ( page ) => fitRows( page, '.lexbunker-list', '.lexbunker-row' );
const fitReads = ( page ) => fitRows( page, '.lexbunker-reads-box', '.lexbunker-reads-row' );
const fitFound = ( page, rows ) => fitRows( page, '.lexbunker-found', '.lexbunker-found-row', rows );

/** A new page on this screen in this appearance, with the case open and read, its scanned pages too. */
const openCase = async ( screen, scheme, caseName = CASE ) => {
	const page = await ( await browserAt( screen.deviceScaleFactor ) ).newPage();
	await page.emulateMediaFeatures( [ { name: 'prefers-color-scheme', value: scheme } ] );
	await page.setViewport( screen );
	await page.goto( `${ site }/`, { waitUntil: 'load', timeout: 120000 } );
	await page.waitForSelector( '.lexbunker-row', { timeout: 120000 } );
	const value = await page.$eval( '.lexbunker-case', ( select, wanted ) => [ ...select.options ].find( ( o ) => o.text.startsWith( wanted ) ).value, caseName );
	if ( value !== await page.$eval( '.lexbunker-case', ( select ) => select.value ) ) {
		// Until the chosen case's papers come, the rows are still the first case's under the chosen case's name: wait for its papers, not for any row.
		const papers = page.waitForResponse( ( response ) => /\/papers(?:[?&]|$)/.test( response.url() ) && new RegExp( `[?&]case=${ value }(?:&|$)` ).test( response.url() ), { timeout: 120000 } );
		await page.select( '.lexbunker-case', value );
		await papers;
		await wait( 500 );
		await page.waitForSelector( '.lexbunker-row', { timeout: 120000 } );
	}
	// OCR reads the scanned order in this page the first time the case is open; no picture is taken while a page is still unread.
	await page.waitForFunction( async () => {
		const { rest, nonce } = window.lexbunker;
		const response = await fetch( `${ rest }/unread${ rest.includes( '?' ) ? '&' : '?' }case=${ document.querySelector( '.lexbunker-case' ).value }`, { headers: { 'X-WP-Nonce': nonce } } );
		return response.ok && ( await response.json() ).pages.length === 0;
	}, { timeout: OCR_MS, polling: 1000 } );
	await page.waitForFunction( () => ! /Reading/.test( document.querySelector( '.lexbunker-status' ).textContent ), { timeout: 120000 } );
	return page;
};

/** Opens the row whose text has these words, and waits for the viewer to draw it. */
const openRow = async ( page, words ) => {
	await page.waitForFunction( ( wanted ) => [ ...document.querySelectorAll( '.lexbunker-row' ) ].some( ( row ) => row.textContent.includes( wanted ) ), { timeout: 120000 }, words );
	await page.evaluate( ( wanted ) => [ ...document.querySelectorAll( '.lexbunker-row' ) ].find( ( row ) => row.textContent.includes( wanted ) ).click(), words );
	await page.waitForFunction( () => document.querySelector( '.lexbunker-viewer' ).src.includes( '/file/' ) );
	await wait( VIEWER_SETTLE_MS );
};

const search = async ( page ) => {
	await page.type( '.lexbunker-search', SEARCH.words );
	await page.keyboard.press( 'Enter' );
	await wait( SETTLE_MS );
};

/** Presses the shown button whose label starts with these words. */
const pressButton = ( page, words ) => page.evaluate( ( wanted ) => [ ...document.querySelectorAll( 'button' ) ].find( ( b ) => b.offsetParent && b.textContent.trim().startsWith( wanted ) ).click(), words );

/** Asks the site's MCP endpoint for a page, signed in as the page is, so the agent's line has something to say. */
const askAsAgent = ( page, lines = ASKED ) => page.evaluate( async ( protocol, caseName, asked ) => {
	const url = window.lexbunker.rest.replace( 'lexbunker/v1', 'lexbunker/mcp' );
	let session = '';
	const ask = async ( method, params ) => {
		const headers = { 'Content-Type': 'application/json', 'X-WP-Nonce': window.lexbunker.nonce };
		if ( session ) {
			headers[ 'Mcp-Session-Id' ] = session;
			headers[ 'MCP-Protocol-Version' ] = protocol;
		}
		const response = await fetch( url, { method: 'POST', headers, body: JSON.stringify( { jsonrpc: '2.0', id: 1, method, params } ) } );
		session = response.headers.get( 'Mcp-Session-Id' ) || session;
		return response.status;
	};
	await ask( 'initialize', { protocolVersion: protocol, capabilities: {}, clientInfo: { name: 'site-shots', version: '1' } } );
	for ( const [ name, args ] of asked ) {
		await ask( 'tools/call', { name, arguments: { case: caseName, ...args } } );
	}
}, MCP_PROTOCOL, CASE, lines );

/** Empties the list of what the agent has read, as its dialog does, so a second run of this script starts from none. */
const clearReads = async ( page ) => {
	if ( await page.$( '.lexbunker-agent-line:not([hidden])' ) ) {
		await page.click( '.lexbunker-agent-line' );
		await wait( SETTLE_MS );
		await pressButton( page, 'Clear the list' );
		await wait( 500 );
		await pressButton( page, 'Clear it' );
		await wait( 500 );
		while ( await page.$( 'dialog[open]' ) ) {
			await page.keyboard.press( 'Escape' );
			await wait( 300 );
		}
	}
};

/** Opens Mail and finds the made-up counsel's messages in the made-up mailbox, never in Apple Mail. */
const findMail = async ( page ) => {
	await pressButton( page, 'Mail' );
	await wait( 500 );
	const fill = async ( placeholder, value ) => {
		const field = await page.evaluateHandle( ( p ) => [ ...document.querySelectorAll( 'input' ) ].find( ( i ) => i.offsetParent && ( i.placeholder || '' ).startsWith( p ) ), placeholder );
		await field.click( { clickCount: 3 } );
		await field.type( value );
	};
	await fill( 'Apple Mail, or', MAILBOX.path );
	await fill( 'name@example.com', MAILBOX.address );
	await pressButton( page, 'Find messages' );
	await page.waitForSelector( '.lexbunker-found-row input', { timeout: 60000 } );
	// The newest messages are ticked, as a reader would tick them, so Add messages can be pressed.
	for ( const box of ( await page.$$( '.lexbunker-found-row input[type=checkbox]' ) ).slice( 0, TICKED ) ) {
		await box.click();
	}
	await wait( SETTLE_MS );
};

try {
	for ( const scheme of [ 'light', 'dark' ] ) {
		const tail = scheme === 'dark' ? '-dark' : '';

		// The whole window: the case as the court numbered it, with the decision open beside the list.
		let page = await openCase( WHOLE, scheme );
		await clearReads( page );
		await fitList( page );
		await openRow( page, 'DECISION + ORDER ON MOTION' );
		await shoot( page, `case${ tail }`, undefined, { viewer: true } );
		await page.close();

		// The list alone, on a screen tall enough for all of it: each paper under its number and the day it was filed.
		page = await openCase( TALL, scheme );
		const rows = await around( page, [ '.lexbunker-list' ], 0 );
		await shoot( page, `list${ tail }`, { ...rows, height: ( await phoneList( page ) ).height - rows.y } );
		await page.close();
		page = await openCase( LAPTOP, scheme );
		await openRow( page, SEARCH.open );

		// A search: the passages it found, and the paper opened at the page of one.
		await search( page );
		await openRow( page, SEARCH.open );
		await page.evaluate( () => document.activeElement?.blur() );
		await shoot( page, `search${ tail }`, { x: 0, y: 0, width: LAPTOP.width, height: SEARCH_HEIGHT }, { viewer: true } );
		await page.close();

		// The words OCR read of the scanned order, open to be checked beside the sheet they came from.
		page = await openCase( LAPTOP, scheme );
		await openRow( page, SCANNED.row );
		await pressButton( page, 'Check the words' );
		await page.waitForFunction( ( phrases ) => phrases.every( ( phrase ) => document.querySelector( '.lexbunker-words-box' ).value.includes( phrase ) ), { timeout: OCR_MS }, SCANNED.reads );
		await wait( SETTLE_MS );
		await page.evaluate( () => document.activeElement?.blur() );
		const bar = await page.$eval( '.lexbunker-words', ( pane, margin ) => Math.floor( pane.getBoundingClientRect().top ) - margin, MARGIN );
		await shoot( page, `words${ tail }`, { x: 0, y: bar, width: LAPTOP.width, height: WORDS_HEIGHT }, { viewer: true } );
		await page.close();

		// What the agent read: its line in the bar, pressed, lists each thing it asked for.
		page = await openCase( TALL, scheme );
		await clearReads( page );
		await askAsAgent( page );
		await page.waitForSelector( '.lexbunker-agent-line:not([hidden])', { timeout: 90000 } );
		await page.evaluate( () => document.querySelector( '.lexbunker-agent-line' ).click() );
		await wait( SETTLE_MS );
		await fitReads( page );
		await page.evaluate( () => document.activeElement?.blur() );
		await shoot( page, `agent${ tail }`, await dialogBox( page ) );
		await page.keyboard.press( 'Escape' );
		await wait( 500 );

		// Mail: the made-up counsel's messages found in the made-up mailbox, two of them ticked. The picture is the dialog from the messages down.
		await findMail( page );
		await fitFound( page );
		await page.evaluate( () => document.activeElement?.blur() );
		await shoot( page, `mail${ tail }`, await dialogFrom( page, '.lexbunker-found' ) );
		await page.close();

		// A phone: the list, and a search's passages, as a phone shows them, down to the last passage.
		page = await openCase( PHONE, scheme );
		await shoot( page, `phone-list${ tail }`, await phoneList( page, PHONE_ROWS ) );
		await search( page );
		await page.evaluate( () => document.activeElement?.blur() );
		await shoot( page, `phone-search${ tail }`, await phoneList( page ) );
		await page.close();

		// The agent's list and Mail as a phone shows them.
		page = await openCase( PHONE_TALL, scheme );
		await clearReads( page );
		await askAsAgent( page, PHONE_ASKED );
		await page.waitForSelector( '.lexbunker-agent-line:not([hidden])', { timeout: 90000 } );
		await page.evaluate( () => document.querySelector( '.lexbunker-agent-line' ).click() );
		await wait( SETTLE_MS );
		await fitReads( page );
		await page.evaluate( () => document.activeElement?.blur() );
		await shoot( page, `phone-agent${ tail }`, await dialogBox( page ) );
		await page.keyboard.press( 'Escape' );
		await wait( 500 );
		await findMail( page );
		await fitFound( page, PHONE_FOUND );
		await page.evaluate( () => document.activeElement?.blur() );
		await shoot( page, `phone-mail${ tail }`, await dialogFrom( page, '.lexbunker-found', PHONE_MAIL_MARGIN ) );
		await page.close();

		// The words of the scanned order as a phone shows them.
		page = await openCase( PHONE, scheme );
		await openRow( page, SCANNED.row );
		await pressButton( page, 'Check the words' );
		await page.waitForFunction( ( phrases ) => phrases.every( ( phrase ) => document.querySelector( '.lexbunker-words-box' ).value.includes( phrase ) ), { timeout: OCR_MS }, SCANNED.reads );
		await wait( SETTLE_MS );
		// A narrow window brings the opened paper into view: the words' picture is taken from the top of the page.
		await page.evaluate( () => {
			document.activeElement?.blur();
			window.scrollTo( 0, 0 );
		} );
		await wait( SETTLE_MS );
		await shoot( page, `phone-words${ tail }`, await page.$eval( '.lexbunker-words', ( pane, most ) => ( { x: 0, y: 0, width: innerWidth, height: Math.min( most, Math.ceil( pane.getBoundingClientRect().bottom ) ) } ), PHONE_WORDS_HEIGHT ) );
		await page.close();
	}
} finally {
	for ( const browser of browsers.values() ) {
		await browser.close();
	}
}
