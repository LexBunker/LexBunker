/**
 * The words pane: one page's words in a plain box, to correct what OCR
 * misread. The explorer puts it where the list is, so the page stays beside
 * it. Nothing is saved by hand: the words are kept when typing pauses, and
 * at once when the reader leaves the box, turns the page or is done. Only
 * a paper's scanned pages are shown (includes/words.php).
 * "Saved" and a save that failed are said aloud too (speak.js).
 */
import { call } from './rest.js';
import { el } from './dom.js';
import { speak } from './speak.js';
import { ask } from './ask.js';
import { textControl } from './text-control.js';
import { tipText } from './tip.js';
import { means } from './terms.js';

/** Milliseconds typing must pause before the words are saved. */
const SAVE_PAUSE = 600;
/** The source of a page a person has corrected. */
const EDITED = 'edited';

const heading = el( 'h2', { className: 'lexbunker-words-title' } );
const paperName = el( 'span', { className: 'lexbunker-words-paper' } );
const previous = el( 'button', { className: 'lexbunker-step', type: 'button', textContent: '‹', ariaLabel: 'Previous page' } );
const next = el( 'button', { className: 'lexbunker-step', type: 'button', textContent: '›', ariaLabel: 'Next page' } );
const steps = el( 'span', { className: 'lexbunker-steps' }, [ previous, next ] );
const box = el( 'textarea', { className: 'lexbunker-words-box', ariaLabel: 'The words on this page' } );
// Always there, so "Saved" comes and goes without moving the buttons beside it.
const saved = el( 'span', { className: 'lexbunker-saved' } );
const putBack = el( 'button', { className: 'lexbunker-link', type: 'button', textContent: 'Put back what OCR read', hidden: true } );
// The one control in the pane that names OCR says what it is, to the pointer and the keyboard, in Help's words.
tipText( putBack, means( 'OCR' ) );
// A correction the page's file was read again without: OCR now reads the page otherwise, and the person's words can be put back over it.
const restore = el( 'button', { className: 'lexbunker-link', type: 'button', textContent: 'Put back my earlier correction', hidden: true } );
tipText( restore, 'You corrected this page before its PDF changed. OCR now reads it differently, so your correction was set aside. This puts it back, and “Put back what OCR read” takes it away again.' );
const done = el( 'button', { className: 'lexbunker-link', type: 'button', textContent: 'Done' } );

/** The pane itself, for the explorer to place. */
export const words = el( 'section', { className: 'lexbunker-words', ariaLabel: 'Words', hidden: true } );
const reading = textControl( words );
words.append(
	el( 'div', { className: 'lexbunker-words-head' }, [ heading, paperName, reading.button, steps ] ),
	reading.panel,
	box,
	el( 'div', { className: 'lexbunker-status' }, [ saved, el( 'span', { className: 'lexbunker-status-side' }, [ restore, putBack, done ] ) ] )
);

/** What the line under the box says once a page is as OCR read it again. */
const PUT_BACK = 'Put back as OCR read it';
/** What the line under the box says of a page whose correction was set aside, while it can be put back. */
const SET_ASIDE = 'Your earlier correction is set aside.';

/** Shows the page's two ways back: to what OCR read, under a correction; to the correction set aside, over what OCR now reads. */
const showWaysBack = ( page ) => {
	putBack.hidden = page.source !== EDITED;
	restore.hidden = ! page.aside || page.source === EDITED;
};

/** The paper being corrected, its pages and which one is in the box; null while the pane is closed. */
let open = null;
let pause;
/** Saves go one after another, so an older one never lands on a newer. */
let line = Promise.resolve( true );

/** Whether the words pane is open on a paper. */
export const wordsOpen = () => open !== null;

/** Writes the line under the box. */
const note = ( text, failed = false ) => {
	saved.textContent = text;
	saved.classList.toggle( 'is-failed', failed );
};

/** Writes the line under the box and says it aloud, a failure at once. */
const say = ( text, failed = false ) => {
	note( text, failed );
	speak( text, failed );
};

const shown = ( session, page ) => session === open && session.pages[ session.at ] === page;

/** Puts the current page in the box and sends the reader's PDF to it. */
const show = () => {
	const { paper, pages, at } = open;
	const page = pages[ at ];
	heading.textContent = `Words on page ${ page.page } of ${ paper.pages }`;
	paperName.textContent = paper.cite || paper.title;
	steps.hidden = pages.length < 2;
	previous.disabled = at === 0;
	next.disabled = at === pages.length - 1;
	box.value = page.body;
	box.setSelectionRange( 0, 0 );
	box.scrollTop = 0;
	page.typed = page.body;
	showWaysBack( page );
	note( restore.hidden ? '' : SET_ASIDE );
	open.onPage( page.page );
};

/**
 * Keeps what is in the box, when it is not what was last kept.
 *
 * @return {Promise<boolean>} False when the site did not keep it.
 */
const save = () => {
	clearTimeout( pause );
	const session = open;
	const page = session?.pages[ session.at ];
	const typed = box.value;
	if ( ! page || typed === page.typed ) {
		return Promise.resolve( true );
	}
	// The same words are already on their way.
	if ( typed === page.sending ) {
		return line;
	}
	page.sending = typed;
	note( 'Saving…' );
	line = line.then( async () => {
		try {
			const answer = await call( `/papers/${ session.paper.id }/words/${ page.page }`, { method: 'POST', body: JSON.stringify( { words: typed } ) } );
			Object.assign( page, answer.page, { typed } );
			session.onChange( answer.paper );
			if ( shown( session, page ) ) {
				showWaysBack( page );
				if ( box.value === typed ) {
					say( 'Saved' );
				}
			}
			return true;
		} catch ( error ) {
			if ( shown( session, page ) ) {
				say( 'Not saved. Your words are still here: press Done to try again.', true );
			}
			return false;
		} finally {
			if ( page.sending === typed ) {
				page.sending = null;
			}
		}
	} );
	return line;
};

/** Whether a page is being turned to. */
let turning = false;

/** Another of the paper's pages, once this one is kept. */
const turn = async ( by ) => {
	// One turn at a time: a second press while the page is being kept would turn again when it is, past a page or past the last.
	if ( turning ) {
		return;
	}
	const session = open;
	turning = true;
	try {
		const to = open.at + by;
		if ( ( await save() ) && session === open && to >= 0 && to < open.pages.length ) {
			open.at = to;
			show();
			// The keyboard stays in the box, so the page it now holds is said.
			speak( heading.textContent );
			box.focus( { preventScroll: true } );
		}
	} finally {
		turning = false;
	}
};

/**
 * Opens the pane on a paper.
 *
 * @param {Object}   paper       The paper's row in the list: `id`, `cite`, `title`, `pages`.
 * @param {Array}    pages       Its pages that can be corrected: `page`, `source`, `body`.
 * @param {number}   startPage   The page to begin on, when it is one of them; the first otherwise.
 * @param {Object}   on          What the explorer is told.
 * @param {Function} on.onPage   The page number now in the box.
 * @param {Function} on.onChange The paper's row as the record now has it, after a save or a put-back.
 * @param {Function} on.onClose  The pane has closed; told whether the keyboard was in it, and so has nowhere to be now.
 */
export function openWords( paper, pages, startPage, on ) {
	// A correction set aside is what most wants a look: the pane opens on its page, unless the reader is on one.
	const begin = pages.some( ( page ) => page.page === startPage && page.aside ) ? startPage : pages.find( ( page ) => page.aside )?.page ?? startPage;
	open = { paper, pages: pages.map( ( page ) => ( { ...page } ) ), at: Math.max( 0, pages.findIndex( ( page ) => page.page === begin ) ), ...on };
	words.hidden = false;
	show();
	box.focus( { preventScroll: true } );
}

/** Closes the pane now. What is in the box is sent to be kept on the way out. */
export function closeWords() {
	if ( ! open ) {
		return;
	}
	save();
	const { onClose } = open;
	const within = words.contains( document.activeElement );
	open = null;
	words.hidden = true;
	onClose( within );
}

/** Closes the pane as the reader asks to: once the words are kept. A save that failed leaves it open, saying so. */
export async function finishWords() {
	const session = open;
	if ( session && ( await save() ) && session === open ) {
		closeWords();
	}
}

box.addEventListener( 'input', () => {
	note( '' );
	clearTimeout( pause );
	pause = setTimeout( save, SAVE_PAUSE );
} );
box.addEventListener( 'blur', save );
previous.addEventListener( 'click', () => turn( -1 ) );
next.addEventListener( 'click', () => turn( 1 ) );
done.addEventListener( 'click', finishWords );

putBack.addEventListener( 'click', async () => {
	const session = open;
	const page = session.pages[ session.at ];
	// The correction is the person's own typing, and nothing else holds it: the question comes first.
	if ( ! await ask( { title: 'Put back what OCR read on this page?', about: `The words you typed for page ${ page.page } will be lost and cannot be brought back. The page goes back to the words OCR read.`, go: 'Put it back' } ) || ! shown( session, page ) ) {
		return;
	}
	try {
		// After any save still on its way, so the page ends as OCR read it.
		await save();
		const answer = await call( `/papers/${ session.paper.id }/words/${ page.page }/put-back`, { method: 'POST' } );
		Object.assign( page, answer.page, { typed: answer.page.body } );
		session.onChange( answer.paper );
		if ( shown( session, page ) ) {
			box.value = page.body;
			showWaysBack( page );
			say( PUT_BACK );
			box.focus( { preventScroll: true } );
		}
	} catch ( error ) {
		if ( shown( session, page ) ) {
			say( 'Not put back, and nothing was changed. Press “Put back what OCR read” to try again.', true );
		}
	}
} );

restore.addEventListener( 'click', async () => {
	const session = open;
	const page = session.pages[ session.at ];
	// Nothing is lost: what OCR now reads is kept under the correction, and "Put back what OCR read" brings it back.
	try {
		// After any save still on its way: words typed meanwhile are a correction of the person's own, and the site then keeps the earlier one aside.
		await save();
		if ( page.source === EDITED ) {
			showWaysBack( page );
			return;
		}
		const answer = await call( `/papers/${ session.paper.id }/words/${ page.page }/restore`, { method: 'POST' } );
		Object.assign( page, answer.page );
		page.typed = page.body;
		session.onChange( answer.paper );
		if ( shown( session, page ) ) {
			box.value = page.body;
			showWaysBack( page );
			say( 'Your earlier correction is back.' );
			box.focus( { preventScroll: true } );
		}
	} catch ( error ) {
		if ( shown( session, page ) ) {
			say( error.message, true );
		}
	}
} );
