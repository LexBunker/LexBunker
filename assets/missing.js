/**
 * "Not here yet": the papers NYSCEF's Document List names that the case's
 * folder does not hold. A quiet link in the list's foot says how many (and
 * is not there when there are none); it opens a dialog that lists each
 * with its document number, its type, the day NYSCEF received it, and its
 * motion and status where the list gives them, and says what to do: sign in
 * to NYSCEF, download each paper as a PDF into the case's folder, and read
 * the folder again.
 *
 * LexBunker never contacts NYSCEF, so what is missing is only what the list
 * the person saved from NYSCEF says is: a case with no Document List in its
 * folder has no link. The answer comes from GET /missing; the explorer asks
 * for it when a case is shown and when a reading of its folder ends. The
 * foot belongs to the case it was filled for: it is emptied when another
 * case is opened (open()), and an answer that could not be had changes
 * nothing, so it never says that every paper is here when that is not known.
 */
import { api } from './rest.js';
import { el } from './dom.js';
import { voice, speak } from './speak.js';
import { tipText, putAwayTip } from './tip.js';

const plural = ( n, one, many ) => `${ n.toLocaleString() } ${ n === 1 ? one : many }`;

/** What is said when the count of papers not here falls to none. */
const ALL_HERE = 'Every paper NYSCEF’s Document List names is in the folder.';

/** How a day of the court's list is said: "June 3, 2024". */
const DAY = { year: 'numeric', month: 'long', day: 'numeric' };
const dayOf = ( filed ) => {
	const [ , year, month, day ] = /^(\d{4})-(\d{2})-(\d{2})$/.exec( filed || '' ) || [];
	return year ? new Date( year, month - 1, day ).toLocaleDateString( document.documentElement.lang || undefined, DAY ) : '';
};

/** The link in the list's foot: its words are the count, so a person who has not looked at it knows what it is. */
const link = el( 'button', { className: 'lexbunker-link lexbunker-missing-link', type: 'button', hidden: true } );
link.setAttribute( 'aria-haspopup', 'dialog' );

const title = el( 'h2', { id: 'lexbunker-missing-title', textContent: 'Not here yet' } );
const about = el( 'p', { id: 'lexbunker-missing-about' } );
const rows = el( 'ul', { className: 'lexbunker-missing-list' } );
// The list scrolls in a box of its own that the keyboard can reach, as Help's text does.
const box = el( 'div', { className: 'lexbunker-missing-box', tabIndex: 0, role: 'group', ariaLabel: 'Papers not here yet' }, [ rows ] );
const how = el( 'p' );
const scope = el( 'p', { className: 'lexbunker-missing-scope' } );
const again = el( 'button', { className: 'lexbunker-button is-primary', type: 'button', textContent: 'Read this folder again', hidden: ! api.canImport } );
const close = el( 'button', { className: 'lexbunker-button', type: 'button', textContent: 'Close' } );

/** The dialog itself, for the explorer to place. */
const dialog = el( 'dialog', { className: 'lexbunker-dialog lexbunker-missing' }, [
	el( 'form', { method: 'dialog' }, [
		title,
		about,
		box,
		how,
		scope,
		el( 'div', { className: 'lexbunker-dialog-row' }, [ close, again ] ),
		voice(),
	] ),
] );
dialog.setAttribute( 'aria-labelledby', title.id );
dialog.setAttribute( 'aria-describedby', about.id );

/** The case the foot is for, how many papers the list last named that the folder lacks, and what to do when the person asks for that case's folder to be read again. */
let forCase = 0;
let held = 0;
let reread = () => {};

/** Puts the keyboard on the list, which is what the link is about, when the link it was on is gone. */
const toList = () => document.getElementById( 'lexbunker-papers' )?.focus( { preventScroll: true } );

/** One paper the list names: its document number and type, then the day it was received and the rest of what the list says of it. */
const rowOf = ( paper ) => {
	const day = dayOf( paper.filed );
	const meta = [ day && `Received ${ day }`, paper.motion ? `Motion ${ paper.motion }` : '', paper.status && 'Processed' !== paper.status ? paper.status : '' ].filter( Boolean ).join( ' · ' );
	return el( 'li', { className: 'lexbunker-missing-row' }, [
		el( 'strong', { className: 'lexbunker-missing-no', textContent: `NYSCEF Doc. No. ${ paper.number }` } ),
		el( 'span', { className: 'lexbunker-missing-type', textContent: paper.title } ),
		el( 'span', { className: 'lexbunker-missing-meta', textContent: meta } ),
	] );
};

/**
 * Takes the link and the dialog away: the case has nothing to say of what is not here, or it is not the case they were filled for. Nothing is said aloud. The dialog, if it is open, closes, and the keyboard, if it was on the link or in the dialog, goes to the list.
 */
const clear = () => {
	const had = document.activeElement === link || dialog.open;
	held = 0;
	link.hidden = true;
	if ( dialog.open ) {
		dialog.close();
	}
	if ( had ) {
		toList();
	}
};

/**
 * Shows what the case lacks: the link in the foot, and the dialog's lines.
 * An open dialog is filled again where it is, or closed when nothing is
 * lacking any more. Only an answer the route gave is shown: a case whose
 * list could not be asked of is left as it was (the explorer does not call).
 *
 * @param {Object}  answer What GET /missing answered: `case`, `listed`, `papers`, `folder`, `only` and `passed`.
 * @param {boolean} say    Whether to say aloud how many are lacking: after a reading, not each time a case is shown.
 */
const set = ( answer, say = false ) => {
	const papers = answer.listed ? answer.papers : [];
	const before = held;
	forCase = answer.case;
	if ( ! papers.length ) {
		clear();
		// Nothing is lacking, which is said only of a list that was read and had named papers the folder lacked a moment ago.
		if ( answer.listed && before ) {
			speak( ALL_HERE );
		}
		return;
	}
	held = papers.length;
	link.hidden = false;
	const count = plural( held, 'paper', 'papers' );
	link.textContent = `${ count } not here yet`;
	tipText( link, `Choose to see which ${ held === 1 ? 'one it is' : 'they are' }, and how to add ${ held === 1 ? 'it' : 'them' }.` );
	about.textContent = `NYSCEF’s Document List names ${ count } that ${ held === 1 ? 'is' : 'are' } not in this case’s folder.`;
	rows.replaceChildren( ...papers.map( rowOf ) );
	const inside = answer.only ? `${ answer.folder } or a folder directly inside it` : `${ answer.folder } or a folder inside it`;
	// Only an account that may read a folder reads it again; the others are told who does.
	const then = api.canImport ? 'Then read the folder again, and' : 'Then an administrator of this site reads the folder again, and';
	how.textContent = `Sign in to NYSCEF yourself and download ${ held === 1 ? 'it' : 'each' } as a PDF into ${ inside }, keeping the name NYSCEF gives the file. LexBunker never connects to NYSCEF. ${ then } ${ held === 1 ? 'the paper appears' : 'the papers appear' } in the case.`;
	scope.textContent = answer.only
		? `This case is the PDFs in that folder whose names carry ${ answer.only }, with its Document List.${ answer.passed ? ` ${ plural( answer.passed, 'other PDF was', 'other PDFs were' ) } passed over when the folder was last read.` : '' }`
		: '';
	scope.hidden = ! answer.only;
	if ( say ) {
		speak( about.textContent );
	}
};

/** Opens the dialog at the top of its list, with the keyboard on the list so the keys that scroll move through it. When it closes the browser puts the keyboard back on the link. */
const show = () => {
	putAwayTip();
	dialog.showModal();
	box.scrollTop = 0;
	box.focus( { preventScroll: true } );
};

link.addEventListener( 'click', show );
close.addEventListener( 'click', () => dialog.close() );
again.addEventListener( 'click', () => {
	// The case the dialog was filled for, which the explorer reads again only while it is still the open one.
	const mine = forCase;
	dialog.close();
	reread( mine );
} );
// The browser returns the keyboard to the link that opened the dialog. A link that has gone since cannot take it, and the keyboard goes to the list.
dialog.addEventListener( 'close', () => {
	if ( link.hidden ) {
		toList();
	}
} );

/**
 * The foot's link and the dialog it opens.
 *
 * @type {{ link: HTMLElement, dialog: HTMLElement, set: Function, clear: Function, open: Function, onReread: Function }}
 */
export const notYet = {
	link,
	dialog,
	set,
	clear,
	/** Says which case is open: the foot empties at once when it is another than the one it was filled for, so a case never shows what is lacking from the one before it. */
	open: ( caseId ) => {
		if ( caseId !== forCase ) {
			clear();
			forCase = caseId;
		}
	},
	/** Gives the explorer's way to read a case's folder again, which the dialog's button asks for, with the case, once it has closed. */
	onReread: ( fn ) => {
		reread = fn;
	},
};
