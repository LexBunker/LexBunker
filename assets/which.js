/**
 * "Which case is this?": the step of the folder chooser that asks which case
 * to add when the folder holds the papers of more than one, as a Downloads
 * folder does, or of one among many other PDFs. The import route answers
 * such a folder with `choose` and makes no case (POST /import); each index
 * number it found is a choice, with its caption and the papers that carry
 * it, and the whole folder as one case is the last.
 *
 * The choices are a list walked as the chooser's folders are: one stop for
 * Tab, then the arrow keys, Home, End and a letter; Enter or Space chooses.
 * The whole folder is a choice only where it can be made the case: not while a
 * case limited to an index number already keeps the folder (`whole` is false).
 * The chooser places the list, and the explorer sets its heading and the line
 * under it from whichAbout(), so the dialog's description is the question.
 */
import { el } from './dom.js';
import { moved } from './rove.js';

const plural = ( n, one, many ) => `${ n.toLocaleString() } ${ n === 1 ? one : many }`;

/** The heading over the question. */
export const WHICH_TITLE = 'Which case is this?';

/** The last part of a path: the folder as the chooser names it. */
const nameOf = ( path ) => path.split( '/' ).filter( Boolean ).pop() || 'Computer';

/**
 * What the question says over the choices: what the folder holds, and what
 * choosing does.
 *
 * @param {Object} choose What the import route answered: `folder`, `cases` (each with `number`, `caption` and `papers`), `others`, `cut`, `entries` and `whole`.
 * @return {string} The sentences.
 */
export const whichAbout = ( choose ) => {
	const { cases } = choose;
	const name = `“${ nameOf( choose.folder ) }”`;
	const others = plural( choose.others, 'other PDF', 'other PDFs' );
	return [
		cases.length > 1
			? `${ name } holds the papers of ${ cases.length } cases${ choose.others ? `, and ${ others }` : '' }.`
			: `${ name } holds the papers of one case, ${ cases[ 0 ].caption || cases[ 0 ].number }, beside ${ others }.`,
		choose.cut ? `It holds more files than the ${ choose.entries.toLocaleString() } LexBunker looks at, so some PDFs may not be counted.` : '',
		cases.length > 1 || false === choose.whole ? 'Choose the case to add.' : 'Add that case alone, or every PDF in the folder as one case.',
		// Of the case choices only: the whole folder, a choice of its own, reads every PDF in it.
		'A case chosen by its index number is read from the PDFs whose NYSCEF names carry it, with its Document List; every other PDF is passed over.',
	].filter( Boolean ).join( ' ' );
};

/** What is said of how far a case chosen by its number is looked for, under the choices. */
const bound = ( choose ) => `A case chosen by its index number is looked for in this folder and the folders directly inside it, among no more than ${ choose.entries.toLocaleString() } files.`;

/** One choice: a button in an item of the list, the caption over what tells the case apart. */
const choice = ( caption, detail, onclick ) =>
	el( 'div', { role: 'listitem' }, [ el( 'button', { type: 'button', className: 'lexbunker-folder is-case', onclick }, [ el( 'span', { textContent: caption } ), el( 'small', { textContent: detail } ) ] ) ] );

/**
 * The list of choices, for the chooser to place.
 *
 * @param {Function} pick Called with what was chosen: `{ number }` for a case, `{ whole: true }` for the whole folder.
 * @return {{ node: HTMLElement, show: Function, hide: Function, focus: Function, busy: Function }} The node; the way to fill it from what the route answered; to empty and hide it; to put the keyboard on its first choice; and to hold its choices still while one is being added.
 */
export const whichCase = ( pick ) => {
	const list = el( 'div', { className: 'lexbunker-folders lexbunker-which-list', role: 'list', ariaLabel: 'Cases in this folder' } );
	const note = el( 'p', { className: 'lexbunker-which-note' } );
	const node = el( 'div', { className: 'lexbunker-which', hidden: true }, [ list, note ] );
	const options = () => [ ...list.querySelectorAll( '.lexbunker-folder' ) ];
	// The choice the keyboard is on is the one Tab comes back to.
	const focusOption = ( option ) => {
		options().forEach( ( other ) => ( other.tabIndex = other === option ? 0 : -1 ) );
		option.focus();
	};
	list.addEventListener( 'keydown', ( event ) => {
		const to = event.metaKey || event.ctrlKey || event.altKey ? null : moved( options(), document.activeElement, event.key, false );
		if ( to ) {
			event.preventDefault();
			focusOption( to );
		}
	} );
	return {
		node,
		show( choose ) {
			list.replaceChildren(
				...choose.cases.map( ( one ) => choice( one.caption || `Index number ${ one.number }`, `${ one.number }, ${ plural( one.papers, 'paper', 'papers' ) }`, () => pick( { number: one.number } ) ) ),
				...( false === choose.whole ? [] : [ choice( 'The whole folder', 'Every PDF in it and in every folder inside it, however deep, as one case', () => pick( { whole: true } ) ) ] )
			);
			options().forEach( ( option, at ) => ( option.tabIndex = at ? -1 : 0 ) );
			list.scrollTop = 0;
			note.textContent = bound( choose );
			node.hidden = false;
		},
		hide() {
			node.hidden = true;
			list.replaceChildren();
		},
		focus() {
			const [ first ] = options();
			if ( first ) {
				focusOption( first );
			}
		},
		// Held still, not disabled: the keyboard stays on the choice that was made while it is added.
		busy( on ) {
			options().forEach( ( option ) => ( on ? option.setAttribute( 'aria-disabled', 'true' ) : option.removeAttribute( 'aria-disabled' ) ) );
		},
	};
};
