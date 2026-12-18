/**
 * Saying aloud, to someone using a screen reader, what the screen shows
 * happening: how many pages a search found, how far a reading has got, that
 * something failed. It works as WordPress's own wp.a11y.speak does: two
 * places that are in the page and not on screen, one a screen reader reads
 * when it is next free and one it reads at once.
 *
 * A dialog shuts the rest of the page off from a screen reader while it is
 * open, so each dialog holds a place of its own, and a message goes to the
 * open dialog's.
 */
import { el } from './dom.js';

/** Milliseconds a message stays in the page after it is said, so the page does not fill with them. */
const KEPT_MS = 10000;
/** Milliseconds between two spoken lines of progress of one kind: often enough to know the work goes on, not so often it talks over the reader. */
const PROGRESS_MS = 10000;
/** Where a line of progress stops naming its kind and starts counting: its first number, comma or ellipsis. */
const COUNTING = /[\d,…]/;

/** Every place made, each with its two parts. */
const voices = [];
/** When progress was last spoken, and of what kind. */
let progressAt = 0;
let progressOf = '';

/**
 * Makes a place messages are said from, for the explorer to put in the page
 * and in each dialog.
 *
 * @return {HTMLElement} The place: out of sight, and empty until something is said.
 */
export function voice() {
	const calm = el( 'div', { role: 'status' } );
	const urgent = el( 'div', { role: 'alert' } );
	const place = el( 'div', { className: 'lexbunker-hidden' }, [ calm, urgent ] );
	voices.push( { place, calm, urgent } );
	return place;
}

/**
 * Says a message: when the screen reader is next free, or at once.
 *
 * @param {string}  text   What to say. Nothing is said for an empty one.
 * @param {boolean} urgent True for a failure, which interrupts what is being read.
 */
export function speak( text, urgent = false ) {
	const dialog = document.querySelector( 'dialog[open]' );
	const at = voices.find( ( one ) => ( dialog ? dialog.contains( one.place ) : ! one.place.closest( 'dialog' ) ) ) || voices[ 0 ];
	if ( ! text || ! at ) {
		return;
	}
	const line = el( 'div', { textContent: text } );
	if ( urgent ) {
		at.urgent.replaceChildren( line );
	} else {
		at.calm.append( line );
	}
	setTimeout( () => line.remove(), KEPT_MS );
}

/**
 * Says a line of progress, unless one of its kind was said a moment ago: a
 * reading that counts every page on screen is spoken only every so often.
 * The kind is the line's words before it starts counting, so "Reading the
 * folder…" and "Reading the folder, 3 of 11" are one kind, and the first
 * line of another kind of work is said at once.
 *
 * @param {string} text What the progress line now reads.
 */
export function speakProgress( text ) {
	const kind = text.split( COUNTING )[ 0 ].trim();
	if ( text && ( kind !== progressOf || Date.now() - progressAt >= PROGRESS_MS ) ) {
		progressAt = Date.now();
		progressOf = kind;
		speak( text );
	}
}
