/**
 * The tip a word or a button carries for the pointer and the keyboard, in
 * place of the browser's title tooltip, which cannot be put away, cannot be
 * moved onto and goes by itself (WCAG 1.4.13). This one is put away with
 * Escape, can be moved onto without it going, and stays until the pointer
 * or the keyboard leaves it or it is put away.
 */
import { el } from './dom.js';

/** How long the pointer rests on a thing before its tip shows, so passing over a list shows none. */
const TIP_DELAY = 400;
/** How long a tip waits after the pointer leaves its thing, so the pointer can cross to the tip by a path that is not straight. */
const TIP_GRACE = 300;
/** The least room the tip keeps from the window's edge, named by the stylesheet. */
const EDGE = '--lexbunker-tip-edge';
const ATTRIBUTE = 'data-tip';
/** Marks a tip that is only worth showing while its thing is cut short. */
const CUT = 'data-tip-cut';

const popup = el( 'div', { className: 'lexbunker-tip-popup', id: 'lexbunker-tip-popup', role: 'tooltip' } );
popup.popover = 'manual';
let anchor = null;
let timer = 0;
let grace = 0;

const of = ( node ) => ( node instanceof Element ? node.closest( `[${ ATTRIBUTE }]` ) : null );

/** Whether a thing's tip has anything to add: always, unless it only gives what a cut-short thing holds whole and the thing is not cut. */
const worth = ( node ) => ! node.hasAttribute( CUT ) || node.scrollWidth > node.clientWidth || node.scrollHeight > node.clientHeight;

/** Puts the tip away, and drops any tip still to show unless that is the next one's. */
const hide = ( next = false ) => {
	if ( ! next ) {
		clearTimeout( timer );
	}
	clearTimeout( grace );
	if ( anchor ) {
		anchor.removeAttribute( 'aria-describedby' );
		anchor = null;
	}
	if ( popup.matches( ':popover-open' ) ) {
		popup.hidePopover();
	}
};

/** Puts away the tip that shows, and the one about to: for whatever opens a dialog over the thing the pointer is on, whose tip would otherwise come up over the dialog. */
export const putAwayTip = () => hide();

/** Shows a thing's tip against it: under it, or over it when there is no room under, and never past the window's edge. */
const show = ( target, root ) => {
	hide();
	anchor = target;
	popup.textContent = target.getAttribute( ATTRIBUTE );
	target.setAttribute( 'aria-describedby', popup.id );
	// Inside the dialog when there is one: a modal dialog leaves everything outside it unreachable, a tip included.
	( target.closest( 'dialog' ) || root ).append( popup );
	popup.showPopover();
	const edge = parseFloat( getComputedStyle( popup ).getPropertyValue( EDGE ) ) || 0;
	const at = target.getBoundingClientRect();
	const room = popup.getBoundingClientRect();
	const below = at.bottom + room.height + edge <= window.innerHeight;
	popup.style.top = `${ below ? at.bottom : Math.max( edge, at.top - room.height ) }px`;
	popup.style.left = `${ Math.max( edge, Math.min( at.left, window.innerWidth - room.width - edge ) ) }px`;
};

/**
 * Gives a thing a tip, or takes it away with empty text.
 *
 * @param {HTMLElement} node The thing the tip belongs to.
 * @param {string}      text What the tip says.
 * @param {boolean}     cut  Whether it shows only while the thing is cut short, as a title is that does not fit its room.
 */
export function tipText( node, text, cut = false ) {
	node.toggleAttribute( CUT, cut );
	if ( text ) {
		node.setAttribute( ATTRIBUTE, text );
	} else {
		node.removeAttribute( ATTRIBUTE );
	}
}

/**
 * Makes the tips work inside a screen.
 *
 * @param {HTMLElement} root The screen: the tip is made in it, so it has the screen's tokens.
 */
export function watchTips( root ) {
	root.append( popup );
	document.addEventListener( 'pointerover', ( event ) => {
		const target = of( event.target );
		if ( popup.contains( event.target ) || ( target && target === anchor ) ) {
			clearTimeout( timer );
			clearTimeout( grace );
			return;
		}
		// A tip showing waits a moment before it goes, and one still to show is dropped.
		clearTimeout( timer );
		if ( anchor ) {
			clearTimeout( grace );
			grace = setTimeout( () => hide( true ), TIP_GRACE );
		}
		if ( target && worth( target ) ) {
			timer = setTimeout( () => show( target, root ), TIP_DELAY );
		}
	} );
	// The tip lies over the row beneath its thing, so a click that lands on it was meant for what is under it: the tip goes and the click goes through.
	// Pressing on it moves no focus, so it is still there to take the click.
	popup.addEventListener( 'pointerdown', ( event ) => event.preventDefault() );
	popup.addEventListener( 'click', ( event ) => {
		hide();
		document.elementFromPoint( event.clientX, event.clientY )?.dispatchEvent( new MouseEvent( 'click', { bubbles: true, clientX: event.clientX, clientY: event.clientY } ) );
	} );
	document.addEventListener( 'pointerout', ( event ) => ! event.relatedTarget && hide() );
	document.addEventListener( 'focusin', ( event ) => {
		const target = of( event.target );
		hide();
		if ( target && worth( target ) ) {
			show( target, root );
		}
	} );
	document.addEventListener( 'focusout', () => hide() );
	// A scrolled list moves what the tip is against.
	document.addEventListener( 'scroll', () => hide(), { capture: true, passive: true } );
	// Escape puts the tip away and nothing else: it is heard before a dialog or the words pane can take it.
	document.addEventListener(
		'keydown',
		( event ) => {
			if ( event.key === 'Escape' && anchor ) {
				event.preventDefault();
				event.stopImmediatePropagation();
				hide();
			}
		},
		true
	);
}
