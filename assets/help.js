/**
 * "Help…": the one place the screen explains itself. A dialog that says
 * what the screen is, how to do the main things on it, and what each of its
 * unusual words and abbreviations means (terms.js). It is opened from the
 * More menu, or from the first screen before a case exists, so it is reached from every screen.
 *
 * The dialog is named by its heading. Its text is longer than a window, so
 * it scrolls in a box of its own that takes the keyboard when the dialog
 * opens: the arrows, Page Down, Space, Home and End move through it, Tab
 * goes on to Close, and Escape closes it.
 */
import { api } from './rest.js';
import { el } from './dom.js';
import { TERMS } from './terms.js';

/** The main things, each with how it is done, for whoever is signed in: an account is told only of what it may do. */
const WAYS = [
	[ 'Read a paper', 'Once a case is added, choose it in the list. The up and down arrow keys move through the list, and the paper you choose opens to read.' ],
	[ 'Find words', 'Once a case is added, type them in the search box. Every page that uses them is listed with its citation. Choose one to open the paper at that page. The / key goes to the search box, and More can turn that key off.' ],
	[ 'Change how text is shown', 'Choose “Text and colours…”, under the button on the first screen or in More once a case is added. It can make the text of a message, Help and the words OCR read larger and its lines shorter, and show the screen in other colours. The choice is kept in this browser. The PDFs keep their own colours.' ],
	api.canWrite && [ 'Check a scanned page', 'Open a paper that was read by OCR and choose “Check the words” under it. The words OCR read are shown beside each page, to correct where they are wrong.' ],
	api.canImport && [ 'Add a case', 'Choose “Choose a folder…” on the first screen, or later open More and choose “Add a case…”, then open the folder that holds the case’s PDFs. The files stay where they are. A folder that holds the papers of more than one case, as Downloads does, asks which. A case chosen so is the PDFs in that folder and the folders directly inside it whose NYSCEF names carry its index number, with its Document List, which is found by its first page. Every other PDF is passed over. To find the list, LexBunker looks at the first page of a few small PDFs and keeps nothing of the others.' ],
	api.canImport && [ 'Add new papers', 'Once a case is added, save the new PDFs into the case’s folder, then open More and choose “Read this folder again”. A case chosen by its index number looks only for PDFs that carry it.' ],
	[ 'See what is not here yet', `Once a case is added, and its folder holds NYSCEF’s Document List, a line under the list says how many papers that list names that the folder lacks. Choose it to see which. ${ api.canImport ? 'Sign in to NYSCEF yourself, download them into the folder, and read the folder again.' : 'Sign in to NYSCEF yourself and download them into the folder. An administrator of this site then reads the folder again.' } LexBunker never connects to NYSCEF.` ],
	api.canMail && [ 'Add mail', 'Once a case is added, choose Mail, give an email address, find its messages and tick the ones to add to the case.' ],
	[ 'Connect an agent', 'Once a case is added, open More and choose “Connect an agent…”. It makes the settings to paste into your agent’s app. Once an agent has read something, the bar says so at the LexBunker mark. Choose that to list everything the agent has read.' ],
].filter( Boolean );

/** Which LexBunker this is (lexbunker_version_line() in includes/updates.php), in quiet words at the foot of the More menu and of Help, where someone asking for support looks: text to read, not a control. */
export const versionLine = () => el( 'div', { className: 'lexbunker-version', textContent: api.version } );

/** A list of names, each with what is said of it. */
const named = ( pairs, className ) => el( 'dl', { className }, pairs.flatMap( ( [ name, said ] ) => [ el( 'dt', { textContent: name } ), el( 'dd', { textContent: said } ) ] ) );

const title = el( 'h2', { id: 'lexbunker-help-title', textContent: 'Help' } );
// The text scrolls here, between the heading and Close, which stay where they are.
const box = el( 'div', { className: 'lexbunker-help-box', tabIndex: 0, role: 'group' }, [
	el( 'h3', { textContent: 'What this screen is' } ),
	el( 'p', { textContent: 'LexBunker reads the PDFs in your case’s folder and makes every page searchable, each with its citation. The papers are in the list, and the one you choose opens to read.' } ),
	el( 'p', { textContent: 'The PDFs stay in their folder on this computer. If you connect a hosted agent, what it reads goes to the company that runs it.' } ),
	el( 'h3', { textContent: 'How to do the main things' } ),
	named( WAYS, 'lexbunker-help-list' ),
	el( 'h3', { textContent: 'Words used on this screen' } ),
	named( TERMS, 'lexbunker-help-list lexbunker-help-terms' ),
] );
box.setAttribute( 'aria-labelledby', title.id );
const close = el( 'button', { className: 'lexbunker-button', type: 'button', textContent: 'Close', onclick: () => help.close() } );

/** The dialog itself, for the explorer to place. */
export const help = el( 'dialog', { className: 'lexbunker-dialog lexbunker-help' }, [
	el( 'form', { method: 'dialog' }, [
		title,
		box,
		el( 'div', { className: 'lexbunker-dialog-row' }, [ versionLine(), close ] ),
	] ),
] );
help.setAttribute( 'aria-labelledby', title.id );

/** Opens the dialog over the explorer at the start of its text, with the keyboard on the text so the keys that scroll move through it. When it closes the browser puts the keyboard back where it was. */
export const showHelp = () => {
	help.showModal();
	box.scrollTop = 0;
	box.focus( { preventScroll: true } );
};
