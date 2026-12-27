/**
 * The question asked before the screen takes away something it cannot bring
 * back: a message out of a case, a correction off a page. One small dialog
 * of the page's own, never the browser's: its heading is the question, the
 * line under it says what goes and what stays, and its two buttons are
 * "Keep it" and the thing asked about, in its own words. A question that
 * takes nothing away names its first button for itself ("Not now").
 *
 * It opens with the keyboard on "Keep it", so Enter pressed twice by a slip
 * removes nothing, and Escape answers as "Keep it" does. When it closes the
 * browser puts the keyboard back on what opened it.
 */
import { el } from './dom.js';
import { voice } from './speak.js';

const title = el( 'h2', { id: 'lexbunker-ask-title' } );
const about = el( 'div', { id: 'lexbunker-ask-about' } );
const keep = el( 'button', { className: 'lexbunker-button', type: 'button', textContent: 'Keep it' } );
const go = el( 'button', { className: 'lexbunker-button is-primary', type: 'button' } );

/** The dialog itself, for the explorer to place. */
export const question = el( 'dialog', { className: 'lexbunker-dialog lexbunker-ask' }, [
	el( 'form', { method: 'dialog' }, [
		title,
		about,
		el( 'div', { className: 'lexbunker-dialog-row' }, [ keep, go ] ),
		voice(),
	] ),
] );
question.setAttribute( 'aria-labelledby', title.id );
question.setAttribute( 'aria-describedby', about.id );

/** What the open question's answer is given to, or null when nothing is asked. */
let answer = null;

/** Gives the answer, once, and puts the dialog away. */
const settle = ( yes ) => {
	const told = answer;
	answer = null;
	if ( question.open ) {
		question.close();
	}
	told?.( yes );
};

keep.addEventListener( 'click', () => settle( false ) );
go.addEventListener( 'click', () => settle( true ) );
// Escape. The answer is given here and not when the dialog's own "close" arrives: a browser may send that late, after the next question has been asked.
question.addEventListener( 'cancel', () => settle( false ) );
// Closed some other way, with nothing chosen.
question.addEventListener( 'close', () => ! question.open && settle( false ) );

/**
 * Asks, and waits for the answer.
 *
 * @param {Object} asked       What to ask.
 * @param {string} asked.title The question, as the dialog's heading.
 * @param {string|string[]} asked.about What goes and what stays: a paragraph, or several.
 * @param {string} asked.go    The words on the button that goes ahead.
 * @param {string} asked.keep  The words on the button that does not; "Keep it" when not given.
 * @return {Promise<boolean>} True when the person chose to go ahead; false for "Keep it" or Escape.
 */
export const ask = ( asked ) => new Promise( ( told ) => {
	// A question still open is answered as "Keep it" before another is asked.
	settle( false );
	title.textContent = asked.title;
	about.replaceChildren( ...[ asked.about ].flat().map( ( text ) => el( 'p', { textContent: text } ) ) );
	go.textContent = asked.go;
	keep.textContent = asked.keep || 'Keep it';
	answer = told;
	question.showModal();
} );
