/**
 * Showing that an agent is reading: the mark in the bar lights its three
 * slots while an answer has just been given over MCP, a line beside it says
 * what was read, and pressing that line lists everything the agent has read.
 *
 * The site writes a line for each answer a tool gives an agent over
 * MCP (includes/reads.php). This asks for the newest one every few seconds
 * while the page can be seen, and for the list when it is opened. Until
 * an agent has read something the bar is as it always was: the mark alone,
 * and nothing more to press.
 *
 * The slots' sweep is the one movement the screen has. It is the stylesheet's
 * (explorer.css); here the mark is only told when it is being read and
 * when it is not, and the sweep ends at the end of a pass, with every slot
 * dark, so it never stops half-lit. The screen says "your agent" and names no
 * maker of one: whichever agent the person connected is the one reading. Someone who asked their computer for
 * less movement sees the slots lit and still.
 */
import { api, call } from './rest.js';
import { el } from './dom.js';
import { voice, speak } from './speak.js';

/** Seconds after an answer during which the agent counts as reading. */
const READING_S = 8;
/** Milliseconds between two asks while something is happening. */
const ASK_MS = 3000;
/** Milliseconds between two asks once nothing has happened for a while. */
const ASK_IDLE_MS = 15000;
/** Milliseconds without an answer to the agent or a key or a press from the person, after which asking slows. */
const IDLE_AFTER_MS = 120000;
/** Milliseconds a sweep is given to reach the end of its pass before it is ended anyway. */
const SETTLE_MS = 2000;
/** How many lines the list shows: all that the site keeps. */
const LISTED = 500;
/** How the list writes a moment. */
const WHEN = { month: 'short', day: 'numeric', hour: 'numeric', minute: '2-digit' };

const SVG = 'http://www.w3.org/2000/svg';
/** The three slots of the mark, in the mark's own drawing (assets/logo.svg): where each is, left to right. */
const SLOTS = [ [ 102, 172 ], [ 138, 161 ], [ 174, 150 ] ];

const slot = ( [ x, y ], index ) => {
	const rect = document.createElementNS( SVG, 'rect' );
	Object.entries( { x, y, width: 26, height: 12, class: `lexbunker-slot is-${ index + 1 }` } ).forEach( ( [ name, value ] ) => rect.setAttribute( name, value ) );
	return rect;
};
const slots = document.createElementNS( SVG, 'svg' );
slots.setAttribute( 'viewBox', '34 96 192 192' );
slots.setAttribute( 'class', 'lexbunker-slots' );
slots.setAttribute( 'aria-hidden', 'true' );
slots.append( ...SLOTS.map( slot ) );

/** The line beside the mark: what the agent is reading or when it last read, and the way to the list. Not there until an agent has read something. */
const line = el( 'button', { className: 'lexbunker-agent-line', type: 'button', hidden: true } );
line.setAttribute( 'aria-haspopup', 'dialog' );

/**
 * The mark as the bar holds it, with its slots and its line.
 *
 * @param {HTMLElement} mark The mark itself, as the explorer draws it.
 * @return {HTMLElement} What goes in the bar in the mark's place.
 */
export const agentMark = ( mark ) => el( 'span', { className: 'lexbunker-agent' }, [ el( 'span', { className: 'lexbunker-agent-mark' }, [ mark, slots ] ), line ] );

const title = el( 'h2', { id: 'lexbunker-reads-title', textContent: 'What your agent has read' } );
const about = el( 'p', {
	id: 'lexbunker-reads-about',
	textContent: 'A line for each answer this site gave your agent. Only what was asked is kept, not the answer, and the list stays on this site.',
} );
const rows = el( 'ol', { className: 'lexbunker-reads-list' } );
const none = el( 'p', { className: 'lexbunker-reads-none', textContent: 'Your agent has read nothing yet.', hidden: true } );
const said = el( 'span', { className: 'lexbunker-said' } );
const clear = el( 'button', { className: 'lexbunker-button', type: 'button', textContent: 'Clear the list', hidden: ! api.canWrite } );
const keepIt = el( 'button', { className: 'lexbunker-button', type: 'button', textContent: 'Keep it', hidden: true } );
const clearIt = el( 'button', { className: 'lexbunker-button is-primary', type: 'button', textContent: 'Clear it', hidden: true } );
const close = el( 'button', { className: 'lexbunker-button', type: 'button', textContent: 'Close', onclick: () => reads.close() } );

/** The list, as a dialog for the explorer to place. */
export const reads = el( 'dialog', { className: 'lexbunker-dialog lexbunker-reads' }, [
	el( 'form', { method: 'dialog' }, [
		title,
		about,
		el( 'div', { className: 'lexbunker-reads-box' }, [ rows, none ] ),
		el( 'div', { className: 'lexbunker-dialog-row' }, [ said, clear, keepIt, clearIt, close ] ),
		voice(),
	] ),
] );
reads.setAttribute( 'aria-labelledby', title.id );
reads.setAttribute( 'aria-describedby', about.id );

/** What the explorer does with a line that is one page of one paper: opens it. Given by watchReads(). */
let openRead = () => {};
/** The newest line the site has told of, and whether the mark is lit for it. */
let last = null;
let reading = false;
let settle = 0;
/** When something last happened: an answer to the agent, or a key or a press from the person. */
let stirred = Date.now();
let timer = 0;

const lessMotion = () => window.matchMedia( '(prefers-reduced-motion: reduce)' ).matches;

/** Writes the line beside the dialog's buttons and says it aloud, a refusal at once. */
const say = ( text, failed = false ) => {
	said.textContent = text;
	said.classList.toggle( 'is-failed', failed );
	speak( text, failed );
};

/** How long ago, in words: "less than a minute ago", "3 minutes ago", "2 hours ago", or the day. */
const ago = ( seconds, at ) => {
	const minutes = Math.floor( seconds / 60 );
	const hours = Math.floor( minutes / 60 );
	if ( minutes < 1 ) {
		return 'less than a minute ago';
	}
	if ( hours < 1 ) {
		return minutes === 1 ? 'a minute ago' : `${ minutes } minutes ago`;
	}
	if ( hours < 24 ) {
		return hours === 1 ? 'an hour ago' : `${ hours } hours ago`;
	}
	return new Date( at * 1000 ).toLocaleDateString( undefined, { month: 'long', day: 'numeric' } );
};

/** Who a line is about, as the screen says it. */
const WHO = 'Your agent';

/** What a line says the agent did, as a sentence about now: a page it read is being read. */
const doing = ( read ) => ( read.tool === 'document' ? `${ WHO } is reading ${ read.said.replace( /^read /, '' ) }` : `${ WHO } ${ read.said }` );

/** Ends the sweep: at once, or for a mark still sweeping, at the end of its pass. */
const darken = () => {
	clearTimeout( settle );
	settle = 0;
	slots.parentNode?.parentNode?.classList.remove( 'is-reading' );
};

slots.addEventListener( 'animationiteration', ( event ) => {
	// Every slot is dark where a pass ends, so that is where a sweep stops.
	if ( ! reading && event.target === slots.lastElementChild ) {
		darken();
	}
} );

/** Lights the mark or lets it go dark, and writes the line beside it, from the newest line the site told of. */
const show = ( seconds ) => {
	const holder = slots.parentNode?.parentNode;
	const now = last !== null && seconds !== null && seconds <= READING_S;
	if ( ! holder ) {
		return;
	}
	if ( now && ! reading ) {
		clearTimeout( settle );
		settle = 0;
		holder.classList.add( 'is-reading' );
		// Said once as the agent starts, not for every page it then reads.
		speak( `${ WHO } is reading.` );
	} else if ( ! now && reading ) {
		if ( lessMotion() ) {
			darken();
		} else {
			settle = setTimeout( darken, SETTLE_MS );
		}
	}
	reading = now;
	line.hidden = last === null;
	line.textContent = last === null ? '' : now ? doing( last ) : `${ WHO } last read ${ ago( seconds, last.at ) }`;
	if ( last === null ) {
		darken();
	}
};

/** How long until the next ask: soon while the agent or the person is at work, seldom otherwise. */
const pause = () => ( Date.now() - stirred < IDLE_AFTER_MS ? ASK_MS : ASK_IDLE_MS );

/** Asks the site for the newest line, shows it, and asks again after a pause. A page that cannot be seen does not ask. */
const askAgain = async () => {
	clearTimeout( timer );
	if ( document.hidden ) {
		return;
	}
	try {
		const told = await call( '/reads' );
		if ( told.last && ( ! last || told.last.id !== last.id ) ) {
			stirred = Date.now();
		}
		last = told.last;
		show( told.ago );
	} catch ( error ) {
		// A site that does not answer this time is asked again; the mark stays as it was.
	}
	timer = setTimeout( askAgain, pause() );
};

/** One line of the list: when, what, and which case. A page of a paper is a button that opens it. */
const row = ( read ) => {
	const what = `${ WHO } ${ read.said }`;
	const opens = read.paper && read.case_id;
	return el( 'li', { className: 'lexbunker-reads-row' }, [
		el( 'time', { className: 'lexbunker-reads-when', dateTime: new Date( read.at * 1000 ).toISOString(), textContent: new Date( read.at * 1000 ).toLocaleString( undefined, WHEN ) } ),
		opens
			? el( 'button', {
					className: 'lexbunker-read-link',
					type: 'button',
					textContent: what,
					onclick: () => {
						reads.close();
						openRead( read );
					},
			  } )
			: el( 'span', { className: 'lexbunker-reads-what', textContent: what } ),
		el( 'span', { className: 'lexbunker-reads-case', textContent: read.case } ),
	] );
};

/** Puts the question of clearing in the buttons' place, or takes it away. */
const asking = ( on ) => {
	clear.hidden = on || ! api.canWrite || ! rows.childElementCount;
	keepIt.hidden = ! on;
	clearIt.hidden = ! on;
};

/** Fills the list from the site. */
const fill = async () => {
	const told = await call( '/reads', {}, `rows=${ LISTED }` );
	rows.replaceChildren( ...told.rows.map( row ) );
	none.hidden = told.rows.length > 0;
	rows.hidden = told.rows.length === 0;
	asking( false );
	return told;
};

clear.addEventListener( 'click', () => {
	asking( true );
	say( `Clear all ${ rows.childElementCount.toLocaleString() } ${ rows.childElementCount === 1 ? 'line' : 'lines' }? This cannot be undone.` );
	keepIt.focus( { preventScroll: true } );
} );

keepIt.addEventListener( 'click', () => {
	asking( false );
	say( '' );
	clear.focus( { preventScroll: true } );
} );

clearIt.addEventListener( 'click', async () => {
	clearIt.disabled = true;
	try {
		await call( '/reads', { method: 'DELETE' } );
		await fill();
		last = null;
		show( null );
		say( 'The list is cleared.' );
		close.focus( { preventScroll: true } );
	} catch ( error ) {
		asking( false );
		say( error.message, true );
	}
	clearIt.disabled = false;
} );

reads.addEventListener( 'close', () => {
	asking( false );
	say( '' );
} );

/** Opens the list over the explorer, filled, with the keyboard on Close. When it closes the browser puts the keyboard back on the line that opened it. */
export const showReads = async () => {
	said.textContent = '';
	reads.showModal();
	close.focus( { preventScroll: true } );
	try {
		await fill();
	} catch ( error ) {
		say( error.message, true );
	}
};

line.addEventListener( 'click', showReads );

/**
 * Starts watching for what an agent reads.
 *
 * @param {Function} open What opens a line that is one page of one paper, given the line.
 */
export const watchReads = ( open ) => {
	openRead = open;
	const stir = () => {
		stirred = Date.now();
	};
	document.addEventListener( 'pointerdown', stir, { passive: true } );
	document.addEventListener( 'keydown', stir, { passive: true } );
	// A page that comes back into sight asks at once; one that leaves it stops asking.
	document.addEventListener( 'visibilitychange', () => {
		stir();
		askAgain();
	} );
	askAgain();
};
