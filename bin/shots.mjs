#!/usr/bin/env node
/**
 * Screenshots of the explorer in the states a change touches, so what was
 * built can be looked at rather than described. Against a site from
 * `node bin/try.mjs` (made-up cases):
 *
 *   node bin/shots.mjs http://127.0.0.1:9472/ ./shots [state ...]
 *
 * Every state is a name in STATES below; with none given, all are taken. Each
 * writes <name>.png into the folder: the reader pane at 1000x560 unless the
 * state says another width. Prints one line per picture.
 */
import { mkdirSync } from 'node:fs';
import { resolve } from 'node:path';
import puppeteer from 'puppeteer-core';
import { chromePath } from './lib/playground-browser.mjs';

const [ url, outDir = './shots', ...asked ] = process.argv.slice( 2 );
const SETTLE_MS = 1500;
const BOOT_MS = 120000;
const wait = ( ms ) => new Promise( ( done ) => setTimeout( done, ms ) );

/** Switches to the case whose name holds `word`, as the picker does. */
const switchCase = async ( page, word ) => {
	await page.evaluate( ( w ) => {
		const pick = document.querySelector( 'select.lexbunker-case' );
		const option = [ ...( pick?.options || [] ) ].find( ( o ) => o.textContent.toLowerCase().includes( w.toLowerCase() ) );
		if ( option ) {
			pick.value = option.value;
			pick.dispatchEvent( new Event( 'change', { bubbles: true } ) );
		}
	}, word );
	await wait( SETTLE_MS * 2 );
};

/** Opens the first row whose text holds `word`. */
const open = async ( page, word ) => {
	await page.evaluate( ( w ) => {
		const row = [ ...document.querySelectorAll( '.lexbunker-row' ) ].find( ( r ) => r.textContent.toLowerCase().includes( w.toLowerCase() ) );
		row?.click();
	}, word );
	await wait( SETTLE_MS );
};

/** Answers the site's list of pages to read with `pages`, so the button can be seen with work to do. */
const pretendUnread = async ( page, pages ) => {
	await page.setRequestInterception( true );
	page.on( 'request', ( request ) => {
		if ( /\/papers\/\d+\/unread/.test( request.url() ) ) {
			request.respond( { status: 200, contentType: 'application/json', body: JSON.stringify( { pages } ) } );
		} else {
			request.continue();
		}
	} );
};

/** Each state: how wide the window is, what to do to get there, and what to photograph (a selector, or the whole page). */
const STATES = {
	'list': { width: 1000, height: 560, go: async () => {}, of: null },
	'text-paper': { width: 1000, height: 560, go: ( p ) => open( p, 'letterhead' ), of: '.lexbunker-panes' },
	'scan-paper': { width: 1000, height: 560, go: ( p ) => open( p, 'header scan' ), of: '.lexbunker-panes' },
	'ocr-paper': { width: 1000, height: 560, go: ( p ) => open( p, 'stamped order' ), of: '.lexbunker-panes' },
	'scan-footer': { width: 1000, height: 560, go: ( p ) => open( p, 'header scan' ), of: '.lexbunker-status:has(.lexbunker-read-again-line)' },
	'ocr-footer': { width: 1000, height: 560, go: ( p ) => open( p, 'stamped order' ), of: '.lexbunker-status:has(.lexbunker-read-again-line)' },
	'needs-reading': {
		width: 1000,
		height: 560,
		before: ( p ) => pretendUnread( p, [ 1, 2, 3 ] ),
		go: ( p ) => open( p, 'header scan' ),
		of: '.lexbunker-status:has(.lexbunker-read-again-line)',
	},
	'reading': {
		before: ( p ) => pretendUnread( p, [ 1 ] ),
		width: 1000,
		height: 560,
		go: async ( p ) => {
			await open( p, 'header scan' );
			await p.evaluate( () => document.querySelector( '.lexbunker-read-again' )?.click() );
			await wait( 2500 );
		},
		of: '.lexbunker-status:has(.lexbunker-read-again-line)',
	},
	'words-open': {
		width: 1000,
		height: 560,
		go: async ( p ) => {
			await open( p, 'stamped order' );
			await p.evaluate( () => [ ...document.querySelectorAll( 'button' ) ].find( ( b ) => /check the words/i.test( b.textContent ) )?.click() );
			await wait( SETTLE_MS );
		},
		of: null,
	},
	'narrow-scan-paper': { width: 320, height: 568, go: ( p ) => open( p, 'header scan' ), of: null },
};

mkdirSync( outDir, { recursive: true } );
const browser = await puppeteer.launch( { executablePath: chromePath(), headless: true } );
try {
	for ( const [ name, state ] of Object.entries( STATES ) ) {
		if ( asked.length && ! asked.includes( name ) ) {
			continue;
		}
		const page = await browser.newPage();
		await state.before?.( page );
		await page.setViewport( { width: state.width, height: state.height, deviceScaleFactor: 1 } );
		await page.goto( url, { waitUntil: 'networkidle2', timeout: BOOT_MS } );
		await page.waitForSelector( '.lexbunker-row', { timeout: BOOT_MS } );
		await wait( SETTLE_MS );
		await switchCase( page, process.env.SHOTS_CASE || 'stamped' );
		await state.go( page );
		const file = resolve( outDir, `${ name }.png` );
		const target = state.of && ( await page.$( state.of ) );
		await ( target ? target.screenshot( { path: file } ) : page.screenshot( { path: file } ) );
		console.log( `${ name } -> ${ file }` );
		await page.close();
	}
} finally {
	await browser.close();
}
