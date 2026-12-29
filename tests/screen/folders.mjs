/**
 * The steps of adding a case from a folder through the chooser's dialog, as
 * the screen tests that add the made-up folders (bin/lib/generated-case.mjs)
 * take them. The page must be signed in and show a case, so the bar and its
 * menu are on it.
 */
import { STEP_MS } from './site.mjs';

/** In the open chooser, goes to the folder the made-up cases are in. */
export const inCases = async ( page ) => {
	await page.waitForSelector( '.lexbunker-crumbs button' );
	await page.evaluate( () => document.querySelector( '.lexbunker-crumbs button' ).click() );
	await openFolder( page, 'cases' );
};
/** Opens "Add a case…" from the More menu and goes to the folder the made-up cases are in. */
export const toCases = async ( page ) => {
	await page.click( '.lexbunker-more' );
	await page.evaluate( () => [ ...document.querySelectorAll( '.lexbunker-menu button' ) ].find( ( b ) => b.textContent.startsWith( 'Add a case' ) ).click() );
	await inCases( page );
};
/** Opens a folder the chooser lists, by its name. */
export const openFolder = async ( page, name ) => {
	await page.waitForFunction( ( wanted ) => [ ...document.querySelectorAll( '.lexbunker-folder span' ) ].some( ( n ) => n.textContent === wanted ), name, { timeout: STEP_MS } );
	await page.evaluate( ( wanted ) => [ ...document.querySelectorAll( '.lexbunker-folder' ) ].find( ( n ) => n.firstChild.textContent === wanted ).click(), name );
};
/** Waits for the button that adds the open folder to count its PDFs, and presses it. */
export const addIt = async ( page, pdfs ) => {
	await page.waitForFunction( ( n ) => new RegExp( `Add this folder · ${ n } PDFs` ).test( document.querySelector( '.lexbunker-dialog .is-primary' ).textContent ), pdfs, { timeout: STEP_MS } );
	await page.click( '.lexbunker-dialog .is-primary' );
};
