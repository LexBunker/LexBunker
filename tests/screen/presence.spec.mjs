/**
 * The page in place of the papers while the Presence API, which LexBunker
 * requires, is not ready (includes/presence.php): it says why and gives the
 * one screen that puts it right, and is held to the explorer's own rules for
 * size, targets and reflow.
 */
import { test, expect, STEP_MS, PRESENCE_OFF } from './site.mjs';

/** The narrowest window the screen must reflow into without scrolling sideways (WCAG 1.4.10). */
const NARROW = { width: 320, height: 568 };
/** The smallest a control may be across (WCAG 2.5.5). */
const TARGET = 44;

test( 'While the Presence API records nothing, the front page says so and links to Settings, General as one 44-pixel button, with nothing cut off or scrolling sideways at 320 pixels wide', async ( { page, site, signedIn } ) => {
	const answer = await page.goto( `${ site.url }/?${ PRESENCE_OFF }`, { waitUntil: 'domcontentloaded' } );
	await page.waitForSelector( '.lexbunker-not-ready h1', { timeout: STEP_MS } );
	expect( answer.status(), 'the status of the page' ).toBe( 503 );
	await page.setViewportSize( NARROW );
	const seen = await page.evaluate( () => {
		const main = document.querySelector( 'main.lexbunker-not-ready' );
		const link = main.querySelector( 'a.lexbunker-button' );
		const box = link.getBoundingClientRect();
		return {
			title: document.title,
			heading: main.querySelector( 'h1' ).textContent,
			words: main.innerText,
			mains: document.querySelectorAll( 'main' ).length,
			href: link.getAttribute( 'href' ),
			label: link.textContent,
			tall: box.height,
			wide: box.width,
			inside: box.left >= 0 && box.right <= window.innerWidth,
			sideways: document.documentElement.scrollWidth > window.innerWidth,
		};
	} );
	expect( seen.title ).toBe( 'LexBunker needs the Presence API plugin' );
	expect( seen.heading ).toBe( 'LexBunker needs the Presence API plugin' );
	expect( seen.words ).toMatch( /Record who is working where in the admin/ );
	expect( seen.mains, 'main landmarks' ).toBe( 1 );
	expect( seen.href ).toMatch( /\/wp-admin\/options-general\.php$/ );
	expect( seen.label ).toBe( 'Open Settings, General' );
	expect( seen.tall, 'the link\'s height' ).toBeGreaterThanOrEqual( TARGET );
	expect( seen.wide, 'the link\'s width' ).toBeGreaterThanOrEqual( TARGET );
	expect( seen.inside, 'the link is inside the window' ).toBe( true );
	expect( seen.sideways, 'the page scrolls sideways' ).toBe( false );
} );
