/**
 * Mail that arrives while the screen stays open: the page asks the site
 * again when the site's interval has run out and the page is in view, adds
 * what came, flags it new on its row and counts it on the Mail button, and
 * opening a message lets go of its flag.
 *
 *   npm run screen -- new-mail
 *
 * A test's body answers true, or a sentence saying what it found in place of
 * what was wanted, which is what a failure prints.
 */
import { test, expect, STEP_MS } from './site.mjs';

/** Milliseconds a fake clock is moved on to pass the site's interval of ten minutes, and a little more. */
const INTERVAL_PASSED_MS = 11 * 60 * 1000;
/** How long the page is watched after the time has passed, for something it should not do. */
const QUIET_MS = 1000;

// The messages the test lets arrive are taken out of the made-up Mail store again: the later tests on this worker's site share the store, and one of them counts sam@poe-law.example's messages.
test.afterEach( async ( { page } ) => {
	const answers = await page.evaluate( async () => {
		const base = window.lexbunker.rest.replace( /lexbunker\/v1/, 'lexbunker-screen/v1' );
		const statuses = [];
		for ( const n of [ 1, 2 ] ) {
			statuses.push( ( await fetch( `${ base }/arrive`, { method: 'DELETE', headers: { 'X-WP-Nonce': window.lexbunker.nonce, 'Content-Type': 'application/json' }, body: JSON.stringify( { n } ) } ) ).status );
		}
		return statuses;
	} );
	expect( answers ).toEqual( [ 200, 200 ] );
} );

test( 'Mail that arrives while the page is open is added on the next turn without a reload, is flagged new, counted on the Mail button and let go when opened; a page out of view asks for nothing until it is shown again', async ( { page, roe, site, quiet } ) => {
	const said = await ( async () => {
		const button = () => page.$eval( '.lexbunker-mail-open', ( node ) => `${ node.getAttribute( 'aria-label' ) || '' }|${ node.textContent }` );
		const newRows = () => page.$$eval( '.lexbunker-row.is-mail', ( nodes ) => nodes.filter( ( node ) => node.querySelector( '.lexbunker-new' ) ).map( ( node ) => node.querySelector( '.lexbunker-title-text' ).textContent.trim() ) );
		const arrive = ( n ) => page.evaluate( async ( [ number, id ] ) => {
			const base = window.lexbunker.rest.replace( /lexbunker\/v1/, 'lexbunker-screen/v1' );
			const answer = await fetch( `${ base }/arrive`, { method: 'POST', headers: { 'X-WP-Nonce': window.lexbunker.nonce, 'Content-Type': 'application/json' }, body: JSON.stringify( { n: number, case: id } ) } );
			return answer.status;
		}, [ n, roe.id ] );
		const asks = () => page.evaluate( () => window.autoAsks );

		// An address is kept; the case chosen again is updated by the page itself, and what it adds by itself is new.
		await page.click( '.lexbunker-mail-open' );
		await page.waitForSelector( '.lexbunker-mail[open]' );
		await page.keyboard.type( 'sam@poe-law.example' );
		await page.keyboard.press( 'Enter' );
		await page.waitForFunction( () => /^6 messages/.test( document.querySelector( '.lexbunker-mail .lexbunker-mail-note' ).textContent ), undefined, { timeout: STEP_MS } );
		await page.keyboard.press( 'Escape' );
		// Time on this page is the test's from here on: the site's own clock is not moved, only what the page waits for.
		await page.clock.install();
		await page.addInitScript( () => {
			window.autoAsks = 0;
			const ask = window.fetch;
			window.fetch = ( url, ...rest ) => {
				/\/mail\/auto/.test( decodeURIComponent( String( url ) ) ) && ++window.autoAsks;
				return ask( url, ...rest );
			};
		} );
		await roe.visit();
		await roe.pick();
		await page.waitForFunction( () => /^Mail: 5 added$/.test( document.querySelector( '.lexbunker-mailed' )?.textContent || '' ), undefined, { timeout: STEP_MS } );
		await page.waitForFunction( () => /^Mail, 5 new messages\|/.test( `${ document.querySelector( '.lexbunker-mail-open' ).ariaLabel }|` ), undefined, { timeout: STEP_MS } );
		if ( ( await newRows() ).length !== 5 ) {
			return `After the first update by itself, ${ ( await newRows() ).length } rows are flagged new, not 5.`;
		}

		// "Mark new mail as read" lets them all go.
		await page.click( '.lexbunker-more' );
		await page.click( '[role="menuitem"]:has-text("Mark new mail as read")' );
		if ( ( await button() ) !== '|Mail' || ( await newRows() ).length ) {
			return `After "Mark new mail as read": button ${ await button() }, ${ ( await newRows() ).length } rows still new.`;
		}

		// A message arrives and the interval passes: the page asks, and the message is there and new.
		await quiet();
		expect( await arrive( 1 ) ).toBe( 200 );
		await page.clock.fastForward( INTERVAL_PASSED_MS );
		await page.waitForFunction( () => document.querySelector( '.lexbunker-mail-open' ).ariaLabel === 'Mail, 1 new message', undefined, { timeout: STEP_MS } );
		const first = await newRows();
		if ( first.length !== 1 || ! /Arrived while open 1/.test( first[ 0 ] ) ) {
			return `The message that arrived is flagged new as: ${ first.join( ' | ' ) || 'nothing' }.`;
		}
		const said1 = await page.$eval( '.lexbunker-mail-open .lexbunker-new-count', ( node ) => node.textContent );
		if ( said1 !== '1' ) {
			return `The badge reads "${ said1 }", not 1.`;
		}

		// Out of view the page asks for nothing, however long it waits.
		await quiet();
		expect( await arrive( 2 ) ).toBe( 200 );
		const before = await asks();
		await page.evaluate( () => {
			Object.defineProperty( document, 'hidden', { configurable: true, get: () => true } );
			document.dispatchEvent( new Event( 'visibilitychange' ) );
		} );
		await page.clock.fastForward( INTERVAL_PASSED_MS );
		await page.clock.runFor( QUIET_MS );
		if ( ( await asks() ) !== before || ( await button() ).startsWith( 'Mail, 2' ) ) {
			return `While the page was hidden it asked ${ ( await asks() ) - before } times and the button was ${ await button() }.`;
		}
		// Shown again, it asks at once and finds the message.
		await page.evaluate( () => {
			delete document.hidden;
			document.dispatchEvent( new Event( 'visibilitychange' ) );
		} );
		await page.waitForFunction( () => document.querySelector( '.lexbunker-mail-open' ).ariaLabel === 'Mail, 2 new messages', undefined, { timeout: STEP_MS } );

		// Opening a message lets go of its flag, and of one of the count.
		await page.click( '.lexbunker-row.is-mail:has(.lexbunker-new)' );
		await page.waitForFunction( () => document.querySelector( '.lexbunker-mail-open' ).ariaLabel === 'Mail, 1 new message', undefined, { timeout: STEP_MS } );
		if ( ( await newRows() ).length !== 1 ) {
			return `After one was opened ${ ( await newRows() ).length } rows are flagged new, not 1.`;
		}
		return true;
	} )();
	expect( said ).toBe( true );
} );
