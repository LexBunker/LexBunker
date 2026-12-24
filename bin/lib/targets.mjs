/**
 * The size of what a pointer presses (WCAG 2.5.5, Target Size, level AAA).
 *
 * `smallTargets` runs in the page: it measures every control a pointer can
 * press in the state the screen is in, and answers with how many it measured
 * and which are smaller than the least a target may be, each way. It is
 * given to a browser whole, so it uses nothing outside itself.
 */

/** The least a separate control measures, each way, in CSS pixels (--lexbunker-target in assets/explorer.css). */
export const TARGET_PX = 44;

/** The two windows the targets are measured in: an ordinary laptop's and a phone's. */
export const TARGET_WINDOWS = [
	{ width: 1288, height: 900 },
	{ width: 390, height: 844 },
];

/**
 * Measures the controls on the page as it stands.
 *
 * Two of the criterion's exceptions are applied, and no other. Inline: a
 * link or button that is a word among a sentence's other words, whose size
 * the line sets. Equivalent: a checkbox or radio button inside its label is
 * pressed by pressing the label, so the label is what is measured.
 *
 * Not measured: a heading or a box that only a script gives the keyboard
 * (tabindex -1, and no role a pointer presses), what is hidden, what is cut to a pixel for a screen reader
 * alone, and what lies behind an open dialog, which no pointer can reach.
 *
 * @param {number} least The least width and height, in CSS pixels.
 * @return {{measured: number, small: string[]}} How many controls were measured, and each one under the least as "tag.class "name" width×height".
 */
export const smallTargets = ( least ) => {
	const PRESSED = 'a[href], button, input:not([type="hidden"]), select, textarea, summary, [tabindex]:not([tabindex="-1"]), [role="row"], [role="button"], [role="menuitem"], [role="menuitemradio"], [role="option"], [role="checkbox"], [role="radio"]';
	/** A box this small or smaller, either way, is cut away from sight and is no pointer's target. */
	const CUT_AWAY_PX = 1;
	// The dialog on top, when one is open over the page: the one that holds whatever lies at its own middle.
	const top = [ ...document.querySelectorAll( 'dialog:modal' ) ].find( ( dialog ) => {
		const box = dialog.getBoundingClientRect();
		return dialog.contains( document.elementFromPoint( box.x + box.width / 2, box.y + box.height / 2 ) );
	} );
	/** Whether the control is a word among the other words of a sentence. */
	const inline = ( node ) => getComputedStyle( node ).display.startsWith( 'inline' ) && [ ...node.parentElement.childNodes ].some( ( child ) => child.nodeType === Node.TEXT_NODE && child.textContent.trim() );
	const small = [];
	let measured = 0;
	for ( const node of ( top || document ).querySelectorAll( PRESSED ) ) {
		if ( node.closest( '#wpadminbar' ) || ! node.getClientRects().length || getComputedStyle( node ).visibility !== 'visible' ) {
			continue;
		}
		const boxed = node.matches( 'input[type="checkbox"], input[type="radio"]' ) ? node.closest( 'label' ) || node : node;
		const { width, height } = boxed.getBoundingClientRect();
		if ( Math.min( width, height ) <= CUT_AWAY_PX || inline( node ) ) {
			continue;
		}
		measured++;
		// A box may measure a hair under a whole pixel where the browser places it on a half.
		if ( Math.round( width ) < least || Math.round( height ) < least ) {
			const name = ( node.getAttribute( 'aria-label' ) || boxed.textContent || node.getAttribute( 'placeholder' ) || '' ).replace( /\s+/g, ' ' ).trim().slice( 0, 40 );
			small.push( `${ node.tagName.toLowerCase() }${ node.classList.length ? '.' + [ ...node.classList ].join( '.' ) : '' } "${ name }" ${ Math.round( width ) }×${ Math.round( height ) }` );
		}
	}
	return { measured, small: [ ...new Set( small ) ] };
};
