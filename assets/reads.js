/**
 * Showing that an agent is reading: the mark in the bar lights its three
 * slots while an answer has just been given over MCP, a line beside it says
 * what was read, and pressing that line lists everything the agent has read.
 *
 * The site writes a line for each answer a tool gives an agent over
 * MCP (includes/reads.php), and keeps a row in the Presence API for a few
 * seconds after it (includes/presence.php). This asks for the newest line,
 * and whether that row is there, every few seconds while the page can be
 * seen, and for the list when it is opened. The mark is lit while the row
 * is. Until an agent has read something the bar is as it always was: the
 * mark alone, and nothing more to press.
 *
 * The slots' sweep is the one movement the screen has. It is the stylesheet's
 * (explorer.css); here the mark is only told when it is being read and
 * when it is not, and the sweep ends at the end of a pass, with every slot
 * dark, so it never stops half-lit. It makes two passes, under five seconds,
 * and an agent that reads on past them has its slots lit and still. The
 * screen says "your agent" and names no maker of one: whichever agent the
 * person connected is the one reading. Someone who asked their computer for
 * less movement sees the slots lit and still.
 *
 * The line changes on its own, so the person can turn that off (setLive(),
 * from the explorer's menu): the site is then not asked, the mark stays
 * dark, and the line says only "What your agent has read", the way to the
 * list, which is filled fresh each time it is opened.
 */
import { api, call } from './rest.js';
import { el } from './dom.js';
import { voice, speak } from './speak.js';
import { tipText, putAwayTip } from './tip.js';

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
	textContent: 'A line for each answer this site gave your agent. The list keeps what was asked and the page it led to, not the words of the answer, and it stays on this site.',
} );
// How many lines there are: the list shows a dozen of them at a time.
const counted = el( 'p', { className: 'lexbunker-reads-count', hidden: true } );
const rows = el( 'ol', { className: 'lexbunker-reads-list' } );
const none = el( 'p', { className: 'lexbunker-reads-none lexbunker-empty', textContent: 'Your agent has read nothing yet.', hidden: true } );
const said = el( 'span', { className: 'lexbunker-said' } );
// Clearing cannot be undone and is seldom wanted: it stands apart from Close, at the row's other end, and asks before it clears.
const clear = el( 'button', { className: 'lexbunker-button lexbunker-dialog-aside', type: 'button', textContent: 'Clear the list', hidden: ! api.canWrite } );
const keepIt = el( 'button', { className: 'lexbunker-button', type: 'button', textContent: 'Keep it', hidden: true } );
const clearIt = el( 'button', { className: 'lexbunker-button is-primary', type: 'button', textContent: 'Clear it', hidden: true } );
const close = el( 'button', { className: 'lexbunker-button', type: 'button', textContent: 'Close', onclick: () => reads.close() } );

/** The list, as a dialog for the explorer to place. */
export const reads = el( 'dialog', { className: 'lexbunker-dialog lexbunker-reads' }, [
	el( 'form', { method: 'dialog' }, [
		title,
		about,
		counted,
		el( 'div', { className: 'lexbunker-reads-box' }, [ rows, none ] ),
		el( 'div', { className: 'lexbunker-dialog-row' }, [ clear, said, keepIt, clearIt, close ] ),
		voice(),
	] ),
] );
reads.setAttribute( 'aria-labelledby', title.id );
reads.setAttribute( 'aria-describedby', about.id );

/** What the explorer does with a line that is one page of one paper: opens it. Given by watchReads(). */
let openRead = () => {};
/** The case the explorer has open, by id. Given by watchReads(). */
let openCase = () => 0;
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

/** How long ago, in words: "just now", "3 minutes ago", "2 hours ago", or the day. Each is short enough for the line beside the mark to hold whole. */
const ago = ( seconds, at ) => {
	const minutes = Math.floor( seconds / 60 );
	const hours = Math.floor( minutes / 60 );
	if ( minutes < 1 ) {
		return 'just now';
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
	slots.parentNode?.parentNode?.classList.remove( 'is-reading', 'is-still' );
};

slots.addEventListener( 'animationiteration', ( event ) => {
	// Every slot is dark where a pass ends, so that is where a sweep stops.
	if ( ! reading && event.target === slots.lastElementChild ) {
		darken();
	}
} );
// The last pass is made: an agent still reading keeps its slots lit and still, and one that has stopped lets them go dark.
slots.addEventListener( 'animationend', ( event ) => {
	if ( event.target !== slots.lastElementChild ) {
		return;
	}
	if ( reading ) {
		slots.parentNode?.parentNode?.classList.add( 'is-still' );
	} else {
		darken();
	}
} );

/** What the line says while it is not kept up to date: the way to the list, and nothing that could go stale. */
const NOT_LIVE = 'What your agent has read';
/** Whether the line and the mark are kept up to date as the agent reads. */
let live = true;

/** Lights the mark or lets it go dark, and writes the line beside it, from the newest line the site told of and whether the site says an agent is reading. */
const show = ( seconds, here = false ) => {
	const holder = slots.parentNode?.parentNode;
	const now = live && last !== null && seconds !== null && true === here;
	if ( ! holder ) {
		return;
	}
	if ( ! live ) {
		reading = false;
		darken();
		line.hidden = false;
		line.textContent = NOT_LIVE;
		tipText( line, NOT_LIVE, true );
		return;
	}
	if ( now && ! reading ) {
		clearTimeout( settle );
		settle = 0;
		holder.classList.add( 'is-reading' );
		// Said once as the agent starts, not for every page it then reads.
		speak( `${ WHO } is reading.` );
	} else if ( ! now && reading ) {
		if ( lessMotion() || holder.classList.contains( 'is-still' ) ) {
			darken();
		} else {
			settle = setTimeout( darken, SETTLE_MS );
		}
	}
	reading = now;
	line.hidden = last === null;
	line.textContent = last === null ? '' : now ? doing( last ) : `${ WHO } last read ${ ago( seconds, last.at ) }`;
	// Where the line is cut short, or is the mark alone in a narrow window, its tip says it whole.
	tipText( line, line.textContent, true );
	if ( last === null ) {
		darken();
	}
};

/** How long until the next ask: soon while the agent or the person is at work, seldom otherwise. */
const pause = () => ( Date.now() - stirred < IDLE_AFTER_MS ? ASK_MS : ASK_IDLE_MS );

/** Asks the site for the newest line, shows it, and asks again after a pause. A page that cannot be seen does not ask. */
const askAgain = async () => {
	clearTimeout( timer );
	if ( document.hidden || ! live ) {
		return;
	}
	try {
		const told = await call( '/reads' );
		if ( told.last && ( ! last || told.last.id !== last.id ) ) {
			stirred = Date.now();
		}
		// Turned off while the site was being asked: what it told is not shown.
		if ( ! live ) {
			return;
		}
		last = told.last;
		show( told.ago, told.reading );
	} catch ( error ) {
		// A site that does not answer this time is asked again; the mark stays as it was.
	}
	timer = setTimeout( askAgain, pause() );
};

const two = ( n ) => String( n ).padStart( 2, '0' );
/** A moment as every list on the screen writes one, by this computer's clock: "2031-03-10 14:32". */
const moment = ( at ) => {
	const when = new Date( at * 1000 );
	return `${ when.getFullYear() }-${ two( when.getMonth() + 1 ) }-${ two( when.getDate() ) } ${ two( when.getHours() ) }:${ two( when.getMinutes() ) }`;
};

/** What was cut short where it stands says itself whole in its tip. */
const tipped = ( node ) => {
	tipText( node, node.textContent, true );
	return node;
};

/** One line of the list: when, and what the agent did, which the heading already says is the agent's doing. A page of a paper is a button that opens it. The case is said only when it is not the one open, which most lines are about. */
const row = ( read ) => {
	const what = read.said.charAt( 0 ).toUpperCase() + read.said.slice( 1 );
	const opens = read.paper && read.case_id;
	return el( 'li', { className: 'lexbunker-reads-row' }, [
		el( 'time', { className: 'lexbunker-reads-when', dateTime: new Date( read.at * 1000 ).toISOString(), textContent: moment( read.at ) } ),
		tipped( opens
			? el( 'button', {
					className: 'lexbunker-read-link',
					type: 'button',
					textContent: what,
					onclick: () => {
						reads.close();
						openRead( read );
					},
			  } )
			: el( 'span', { className: 'lexbunker-reads-what', textContent: what } ) ),
		tipped( el( 'span', { className: 'lexbunker-reads-case', textContent: read.case_id === openCase() ? '' : read.case } ) ),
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
	counted.hidden = told.rows.length === 0;
	counted.textContent = told.rows.length === 1 ? '1 line' : `${ told.rows.length.toLocaleString() } lines, the newest first`;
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
	// The line's own tip does not come up over the list it opened.
	putAwayTip();
	reads.showModal();
	close.focus( { preventScroll: true } );
	try {
		await fill();
		// How much there is, said as the list is: only a few of its lines are in sight.
		speak( counted.hidden ? none.textContent : counted.textContent );
	} catch ( error ) {
		say( error.message, true );
	}
};

line.addEventListener( 'click', showReads );

/**
 * Keeps the line and the mark up to date as the agent reads, or stops.
 *
 * @param {boolean} on Whether they are kept up to date.
 */
export const setLive = ( on ) => {
	live = on;
	if ( on ) {
		line.hidden = last === null;
		askAgain();
	} else {
		clearTimeout( timer );
		show( null );
	}
};

/**
 * Starts watching for what an agent reads.
 *
 * @param {Function} open    What opens a line that is one page of one paper, given the line.
 * @param {Function} current What says which case is open, by its id.
 * @param {boolean}  on      Whether the line and the mark are kept up to date (setLive()).
 */
export const watchReads = ( open, current, on = true ) => {
	openRead = open;
	openCase = current;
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
	setLive( on );
};
