#!/usr/bin/env node
/**
 * Answers the questions a screenshot is usually taken to answer, in one line:
 * does the page overflow sideways, is this text on it, is this element there,
 * do its links resolve, did it log an error. Read a picture only to judge how
 * a page looks.
 *
 *   node packages/core/bin/verify-page.mjs site/index.html --width 1000 --has "Write to us" --sel "#write" --links
 *   node packages/core/bin/verify-page.mjs http://127.0.0.1:9472/ --has "Search every page"
 *
 * Prints "ok" and exits 0, or one line per problem and exits 1.
 */
import { existsSync } from 'node:fs';
import { dirname, resolve } from 'node:path';
import { pathToFileURL } from 'node:url';
import puppeteer from 'puppeteer-core';
import { chromePath } from './lib/playground-browser.mjs';

const args = process.argv.slice( 2 );
const target = args.find( ( a ) => ! a.startsWith( '--' ) );
const flagValues = ( name ) => args.flatMap( ( a, i ) => ( a === name ? [ args[ i + 1 ] ] : [] ) );
const width = parseInt( flagValues( '--width' )[ 0 ] || '1000', 10 );
const height = parseInt( flagValues( '--height' )[ 0 ] || '560', 10 );
const wanted = flagValues( '--has' );
const selectors = flagValues( '--sel' );
const checkLinks = args.includes( '--links' );
// How long a page has after its network goes quiet, for scripts that draw.
const SETTLE_MS = 600;

if ( ! target ) {
	console.error( 'Name a file or a URL.' );
	process.exit( 2 );
}
const url = /^https?:/.test( target ) ? target : pathToFileURL( resolve( target ) ).href;
const problems = [];
const browser = await puppeteer.launch( { executablePath: chromePath(), headless: 'new' } );
try {
	const page = await browser.newPage();
	await page.setViewport( { width, height, deviceScaleFactor: 1 } );
	page.on( 'pageerror', ( e ) => problems.push( `script error: ${ String( e ).slice( 0, 120 ) }` ) );
	page.on( 'console', ( m ) => m.type() === 'error' && problems.push( `console error: ${ m.text().slice( 0, 120 ) }` ) );
	page.on( 'response', ( r ) => r.status() >= 400 && problems.push( `${ r.status() } ${ r.url().slice( 0, 100 ) }` ) );
	await page.goto( url, { waitUntil: 'networkidle0', timeout: 90000 } );
	await new Promise( ( r ) => setTimeout( r, SETTLE_MS ) );
	if ( await page.evaluate( () => document.documentElement.scrollWidth > window.innerWidth ) ) {
		problems.push( `overflows sideways at ${ width }px` );
	}
	const text = await page.evaluate( () => document.body.innerText.replace( /\s+/g, ' ' ) );
	for ( const t of wanted ) {
		if ( ! text.includes( t ) ) {
			problems.push( `text not on the page: "${ t }"` );
		}
	}
	for ( const s of selectors ) {
		if ( ! ( await page.$( s ) ) ) {
			problems.push( `no element matches ${ s }` );
		}
	}
	if ( checkLinks ) {
		const hrefs = await page.$$eval( 'a[href]', ( as ) => as.map( ( a ) => a.getAttribute( 'href' ) ) );
		for ( const href of new Set( hrefs ) ) {
			if ( /^(https?:|mailto:|#|tel:)/.test( href ) || href.startsWith( '/' ) ) {
				continue;
			}
			if ( url.startsWith( 'file:' ) && ! existsSync( resolve( dirname( resolve( target ) ), href.split( /[?#]/ )[ 0 ] ) ) ) {
				problems.push( `link to a file that is not there: ${ href }` );
			}
		}
	}
} finally {
	await browser.close();
}
if ( problems.length ) {
	console.log( problems.join( '\n' ) );
	process.exit( 1 );
}
console.log( 'ok' );
