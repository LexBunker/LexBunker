/**
 * The button under the reader that reads the open paper's pages again: the
 * ones nothing has read and the scans that carry only a header as text. The
 * list already says how many pages of a paper nothing has read, so choosing
 * a paper costs the site nothing but its PDF; the press asks which pages
 * want reading, which also finds the header-only scans. Its states, each in
 * words and not in colour alone: "Read 3 pages" when the list knows of
 * pages to read; a quiet "Read again" when it knows of none; reading
 * ("Stop", with "Reading page 2 of 3" beside it); and, after a press that
 * found nothing, "All pages have words" (aria-disabled, not disabled, so it
 * can still be found).
 */
import { el } from './dom.js';
import { api } from './rest.js';
import { pagesToRead, readPaperPages } from './ocr.js';
import { speak, speakProgress } from './speak.js';

const READ_AGAIN = 'Read again';
const NOTHING_TO_READ = 'All pages have words';
const STOP = 'Stop';

const pages = ( n ) => `${ n.toLocaleString() } ${ n === 1 ? 'page' : 'pages' }`;

/**
 * Makes the button and the line it sits in.
 *
 * @param {Function} onPaper Told the paper's row after each page is kept.
 * @return {{node: HTMLElement, show: Function, stop: Function}} The button's place in the line; `show( paperId, unreadPages )` for the open paper, or 0 for none; `stop()` ends a reading.
 */
export function readAgain( onPaper ) {
	const reason = el( 'span', { id: 'lexbunker-read-again-reason' } );
	const button = el( 'button', { className: 'lexbunker-link lexbunker-segment lexbunker-read-again', type: 'button' } );
	button.setAttribute( 'aria-describedby', reason.id );
	const node = el( 'span', { className: 'lexbunker-read-again-line', hidden: true }, [ button, reason ] );
	let paper = 0;
	let unread = 0;
	let nothing = false;
	let asking = false;
	let reading = false;
	let halt = false;

	const draw = () => {
		button.textContent = reading ? STOP : unread && ! nothing ? `Read ${ pages( unread ) }` : READ_AGAIN;
		// Not the disabled attribute: the button stays in the tab order, and says why it does nothing.
		button.setAttribute( 'aria-disabled', nothing && ! reading ? 'true' : 'false' );
		// Quiet when the list knows of nothing to read; it can still be pressed to look for header-only scans.
		button.classList.toggle( 'is-idle', ! reading && ( nothing || ! unread ) );
		if ( ! reading ) {
			reason.textContent = nothing ? NOTHING_TO_READ : '';
		}
		// Said to a screen reader as the button's reason; shown only while it is reading, when it is progress.
		reason.classList.toggle( 'lexbunker-sr-only', ! reading );
	};
	const stop = () => {
		halt = true;
	};
	const onKey = ( event ) => {
		if ( 'Escape' === event.key && reading && ! document.querySelector( 'dialog[open]' ) ) {
			stop();
		}
	};
	const run = async ( id, todo ) => {
		reading = true;
		halt = false;
		document.addEventListener( 'keydown', onKey );
		draw();
		let done = 0;
		const progress = ( at ) => {
			if ( at ) {
				reason.textContent = `Reading page ${ at.at.toLocaleString() } of ${ at.of.toLocaleString() }`;
				speakProgress( reason.textContent );
			}
		};
		try {
			await readPaperPages( id, todo, () => halt, progress, ( row ) => {
				done++;
				onPaper( row );
			} );
		} catch ( error ) {
			// What could not be read is read again by the next press.
		}
		document.removeEventListener( 'keydown', onKey );
		reading = false;
		// Another paper opened meanwhile has a count of its own, which this reading says nothing of.
		if ( paper === id ) {
			unread = halt ? Math.max( 0, unread - done ) : 0;
		}
		speak( halt ? `Stopped after ${ pages( done ) }` : `Read ${ pages( done ) }` );
		draw();
	};
	// Asks which pages want reading, and reads them, or says there are none.
	const press = async () => {
		const id = paper;
		asking = true;
		let todo = [];
		try {
			todo = await pagesToRead( id );
		} catch ( error ) {
			// Not asked is not the same as nothing to read: the button stays as it was, to be pressed again.
			asking = false;
			if ( paper === id ) {
				speak( error.message, true );
			}
			return;
		}
		asking = false;
		if ( paper !== id ) {
			return;
		}
		if ( todo.length ) {
			run( id, todo );
			return;
		}
		nothing = true;
		unread = 0;
		draw();
		speak( NOTHING_TO_READ );
	};
	const show = ( id, count = 0 ) => {
		nothing = nothing && id === paper;
		paper = id;
		unread = count;
		node.hidden = ! ( id && api.canWrite && api.ocr );
		if ( ! reading ) {
			draw();
		}
	};
	button.addEventListener( 'click', () => {
		if ( reading ) {
			stop();
		} else if ( ! asking ) {
			press();
		}
	} );
	return { node, show, stop };
}
