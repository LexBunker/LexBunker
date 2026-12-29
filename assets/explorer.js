/**
 * The file explorer screen. One case at a time: its papers in the court's
 * order on the left, the chosen PDF on the right, one search box over every
 * page. Mail a person added to the case (mail.js) is listed after the
 * papers and read as words in the PDF's place. No framework and no build step: this is an ES module the page loads
 * as it is, and each module beside it has one job.
 *
 * For a screen reader the page is a main landmark headed by the open case's
 * name, with the search box, the papers and the document as named parts of
 * it. Every row says what each of its parts is, the frame is titled with
 * the paper in it, and what the status lines show is also said aloud
 * (speak.js). The keyboard is never left on nothing: whatever closes puts
 * it back on what opened it.
 */
import { api, call, paperUrl } from './rest.js';
import { el } from './dom.js';
import { windowed } from './window.js';
import { readScans } from './ocr.js';
import { readAgain } from './read-again.js';
import { readFolder, stopReading } from './folder.js';
import { words, openWords, closeWords, finishWords, wordsOpen } from './words.js';
import { connect, showConnect } from './connect.js';
import { help, showHelp, versionLine } from './help.js';
import { readOn, showText, textDialog } from './text-control.js';
import { watchMail } from './mail-watch.js';
import { noteNew, isNew, clearNew, countNew } from './mail-new.js';
import { mail, showMail, updateKept, message, showMessage, hideMessage } from './mail.js';
import { menuButton } from './menu.js';
import { moved } from './rove.js';
import { tipText, watchTips } from './tip.js';
import { voice, speak, speakProgress } from './speak.js';
import { agentMark, reads, watchReads, setLive } from './reads.js';
import { question, ask as askFirst } from './ask.js';
import { whichCase, whichAbout, WHICH_TITLE } from './which.js';
import { notYet } from './missing.js';
import { loginItem } from './login-item.js';
import { kindSaid, kindGiven, kindFilter, kindSetter, shownBy, chosenName } from './kinds.js';
import { TRIAL_SET, trialSaid, trialMarked, trialGiven, trialSetter } from './trial.js';

const root = document.getElementById( 'lexbunker' );

/** Milliseconds typing must pause before a search runs. */
const SEARCH_PAUSE = 250;
/** Milliseconds the status bar says how much mail an automatic update added. */
const MAILED_SHOWN = 5000;
/** The tokens in explorer.css that say how tall a paper's row and a found passage's row are. */
const ROW_HEIGHT = '--lexbunker-row-height';
const HIT_HEIGHT = '--lexbunker-hit-height';
/** The token that says how wide the column of document numbers is, in characters. */
const NO_WIDTH = '--lexbunker-no-width';
/** Characters of a passage kept before the first word found, so the word shows in the two lines its row has. */
const PASSAGE_LEAD = 40;
const LAST_CASE_KEY = 'lexbunker-case';
const LAST_FOLDER_KEY = 'lexbunker-folder';
/** Kept as `off` when the reader has turned the "/" key for search off (WCAG 2.1.4). */
const SLASH_KEY = 'lexbunker-slash';
/** Kept as `off` when the reader has turned off live updates: the line beside the mark, the count of what is being read and the list's rows then hold still (WCAG 2.2.2). */
const LIVE_KEY = 'lexbunker-live-reads';
/** How a date is said aloud: "May 20, 2024". */
const SPOKEN_DATE = { year: 'numeric', month: 'long', day: 'numeric' };
/** The frame's title while no paper is in it. */
const NO_PAPER = 'No paper is open';
/** What is said when a reading that was counted aloud has finished. */
const FOLDER_READ = 'The folder has been read.';
const MAIL_REMOVED = 'The message was removed from this case.';
/** The line under the list while papers an older reader read are read again, what is said when they all have been, and what a waiting one's flag says in full. */
const READING_AGAIN = 'Rereading after an update';
const PAPERS_READ_AGAIN = 'The papers have been read again.';
const AGAIN_TIP = 'Read before. An update changed how papers are read, so this paper is being read again. Its words can be searched meanwhile.';
const SCANS_READ = 'The scanned pages have been read.';

/** `papers` is the open case's papers, held for as long as the case is open; `rows` is what the list shows, those papers or a search's passages; `open` is the paper in the reader, by id, and the page it was opened at. */
const state = { cases: [], caseId: 0, papers: [], papersOf: 0, rows: [], chosen: -1, query: '', kind: '', asked: 0, folder: null, reading: 0, open: null };

// One address per file, whatever the page, so the browser keeps the file and a second opening costs nothing.
const fileUrl = ( id, page ) => `${ paperUrl( id ) }#page=${ page }&navpanes=0`;

const keep = ( key, value ) => {
	try {
		localStorage.setItem( key, String( value ) );
	} catch ( e ) {}
};
const kept = ( key ) => {
	try {
		return localStorage.getItem( key ) || '';
	} catch ( e ) {
		return '';
	}
};

const plural = ( n, one, many ) => `${ n.toLocaleString() } ${ n === 1 ? one : many }`;

/** A date of the record, "2024-05-20", as it is said aloud; anything else as it is. */
const spokenDate = ( filed ) => {
	const [ , year, month, day ] = /^(\d{4})-(\d{2})-(\d{2})$/.exec( filed ) || [];
	return year ? new Date( year, month - 1, day ).toLocaleDateString( document.documentElement.lang || undefined, SPOKEN_DATE ) : filed;
};

/** Writes a failure where it is shown and says it aloud at once. */
const fail = ( node, message ) => {
	node.textContent = message;
	speak( message, true );
};

/* ---- The screen's fixed parts ---- */

const search = el( 'input', {
	className: 'lexbunker-search',
	type: 'search',
	placeholder: 'Search every page of this case',
	ariaLabel: 'Search every page of this case',
} );
// The key that jumps to search, shown at the field's end until the field is in use.
const slashHint = el( 'kbd', { className: 'lexbunker-key', textContent: '/', ariaHidden: 'true' } );
const searchWrap = el( 'div', { className: 'lexbunker-search-wrap', role: 'search' }, [ search, slashHint ] );
/** The logo mark. Its drawing is assets/logo.svg, laid on by the stylesheet. */
const logoMark = ( large = false ) => el( 'span', { className: large ? 'lexbunker-mark is-large' : 'lexbunker-mark', role: 'img', ariaLabel: 'LexBunker' } );
// The line under the list, as a file browser has: how much is listed, and what is being read in the background, the folder's papers or their scanned pages. It is always there, so its words come and go without moving anything.
const count = el( 'span', { className: 'lexbunker-count' } );
const reading = el( 'span', { className: 'lexbunker-reading' } );
// What the folder lacks that would say more of its papers. It shows only while nothing is being read.
const tip = el( 'span', { className: 'lexbunker-tip' } );
// What the mail added by itself came to. It lies over the words of the line for a few seconds, up to the link, so nothing beside it moves.
const mailed = el( 'span', { className: 'lexbunker-mailed' } );
// The line's words are one box, beside the link, so that the notice over them ends where the link begins.
const statusText = el( 'div', { className: 'lexbunker-status-text' }, [ count, reading, tip, mailed ] );
// What NYSCEF's Document List names that the folder lacks, as a link that opens the list; it is there only while something is missing (assets/missing.js).
const status = el( 'div', { className: 'lexbunker-status' }, [ statusText, notYet.link ] );
/** What the court's own list would add to a case that has none, by court: the line, and the whole of it for the pointer. */
const TIPS = {
	pacer: [ 'Add the docket sheet (PDF) to this folder for titles', 'Titles and missing dates come from the court’s docket sheet. Save it from PACER, the federal courts’ site, as a PDF into this case’s folder, then choose “Read this folder again”.' ],
	nyscef: [ 'Add the Document List (PDF) to this folder for motions and missing papers', 'Each paper’s motion and filer come from the Document List on NYSCEF, New York’s e-filing site, which also names the papers this folder lacks. Save it as a PDF into this case’s folder, then choose “Read this folder again”.' ],
};
/** The case and tip last said aloud, so a tip is said once for a case and not each time the list is drawn. */
let tipSaid = '';
const showTip = () => {
	const current = state.cases.find( ( c ) => c.id === state.caseId );
	const [ short, long ] = ( current && ! current.listed && TIPS[ current.court ] ) || [ '', '' ];
	tip.textContent = short;
	tipText( tip, long );
	// Said, in full, only once it shows: while the folder is still to be read, the court's list may be in it.
	const shows = short && ! reading.textContent && ! ( api.canImport && state.papers.some( ( paper ) => paper.waiting ) );
	if ( shows && tipSaid !== `${ state.caseId } ${ short }` ) {
		tipSaid = `${ state.caseId } ${ short }`;
		speak( long );
	}
};
/**
 * Writes the line that says what is being read, says it aloud every so often, and lets the tip back when it empties.
 * With live updates turned off the count is left out, so the line changes only as a reading begins and ends.
 *
 * @param {string} what What is being read, or '' when nothing is.
 * @param {number} at   How many are read so far.
 * @param {number} of   How many there are to read; 0 for a count not known yet.
 */
const showProgress = ( what, at = 0, of = 0 ) => {
	const text = ! what ? '' : of && liveOn() ? `${ what }, ${ at.toLocaleString() } of ${ of.toLocaleString() }` : `${ what }…`;
	reading.textContent = text;
	speakProgress( text );
	showTip();
};
/** A case as the picker and the page's heading name it: its name, with its number when it has one and the name is not the number. */
const caseLabel = ( c ) => ( c.number && c.number !== c.name ? `${ c.name } (${ c.number })` : c.name );
// The open case's name, as the page's heading for a screen reader.
const caseName = el( 'h1', { className: 'lexbunker-hidden' } );
const showCase = () => {
	const current = state.cases.find( ( c ) => c.id === state.caseId );
	caseName.textContent = current ? caseLabel( current ) : '';
	caseName.hidden = ! current;
	// What the list's foot says is lacking is the open case's: another case does not show it while its own is asked for.
	notYet.open( state.caseId );
};
const picker = el( 'select', { className: 'lexbunker-case', ariaLabel: 'Case' } );
const list = el( 'div', { id: 'lexbunker-papers', className: 'lexbunker-list', tabIndex: 0, role: 'grid', ariaLabel: 'Papers' } );
// Only the rows near what is in view are in the page, however long the case.
const rows = windowed( list );
const viewer = el( 'iframe', { className: 'lexbunker-viewer', title: NO_PAPER } );
/** What the reader says while it holds no paper, and of a file it cannot show. */
const CHOOSE_A_PAPER = 'Choose a paper to read it here.';
const NOT_A_PDF = 'This file is not a PDF, though it is named as one. Download it again, then read this folder again.';
const hint = el( 'p', { className: 'lexbunker-hint', textContent: CHOOSE_A_PAPER } );
// The line under the reader, the twin of the list's: what is open, and, only for a paper OCR read, the way to its words.
const opened = el( 'span', { className: 'lexbunker-opened' } );
// Checking the words is correcting them, which the site lets only some accounts do (lexbunker_can_write() in includes/tools.php); the others still see how the page was read.
const check = el( 'button', { className: 'lexbunker-link lexbunker-segment', type: 'button', textContent: 'Check the words', hidden: ! api.canWrite } );
const again = readAgain( ( paper ) => showPaper( paper ) );
const correct = el( 'span', { className: 'lexbunker-status-side', hidden: true }, [ again.node, check ] );
// What the open paper is, for an account that may say otherwise: the same accounts that may correct its words.
const kindOf = kindSetter( ( id, kind ) => setKind( id, kind ) );
// Beside it, for the same accounts, the button that adds the paper to the Trial set or takes it out.
const trialOf = trialSetter( ( id, said ) => setTrial( id, said ) );
const readStatus = el( 'div', { className: 'lexbunker-status' }, [ opened, kindOf.node, trialOf.node, correct ] );

// The controls used once a week live in a menu, not in the bar.
const moreButton = el( 'button', {
	className: 'lexbunker-button lexbunker-more',
	type: 'button',
	textContent: '⋯',
	ariaLabel: 'More',
} );
const rereadItem = el( 'button', { type: 'button', role: 'menuitem', textContent: 'Read this folder again' } );
const addItem = el( 'button', { type: 'button', role: 'menuitem', textContent: 'Add a case…' } );
// A case added by mistake comes out again here, after a question: only the site's record goes, never the PDFs (WCAG 3.3.6).
const removeItem = el( 'button', { type: 'button', role: 'menuitem', textContent: 'Remove this case…' } );
const seenItem = el( 'button', { type: 'button', role: 'menuitem', textContent: 'Mark new mail as read' } );
const menu = el( 'div', { className: 'lexbunker-menu', role: 'menu', hidden: true }, [ rereadItem, addItem, removeItem ] );
if ( ! api.canImport ) {
	menu.replaceChildren();
}
const rule = () => el( 'hr', { className: 'lexbunker-menu-rule' } );
const connectItem = el( 'button', { type: 'button', role: 'menuitem', textContent: 'Connect an agent…' } );
// Three groups, ruled apart: this case, the agent, the site.
if ( menu.children.length ) {
	menu.append( rule() );
}
// A key that is one character is a shortcut a reader of speech or one with a tremor can hit by mistake, so it can be turned off.
const slashItem = el( 'button', { type: 'button', role: 'menuitem' } );
const slashOn = () => kept( SLASH_KEY ) !== 'off';
const showSlash = () => {
	slashItem.textContent = slashOn() ? 'Turn off the / key for search' : 'Turn on the / key for search';
	slashHint.hidden = ! slashOn();
};
showSlash();
slashItem.addEventListener( 'click', () => {
	keep( SLASH_KEY, slashOn() ? 'off' : 'on' );
	showSlash();
	speak( slashOn() ? 'The / key now goes to search.' : 'The / key no longer goes to search.' );
} );
// The line beside the mark, the count under the list and the list's rows while a folder is read change on their own, so they can be held still (WCAG 2.2.2). The site's own group: it is about the screen, not the agent.
const liveItem = el( 'button', { type: 'button', role: 'menuitem' } );
const liveOn = () => kept( LIVE_KEY ) !== 'off';
const showLive = () => {
	liveItem.textContent = liveOn() ? 'Turn off live updates' : 'Turn on live updates';
};
showLive();
liveItem.addEventListener( 'click', () => {
	keep( LIVE_KEY, liveOn() ? 'off' : 'on' );
	showLive();
	setLive( liveOn() );
	if ( liveOn() ) {
		showHeldRows();
	}
	speak( liveOn() ? 'Live updates are on. The line beside the mark says what your agent reads, and the line under the list counts what is being read.' : 'Live updates are off. The line beside the mark, the line under the list and the list itself hold still while something is read, and the list takes what was read when it ends. What your agent has read is still beside the mark.' );
} );
// Help is the first thing in the site's group; before a case it is also under the first screen's button.
const helpItem = el( 'button', { type: 'button', role: 'menuitem', textContent: 'Help…' } );
// How the text is shown, from anywhere on the screen: the words pane's Text button offers the same choice beside the words.
const textItem = el( 'button', { type: 'button', role: 'menuitem', textContent: 'Text and colours…' } );
menu.append( connectItem, rule(), helpItem, textItem, slashItem, liveItem );
// Whether this site starts with the Mac, where it can (assets/login-item.js).
const startItem = loginItem();
if ( startItem ) {
	menu.append( startItem.node );
}
if ( api.admin ) {
	menu.append( el( 'a', { role: 'menuitem', href: api.admin, textContent: 'WordPress admin' } ) );
}
menu.append( el( 'a', { role: 'menuitem', href: api.signOut, textContent: 'Sign out' } ) );
// Under the items, which LexBunker this is: text, not an item, so the arrows and a screen reader's list of items pass it by.
menu.append( versionLine() );
// Mail is a place of its own, beside search and the menu, for whoever may add mail.
/** How many messages the automatic update added that have not been opened; empty when none (refreshNew()). */
const mailNew = el( 'span', { className: 'lexbunker-new-count', hidden: true } );
const mailButton = el( 'button', { className: 'lexbunker-button lexbunker-mail-open', type: 'button', hidden: ! api.canMail }, [ 'Mail', mailNew ] );
const more = el( 'div', { className: 'lexbunker-more-wrap' }, [ moreButton, menu ] );
// The button says whether its menu is open, and stays pressed while it is.
const moreMenu = menuButton( moreButton, menu, () => startItem?.refresh() );

// A first visit: one line and one button where the list will be.
const firstButton = el( 'button', { className: 'lexbunker-button is-primary is-large', type: 'button', textContent: 'Choose a folder…' } );
// Before a case there is no bar, so the screen's two shared dialogs are reached from a quiet line under the button.
const firstText = el( 'button', { className: 'lexbunker-link', type: 'button', textContent: 'Text and colours…' } );
const firstHelp = el( 'button', { className: 'lexbunker-link', type: 'button', textContent: 'Help…' } );
const first = el( 'main', { className: 'lexbunker-first', hidden: true }, [
	logoMark( true ),
	el( 'h1', { textContent: 'Start with the folder your case’s PDFs are in' } ),
	el( 'p', { textContent: 'The papers you downloaded from NYSCEF, New York’s e-filing site, or PACER, the federal courts’ site. They are read where they are and never copied.' } ),
	api.canImport ? firstButton : el( 'p', { textContent: 'Ask an administrator of this site to add a case.' } ),
	el( 'div', { className: 'lexbunker-first-links', role: 'group', ariaLabel: 'Help and display' }, [ firstHelp, firstText ] ),
] );

/* ---- The folder chooser ---- */

// The path is a group named with where the reader is; the folders are a list walked with the arrow keys, one stop for Tab.
const crumbs = el( 'nav', { className: 'lexbunker-crumbs' } );
const folders = el( 'div', { className: 'lexbunker-folders', role: 'list', tabIndex: 0, ariaLabel: 'Folders' } );
const chooserTitle = el( 'h2', { id: 'lexbunker-chooser-title', textContent: 'Add a case' } );
const chooserAbout = el( 'p', { id: 'lexbunker-chooser-about', textContent: 'Open the folder that holds the case’s PDFs. The files stay where they are.' } );
const chooserNote = el( 'p', { className: 'lexbunker-note' } );
const chooserGo = el( 'button', { className: 'lexbunker-button is-primary', type: 'submit', textContent: 'Add this folder', disabled: true } );
// A folder that holds more than one case asks which, in the place of the folders (assets/which.js); this goes back to them.
const chooserBack = el( 'button', { className: 'lexbunker-button', type: 'button', textContent: 'Back to the folders', hidden: true } );
const which = whichCase( ( pick ) => addChosen( pick ) );
/** The folder the question of which case is about, as the route named it. */
let chooserAsked = '';
const chooser = el( 'dialog', { className: 'lexbunker-dialog' }, [
	el( 'form', { method: 'dialog' }, [
		chooserTitle,
		chooserAbout,
		crumbs,
		folders,
		which.node,
		el( 'div', { className: 'lexbunker-dialog-row' }, [
			chooserNote,
			chooserBack,
			el( 'button', { className: 'lexbunker-button', type: 'button', textContent: 'Cancel', onclick: () => chooser.close() } ),
			chooserGo,
		] ),
		voice(),
	] ),
] );
chooser.setAttribute( 'aria-labelledby', chooserTitle.id );
chooser.setAttribute( 'aria-describedby', chooserAbout.id );

/** The folders listed, each an option of the list. */
const folderOptions = () => [ ...folders.querySelectorAll( '.lexbunker-folder' ) ];
/** Puts the keyboard on a folder, which becomes the one Tab comes back to; or on the list itself when it holds none. */
const focusFolder = ( option ) => {
	folderOptions().forEach( ( other ) => ( other.tabIndex = other === option ? 0 : -1 ) );
	folders.tabIndex = option ? -1 : 0;
	( option || folders ).focus( { preventScroll: ! option } );
};

/** Whether a folder is being added. Until it is, no other folder is opened or added: the one shown is the one being read. */
let addingFolder = false;
/** How many folders have been asked for, so that an answer for one no longer wanted is told from the last. */
let folderAsks = 0;

const openFolder = async ( path ) => {
	if ( addingFolder ) {
		return;
	}
	const mine = ++folderAsks;
	chooserNote.textContent = '';
	let here;
	try {
		here = await call( '/folders', {}, `in=${ encodeURIComponent( path ) }` );
	} catch ( error ) {
		if ( mine !== folderAsks ) {
			return;
		}
		// The folder remembered from last time may be gone; home is always there.
		if ( path && ! state.folder ) {
			return openFolder( '' );
		}
		fail( chooserNote, error.message );
		return;
	}
	// Another folder was pressed since: this one's answer, though it came later, is not the one shown.
	if ( mine !== folderAsks ) {
		return;
	}
	state.folder = here;
	keep( LAST_FOLDER_KEY, here.path );

	// Each part of the path is a way back up.
	const parts = here.path.split( '/' ).filter( Boolean );
	const name = parts[ parts.length - 1 ] || 'Computer';
	crumbs.ariaLabel = `You are in: ${ [ 'Computer', ...parts ].join( ', ' ) }`;
	crumbs.replaceChildren(
		el( 'button', { type: 'button', textContent: 'Computer', onclick: () => openFolder( '/' ) } ),
		...parts.map( ( part, i ) =>
			el( 'button', { type: 'button', textContent: part, onclick: () => openFolder( '/' + parts.slice( 0, i + 1 ).join( '/' ) ) } )
		)
	);
	crumbs.lastChild.disabled = true;
	crumbs.scrollLeft = crumbs.scrollWidth;

	folders.replaceChildren(
		...here.folders.map( ( folder ) =>
			el( 'div', { role: 'listitem' }, [ el( 'button', {
				type: 'button',
				className: 'lexbunker-folder',
				ariaLabel: [ folder.name, folder.pdfs ? plural( folder.pdfs, 'PDF', 'PDFs' ) : '', 'folder' ].filter( Boolean ).join( ', ' ),
				onclick: () => openFolder( folder.path ),
			}, [
				el( 'span', { textContent: folder.name } ),
				el( 'small', { textContent: folder.pdfs ? plural( folder.pdfs, 'PDF', 'PDFs' ) : '' } ),
			] ) ] )
		)
	);
	folders.ariaLabel = `Folders in ${ name }`;
	// A list holds only items: with none, the line saying so stands in a plain group.
	folders.role = here.folders.length ? 'list' : 'group';
	if ( ! here.folders.length ) {
		folders.append( el( 'p', { className: 'lexbunker-empty', textContent: 'No folders inside this one.' } ) );
	}
	folders.scrollTop = 0;
	chooserGo.textContent = here.pdfs ? `Add this folder · ${ plural( here.pdfs, 'PDF', 'PDFs' ) }` : 'Add this folder';
	chooserGo.disabled = ! here.pdfs || addingFolder;
	// The folder that was pressed is gone from the page, so the keyboard goes to the first of the ones now listed, and what was opened is said.
	focusFolder( folderOptions()[ 0 ] );
	speak( `${ name }: ${ plural( here.folders.length, 'folder', 'folders' ) }, ${ plural( here.pdfs, 'PDF', 'PDFs' ) } here` );
};

/** What the chooser says over the folders. */
const CHOOSER_ABOUT = 'Open the folder that holds the case’s PDFs. The files stay where they are.';

/** Puts the chooser back to its folders, from the question of which case, or as it opens. */
const showFolders = () => {
	chooserTitle.textContent = 'Add a case';
	chooserAbout.textContent = CHOOSER_ABOUT;
	which.hide();
	crumbs.hidden = false;
	folders.hidden = false;
	chooserBack.hidden = true;
	chooserGo.hidden = false;
	chooserNote.textContent = '';
};

/** Asks which case, where the folders were: the folder holds the papers of more than one, or of one among many other PDFs. */
const askWhich = ( choose ) => {
	chooserAsked = choose.folder;
	chooserTitle.textContent = WHICH_TITLE;
	chooserAbout.textContent = whichAbout( choose );
	crumbs.hidden = true;
	folders.hidden = true;
	chooserGo.hidden = true;
	chooserBack.hidden = false;
	chooserNote.textContent = '';
	which.show( choose );
	which.focus();
	speak( `${ WHICH_TITLE } ${ chooserAbout.textContent }` );
};

/** Opens the chooser with the keyboard on the folder list. When it closes the browser puts the keyboard back where it was. */
const showChooser = () => {
	showFolders();
	chooser.showModal();
	focusFolder( folderOptions()[ 0 ] );
	openFolder( kept( LAST_FOLDER_KEY ) );
};

// The mark is also where an agent's reading shows (assets/reads.js).
const bar = el( 'header', { className: 'lexbunker-bar' }, [ caseName, agentMark( logoMark() ), picker, searchWrap, mailButton, more ] );
// Over the list, the kinds of paper it can be kept to.
const kinds = kindFilter( () => showKind() );
// Each pane opens with a heading, so a screen reader's list of headings goes from pane to pane (WCAG 2.4.10). The list's is on screen, a quiet line over it with the kinds beside it. The open paper's is kept off screen: the line under the paper names it in the same words, and a second line over the PDF would take room from the page to say it again. A message open in the reader has its subject for its heading, on screen.
const browseTitle = el( 'h2', { className: 'lexbunker-pane-title', textContent: 'Papers' } );
const readTitle = el( 'h2', { className: 'lexbunker-hidden', hidden: true } );
const browse = el( 'section', { className: 'lexbunker-browse', ariaLabel: 'Papers' }, [ el( 'div', { className: 'lexbunker-browse-head' }, [ browseTitle, kinds.node ] ), list, status ] );
const reader = el( 'section', { className: 'lexbunker-read', ariaLabel: 'Document' }, [ readTitle, hint, viewer, message, readStatus ] );
const panes = el( 'main', { className: 'lexbunker-panes' }, [
	browse,
	words,
	reader,
] );
// First to take the keyboard: it moves it past the bar to the papers.
const skip = el( 'a', { className: 'lexbunker-skip', href: '#lexbunker-papers', textContent: 'Skip to the papers' } );
skip.addEventListener( 'click', ( event ) => {
	event.preventDefault();
	list.focus();
} );
root.append(
	skip,
	voice(),
	bar,
	panes,
	first,
	chooser,
	connect,
	mail,
	reads,
	help,
	textDialog,
	question,
	notYet.dialog
);

watchTips( root );

/** A dialog is open: the keys are its own, not the list's. */
const dialogOpen = () => chooser.open || connect.open || mail.open || reads.open || help.open || textDialog.open || question.open || notYet.dialog.open;

/* ---- Drawing ---- */

const cell = ( className, text ) => el( 'span', { className, textContent: text } );
/** A node with a tip: what it holds is cut short where there is no room, and its tip says it whole. */
const tipped = ( node, text ) => {
	tipText( node, text, true );
	return node;
};
/** A row's own columns are its cells for a screen reader; the tags and flags inside a column are part of that cell. */
const gridcell = ( node ) => {
	node.role = 'gridcell';
	return node;
};

/** Whether a paper's row says its file could not be opened: no reader got a page from it the last time it was tried, and it is not in line to be tried again. A file that is gone, or is not a PDF at all, says that instead. */
const unopened = ( paper ) => paper.failed && ! paper.waiting && ! paper.missing && ! paper.not_pdf;

/** A paper read before that waits to be read again by a newer reader, every page of it with words: it is not a paper nothing has read. */
const waitsAgain = ( paper ) => paper.again && ! paper.unread;

/** The flag on such a paper's row. Its tip says the whole of it wherever the pointer finds it, cut short or not. */
const againFlag = () => {
	const flag = cell( 'lexbunker-flag', 'rereading' );
	tipText( flag, AGAIN_TIP );
	return flag;
};

/** How a paper's pages were read, where that needs saying of its row. */
const readingOf = ( paper ) => {
	if ( paper.missing ) {
		return 'file not found';
	}
	if ( paper.not_pdf ) {
		return 'not a PDF';
	}
	if ( unopened( paper ) ) {
		return 'could not be opened';
	}
	if ( waitsAgain( paper ) ) {
		return 'read, and being read again after an update; its words can be searched meanwhile';
	}
	if ( paper.unread || paper.waiting ) {
		return paper.id === state.reading ? 'being read now' : 'not read yet';
	}
	const read = paper.edited ? 'corrected' : paper.ocr ? 'read by OCR' : '';
	return paper.aside ? [ read, plural( paper.aside, 'correction set aside', 'corrections set aside' ) ].filter( Boolean ).join( ', ' ) : read;
};

/** Who a mail message is from, as a row names them: by name, or by address when the message gives none. */
const sender = ( paper ) => paper.mail.from.name || paper.mail.from.address;

/** A paper's row as it is said aloud, each part named, in the order a listener wants them: "Document 5, Decision + Order on Motion, filed May 20, 2024, 1 page". A mail message says who it is from and when it was sent. */
const paperName = ( paper ) =>
	paper.mail
		? [
			`Email from ${ sender( paper ) }`,
			paper.title,
			paper.filed ? `sent ${ spokenDate( paper.filed ) }` : '',
			paper.mail.absent ? `${ plural( paper.mail.absent, 'attachment', 'attachments' ) } not downloaded in Mail` : '',
			isNew( state.caseId, paper.id ) ? 'new' : '',
		].filter( Boolean ).join( ', ' )
		: [
			paper.number === null ? '' : `Document ${ paper.number }`,
			paper.title,
			paper.mail_of ? 'attached to an email' : '',
			kindGiven( paper ) ? `${ kindGiven( paper ) }, set by you` : '',
			trialGiven( paper ) ? 'added to the Trial set by you' : '',
			paper.filed ? `filed ${ spokenDate( paper.filed ) }` : '',
			paper.pages ? plural( paper.pages, 'page', 'pages' ) : '',
			readingOf( paper ),
		].filter( Boolean ).join( ', ' );

/** A paper and a page of it, as the court cites them, said aloud: "NYSCEF Doc. No. 5, page 2". A paper with no number goes by its title. */
const pageName = ( id, page ) => {
	const paper = state.papers.find( ( held ) => held.id === id );
	return paper?.mail ? `Email from ${ paper.mail.from.name || paper.mail.from.address }` : `${ paper?.cite || paper?.title || 'Paper' }, page ${ page }`;
};

/** A mail message on one line, in a paper's columns: no number, the day it was sent, who it is from before its subject, and what Mail had not downloaded of it. */
const mailRow = ( paper ) =>
	el( 'div', { className: 'lexbunker-row is-mail', ariaLabel: paperName( paper ) }, [
		gridcell( cell( 'lexbunker-no', '' ) ),
		gridcell( cell( 'lexbunker-filed', paper.filed ) ),
		gridcell( el( 'span', { className: 'lexbunker-title' }, [
			cell( 'lexbunker-tag', 'Email' ),
			tipped( el( 'span', { className: 'lexbunker-title-text' }, [ tipped( el( 'b', { textContent: sender( paper ) } ), sender( paper ) ), ` ${ paper.title }` ] ), `${ sender( paper ) }: ${ paper.title }` ),
			paper.mail.absent ? cell( 'lexbunker-flag', `${ plural( paper.mail.absent, 'attachment', 'attachments' ) } not downloaded` ) : '',
			isNew( state.caseId, paper.id ) ? cell( 'lexbunker-new', 'New' ) : '',
		] ) ),
		gridcell( cell( 'lexbunker-pages', '' ) ),
	] );

/** A paper on one line. A title too long for its room is cut short there, and is whole in the tip the pointer brings up and, once the paper is open, under the reader. */
const paperRow = ( paper ) =>
	paper.mail ? mailRow( paper ) : el( 'div', { className: 'lexbunker-row', ariaLabel: paperName( paper ) }, [
		gridcell( cell( 'lexbunker-no', paper.number === null ? '' : String( paper.number ) ) ),
		gridcell( cell( 'lexbunker-filed', paper.filed ) ),
		gridcell( el( 'span', { className: 'lexbunker-title' }, [
			paper.mail_of ? cell( 'lexbunker-tag', 'From email' ) : '',
			kindGiven( paper ) ? cell( 'lexbunker-tag', kindGiven( paper ) ) : '',
			trialGiven( paper ) ? cell( 'lexbunker-tag', trialGiven( paper ) ) : '',
			tipped( el( 'span', { className: 'lexbunker-title-text', textContent: paper.title } ), paper.title ),
			paper.missing ? cell( 'lexbunker-flag', 'file not found' ) : '',
			! paper.missing && paper.not_pdf ? cell( 'lexbunker-flag', 'not a PDF' ) : '',
			unopened( paper ) ? cell( 'lexbunker-flag', 'could not be opened' ) : '',
			! paper.missing && ! unopened( paper ) && waitsAgain( paper ) ? againFlag() : '',
			! paper.missing && ! paper.not_pdf && ! unopened( paper ) && ! waitsAgain( paper ) && ( paper.unread || paper.waiting ) ? cell( 'lexbunker-flag is-unread', paper.id === state.reading ? 'reading' : 'not read' ) : '',
			// A correction its changed file was read again without waits to be put back from the words pane.
			paper.aside ? cell( 'lexbunker-flag', 'correction set aside' ) : '',
		] ) ),
		gridcell( cell( 'lexbunker-pages', paper.pages ? `${ paper.pages } p.` : '' ) ),
	] );

/** A passage with the words the search found in it marked, each as the passage has it, begun a few words before the first of them. */
const marked = ( passage, marks = [] ) => {
	let at = marks.length ? passage.indexOf( marks[ 0 ] ) : -1;
	if ( at > PASSAGE_LEAD ) {
		// Begin on a whole word.
		const space = passage.indexOf( ' ', at - PASSAGE_LEAD );
		passage = '… ' + passage.slice( space >= 0 && space < at ? space + 1 : at - PASSAGE_LEAD );
	}
	const pieces = [];
	let from = 0;
	for ( const mark of marks ) {
		at = passage.indexOf( mark, from );
		if ( ! mark || at < 0 ) {
			continue;
		}
		pieces.push( passage.slice( from, at ), el( 'mark', { textContent: mark } ) );
		from = at + mark.length;
	}
	pieces.push( passage.slice( from ) );
	return pieces;
};

/** A found passage: what it is from on one line, and two lines of it under that. */
const passageRow = ( hit ) => {
	const passage = el( 'span', { className: 'lexbunker-passage' }, marked( hit.passage, hit.marks ) );
	const from = pageName( hit.paper, hit.page );
	// Said aloud: where it is from, then the passage as the row shows it.
	const name = `${ from.startsWith( hit.title ) ? from : `${ from }, ${ hit.title }` }: ${ passage.textContent }`;
	return el( 'div', { className: 'lexbunker-row lexbunker-hit', ariaLabel: name }, [
		gridcell( el( 'span', { className: 'lexbunker-hit-head' }, [
			cell( 'lexbunker-cite', hit.cite ),
			tipped( el( 'span', { className: 'lexbunker-hit-title', textContent: hit.title } ), hit.title ),
			cell( 'lexbunker-filed', hit.filed ),
		] ) ),
		gridcell( passage ),
	] );
};

/** A row's id says its place in the list, which is how a click on it is told. */
const ROW_ID = 'lexbunker-row-';
const rowId = ( index ) => ROW_ID + index;

/** The row at a place in the list, as the list's window asks for it: it knows its place among all the rows, and whether it is the chosen one. */
const rowAt = ( index ) => {
	const node = state.query ? passageRow( state.rows[ index ] ) : paperRow( state.rows[ index ] );
	node.id = rowId( index );
	node.role = 'row';
	node.ariaRowIndex = index + 1;
	node.ariaSelected = index === state.chosen;
	node.classList.toggle( 'is-chosen', index === state.chosen );
	return node;
};

/** Gives the column of document numbers the room the open case's longest number needs, when that is more than the stylesheet gives every case: an attachment's number, "105-12", is longer than any entry's. */
const fitNumbers = () => {
	const longest = state.papers.reduce( ( most, paper ) => Math.max( most, String( paper.number ?? '' ).length ), 0 );
	list.style.setProperty( NO_WIDTH, longest > parseFloat( getComputedStyle( root ).getPropertyValue( NO_WIDTH ) ) ? `${ longest }ch` : '' );
};

/** A length token in pixels as the rows will have it: it may follow the reader's text size, so it is measured on a box in the list and not read from the stylesheet as text. */
const tokenPx = ( name ) => {
	const probe = el( 'div', { className: 'lexbunker-hidden' } );
	probe.style.height = `var(${ name })`;
	list.append( probe );
	const height = probe.getBoundingClientRect().height;
	probe.remove();
	return height;
};

/** How tall each row was when the list was last drawn. */
let rowsTall = 0;

/** Puts the rows in the list, where it is scrolled to, and says how many there are. */
const drawRows = () => {
	const searching = state.query !== '';
	fitNumbers();
	if ( state.rows.length ) {
		rowsTall = tokenPx( searching ? HIT_HEIGHT : ROW_HEIGHT );
		rows.show( state.rows.length, rowsTall, rowAt );
	} else {
		list.replaceChildren( el( 'p', { className: 'lexbunker-empty', textContent: searching ? 'No page uses those words.' : 'This folder holds no PDFs.' } ) );
	}
	// A grid holds rows: with none, the line saying so stands in a plain group.
	list.role = state.rows.length ? 'grid' : 'group';
	list.ariaRowCount = state.rows.length;
	list.ariaLabel = searching ? 'Pages found' : 'Papers';
	browseTitle.textContent = list.ariaLabel;
	// Mail is counted by itself: a message is not a file of the folder.
	const messages = searching ? 0 : state.rows.filter( ( paper ) => paper.mail ).length;
	const files = state.papers.filter( ( paper ) => ! paper.mail ).length;
	kinds.fill( state.papers, state.kind );
	refreshNew();
	// Kept to one kind or the Trial set, the line names it and says how many of the case's files are shown.
	count.textContent = ( state.kind ? `${ chosenName( state.kind ) }: ` : '' ) + ( searching
		? plural( state.rows.length, 'page', 'pages' )
		: state.kind
			? `${ state.rows.length.toLocaleString() } of ${ plural( files, 'file', 'files' ) }`
			: plural( state.rows.length - messages, 'file', 'files' ) + ( messages ? `, ${ plural( messages, 'message', 'messages' ) }` : '' ) );
	showTip();
};

/** The case's papers the list shows: all of them, or those of the kind or the Trial set it is kept to. A choice no paper is among any longer keeps the list to nothing, so it is let go. */
const listed = () => {
	if ( state.kind && ! state.papers.some( shownBy( state.kind ) ) ) {
		state.kind = '';
	}
	return state.kind ? state.papers.filter( shownBy( state.kind ) ) : state.papers;
};

/** Makes a row the chosen one, or none of them, without moving the list or the reader. */
const mark = ( index ) => {
	state.chosen = state.rows[ index ] ? index : -1;
	if ( state.chosen < 0 ) {
		list.removeAttribute( 'aria-activedescendant' );
	} else {
		list.setAttribute( 'aria-activedescendant', rowId( index ) );
	}
	// The row the list names stays in the page however far the list is scrolled from it.
	rows.keep( state.chosen );
	rows.redraw();
};

/** Draws what the list now holds, a case's papers or a search's passages, from its top and with nothing chosen. */
const draw = () => {
	const none = ! state.cases.length;
	first.hidden = ! none;
	bar.hidden = none;
	panes.hidden = none;
	skip.hidden = none;
	state.chosen = -1;
	list.removeAttribute( 'aria-activedescendant' );
	rows.keep( -1 );
	list.scrollTop = 0;
	drawRows();
	// The settled answer is said once: how many, or that there are none.
	if ( ! none ) {
		speak( state.rows.length ? count.textContent : list.textContent );
	}
};

/** Draws the case's papers again around the reader, after rows have changed or moved: the chosen paper stays chosen and the list stays where it was scrolled to. */
const redraw = () => {
	if ( state.query ) {
		return;
	}
	const chosen = state.rows[ state.chosen ];
	state.rows = listed();
	state.chosen = chosen ? state.rows.findIndex( ( paper ) => paper.id === chosen.id ) : -1;
	drawRows();
	mark( state.chosen );
};

/** Keeps the list to the kind chosen over it, or to every paper. The open paper stays open, and stays the chosen row where the list still holds it. */
const showKind = () => {
	state.kind = kinds.value();
	if ( state.query ) {
		loadPapers().catch( listFailed );
		return;
	}
	state.rows = listed();
	list.scrollTop = 0;
	drawRows();
	mark( state.open ? state.rows.findIndex( ( paper ) => paper.id === state.open.id ) : -1 );
	speak( count.textContent );
};

const choose = ( index, at = 1 ) => {
	const row = state.rows[ index ];
	if ( ! row ) {
		return mark( -1 );
	}
	rows.reveal( index );
	mark( index );
	if ( row.missing ) {
		return;
	}
	if ( row.not_pdf ) {
		// The browser's viewer would only say it failed; the reader says why, in the paper's place.
		closePaper();
		hint.textContent = NOT_A_PDF;
		speak( NOT_A_PDF );
		state.open = { id: row.id, page: 1 };
		return showOpen();
	}
	hint.textContent = CHOOSE_A_PAPER;
	hint.hidden = true;
	const [ id, page ] = state.query ? [ row.paper, row.page ] : [ row.id, at ];
	if ( paperOf( id )?.mail ) {
		// A message is words, not a PDF: it is read in the frame's place.
		closeWords();
		viewer.removeAttribute( 'src' );
		viewer.title = NO_PAPER;
		viewer.hidden = true;
		showMessage( id, api.canMail, openPaper, removedMail, correctedPages );
		// Opened, a message is no longer new.
		if ( isNew( state.caseId, id ) ) {
			clearNew( state.caseId, [ id ] );
			refreshNew();
			rows.redraw();
		}
	} else {
		// Words open on another paper are that paper's: they are kept and closed before this one is shown, as they are before a message.
		if ( state.open && state.open.id !== id ) {
			closeWords();
		}
		hideMessage();
		viewer.hidden = false;
		showPage( id, page );
	}
	state.open = { id, page };
	showOpen();
};

/** Opens a paper of the open case by its id, wherever it is in the list, at a page: a PDF that came with a message, pressed in the message, or a page an agent read, pressed in the list of them. A search is put away first, since the paper may not be among what it found. */
const openPaper = ( id, page = 1 ) => {
	if ( state.query ) {
		search.value = '';
		state.query = '';
		state.rows = listed();
		draw();
	}
	// A list kept to a kind the paper is not of, or to the Trial set it is not in, is given back whole, so the paper asked for is in it.
	if ( state.kind && paperOf( id ) && ! shownBy( state.kind )( paperOf( id ) ) ) {
		state.kind = '';
		state.rows = listed();
		draw();
		// The list has changed under the person, so its count is said, as it is when they change the kind themselves.
		speak( count.textContent );
	}
	const index = state.rows.findIndex( ( paper ) => paper.id === id );
	if ( index >= 0 ) {
		choose( index, page );
		list.focus( { preventScroll: true } );
		bringReader();
	}
};

/** Brings the reader to the top of the window where it lies under the list and not beside it, so a paper or a message pressed in a narrow window is what the window then shows. It is there at once, with no movement on the way; the arrow keys walk the list and leave the window where it is. */
const bringReader = () => {
	if ( reader.getBoundingClientRect().top >= browse.getBoundingClientRect().bottom ) {
		reader.scrollIntoView( { block: 'start', behavior: 'instant' } );
	}
};

/** How many pages of these papers a person corrected, as the list last heard it. */
const correctedPages = ( ids ) => state.papers.filter( ( paper ) => ids.includes( paper.id ) ).reduce( ( sum, paper ) => sum + ( paper.edited || 0 ), 0 );

/** A message was taken out of the case: its row and those of its PDFs leave the list, and the reader empties. */
const removedMail = ( ids ) => {
	state.papers = state.papers.filter( ( paper ) => ! ids.includes( paper.id ) );
	// A paper opened while the message was being removed is not one of those removed: it stays open and chosen, and the keyboard stays where the person has it.
	const other = state.open && ! ids.includes( state.open.id ) ? state.open.id : 0;
	if ( ! other ) {
		closePaper();
	}
	if ( state.query ) {
		loadPapers();
	} else {
		state.rows = listed();
		drawRows();
		mark( other ? state.rows.findIndex( ( row ) => row.id === other ) : -1 );
	}
	if ( ! other ) {
		list.focus( { preventScroll: true } );
	}
	// With a search open the list is asked for again, and says its own count.
	speak( state.query ? MAIL_REMOVED : `${ MAIL_REMOVED } ${ count.textContent }` );
};

/* ---- The paper in the reader ---- */

/** The open case's paper with an id, as the list was given it. */
const paperOf = ( id ) => state.papers.find( ( paper ) => paper.id === id );

/** Words for how a paper's pages were read, by the reading that most needs a look. */
const readByWords = ( paper ) => ( paper.not_pdf ? 'Not a PDF' : paper.unread ? 'Not read' : paper.edited ? 'Corrected' : 'Read by OCR' );

/** Whether a paper can have a kind: a PDF of the case's folder can, and mail and what came with it cannot. */
const kindShown = ( paper ) => ! paper.mail && ! paper.mail_of;

/** Fills the line under the reader from the paper's row in the list, so opening a paper asks the site for nothing but its PDF. A paper whose every page has the court's own text offers nothing: it is not a reading to correct. */
const showOpen = () => {
	const paper = state.open && paperOf( state.open.id );
	opened.textContent = ! paper
		? ''
		: paper.mail
			? [ `Email from ${ sender( paper ) }`, paper.filed, paper.title ].filter( Boolean ).join( ' · ' )
			: [ paper.unread + paper.ocr + paper.edited ? readByWords( paper ) : '', paper.aside ? plural( paper.aside, 'correction set aside', 'corrections set aside' ) : '', paper.cite, paper.title, paper.pages ? plural( paper.pages, 'page', 'pages' ) : '', kindShown( paper ) && ! api.canWrite ? kindSaid( paper ) : '', trialMarked( paper ) ].filter( Boolean ).join( ' · ' );
	readTitle.textContent = paper && ! paper.mail ? [ paper.cite, paper.title ].filter( Boolean ).join( ', ' ) : '';
	readTitle.hidden = ! readTitle.textContent;
	// An account that may say what a paper is has the kind in the control that sets it; any other reads it in the line. A paper a person added to the Trial set or took out says so in the line to every account.
	kindOf.show( paper && kindShown( paper ) && api.canWrite ? paper : null );
	trialOf.show( paper && kindShown( paper ) && api.canWrite ? paper : null );
	const wordsRead = paper && paper.unread + paper.ocr + paper.edited;
	// A paper of the court's own text still offers reading again when an account may read it: a header over a scan is text too.
	correct.hidden = ! ( paper && ! paper.mail && paper.pages && ( wordsRead || ( api.canWrite && api.ocr ) ) );
	check.hidden = ! ( wordsRead && api.canWrite );
	again.show( paper && ! paper.mail ? paper.id : 0, paper ? Number( paper.unread ) || 0 : 0 );
	// While the words are open their own pane says all of this, so this side waits out of sight, in its place.
	correct.classList.toggle( 'is-away', wordsOpen() );
};

/** Sends the reader's PDF to a page, unless it is there, and titles the frame with what is in it. */
const showPage = ( id, page ) => {
	viewer.title = pageName( id, page );
	const url = fileUrl( id, page );
	const was = viewer.getAttribute( 'src' ) || '';
	if ( was === url ) {
		return;
	}
	viewer.src = url;
	// Another page of the file already showing is only a new fragment, which a PDF viewer does not follow by itself; loading it again, from the browser's own copy, opens it at the page.
	if ( was.split( '#' )[ 0 ] === url.split( '#' )[ 0 ] ) {
		viewer.contentWindow.location.reload();
	}
};

/** Fetches the open paper's words, the one time they are wanted, and swaps the list for them, in the list's place and at its size. The list is hidden, not removed, so it comes back as it was. */
const checkWords = async () => {
	const { id, page } = state.open;
	let found;
	try {
		found = await call( `/papers/${ id }/words` );
	} catch ( error ) {
		fail( readBy, error.message );
		return;
	}
	// The answer is for the paper that was open when it was asked for.
	if ( state.open?.id !== id || wordsOpen() || ! found.words.length ) {
		return;
	}
	browse.classList.add( 'is-away' );
	openWords( paperOf( id ), found.words, page, {
		onPage: ( at ) => showPage( id, at ),
		onChange: showPaper,
		// The keyboard goes back to what opened the pane, when it was in the pane: a search or another case closes the pane with the keyboard elsewhere, and it stays there.
		onClose: ( hadKeyboard ) => {
			browse.classList.remove( 'is-away' );
			showOpen();
			if ( hadKeyboard ) {
				( correct.hidden ? list : check ).focus( { preventScroll: true } );
			}
		},
	} );
	showOpen();
};

/** Draws a paper's row again where it is, when what the record says of it has changed. No row moves: each keeps its place and its height. */
const redrawPaper = () => {
	// A page OCR read can make a paper a transcript, so the kinds offered are counted again.
	kinds.fill( state.papers, state.kind );
	if ( state.query ) {
		return;
	}
	// Kept to a kind, the list is a choice of the papers, made again from them.
	if ( state.kind ) {
		redraw();
	} else {
		rows.redraw();
	}
};

/* ---- Reading scanned pages ---- */

/** True while a reading of scanned pages is being asked for: its first word then is that nothing is being read yet, which is not the end of a reading. */
let asking = false;

/** Says which page is being read, and marks its paper in the list. */
const showReading = ( progress ) => {
	const was = state.reading;
	// With live updates off no row is marked as the one being read, so the mark does not walk down the list.
	state.reading = progress && liveOn() ? progress.paper : 0;
	showProgress( progress ? 'Reading scanned pages' : '', progress?.at, progress?.of );
	if ( was && ! progress && ! asking ) {
		speak( SCANS_READ );
	}
	if ( was !== state.reading ) {
		redrawPaper();
	}
	if ( ! progress ) {
		showHeldRows();
	}
};

/** Rows OCR has changed while live updates are off, by paper: shown once the reading ends or live updates are turned on. */
const heldRows = new Map();
/** A row the scans' reading has changed: shown now, or with live updates off held until the reading ends. */
const showScanned = ( paper ) => ( liveOn() ? showPaper( paper ) : heldRows.set( paper.id, paper ) );
/** Shows the rows held while live updates were off. */
const showHeldRows = () => {
	const rows = [ ...heldRows.values() ];
	heldRows.clear();
	rows.forEach( ( paper ) => showPaper( paper ) );
};

/** A paper whose pages have changed, by OCR or by a correction: its row, and the reader's line when it is the open paper, say what the record now does. */
const showPaper = ( paper ) => {
	const index = state.papers.findIndex( ( held ) => held.id === paper.id );
	if ( index < 0 ) {
		return;
	}
	const was = state.papers[ index ];
	state.papers[ index ] = paper;
	// A search kept to a kind or the Trial set this paper has come into or gone out of found the papers as they were: it is made again, kept to the choice if any paper is still among it.
	if ( state.query && state.kind && shownBy( state.kind )( was ) !== shownBy( state.kind )( paper ) ) {
		listed();
		loadPapers().catch( listFailed );
	}
	redrawPaper();
	if ( state.open?.id === paper.id ) {
		showOpen();
	}
};

/** Keeps what a person says the open paper is, once they press "Set", or drops it, and shows the paper as the site then has it. A refusal is written in the paper's line and the control goes back to what stands. */
const setKind = ( id, kind ) => keepWord( id, `/papers/${ id }/kind`, { kind }, kindSaid );

/** Adds the open paper to the Trial set or takes it out, and shows the paper as the site then has it, as setKind() does. */
const setTrial = ( id, trial ) => keepWord( id, `/papers/${ id }/trial`, { trial }, trialSaid );

/** Sends a person's word on a paper to the route that keeps it, then shows and says the paper as the site has it; a refusal is written in the paper's line, or with another paper opened since, only said. */
const keepWord = async ( id, route, body, said ) => {
	try {
		const { paper } = await call( route, { method: 'POST', body: JSON.stringify( body ) } );
		const index = state.papers.findIndex( ( held ) => held.id === paper.id );
		if ( index >= 0 ) {
			state.papers[ index ] = paper;
			if ( state.query ) {
				// What a search found is of the papers as they were: it is made again, kept to the kind or the Trial set if any paper is still among it.
				listed();
				loadPapers().catch( listFailed );
			} else {
				redraw();
			}
		}
		if ( state.open?.id === paper.id ) {
			showOpen();
		}
		speak( `${ paper.cite || paper.title }: ${ said( paper ) }.` );
	} catch ( error ) {
		// The refusal is written in the line of the paper it is about; with another paper opened since, it is only said.
		if ( state.open?.id === id ) {
			showOpen();
			fail( opened, error.message );
		} else {
			speak( error.message, true );
		}
	}
};

/** Starts the reading of a case's scanned pages, or with no case stops the one under way. */
const startScans = ( caseId ) => {
	// An account that may not change the record has nowhere to send the words it would read.
	if ( ! api.canWrite ) {
		return;
	}
	asking = true;
	readScans( caseId, showReading, showScanned );
	asking = false;
};
const readCaseScans = () => startScans( state.caseId );

/* ---- Reading the folder ---- */

/** True while the folder's reading is only of papers read before, each waiting for the newer reader: the line then says so, not that a folder is being read for the first time. */
let rereading = false;
/** How many papers of the open case the reading under way has left with a correction set aside, said when it ends. */
let setAside = 0;
/** Whether the folder's reading has read papers the list was not told of, while live updates were off: the list is asked for whole at its next answer. */
let rowsHeld = false;

/** What one answer of the folder's reading brought: the line under the list says how far it has got, and the papers just read take their rows where they are. */
const showBatch = async ( batch ) => {
	const read = state.cases.find( ( c ) => c.id === batch.case );
	// The header on a paper can tell a case its court and its number, where its files' names said neither: the case is then named with its number, whichever case is open.
	const learned = !! read && ( read.court !== batch.court || read.number !== batch.number );
	if ( learned ) {
		Object.assign( read, { court: batch.court, number: batch.number } );
		const option = [ ...picker.options ].find( ( one ) => Number( one.value ) === read.id );
		if ( option ) {
			option.textContent = caseLabel( read );
		}
		showCase();
	}
	if ( batch.case !== state.caseId ) {
		return;
	}
	// A changed file read again without a person's correction: the correction is kept aside, and the reading says so when it ends (assets/words.js puts it back).
	setAside += batch.papers.filter( ( paper ) => paper.aside > ( paperOf( paper.id )?.aside || 0 ) ).length;
	showProgress( batch.left ? ( rereading ? READING_AGAIN : 'Reading the folder' ) : '', batch.total - batch.left, batch.total );
	if ( ! batch.left ) {
		speak( rereading ? PAPERS_READ_AGAIN : FOLDER_READ );
		if ( setAside ) {
			speak( `${ plural( setAside, 'paper has', 'papers have' ) } a correction set aside, because the PDF changed and OCR now reads the page differently. Open the paper and choose “Check the words” to put it back.` );
			setAside = 0;
		}
	}
	if ( batch.listed && read ) {
		read.listed = true;
	}
	if ( ! batch.left ) {
		showMissing( true );
	}
	// With live updates off the rows hold still while the folder is read, and take what was read once it ends.
	if ( ! liveOn() && batch.left ) {
		rowsHeld = true;
		return;
	}
	// The court's list titles and dates every paper, a case that has learned its court has every paper cited as that court's, and a paper that has learned its number takes another place: in each case the papers are asked for whole.
	if ( rowsHeld || batch.listed || learned || batch.papers.some( ( paper ) => paperOf( paper.id )?.number !== paper.number ) ) {
		rowsHeld = false;
		const { papers } = await call( '/papers', {}, `case=${ batch.case }` );
		if ( batch.case === state.caseId ) {
			state.papers = papers;
			redraw();
			showOpen();
		}
		return;
	}
	batch.papers.forEach( showPaper );
};

/** Reads what is left of a case's folder, then its scanned pages. A reading that fails says why where its progress was. */
const readCaseFolder = async ( caseId ) => {
	try {
		await readFolder( caseId, showBatch );
	} catch ( error ) {
		if ( caseId === state.caseId ) {
			fail( reading, error.message );
		}
		return;
	}
	if ( caseId === state.caseId ) {
		readCaseScans();
	}
};

/** Starts what the open case still needs read: the papers of its folder that wait, and after them its scanned pages. */
const readCase = () => {
	// Papers still on their way are another case's; their own arrival starts the reading.
	if ( state.papersOf !== state.caseId ) {
		return;
	}
	showMissing();
	const waiting = state.papers.filter( ( paper ) => paper.waiting );
	if ( api.canImport && waiting.length ) {
		rereading = waiting.every( ( paper ) => paper.again );
		// Another case's scanned pages are not read under this case's list.
		startScans( 0 );
		showProgress( rereading ? READING_AGAIN : 'Reading the folder' );
		readCaseFolder( state.caseId );
	} else {
		readCaseScans();
	}
};

/** Another case's paper does not stay open beside this case's list. */
const closePaper = () => {
	closeWords();
	hideMessage();
	viewer.hidden = false;
	viewer.removeAttribute( 'src' );
	viewer.title = NO_PAPER;
	hint.textContent = CHOOSE_A_PAPER;
	hint.hidden = false;
	state.open = null;
	showOpen();
};

/* ---- Loading ---- */

/** Shows the open case: its papers, or with words in the search box the passages that use them. A search is one request; the papers themselves are asked for only when they are not already held. */
const loadPapers = async ( fresh = false ) => {
	const asked = ++state.asked;
	const { caseId, query } = state;
	const held = ! fresh && state.papersOf === caseId;
	// Another case's list starts at every paper.
	if ( state.papersOf !== caseId ) {
		state.kind = '';
	}
	const { kind } = state;
	if ( ! caseId || ( held && ! query ) ) {
		state.papers = caseId ? state.papers : [];
		state.rows = listed();
		return draw();
	}
	// The papers are asked for whole, and kept to a kind here; a search is kept to it where it is made.
	const keptTo = kind === TRIAL_SET ? '&trial=1' : `&paper_kind=${ kind }`;
	const ask = ( words ) => call( '/papers', {}, `case=${ caseId }&q=${ encodeURIComponent( words ) }${ words && kind ? keptTo : '' }` );
	const [ fetched, found ] = await Promise.all( [ held ? null : ask( '' ), query ? ask( query ) : null ] );
	// A slower, older answer must not replace a newer one, nor one case's papers another's.
	if ( caseId !== state.caseId ) {
		return;
	}
	if ( fetched ) {
		state.papers = fetched.papers;
		state.papersOf = caseId;
	}
	// Nor a search asked for before the latest: the same search asked twice is answered by the later asking, which is of the papers as they now are.
	if ( query !== state.query || kind !== state.kind || ( query && asked !== state.asked ) ) {
		return;
	}
	state.rows = query ? found.passages : listed();
	draw();
};

const loadCases = async ( want ) => {
	state.cases = await call( '/cases' );
	picker.replaceChildren(
		...state.cases.map( ( c ) => el( 'option', { value: c.id, textContent: caseLabel( c ) } ) )
	);
	const ids = state.cases.map( ( c ) => c.id );
	const last = Number( kept( LAST_CASE_KEY ) );
	state.caseId = ids.includes( want ) ? want : ids.includes( last ) ? last : ids[ 0 ] || 0;
	picker.value = state.caseId;
	showCase();
	await loadPapers( true );
	readCase();
	keepMailCurrent();
};

/** How many times the chooser has been closed, so that an answer for a chooser since closed is told from one for the chooser that is open. */
let closings = 0;
chooser.addEventListener( 'close', () => ++closings );

/** What is said of a case just added, held until its caller has closed the chooser: said into a dialog about to close, it would be lost. */
let addedSay = '';
/** Says what addFolder() held, once the chooser is closed and the keyboard is on the case. */
const sayAdded = () => {
	if ( addedSay ) {
		speak( addedSay );
		addedSay = '';
	}
};

/**
 * Lists a folder as a case and shows it at once, every paper by its file's name; the papers are then read behind the list.
 * A folder that holds the papers of more than one case is not made a case: the chooser asks which (assets/which.js), and the answer is asked for again with the choice.
 * What is to be said of a case just made is held for sayAdded(), which the caller runs after it has closed the chooser.
 *
 * @param {string} folder The folder's full path.
 * @param {Node}   note   Where a failure is written.
 * @param {Object} pick   `{ number }` to make the case of the PDFs that carry an index number, `{ whole: true }` for every PDF; none for a folder of one case, and for a case that is read again, its own number.
 * @return {Promise<boolean|string>} True when the case is shown; false when it could not be listed, with the reason in `note`; 'asked' when the chooser now asks which case; 'dropped' when the question came after the chooser was closed, and is not asked.
 */
const addFolder = async ( folder, note, pick = {} ) => {
	note.textContent = 'Reading the folder…';
	speakProgress( note.textContent );
	const at = closings;
	addedSay = '';
	try {
		const listed = await call( '/import', { method: 'POST', body: JSON.stringify( { folder, ...pick } ) } );
		if ( listed.choose ) {
			// A chooser closed since the folder was sent, or closed and opened again for another, is not the one to ask.
			if ( at !== closings ) {
				return 'dropped';
			}
			// Only the chooser can ask: a case read again from the menu is never one the question was asked of.
			if ( ! chooser.open ) {
				throw new Error( listed.choose.message );
			}
			askWhich( listed.choose );
			return 'asked';
		}
		note.textContent = '';
		const known = state.cases.some( ( c ) => c.id === listed.case );
		// The case just listed is shown whole, not through the last search.
		search.value = '';
		state.query = '';
		closePaper();
		keep( LAST_CASE_KEY, listed.case );
		await loadCases( listed.case );
		if ( ! known && listed.only ) {
			addedSay = `Only the PDFs that carry ${ listed.only } are read.${ listed.passed ? ` ${ plural( listed.passed, 'other PDF was', 'other PDFs were' ) } passed over.` : '' }`;
		}
		return true;
	} catch ( error ) {
		fail( note, error.message );
		return false;
	}
};

/** What NYSCEF's Document List names that the open case's folder lacks, asked for when the case is shown and when its folder has been read; the count is said aloud only after a reading. A case with no such list has none to ask. A question that fails changes nothing: that nothing is lacking is said only when the route said so. */
const showMissing = async ( say = false ) => {
	const asked = state.caseId;
	const current = state.cases.find( ( c ) => c.id === asked );
	if ( ! current || 'nyscef' !== current.court || ! current.listed ) {
		notYet.clear();
		return;
	}
	let answer;
	try {
		answer = await call( '/missing', {}, `case=${ asked }` );
	} catch ( error ) {
		return;
	}
	// Another case may have been opened while this was asked.
	if ( asked === state.caseId ) {
		notYet.set( answer, say );
	}
};

/* ---- Events ---- */

/** A list that could not be fetched says why in its own place, and at once aloud: the cases, a case's papers, or what a search found. */
const listFailed = ( error ) => {
	const line = el( 'p', { className: 'lexbunker-empty' } );
	// A grid holds rows: the line stands in a plain group, as the line of an empty list does.
	list.role = 'group';
	list.removeAttribute( 'aria-activedescendant' );
	list.replaceChildren( line );
	fail( line, error.message );
};

/** Shows the case the picker is on. */
const switchCase = async () => {
	state.caseId = Number( picker.value );
	keep( LAST_CASE_KEY, state.caseId );
	showCase();
	speak( caseName.textContent );
	closePaper();
	await loadPapers();
	readCase();
	keepMailCurrent();
};
picker.addEventListener( 'change', () => switchCase().catch( listFailed ) );

/** Opens the page a line of "What your agent has read" names, in the case it is in. A case or a paper no longer on the site opens nothing. */
const openRead = async ( read ) => {
	if ( read.case_id !== state.caseId ) {
		if ( ! state.cases.some( ( c ) => c.id === read.case_id ) ) {
			return;
		}
		picker.value = read.case_id;
		await switchCase();
	}
	openPaper( read.paper, read.page || 1 );
};

let pause;
search.addEventListener( 'input', () => {
	// A search is answered in the list, so the list comes back.
	closeWords();
	clearTimeout( pause );
	pause = setTimeout( () => {
		state.query = search.value.trim();
		loadPapers().catch( listFailed );
	}, SEARCH_PAUSE );
} );

// A click chooses the row it landed on. When that row was drawn again between the press and the release, the click lands on what holds the rows instead, and the row is told by where the pointer is. A click on the list's own scrollbar lands on the list itself.
list.addEventListener( 'click', ( event ) => {
	const row = event.target.closest( '.lexbunker-row' );
	const index = row ? Number( row.id.slice( ROW_ID.length ) ) : event.target === list ? -1 : rows.at( event.clientY );
	if ( index >= 0 ) {
		choose( index );
		bringReader();
	}
} );

check.addEventListener( 'click', checkWords );

// The arrow keys walk the list from wherever the reader is, the search box included, as they do in a system search. In the words pane they belong to the words. On a select (the case, the kinds, what the open paper is) they belong to its choices.
document.addEventListener( 'keydown', ( event ) => {
	const step = { ArrowDown: 1, ArrowUp: -1 }[ event.key ];
	if ( ! step || event.defaultPrevented || moreMenu.isOpen() || ! state.rows.length || dialogOpen() || wordsOpen() || document.activeElement.matches( 'select' ) || event.metaKey || event.ctrlKey || event.altKey ) {
		return;
	}
	event.preventDefault();
	choose( Math.min( state.rows.length - 1, Math.max( 0, state.chosen + step ) ) );
} );

// "/" goes to search from anywhere but a field or the words pane, as it does on most sites with one search box, unless the reader has turned it off in the More menu.
document.addEventListener( 'keydown', ( event ) => {
	// A key the menu has answered is the menu's.
	if ( event.defaultPrevented ) {
		return;
	}
	if ( event.key === '/' && slashOn() && ! /^(INPUT|TEXTAREA|SELECT)$/.test( document.activeElement.tagName ) && ! dialogOpen() && ! wordsOpen() ) {
		event.preventDefault();
		search.focus();
	}
	// Escape puts away the nearest thing: the menu when it is open, the words pane otherwise.
	if ( event.key === 'Escape' && moreMenu.isOpen() ) {
		moreMenu.close();
	} else if ( event.key === 'Escape' && ! dialogOpen() ) {
		finishWords();
	}
} );

// The folders are walked with the arrows, Home, End and a letter; Enter or Space opens the one the keyboard is on, as a click does.
folders.addEventListener( 'keydown', ( event ) => {
	const to = event.metaKey || event.ctrlKey || event.altKey ? null : moved( folderOptions(), document.activeElement, event.key, false );
	if ( to ) {
		event.preventDefault();
		focusFolder( to );
	}
} );

// The menu has closed, with the keyboard on its button, by the time an item hears its click (menu.js).
addItem.addEventListener( 'click', showChooser );
firstButton.addEventListener( 'click', showChooser );

connectItem.addEventListener( 'click', showConnect );
helpItem.addEventListener( 'click', showHelp );
textItem.addEventListener( 'click', showText );
firstHelp.addEventListener( 'click', showHelp );
firstText.addEventListener( 'click', showText );

// The messages added, and the PDFs that came with them, take their places in the list of the case they were added to.
mailButton.addEventListener( 'click', () => {
	const current = state.cases.find( ( c ) => c.id === state.caseId );
	if ( ! current ) {
		return;
	}
	showMail( current, () => takeMail( current ) );
} );

/** Lists the case's papers again once mail has been added to it, and reads any scan that came with a message. */
const takeMail = async ( current ) => {
	const { papers } = await call( '/papers', {}, `case=${ current.id }` );
	if ( current.id === state.caseId ) {
		state.papers = papers;
		redraw();
		readCaseScans();
	}
};

let mailedTimer = 0;
/** Adds the mail of the case's kept addresses when the site says it is time, flags what came as new and says so; answers the seconds the site says to wait. */
const askKept = () => {
	const current = state.cases.find( ( c ) => c.id === state.caseId );
	if ( ! api.canMail || ! current ) {
		return Promise.resolve();
	}
	return updateKept(
		current,
		( papers, made ) => {
			// Only messages the update added are new: one the case held and was given attachments since is not.
			const fresh = papers.filter( ( paper ) => paper.mail && made.includes( paper.id ) ).map( ( paper ) => paper.id );
			noteNew( current.id, fresh );
			if ( fresh.length ) {
				speak( `${ plural( fresh.length, 'new message', 'new messages' ) } added to this case` );
			}
			return takeMail( current );
		},
		( added, completed ) => {
			const given = completed ? `attachments added to ${ plural( completed, 'message', 'messages' ) }` : '';
			mailed.textContent = `Mail: ${ [ added ? `${ added.toLocaleString() } added` : '', given ].filter( Boolean ).join( ', ' ) }`;
			// New messages are said as they are listed; attachments alone are said here.
			if ( ! added ) {
				speak( `Mail: ${ given }` );
			}
			clearTimeout( mailedTimer );
			mailedTimer = setTimeout( () => ( mailed.textContent = '' ), MAILED_SHOWN );
		}
	);
};
// Asked again while the screen is open and in view (assets/mail-watch.js); each case opened or chosen asks at once.
const keepMailCurrent = watchMail( askKept );

/** Shows how many messages are new on the Mail button, and, when any are, the menu's way to let them all go. */
const refreshNew = () => {
	const n = state.caseId && state.papers.length ? countNew( state.caseId, state.papers ) : 0;
	const said = plural( n, 'new message', 'new messages' );
	mailNew.hidden = ! n;
	mailNew.textContent = n ? n.toLocaleString() : '';
	mailButton.ariaLabel = n ? `Mail, ${ said }` : null;
	if ( n ) {
		seenItem.isConnected || ( menu.firstChild && menu.prepend( seenItem ) );
	} else {
		seenItem.remove();
	}
	return n;
};

seenItem.addEventListener( 'click', () => {
	clearNew( state.caseId );
	refreshNew();
	rows.redraw();
	speak( 'New mail marked as read.' );
} );

chooser.querySelector( 'form' ).addEventListener( 'submit', async ( event ) => {
	event.preventDefault();
	if ( addingFolder ) {
		return;
	}
	addingFolder = true;
	chooserGo.disabled = true;
	const done = await addFolder( state.folder.path, chooserNote );
	addingFolder = false;
	chooserGo.disabled = ! state.folder.pdfs;
	if ( true === done ) {
		chooser.close();
		// On the new case's papers, not back on the menu.
		list.focus( { preventScroll: true } );
		sayAdded();
	} else if ( ! done ) {
		chooserGo.focus( { preventScroll: true } );
	}
} );

/** The case chosen in the question of which: made of the PDFs that carry its number, or of every PDF in the folder. */
const addChosen = async ( pick ) => {
	if ( addingFolder ) {
		return;
	}
	addingFolder = true;
	which.busy( true );
	chooserBack.setAttribute( 'aria-disabled', 'true' );
	const done = await addFolder( chooserAsked, chooserNote, pick );
	addingFolder = false;
	which.busy( false );
	chooserBack.removeAttribute( 'aria-disabled' );
	if ( true === done ) {
		chooser.close();
		list.focus( { preventScroll: true } );
		sayAdded();
	}
};

chooserBack.addEventListener( 'click', () => {
	// While a case is being added the question stays as it is: its answer is on the way to it.
	if ( addingFolder ) {
		return;
	}
	showFolders();
	chooserGo.disabled = ! state.folder.pdfs;
	focusFolder( folderOptions()[ 0 ] );
	speak( `${ chooserTitle.textContent }. ${ chooserAbout.textContent }` );
} );

/** Removes the open case from the site, once the person has said yes: its papers, their words and corrections, and the mail added to it. The PDFs and Apple Mail are not touched. */
const removeCase = async () => {
	const current = state.cases.find( ( c ) => c.id === state.caseId );
	if ( ! current ) {
		return;
	}
	const held = state.papersOf === current.id;
	// The papers of its folder: a message added to the case is a paper too, and is said as mail.
	const papers = held ? state.papers.filter( ( paper ) => ! paper.mail ) : [];
	const corrected = correctedPages( papers.map( ( paper ) => paper.id ) );
	const yes = await askFirst( {
		title: `Remove “${ current.name }” from this site?`,
		about: [
			`Its ${ plural( held ? papers.length : current.papers, 'paper', 'papers' ) } and their words leave this site${ corrected ? `, with the ${ plural( corrected, 'page', 'pages' ) } you corrected` : '' }, and so do any mail added to the case and the list of what an agent has read of it.`,
			`The PDFs stay in ${ current.folder }, and nothing in Apple Mail changes. Adding the folder again brings the papers back${ corrected ? ', but not your corrections' : '' }.`,
		],
		go: 'Remove the case',
	} );
	if ( ! yes || ! state.cases.some( ( c ) => c.id === current.id ) ) {
		return;
	}
	// Nothing more is read or written for the case while it is being removed.
	if ( current.id === state.caseId ) {
		startScans( 0 );
	}
	await stopReading( current.id );
	try {
		await call( `/cases/${ current.id }`, { method: 'DELETE' } );
	} catch ( error ) {
		fail( reading, error.message );
		return;
	}
	closePaper();
	search.value = '';
	state.query = '';
	await loadCases( 0 );
	speak( `Removed “${ current.name }” from this site. Its PDFs are still in their folder.` );
	// The keyboard goes where the screen now begins: the next case, or the first visit's one button.
	( state.cases.length ? picker : firstButton ).focus( { preventScroll: true } );
};
removeItem.addEventListener( 'click', () => removeCase().catch( listFailed ) );

/** Lists a case's folder again and reads what is new in it, when the case is still the open one: a dialog that was filled for another case reads nothing. A case made of one index number's PDFs stays so: only those are looked for. */
const rereadFolder = async ( caseId ) => {
	const current = state.cases.find( ( c ) => c.id === state.caseId );
	if ( ! current || current.id !== caseId ) {
		return;
	}
	closeWords();
	await addFolder( current.folder, reading, current.only ? { number: current.only } : {} );
};
rereadItem.addEventListener( 'click', () => rereadFolder( state.caseId ) );
notYet.onReread( rereadFolder );

// A narrow window gives a paper's row two lines (explorer.css): when the window's width changes the height of a row, the list is laid out again at it, with the chosen row in view.
window.addEventListener( 'resize', () => {
	if ( state.rows.length && tokenPx( state.query ? HIT_HEIGHT : ROW_HEIGHT ) !== rowsTall ) {
		drawRows();
		if ( state.chosen >= 0 ) {
			rows.reveal( state.chosen );
		}
	}
} );
// The reader's text size, line length and colours (assets/text-control.js).
readOn( root );

loadCases( 0 ).catch( listFailed );

watchReads( openRead, () => state.caseId, liveOn() );
