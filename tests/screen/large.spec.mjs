/**
 * A case of five thousand papers (tests/screen/seed.php) on the screen: how
 * many rows the page holds, and what the list names to a screen reader.
 */
import { test, expect, STEP_MS, LARGE } from './site.mjs';
import { keysOf, isOption } from './keys.mjs';

/** The most rows the page may hold at once, and how many presses of the down arrow walk past every row first drawn. */
const MAX_ROW_NODES = 60;
const KEY_WALK = 40;
/** The longest the list may take to arrive and draw. */
const LARGE_CEILING_MS = 60 * 1000;

const has = ( page, number ) => page.waitForFunction( ( wanted ) => [ ...document.querySelectorAll( '.lexbunker-row .lexbunker-no' ) ].some( ( n ) => n.textContent === String( wanted ) ), number, { timeout: STEP_MS } );
const toTheEnd = ( page ) => page.$eval( '.lexbunker-list', ( list ) => {
	list.scrollTop = list.scrollHeight;
} );

test( `A case of ${ LARGE.papers.toLocaleString( 'en-US' ) } papers keeps at most ${ MAX_ROW_NODES } rows in the page, and its last paper is reached by scrolling and by the arrow keys`, async ( { page, signedIn, choose } ) => {
	const start = Date.now();
	await choose( LARGE.name, LARGE.papers );
	const took = Date.now() - start;
	// The rows in the page, the papers they are, the chosen one, and whether it is wholly in view.
	const most = [];
	const seen = async () => {
		const now = await page.evaluate( () => {
			const list = document.querySelector( '.lexbunker-list' ).getBoundingClientRect();
			const numbers = [ ...document.querySelectorAll( '.lexbunker-row .lexbunker-no' ) ].map( ( n ) => Number( n.textContent ) );
			const chosen = document.querySelector( '.lexbunker-row.is-chosen' );
			const box = chosen?.getBoundingClientRect();
			return {
				rows: numbers.length,
				from: numbers[ 0 ],
				to: numbers[ numbers.length - 1 ],
				chosen: chosen ? Number( chosen.querySelector( '.lexbunker-no' ).textContent ) : 0,
				inView: !! box && box.top >= list.top - 1 && box.bottom <= list.bottom + 1,
			};
		} );
		most.push( now.rows );
		return now;
	};

	const top = await seen();
	expect( top.from, 'the first paper in the page at the top' ).toBe( 1 );
	expect( top.to, 'the last paper in the page at the top' ).toBeLessThan( LARGE.papers );
	// By the arrow keys, from the first paper past every row that was in the page.
	await page.click( '.lexbunker-row' );
	for ( let press = 0; press < KEY_WALK; press++ ) {
		await page.keyboard.press( 'ArrowDown' );
	}
	const walked = await seen();
	expect( { chosen: walked.chosen, inView: walked.inView }, `after ${ KEY_WALK } presses of the down arrow from paper 1` ).toEqual( { chosen: KEY_WALK + 1, inView: true } );
	// By scrolling, to the end.
	await toTheEnd( page );
	await has( page, LARGE.papers );
	const end = await seen();
	await page.locator( '.lexbunker-row' ).last().click();
	await page.keyboard.press( 'ArrowUp' );
	const up = await seen();
	await page.keyboard.press( 'ArrowDown' );
	await page.keyboard.press( 'ArrowDown' );
	const down = await seen();
	expect( { to: end.to, up: up.chosen, down: down.chosen, inView: down.inView }, 'scrolled to the end, the last row clicked, then up, then down twice' ).toEqual( { to: LARGE.papers, up: LARGE.papers - 1, down: LARGE.papers, inView: true } );
	expect( Math.max( ...most ), 'the most rows in the page at once' ).toBeLessThanOrEqual( MAX_ROW_NODES );
	expect( took, 'milliseconds for the list to arrive and draw' ).toBeLessThanOrEqual( LARGE_CEILING_MS );
} );

test( `In a case of ${ LARGE.papers.toLocaleString( 'en-US' ) } papers, the row the list names to a screen reader stays in the page, in its place, however far the list is scrolled from it`, async ( { page, signedIn, choose } ) => {
	await choose( LARGE.name, LARGE.papers );
	const { tree } = await keysOf( page );
	// As on a page just opened: the keyboard on nothing, where the arrows walk the list.
	await page.evaluate( () => document.activeElement.blur() );
	await page.keyboard.press( 'ArrowDown' );
	await page.keyboard.press( 'ArrowDown' );
	await toTheEnd( page );
	await has( page, LARGE.papers );
	const row = await page.evaluate( () => {
		const list = document.querySelector( '.lexbunker-list' );
		const id = list.getAttribute( 'aria-activedescendant' );
		const named = id && document.getElementById( id );
		return named ? `${ named.ariaLabel.split( ', ' )[ 0 ] }, ${ named.ariaRowIndex } of ${ list.ariaRowCount }` : `${ id || 'no row' }, which is not in the page`;
	} );
	const rowsNow = await page.$$eval( '.lexbunker-row', ( nodes ) => nodes.length );
	const options = ( await tree( '.lexbunker-list' ) ).filter( isOption ).map( ( node ) => node.name );
	expect( row, 'the row the list names, scrolled to the end with paper 2 chosen' ).toBe( `Document 2, 2 of ${ LARGE.papers }` );
	expect( rowsNow, 'rows in the page' ).toBeLessThanOrEqual( MAX_ROW_NODES );
	expect( options, 'options in the accessibility tree' ).toHaveLength( rowsNow );
	expect( options[ 0 ] ).toMatch( /^Document 2, / );
} );
