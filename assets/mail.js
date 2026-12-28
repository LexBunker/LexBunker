/**
 * "Mail": a dialog that finds, in Apple Mail on this Mac, the messages
 * from, to or copied to one address, and adds to the open case the ones the
 * person ticks. What is found is shown and forgotten; only a ticked message
 * is kept (includes/mail.php). Nothing is ticked to begin with.
 *
 * The messages found are one stop for Tab and are walked with the arrow
 * keys; Space ticks the one the keyboard is on. A conversation of several
 * messages has one button that ticks all of it, and a button above the list
 * ticks every message listed that can be added, or unticks them when all
 * are ticked. A message already in the case, or not on this Mac, is left as
 * it is by both. What the dialog writes under the list is also said aloud.
 *
 * This file also makes the reader's view of a message already in the case
 * (`message`), which the explorer shows in the PDF's place.
 */
import { call } from './rest.js';
import { el } from './dom.js';
import { voice, speak, speakProgress } from './speak.js';
import { ask } from './ask.js';
import { moved } from './rove.js';
import { tipText } from './tip.js';

/** Messages one request adds, as the site allows (LEXBUNKER_MAIL_BATCH in includes/mail.php). */
const BATCH = 25;
/** The three places an address can stand on a message, as the site names them and as the dialog does. */
const ROLES = [ [ 'from', 'From' ], [ 'to', 'To' ], [ 'cc', 'Cc' ] ];

const plural = ( n, one, many ) => `${ n.toLocaleString() } ${ n === 1 ? one : many }`;
/** A person as a row names them: by name, or by address when the message gives none. */
const who = ( one ) => ( one ? one.name || one.address : '' );

/* ---- The dialog ---- */

const title = el( 'h2', { id: 'lexbunker-mail-title', textContent: 'Mail' } );
const about = el( 'p', { id: 'lexbunker-mail-about', textContent: 'Find mail to or from an address. Only the messages you tick are added to this case, except the mail of the addresses kept up to date, which is added without asking; nothing else is kept.' } );
const address = el( 'input', { className: 'lexbunker-field', type: 'text', inputMode: 'email', required: true, autocomplete: 'off', spellcheck: false, placeholder: 'name@example.com', id: 'lexbunker-mail-address' } );
// What else the field takes, said under it in the dialog's own words: a field's own hint cannot go onto a second line, and a narrow field would cut it short.
const addressHint = el( 'p', { className: 'lexbunker-mail-hint', id: 'lexbunker-mail-address-hint', textContent: 'Several addresses with commas between them, or @example.com for everyone there.' } );
address.setAttribute( 'aria-describedby', addressHint.id );
// Left empty, Apple Mail on this Mac is looked through; a path names a mailbox exported from any mail program instead.
const source = el( 'input', { className: 'lexbunker-field', type: 'text', autocomplete: 'off', spellcheck: false, placeholder: 'Apple Mail, or a mailbox file’s path', id: 'lexbunker-mail-box' } );
const keyword = el( 'input', { className: 'lexbunker-field', type: 'text', autocomplete: 'off', placeholder: 'Any', id: 'lexbunker-mail-keyword' } );
const roleBoxes = ROLES.map( ( [ value ] ) => el( 'input', { type: 'checkbox', value, checked: true } ) );
const since = el( 'input', { className: 'lexbunker-field', type: 'date', id: 'lexbunker-mail-since' } );
const until = el( 'input', { className: 'lexbunker-field', type: 'date', id: 'lexbunker-mail-until' } );
const find = el( 'button', { className: 'lexbunker-button', type: 'submit', textContent: 'Find messages' } );
const found = el( 'div', { className: 'lexbunker-found', role: 'group', ariaLabel: 'Messages found' } );
// Always there, so the list under it stays put; it can be pressed once a search lists a message that can be added.
const all = el( 'button', { className: 'lexbunker-button lexbunker-found-all', type: 'button', textContent: 'Tick all messages', disabled: true } );
// Always there, beside that button, so a count and a refusal come and go without moving the list under them.
const note = el( 'p', { className: 'lexbunker-mail-note' } );
// Said beside the button that does it: a message added is one an agent can read.
const reads = el( 'p', { className: 'lexbunker-mail-reads', id: 'lexbunker-mail-reads', textContent: 'If you have connected an agent, it can read every message you add, by ticking, with Update or automatically for the kept addresses. What a hosted agent reads goes to the company that runs it. Leave out mail with your own lawyer unless you mean it to be read.' } );
const add = el( 'button', { className: 'lexbunker-button is-primary', type: 'button', textContent: 'Add messages', disabled: true } );
add.setAttribute( 'aria-describedby', reads.id );
// Update adds mail for the addresses the case has been searched for; what it leaves out is the choice beside it.
const update = el( 'button', { className: 'lexbunker-button', type: 'button', textContent: 'Update' } );
tipText( update, 'Add the mail available for the addresses kept up to date in this case' );
const quiet = el( 'input', { type: 'checkbox' } );
quiet.addEventListener( 'change', () => saveChoice( { skip_automated: quiet.checked } ) );
const kept = el( 'button', { className: 'lexbunker-button', type: 'button', textContent: 'Kept addresses' } );
const updating = el( 'div', { className: 'lexbunker-mail-update lexbunker-dialog-aside' }, [ update, kept, el( 'label', {}, [ quiet, 'Leave out automated notices' ] ) ] );
const close = el( 'button', { className: 'lexbunker-button', type: 'button', textContent: 'Close', onclick: () => mail.close() } );
const asking = el( 'form', { className: 'lexbunker-mail-ask' }, [
	el( 'label', { htmlFor: address.id, textContent: 'Address' } ),
	address,
	addressHint,
	el( 'fieldset', { className: 'lexbunker-mail-roles' }, [
		el( 'legend', { textContent: 'On a message, the address is' } ),
		...ROLES.map( ( [ , label ], i ) => el( 'label', {}, [ roleBoxes[ i ], label ] ) ),
	] ),
	el( 'label', { htmlFor: source.id, textContent: 'In' } ),
	source,
	el( 'label', { htmlFor: keyword.id, textContent: 'Words' } ),
	keyword,
	el( 'label', { htmlFor: since.id, textContent: 'Since' } ),
	since,
	el( 'label', { htmlFor: until.id, textContent: 'Until' } ),
	until,
	find,
] );

// Everything over the last row is one box, which scrolls when the window is too short for it: the row that closes the dialog stays on screen.
const body = el( 'div', { className: 'lexbunker-mail-body' }, [ title, about, asking, el( 'div', { className: 'lexbunker-found-head' }, [ all, note ] ), found, reads ] );
const lastRow = el( 'div', { className: 'lexbunker-dialog-row' }, [ updating, close, add ] );
/** The dialog itself, for the explorer to place. */
export const mail = el( 'dialog', { className: 'lexbunker-dialog lexbunker-mail' }, [ body, lastRow, voice() ] );
mail.setAttribute( 'aria-labelledby', title.id );
mail.setAttribute( 'aria-describedby', about.id );

/** The case the dialog was opened for, what was last found for it, and what to do once messages are added. */
const open = { caseId: 0, asked: null, messages: [], onAdded: null };

/** Whether Find, Add or Update is at work. One works at a time, and every button that would begin another reads this. */
let working = false;
/** How many times the dialog has been closed. Work begun before a close leaves the page alone after it: the dialog may be open again, for another case. */
let closings = 0;

/** Lets the buttons that begin work be pressed, or not while there is some. */
const lock = () => {
	find.disabled = kept.disabled = working;
	update.disabled = working || keptLocked;
	count();
};

/**
 * Begins a piece of work: the buttons wait until end() is given what this
 * returns. The case and what to tell of the papers added are kept as they
 * are now, so that work which outlasts the dialog still goes to the case it
 * was begun for; `left()` says the dialog has closed since.
 *
 * @return {{caseId: number, onAdded: Function|null, left: Function}}
 */
const begin = () => {
	const at = closings;
	working = true;
	lock();
	return { caseId: open.caseId, onAdded: open.onAdded, left: () => at !== closings };
};

/** Ends a piece of work, unless the dialog closed under it: closing ended it already. */
const end = ( mine ) => {
	if ( ! mine.left() ) {
		working = false;
		lock();
	}
};

/** Writes the line under the list and says it aloud, a refusal at once. */
const say = ( text, failed = false ) => {
	note.textContent = text;
	note.classList.toggle( 'is-failed', failed );
	speak( text, failed );
};

/** The boxes in the list that the arrow keys walk: those of the messages that can be added. */
const boxes = () => [ ...found.querySelectorAll( 'input[type="checkbox"]:not(:disabled)' ) ];
/** The tick boxes of the messages that can be added. */
const canAdd = () => boxes().filter( ( box ) => box.closest( '.lexbunker-found-row' ) );
const ticked = () => canAdd().filter( ( box ) => box.checked );

/** Says on the button how many messages it would add, and lets it be pressed only when there are some; says on the button above the list what it would do to the messages listed that can be added. */
const count = () => {
	const can = canAdd().length;
	const n = ticked().length;
	add.textContent = n ? `Add ${ plural( n, 'message', 'messages' ) }` : 'Add messages';
	add.disabled = ! n || working;
	const some = `${ can === 1 ? 'the' : 'all' } ${ plural( can, 'message', 'messages' ) }`;
	all.textContent = can ? ( n === can ? `Untick ${ some }` : `Tick ${ some } listed that can be added` ) : 'Tick all messages';
	all.disabled = ! can;
};

/** Puts the keyboard's one stop in the list on a box. */
const stopAt = ( box ) => {
	found.querySelectorAll( 'input[type="checkbox"]' ).forEach( ( other ) => ( other.tabIndex = other === box ? 0 : -1 ) );
};

/** What a row says a message lacks, or that the case has it. */
const flagOf = ( message ) => {
	if ( message.paper ) {
		return 'in this case';
	}
	if ( message.refused ) {
		return 'on the never-add list';
	}
	if ( message.on_disk === 'absent' ) {
		return 'not downloaded in Mail';
	}
	return message.on_disk === 'partial' && message.attachments ? 'not downloaded in Mail' : '';
};

/** A message found, as one row: a box to tick, then when, who, what, and what there is to flag. The whole row is the box's label. */
const row = ( message, thread ) => {
	const flag = flagOf( message );
	const cannot = !! message.paper || !! message.refused || message.on_disk === 'absent';
	const box = el( 'input', { type: 'checkbox', value: message.id, disabled: cannot, checked: !! message.paper, tabIndex: -1 } );
	box.dataset.thread = message.thread;
	const people = [ who( message.from ), who( message.to ) + ( message.others ? ` +${ message.others }` : '' ) ].filter( Boolean ).join( ' to ' );
	const subject = el( 'span', { className: 'lexbunker-found-subject', textContent: message.subject || '(no subject)' } );
	tipText( subject, message.subject, true );
	const parts = [
		box,
		el( 'span', { className: 'lexbunker-found-sent', textContent: message.sent } ),
		el( 'span', { className: 'lexbunker-found-who', textContent: people } ),
		subject,
		el( 'span', { className: 'lexbunker-found-flag', textContent: [ message.attachments ? plural( message.attachments, 'attachment', 'attachments' ) : '', flag ].filter( Boolean ).join( ', ' ) } ),
	];
	tipText( parts[ 2 ], people, true );
	const line = el( 'label', { className: 'lexbunker-found-row' }, parts );
	// A conversation's first row offers the rest of it.
	if ( thread > 1 ) {
		const rest = el( 'button', { className: 'lexbunker-link', type: 'button', textContent: `Tick all ${ thread }`, ariaLabel: `Tick all ${ thread } messages of this conversation` } );
		rest.addEventListener( 'click', ( event ) => {
			event.preventDefault();
			const same = boxes().filter( ( other ) => other.dataset.thread === box.dataset.thread );
			const every = same.every( ( other ) => other.checked );
			same.forEach( ( other ) => ( other.checked = ! every ) );
			count();
			speak( `${ plural( ticked().length, 'message', 'messages' ) } ticked` );
		} );
		return el( 'div', { className: 'lexbunker-found-thread' }, [ line, rest ] );
	}
	return line;
};

/** Lists what was found, a conversation's messages together and the newest conversation first, and says how much there is. */
const show = ( answer ) => {
	open.messages = answer.messages;
	const threads = new Map();
	answer.messages.forEach( ( message ) => {
		// A message Mail put in no conversation is one of its own.
		const key = message.thread || `m${ message.id }`;
		threads.set( key, [ ...( threads.get( key ) || [] ), message ] );
	} );
	const rows = [];
	threads.forEach( ( held ) => {
		const can = held.filter( ( message ) => ! message.paper && ! message.refused && message.on_disk !== 'absent' ).length;
		held.forEach( ( message, i ) => rows.push( row( message, i === 0 ? can : 0 ) ) );
	} );
	found.replaceChildren( ...( rows.length ? rows : [ el( 'p', { className: 'lexbunker-empty', textContent: open.mailbox ? 'That mailbox holds no message like that.' : 'Mail on this Mac holds no message like that.' } ) ] ) );
	found.scrollTop = 0;
	// The first message that can be ticked: one already in the case, or not on this Mac, cannot take the keyboard.
	stopAt( boxes()[ 0 ] );
	count();
	const held = answer.messages.filter( ( message ) => message.paper ).length;
	const barred = answer.messages.filter( ( message ) => message.refused && ! message.paper ).length;
	say(
		[
			rows.length ? plural( answer.messages.length, 'message', 'messages' ) + ( answer.more ? ', the newest. Narrow the days to see the rest' : '' ) : '',
			held ? `${ held } already in this case` : '',
			barred ? `${ plural( barred, 'message', 'messages' ) } name${ barred === 1 ? 's' : '' } an address this case never adds, so cannot be added` : '',
		].filter( Boolean ).join( '. ' )
	);
};

/** What the form asks for, as the route takes it. */
const query = () =>
	[
		`case=${ open.caseId }`,
		`address=${ encodeURIComponent( address.value.trim() ) }`,
		...ROLES.map( ( [ value ], i ) => `${ value }=${ roleBoxes[ i ].checked ? 1 : 0 }` ),
		`since=${ since.value }`,
		`until=${ until.value }`,
		`keyword=${ encodeURIComponent( keyword.value.trim() ) }`,
		`mailbox=${ encodeURIComponent( source.value.trim() ) }`,
	].join( '&' );

asking.addEventListener( 'submit', async ( event ) => {
	event.preventDefault();
	const mine = begin();
	say( source.value.trim() ? 'Looking through the mailbox…' : 'Looking through Mail…' );
	try {
		open.mailbox = source.value.trim();
		open.asked = { address: address.value.trim(), roles: ROLES.map( ( [ value ] ) => value ).filter( ( value, i ) => roleBoxes[ i ].checked ) };
		const answer = await call( '/mail/find', {}, query() );
		// Closing forgets what was found, so an answer that comes after it is not listed.
		if ( ! mine.left() ) {
			show( answer );
		}
	} catch ( error ) {
		if ( ! mine.left() ) {
			found.replaceChildren();
			count();
			say( error.message, true );
		}
	}
	end( mine );
} );

found.addEventListener( 'change', count );
// Ticks every message listed that can be added, or unticks them when all are ticked, and says how many are ticked.
all.addEventListener( 'click', () => {
	const every = ticked().length === canAdd().length;
	canAdd().forEach( ( box ) => ( box.checked = ! every ) );
	count();
	speak( `${ plural( ticked().length, 'message', 'messages' ) } ticked` );
} );
found.addEventListener( 'focusin', ( event ) => event.target.matches( 'input[type="checkbox"]' ) && stopAt( event.target ) );
// The arrows, Home and End walk the boxes; a letter is not a way to a message, so only those keys move.
found.addEventListener( 'keydown', ( event ) => {
	if ( ! [ 'ArrowDown', 'ArrowUp', 'Home', 'End' ].includes( event.key ) || ! event.target.matches( 'input[type="checkbox"]' ) ) {
		return;
	}
	const to = moved( boxes(), event.target, event.key, false );
	if ( to ) {
		event.preventDefault();
		stopAt( to );
		to.focus();
	}
} );

add.addEventListener( 'click', async () => {
	// Mail numbers its messages; a message of an exported mailbox goes by a short name.
	const ids = ticked().map( ( one ) => ( open.mailbox ? one.value : Number( one.value ) ) );
	const tally = { added: 0, kept: 0, barred: 0, failed: [], papers: [] };
	// The mailbox and the address are the ones the messages were found with, whatever the dialog holds by the time a later batch is sent.
	const mailbox = open.mailbox || '';
	const asked = open.asked;
	const mine = begin();
	try {
		// A dialog closed while it adds sends no further batch: what is added is what was sent.
		for ( let at = 0; at < ids.length && ! mine.left(); at += BATCH ) {
			say( `Adding, ${ at.toLocaleString() } of ${ ids.length.toLocaleString() }…` );
			const did = await call( '/mail/add', { method: 'POST', body: JSON.stringify( { case: mine.caseId, ids: ids.slice( at, at + BATCH ), mailbox, ...asked } ) } );
			tally.added += did.added.length;
			tally.kept += did.kept;
			tally.barred += did.refused;
			tally.failed.push( ...did.failed );
			tally.papers.push( ...did.papers );
		}
	} catch ( error ) {
		if ( ! mine.left() ) {
			say( error.message, true );
		}
	}
	// The dialog closed meanwhile: the case's list is told what was added, and the dialog, which may be open again for another case, is left as it is.
	if ( mine.left() ) {
		if ( tally.papers.length ) {
			mine.onAdded?.( tally.papers );
		}
		return;
	}
	// What was added is in the case, so its rows say so; the list is asked for again, which also brings a failure's row back as it was.
	if ( tally.added || tally.kept || tally.barred ) {
		mine.onAdded?.( tally.papers );
		try {
			const said = note.classList.contains( 'is-failed' ) ? note.textContent : '';
			const answer = await call( '/mail/find', {}, query() );
			if ( mine.left() ) {
				return;
			}
			show( answer );
			const lacking = tally.papers.filter( ( paper ) => paper.mail?.absent ).length;
			say(
				[
					said,
					`${ plural( tally.added, 'message', 'messages' ) } added to this case`,
					tally.barred ? `${ plural( tally.barred, 'message', 'messages' ) } not added for naming an address this case never adds` : '',
					lacking ? `${ plural( lacking, 'message', 'messages' ) } came without attachments Mail has not downloaded` : '',
					tally.failed.length ? `${ plural( tally.failed.length, 'message', 'messages' ) } could not be added: ${ tally.failed[ 0 ].why }` : '',
				].filter( Boolean ).join( '. ' ),
				!! said || tally.failed.length > 0
			);
		} catch ( error ) {
			if ( mine.left() ) {
				return;
			}
			say( error.message, true );
		}
	} else if ( tally.failed.length ) {
		say( `${ plural( tally.failed.length, 'message', 'messages' ) } could not be added: ${ tally.failed[ 0 ].why }`, true );
	}
	end( mine );
} );

/** One address's line of the result Update gives. */
/** What an update says of the messages already in the case that were given attachments they lacked, from Mail or an export; nothing when there were none. */
const completedSaid = ( completed ) => ( completed ? `Missing attachments were added to ${ plural( completed, 'message', 'messages' ) } already in the case.` : '' );

const updatedRow = ( address, added ) => el( 'p', { className: 'lexbunker-updated', textContent: `${ address }: ${ plural( added, 'message', 'messages' ) } added` } );

/**
 * Adds the mail of one kept address, a batch at a time, and tells each batch to `onBatch`.
 *
 * @param {number}   caseId  The case.
 * @param {string}   one     The address.
 * @param {string}   mailbox The exported mailbox to look in, or '' for Apple Mail.
 * @param {boolean}  skip    Whether to leave out automated notices.
 * @param {Function} onBatch Called with what each request answered.
 */
const addFor = async ( caseId, one, mailbox, skip, onBatch ) => {
	for ( let offset = 0, more = true; more; ) {
		const did = await call( '/mail/update', { method: 'POST', body: JSON.stringify( { case: caseId, address: one, mailbox, skip_automated: skip, offset } ) } );
		onBatch( did );
		offset = did.next;
		more = did.more;
	}
};

update.addEventListener( 'click', async () => {
	const tally = { added: 0, completed: 0, held: 0, left: 0, barred: 0, failed: [], papers: [], perAddress: [] };
	// The kept addresses have an Update of their own, which waits for this one.
	const mine = begin();
	const mailbox = source.value.trim();
	const skip = quiet.checked;
	try {
		// The automatic update adds the same mail, so this one waits for it: the two never add one message at once.
		if ( automatic.running ) {
			say( 'Waiting for the automatic update to end…' );
			await automatic.turn;
		}
		const { addresses } = mine.left() ? { addresses: [] } : await call( '/mail/saved', {}, `case=${ mine.caseId }` );
		for ( const [ at, one ] of addresses.entries() ) {
			// A dialog closed while it updates begins no further address.
			if ( mine.left() ) {
				break;
			}
			let added = 0;
			await addFor( mine.caseId, one, mailbox, skip, ( did ) => {
				added += did.added;
				tally.completed += did.completed;
				tally.held += did.held + did.kept;
				tally.left += did.left_out;
				tally.barred += did.refused;
				tally.failed.push( ...did.failed );
				tally.papers.push( ...did.papers );
				if ( ! mine.left() ) {
					say( `Updating ${ at + 1 } of ${ plural( addresses.length, 'address', 'addresses' ) }, ${ added.toLocaleString() } added…` );
				}
			} );
			tally.added += added;
			tally.perAddress.push( [ one, added ] );
		}
		// Closed meanwhile, the dialog is left as it is: it may be open again, for another case.
		if ( ! mine.left() ) {
			found.replaceChildren( ...( tally.perAddress.length ? tally.perAddress.map( ( [ one, added ] ) => updatedRow( one, added ) ) : [ el( 'p', { className: 'lexbunker-empty', textContent: 'No address is kept up to date for this case yet. Add one under Kept addresses.' } ) ] ) );
			say(
				tally.perAddress.length
					? [
						`Added ${ tally.added.toLocaleString() } new from ${ plural( tally.perAddress.length, 'address', 'addresses' ) }. Already in the case: ${ tally.held.toLocaleString() }.`,
						completedSaid( tally.completed ),
						tally.left ? `${ plural( tally.left, 'automated notice', 'automated notices' ) } left out.` : '',
						tally.barred ? `${ plural( tally.barred, 'message', 'messages' ) } not added for naming an address this case never adds.` : '',
						tally.failed.length ? `${ plural( tally.failed.length, 'message', 'messages' ) } could not be added: ${ tally.failed[ 0 ].why }` : '',
					].filter( Boolean ).join( ' ' )
					: '',
				tally.failed.length > 0
			);
		}
	} catch ( error ) {
		// Closed meanwhile, the dialog says nothing of it.
		if ( ! mine.left() ) {
			say( error.message, true );
		}
	}
	if ( tally.papers.length ) {
		mine.onAdded?.( tally.papers );
	}
	end( mine );
} );

/* ---- The addresses kept up to date: a view of their own, in the place of everything that finds messages ---- */

const post = ( path, body ) => call( path, { method: 'POST', body: JSON.stringify( { case: open.caseId, ...body } ) } );
/** Writes one of the case's two choices. A refusal is said under the list. */
const saveChoice = ( choice ) => post( '/mail/settings', choice ).catch( ( error ) => say( error.message, true ) );

/** A day as the view writes it: "2026-03-04", or a time that begins so, as 4 March 2026 is written where the reader is. */
const DAY = { year: 'numeric', month: 'long', day: 'numeric' };
const dayOf = ( when ) => {
	const [ , year, month, day ] = /^(\d{4})-(\d{2})-(\d{2})/.exec( when || '' ) || [];
	return year ? new Date( year, month - 1, day ).toLocaleDateString( document.documentElement.lang || undefined, DAY ) : '';
};

const keptTitle = el( 'h3', { className: 'lexbunker-kept-title', id: 'lexbunker-kept-title', tabIndex: -1, textContent: 'Kept addresses' } );
keptTitle.addEventListener( 'blur', () => keptTitle.classList.remove( 'is-pointed' ) );
// Read out with each "Stop keeping", which it is about.
const keptStay = el( 'span', { id: 'lexbunker-kept-stay', textContent: 'When you stop keeping an address, the messages already added stay in this case.' } );
const keptAbout = el( 'p', { id: 'lexbunker-kept-about' }, [ 'Update adds the mail of these addresses to this case without your ticking each message, from the day under Since when one is given. If you have connected an agent, it can read every message added. ', keptStay ] );

const keepField = el( 'input', { className: 'lexbunker-field', type: 'text', inputMode: 'email', autocomplete: 'off', spellcheck: false, placeholder: 'name@example.com, or @example.com for everyone there', id: 'lexbunker-kept-field' } );
const keepBoxes = ROLES.map( ( [ value, label ] ) => el( 'label', {}, [ el( 'input', { type: 'checkbox', value, checked: true } ), label ] ) );
const keepSince = el( 'input', { className: 'lexbunker-field', type: 'date', id: 'lexbunker-kept-since' } );
const keepNow = el( 'input', { type: 'checkbox', checked: true } );
const keepAdd = el( 'button', { className: 'lexbunker-button', type: 'submit', textContent: 'Keep' } );
// Always there, so a refusal comes and goes without moving the list under it.
const keepRefused = el( 'p', { className: 'lexbunker-kept-refused', id: 'lexbunker-kept-refused' } );
const keeping = el( 'form', { className: 'lexbunker-kept-add' }, [
	el( 'label', { htmlFor: keepField.id, textContent: 'Address to keep up to date' } ),
	keepField,
	el( 'div', { className: 'lexbunker-kept-set' }, [
		el( 'fieldset', { className: 'lexbunker-kept-roles' }, [ el( 'legend', { textContent: 'Mail where it is' } ), ...keepBoxes ] ),
		el( 'label', { className: 'lexbunker-kept-since' }, [ 'Since', keepSince ] ),
	] ),
	el( 'label', { className: 'lexbunker-kept-choice' }, [ keepNow, 'Add its mail now' ] ),
	keepAdd,
	keepRefused,
] );

const keptCount = el( 'p', { className: 'lexbunker-kept-count' } );
// Last in the dialog's row of buttons, where "Add messages" is when messages are found.
const updateAll = el( 'button', { className: 'lexbunker-button', type: 'button', textContent: 'Update all', hidden: true } );
add.after( updateAll );
const keptList = el( 'ul', { className: 'lexbunker-kept-list', role: 'list' } );
keptList.setAttribute( 'aria-labelledby', keptTitle.id );
const keptNone = el( 'p', { className: 'lexbunker-kept-none lexbunker-empty', textContent: 'No address is kept up to date for this case yet.' } );
const autoBox = el( 'input', { type: 'checkbox', checked: true } );
autoBox.addEventListener( 'change', () => saveChoice( { auto: autoBox.checked } ) );
// The same choice as the box beside Update where messages are found: each follows the other.
const keptQuiet = el( 'input', { type: 'checkbox' } );
keptQuiet.addEventListener( 'change', () => {
	quiet.checked = keptQuiet.checked;
	saveChoice( { skip_automated: keptQuiet.checked } );
} );
quiet.addEventListener( 'change', () => ( keptQuiet.checked = quiet.checked ) );
// Shown only when "In" names a mailbox file, since Update then looks there and not in Apple Mail.
const keptWhere = el( 'p', { className: 'lexbunker-kept-where' } );
const keptChoices = el( 'div', { className: 'lexbunker-kept-choices' }, [
	el( 'label', { className: 'lexbunker-kept-choice' }, [ autoBox, 'Keep these addresses up to date automatically' ] ),
	el( 'label', { className: 'lexbunker-kept-choice' }, [ keptQuiet, 'Leave out automated notices' ] ),
] );
/* ---- The addresses this case never takes mail from: under the kept addresses ---- */

const neverTitle = el( 'h3', { className: 'lexbunker-never-title', id: 'lexbunker-never-title', textContent: 'Addresses to leave out' } );
const neverAbout = el( 'p', { className: 'lexbunker-never-about', id: 'lexbunker-never-about', textContent: 'A message is not added to this case, by ticking, Update or automatically, when its From, To, Cc or Bcc names one of these addresses. Use @example.com for everyone at a domain. Messages already in the case stay until you remove them.' } );
const neverField = el( 'input', { className: 'lexbunker-field', type: 'text', inputMode: 'email', autocomplete: 'off', spellcheck: false, placeholder: 'name@example.com, or @example.com for everyone there', id: 'lexbunker-never-field' } );
const neverAdd = el( 'button', { className: 'lexbunker-button', type: 'submit', textContent: 'Never add' } );
// Always there, so what was said comes and goes without moving the list under it.
const neverSaid = el( 'p', { className: 'lexbunker-never-said', id: 'lexbunker-never-said' } );
const neverList = el( 'ul', { className: 'lexbunker-never-list', role: 'list' } );
neverList.setAttribute( 'aria-labelledby', neverTitle.id );
const neverForm = el( 'form', { className: 'lexbunker-never-add' }, [ el( 'label', { htmlFor: neverField.id, textContent: 'Address to never add' } ), neverField, neverAdd ] );
const neverBox = el( 'section', { className: 'lexbunker-never' }, [ neverTitle, neverAbout, neverForm, neverSaid, neverList ] );
neverBox.setAttribute( 'aria-labelledby', neverTitle.id );

/** Says what was done to the list, or why the site refused; the field is marked when it did. */
const neverSay = ( text, failed = false ) => {
	neverSaid.textContent = text;
	neverSaid.classList.toggle( 'is-failed', failed );
	neverField.ariaInvalid = failed ? 'true' : null;
	if ( failed ) {
		neverField.setAttribute( 'aria-describedby', neverSaid.id );
	} else {
		neverField.removeAttribute( 'aria-describedby' );
	}
	speak( text, failed );
};

/** What the messages already held that name an address on the list come to, said as the site counted them. */
const heldSaid = ( n ) => ( n ? `${ plural( n, 'message', 'messages' ) } already in this case name${ n === 1 ? 's' : '' } one of them and stay. Open one and choose Remove from this case to take it out.` : '' );

/** Writes the list as rows, each with the button that takes its address off. */
const showNever = ( list, focus = '' ) => {
	neverList.replaceChildren( ...( list.length
		? list.map( ( one ) => el( 'li', { className: 'lexbunker-never-row' }, [
			el( 'span', { className: 'lexbunker-never-address', textContent: one } ),
			el( 'button', { className: 'lexbunker-button', type: 'button', textContent: 'Allow again', ariaLabel: `Allow ${ one } again`, onclick: () => changeNever( { remove: one } ) } ),
		] ) )
		: [ el( 'li', { className: 'lexbunker-empty', textContent: 'No address is on the list.' } ) ] ) );
	if ( focus ) {
		( neverList.querySelector( 'button' ) || neverField ).focus( { preventScroll: true } );
	}
};

/** Adds to the list or takes off it, as the site judges the addresses, and says what came of it. */
const changeNever = async ( change ) => {
	neverAdd.disabled = true;
	try {
		const did = await post( '/mail/never', change );
		neverField.value = '';
		showNever( did.never, change.remove ? 'row' : '' );
		const said = change.remove ? `${ change.remove } is allowed again.` : `Mail naming ${ change.add } is never added.`;
		neverSay( [ said, change.add ? heldSaid( did.held ) : '' ].filter( Boolean ).join( ' ' ) );
	} catch ( error ) {
		neverSay( error.message, true );
		neverField.focus( { preventScroll: true } );
	}
	neverAdd.disabled = false;
};
neverForm.addEventListener( 'submit', ( event ) => {
	event.preventDefault();
	changeNever( { add: neverField.value } );
} );

/** The view's parts that are always shown with it, and those shown by what the list holds. Each stands in the dialog itself, as the parts that find messages do, so the list alone gives way in a short window. */
const keptAlways = [ keptTitle, keptAbout, keeping, keptChoices, neverBox ];
const keptSometimes = [ keptCount, keptList, keptNone, keptWhere ];
[ ...keptAlways, ...keptSometimes ].forEach( ( part ) => ( part.hidden = true ) );
asking.before( keptTitle, keptAbout, keeping, keptCount, keptList, keptNone, keptChoices, keptWhere, neverBox );
const back = el( 'button', { className: 'lexbunker-button lexbunker-dialog-aside', type: 'button', textContent: 'Back to finding messages', hidden: true } );
updating.before( back );

/** Marks the last row while the box over it holds more than shows, so the rule between them is drawn as an edge that something lies under. */
const markMore = () => lastRow.classList.toggle( 'is-over-more', body.scrollHeight - body.scrollTop - body.clientHeight > 1 );
body.addEventListener( 'scroll', markMore, { passive: true } );
const sized = new ResizeObserver( markMore );
[ body, ...body.children ].forEach( ( part ) => sized.observe( part ) );

/** Everything that finds and adds messages, which the kept addresses stand in place of. */
const finding = [ about, asking, all, found, reads, updating, add ];

/** Whether the kept addresses are shown, in the place of what finds messages. */
let keptShown = false;

/** Shows the kept addresses, or what finds messages; the dialog is described by what it then shows. */
const showView = ( isKept ) => {
	keptShown = isKept;
	finding.forEach( ( part ) => ( part.hidden = isKept ) );
	keptAlways.forEach( ( part ) => ( part.hidden = ! isKept ) );
	back.hidden = updateAll.hidden = ! isKept;
	mail.setAttribute( 'aria-describedby', isKept ? keptAbout.id : about.id );
	countKept();
};

/** The rows of the list, by address: what the site last said of each, and the parts that change. */
const keptRows = new Map();
/** Rows made since the page was loaded, so each has ids of its own. */
let keptMade = 0;

/** " from March 12, 2031 on" for an address kept from a day, whose mail is counted from it; nothing for one kept whole. */
const fromOn = ( one ) => ( one.since ? ` from ${ dayOf( one.since ) } on` : '' );

/** How much of an address's mail the case holds, and the day of the newest. */
const holdsOf = ( one ) => ( one.messages_added
	? `${ plural( one.messages_added, 'message', 'messages' ) } in this case${ fromOn( one ) }, the newest from ${ dayOf( one.last_message_date ) }.`
	: `No message in this case${ fromOn( one ) }.` );

/** Whether Mail has ever been looked through for an address and held nothing: most likely it is mistyped. An address kept from a day may simply have sent nothing since. */
const noneFound = ( one ) => one.mailbox_matches === 0 && ! one.messages_added && ! one.since;

/** What Mail held of an address when it was counted, and when: from its first day on, when it has one. */
const heldOn = ( one, count, when ) => ( one.since ? `On ${ when } Mail held ${ count }${ fromOn( one ) }` : `Mail held ${ count } on ${ when }` );

/** What is known of whether the case is up to date for an address: only what was counted when Mail was last looked through for it, and the day that was. */
const stateOf = ( one ) => {
	const held = one.mailbox_matches;
	const when = dayOf( one.counted_at );
	if ( held === null ) {
		return 'Mail has not been looked through for it yet.';
	}
	if ( noneFound( one ) ) {
		return `Mail held nothing for it on ${ when }. Check the spelling.`;
	}
	if ( one.coverage === 'gap' ) {
		return `${ heldOn( one, `${ one.mailbox_matches_exact ? '' : 'at least ' }${ held.toLocaleString() }`, when ) }, ${ one.gap.toLocaleString() } more than this case holds.`;
	}
	if ( one.coverage === 'covered' ) {
		return `Up to date on ${ when }, when Mail held ${ held.toLocaleString() }${ fromOn( one ) }.`;
	}
	return `Mail held more than one search lists on ${ when }, so there may be mail this case lacks.`;
};

/** Writes on a row what the site says of its address. */
const fillRow = ( row, one ) => {
	row.one = one;
	row.holds.textContent = holdsOf( one );
	row.state.textContent = stateOf( one );
	row.state.classList.toggle( 'is-flagged', noneFound( one ) );
	row.boxes.forEach( ( box ) => ( box.checked = one.roles.includes( box.value ) ) );
	// A day being typed is left as it is.
	if ( document.activeElement !== row.since ) {
		row.since.value = one.since || '';
	}
};

/** Says how many addresses are kept, and of how many Mail held nothing; with none, says so in the list's place. Nothing of it shows while messages are found. */
const countKept = () => {
	const rows = [ ...keptRows.values() ];
	const none = rows.filter( ( row ) => noneFound( row.one ) ).length;
	keptCount.textContent = [
		plural( rows.length, 'address', 'addresses' ),
		none ? `Mail held nothing for ${ none.toLocaleString() } of them when it was last looked through` : '',
	].filter( Boolean ).join( '. ' ) + '.';
	keptCount.hidden = keptList.hidden = ! keptShown || ! rows.length;
	keptNone.hidden = ! keptShown || !! rows.length;
	keptWhere.hidden = ! keptShown || ! keptWhere.textContent;
};

/** Whether an update the view began is running. */
let keptLocked = false;
/** Lets the view's buttons be pressed, or not while an update runs; Update where messages are found waits with them. */
const lockKept = ( locked ) => {
	keptLocked = locked;
	keptRows.forEach( ( row ) => ( row.update.disabled = row.stop.disabled = locked ) );
	keepAdd.disabled = locked;
	update.disabled = locked || working;
	updateAll.disabled = locked || ! keptRows.size;
};

/** Counts the changes made to the kept addresses (kept, let go, their roles), so that an answer asked for before one was made is not written over it. */
let keptChanged = 0;

/** Asks the site for the kept addresses and what the case holds of each, and brings the rows in line: a row that stays is written on where it stands, so the keyboard stays on it. */
const readOnce = async () => {
	const before = keptChanged;
	const saved = await call( '/mail/saved', {}, `case=${ open.caseId }&coverage=1` );
	if ( before !== keptChanged ) {
		return readOnce();
	}
	autoBox.checked = saved.auto;
	quiet.checked = keptQuiet.checked = saved.skip_automated;
	const now = new Set( saved.kept.map( ( one ) => one.address ) );
	keptRows.forEach( ( row, one ) => {
		if ( ! now.has( one ) ) {
			row.item.remove();
			keptRows.delete( one );
		}
	} );
	saved.kept.forEach( ( one ) => {
		if ( keptRows.has( one.address ) ) {
			fillRow( keptRows.get( one.address ), one );
		} else {
			keptRows.set( one.address, keptRow( one ) );
			keptList.append( keptRows.get( one.address ).item );
		}
	} );
	countKept();
	lockKept( keptLocked );
};

/** The last reading begun. A reading waits for the one before it, so answers are written in the order they were asked for and a slow, older one never overwrites a newer. */
let keptChain = Promise.resolve();
const readKept = () => ( keptChain = keptChain.then( readOnce, readOnce ) );

/** What one address's update came to, as its row says it. */
const updatedSaid = ( did ) => [
	did.added ? `${ plural( did.added, 'message', 'messages' ) } added.` : did.completed ? '' : 'Nothing new to add.',
	completedSaid( did.completed ),
	did.left ? `${ plural( did.left, 'automated notice', 'automated notices' ) } left out.` : '',
	did.barred ? `${ plural( did.barred, 'message', 'messages' ) } not added for naming an address this case never adds.` : '',
	did.failed.length ? `${ plural( did.failed.length, 'message', 'messages' ) } could not be added: ${ did.failed[ 0 ].why }` : '',
].filter( Boolean ).join( ' ' );

/**
 * Adds the mail of one kept address and writes on its row how far it has got and what it came to.
 *
 * @param {string} one The address.
 * @return {Promise<Object>} What was done: `added`, `completed`, `held`, `left`, `barred`, `failed` and, when the site refused, `refused`.
 */
const updateRow = async ( one, mine ) => {
	const row = keptRows.get( one );
	const did = { added: 0, completed: 0, held: 0, left: 0, barred: 0, failed: [], papers: [], refused: '' };
	// A first day changed just before is written before the address is updated from it.
	await row.saving;
	const mailbox = source.value.trim();
	const skip = keptQuiet.checked;
	row.did.classList.remove( 'is-failed' );
	row.did.textContent = mailbox ? 'Looking through the mailbox…' : 'Looking through Mail…';
	// What was known is being found out again, so the row says only that.
	row.state.hidden = true;
	row.item.setAttribute( 'aria-busy', 'true' );
	try {
		await addFor( mine.caseId, one, mailbox, skip, ( batch ) => {
			did.added += batch.added;
			did.completed += batch.completed;
			did.held += batch.held + batch.kept;
			did.left += batch.left_out;
			did.barred += batch.refused;
			did.failed.push( ...batch.failed );
			did.papers.push( ...batch.papers );
			row.did.textContent = `Adding, ${ did.added.toLocaleString() } so far…`;
			if ( ! mine.left() ) {
				speakProgress( `${ one }: ${ row.did.textContent }` );
			}
		} );
		row.did.textContent = updatedSaid( did );
	} catch ( error ) {
		did.refused = error.message;
		row.did.textContent = error.message;
	}
	row.did.classList.toggle( 'is-failed', !! did.refused || did.failed.length > 0 );
	row.state.hidden = false;
	row.item.removeAttribute( 'aria-busy' );
	if ( did.papers.length ) {
		mine.onAdded?.( did.papers );
	}
	return did;
};

/** Updates the addresses given, one after another, with the view's buttons waiting, then reads the rows again; says each address's result and, for several, what they came to together. */
const updateKeptRows = async ( addresses, before = '' ) => {
	const sum = { added: 0, completed: 0, held: 0, left: 0, barred: 0, failed: [] };
	// The buttons wait while it runs, and a disabled button gives up the keyboard; it is given back to the one that had it.
	const starter = document.activeElement;
	// The case it is for, kept as it is now: closed and opened again, the dialog may be another case's.
	const at0 = closings;
	const mine = { caseId: open.caseId, onAdded: open.onAdded, left: () => at0 !== closings };
	lockKept( true );
	if ( automatic.running ) {
		say( 'Waiting for the automatic update to end…' );
		await automatic.turn;
	}
	for ( const [ at, one ] of addresses.entries() ) {
		// A dialog closed while it updates begins no further address, and its rows are no longer these.
		if ( mine.left() || ! keptRows.has( one ) ) {
			return;
		}
		if ( addresses.length > 1 ) {
			say( `Updating ${ at + 1 } of ${ plural( addresses.length, 'address', 'addresses' ) }…` );
		}
		const did = await updateRow( one, mine );
		if ( mine.left() ) {
			return;
		}
		sum.added += did.added;
		sum.completed += did.completed;
		sum.held += did.held;
		sum.left += did.left;
		sum.barred += did.barred;
		sum.failed.push( ...did.failed, ...( did.refused ? [ { why: did.refused } ] : [] ) );
		const said = keptRows.get( one ).did.textContent;
		if ( addresses.length === 1 ) {
			say( before ? before + said : `${ one }: ${ said }`, !! did.refused || did.failed.length > 0 );
		} else {
			speak( `${ one }: ${ said }` );
		}
	}
	if ( addresses.length > 1 ) {
		say(
			[
				`Added ${ sum.added.toLocaleString() } new from ${ plural( addresses.length, 'address', 'addresses' ) }. Already in the case: ${ sum.held.toLocaleString() }.`,
				completedSaid( sum.completed ),
				sum.left ? `${ plural( sum.left, 'automated notice', 'automated notices' ) } left out.` : '',
				sum.barred ? `${ plural( sum.barred, 'message', 'messages' ) } not added for naming an address this case never adds.` : '',
				sum.failed.length ? `${ plural( sum.failed.length, 'message', 'messages' ) } could not be added: ${ sum.failed[ 0 ].why }` : '',
			].filter( Boolean ).join( ' ' ),
			sum.failed.length > 0
		);
	}
	lockKept( false );
	if ( starter && starter.isConnected && ( document.activeElement === document.body || ! mail.contains( document.activeElement ) ) ) {
		starter.focus( { preventScroll: true } );
	}
	await readKept().catch( ( error ) => say( error.message, true ) );
};

/** The roles as a sentence says them: "From", "From or To", "From, To or Cc". */
const rolesSaid = ( roles ) => {
	const words = ROLES.filter( ( [ value ] ) => roles.includes( value ) ).map( ( [ , label ] ) => label );
	return words.length > 1 ? `${ words.slice( 0, -1 ).join( ', ' ) } or ${ words.at( -1 ) }` : words[ 0 ];
};

/** One kept address: what the case holds of its mail, the roles it counts in, each a box named with the address, a button that updates it alone and one that stops keeping it. */
const keptRow = ( one ) => {
	const id = `lexbunker-kept-${ ++keptMade }`;
	const name = one.address;
	const row = { one };
	const lead = el( 'span', { className: 'lexbunker-kept-lead', id: `${ id }-lead`, textContent: 'Mail where it is' } );
	row.boxes = ROLES.map( ( [ value ] ) => el( 'input', { type: 'checkbox', value } ) );
	row.boxes.forEach( ( box, i ) => {
		box.setAttribute( 'aria-labelledby', `${ id }-${ box.value } ${ id }-address` );
		box.addEventListener( 'change', async () => {
			const now = row.boxes.filter( ( other ) => other.checked ).map( ( other ) => other.value );
			if ( ! now.length ) {
				box.checked = true;
				say( `${ name } has to be at least one of ${ rolesSaid( ROLES.map( ( [ value ] ) => value ) ) }.`, true );
				return;
			}
			try {
				await post( '/mail/keep', { address: name, roles: now } );
				// A reading asked for before this is out of date, and one that came back while this was sent may have ticked the boxes as they were.
				keptChanged++;
				row.one = { ...row.one, roles: now };
				row.boxes.forEach( ( other ) => ( other.checked = now.includes( other.value ) ) );
				say( `${ name }: mail where it is ${ rolesSaid( now ) } is now kept up to date.` );
				await readKept();
			} catch ( error ) {
				box.checked = row.one.roles.includes( ROLES[ i ][ 0 ] );
				say( error.message, true );
			}
		} );
	} );
	// The first day of its mail kept: written when the field is left or Enter is pressed in it, so a day half typed is not taken for a whole one.
	row.saving = Promise.resolve();
	row.since = el( 'input', { className: 'lexbunker-field', type: 'date' } );
	row.since.setAttribute( 'aria-labelledby', `${ id }-since ${ id }-address` );
	const saveSince = () => {
		const day = row.since.value;
		if ( row.since.validity.badInput ) {
			say( `${ name }: give the whole day under Since, or clear it to keep all of its mail.`, true );
			return;
		}
		if ( day === ( row.one.since || '' ) ) {
			return;
		}
		row.saving = ( async () => {
			try {
				await post( '/mail/keep', { address: name, roles: row.one.roles, since: day } );
				keptChanged++;
				row.one = { ...row.one, since: day };
				say( day ? `${ name }: its mail from ${ dayOf( day ) } on is now kept up to date.` : `${ name }: all of its mail is now kept up to date.` );
				await readKept();
			} catch ( error ) {
				row.since.value = row.one.since || '';
				say( error.message, true );
			}
		} )();
	};
	row.since.addEventListener( 'blur', saveSince );
	row.since.addEventListener( 'keydown', ( event ) => {
		if ( event.key === 'Enter' ) {
			event.preventDefault();
			saveSince();
		}
	} );
	row.holds = el( 'span', { className: 'lexbunker-kept-holds' } );
	row.state = el( 'span', { className: 'lexbunker-kept-state' } );
	row.did = el( 'span', { className: 'lexbunker-kept-did' } );
	row.update = el( 'button', { className: 'lexbunker-button', type: 'button', textContent: 'Update', ariaLabel: `Update ${ name }`, onclick: () => updateKeptRows( [ name ] ) } );
	row.stop = el( 'button', { className: 'lexbunker-button', type: 'button', textContent: 'Stop keeping', ariaLabel: `Stop keeping ${ name }`, onclick: async () => {
		// Asked first: the keyboard goes back to this button when the answer is "Keep it" or Escape.
		if ( ! await ask( { title: `Stop keeping ${ name } up to date?`, about: 'Nothing is deleted. The messages already added stay in this case. Later updates stop fetching mail for this address.', go: 'Stop keeping it' } ) ) {
			return;
		}
		try {
			await post( '/mail/unkeep', { address: name } );
		} catch ( error ) {
			say( error.message, true );
			return;
		}
		// A reading asked for before this is out of date.
		keptChanged++;
		// The keyboard goes to the address that takes this one's place, or the one before it, or to the field that keeps another.
		const next = row.item.nextElementSibling || row.item.previousElementSibling;
		row.item.remove();
		keptRows.delete( name );
		countKept();
		lockKept( keptLocked );
		( next ? next.querySelector( '.lexbunker-kept-stop' ) : keepField ).focus( { preventScroll: ! next } );
		say( `${ name } is no longer kept up to date. Its messages already added stay in this case.` );
	} } );
	row.stop.classList.add( 'lexbunker-kept-stop' );
	row.stop.setAttribute( 'aria-describedby', keptStay.id );
	const roles = el( 'div', { className: 'lexbunker-kept-roles', role: 'group' }, [
		lead,
		...ROLES.map( ( [ value, label ], i ) => el( 'label', {}, [ row.boxes[ i ], el( 'span', { id: `${ id }-${ value }`, textContent: label } ) ] ) ),
	] );
	roles.setAttribute( 'aria-labelledby', `${ lead.id } ${ id }-address` );
	row.item = el( 'li', { className: 'lexbunker-kept-row' }, [
		el( 'div', { className: 'lexbunker-kept-who' }, [
			el( 'span', { className: 'lexbunker-kept-address', id: `${ id }-address`, textContent: name } ),
			row.holds,
			// One line for what is known and what an update is doing or came to, so a row is as tall updating as not.
			el( 'span', {}, [ row.state, ' ', row.did ] ),
		] ),
		el( 'div', { className: 'lexbunker-kept-set' }, [
			roles,
			el( 'label', { className: 'lexbunker-kept-since' }, [ el( 'span', { id: `${ id }-since`, textContent: 'Since' } ), row.since ] ),
		] ),
		row.update,
		row.stop,
	] );
	fillRow( row, one );
	return row;
};

/** Writes under the form why the site refused an address, or a day, and marks the field it is about; '' clears both fields. */
const keepRefuse = ( why, field = keepField ) => {
	keepRefused.textContent = why;
	[ keepField, keepSince ].forEach( ( one ) => {
		const marked = !! why && one === field;
		one.ariaInvalid = marked ? 'true' : null;
		if ( marked ) {
			one.setAttribute( 'aria-describedby', keepRefused.id );
		} else {
			one.removeAttribute( 'aria-describedby' );
		}
	} );
	if ( why ) {
		speak( why, true );
	}
};

// What the last search came to is about the messages, which the addresses now stand in place of. The heading takes the keyboard, so the view is read from its start; it is ringed only when the keyboard brought it there, since a click (detail 1 or more) is no keypress, and a heading is no control to press.
kept.addEventListener( 'click', async ( event ) => {
	say( '' );
	keepRefuse( '' );
	const mailbox = source.value.trim();
	keptWhere.textContent = mailbox ? `Update looks in the mailbox file given under “In” where messages are found: ${ mailbox }` : '';
	showView( true );
	keptTitle.classList.toggle( 'is-pointed', event.detail > 0 );
	keptTitle.focus( { preventScroll: true } );
	neverSay( '' );
	call( '/mail/never', {}, `case=${ open.caseId }` ).then( ( did ) => showNever( did.never ) ).catch( ( error ) => neverSay( error.message, true ) );
	await readKept().catch( ( error ) => say( error.message, true ) );
} );
// Back where messages are found, as it was left, with the keyboard on the button that led here.
back.addEventListener( 'click', () => {
	say( '' );
	showView( false );
	kept.focus( { preventScroll: true } );
} );
updateAll.addEventListener( 'click', () => updateKeptRows( [ ...keptRows.keys() ] ) );

// Keeps the address typed, which the site alone judges (lexbunker_mail_keep_address()), and adds its mail at once when that is asked for.
keeping.addEventListener( 'submit', async ( event ) => {
	event.preventDefault();
	if ( keepAdd.disabled ) {
		return;
	}
	const roles = keepBoxes.map( ( box ) => box.firstChild ).filter( ( box ) => box.checked ).map( ( box ) => box.value );
	if ( keepSince.validity.badInput ) {
		keepRefuse( 'Give the whole day under Since, or clear it to keep all of the mail.', keepSince );
		keepSince.focus( { preventScroll: true } );
		return;
	}
	let name;
	let day;
	try {
		// With no day given, an address already kept keeps the day it has.
		( { address: name, since: day } = await post( '/mail/keep', { address: keepField.value, roles, ...( keepSince.value ? { since: keepSince.value } : {} ) } ) );
		// A reading asked for before this is out of date.
		keptChanged++;
	} catch ( error ) {
		keepRefuse( error.message );
		keepField.focus( { preventScroll: true } );
		return;
	}
	const already = keptRows.has( name );
	keepField.value = keepSince.value = '';
	keepRefuse( '' );
	await readKept().catch( ( error ) => say( error.message, true ) );
	keptRows.get( name )?.item.scrollIntoView( { block: 'nearest' } );
	const from = day ? `, its mail from ${ dayOf( day ) } on` : '';
	const said = already ? `${ name } was already kept; mail where it is ${ rolesSaid( roles.length ? roles : ROLES.map( ( [ value ] ) => value ) ) } is now kept up to date${ from }. ` : `${ name } is kept${ from }. `;
	if ( keepNow.checked && keptRows.has( name ) ) {
		await updateKeptRows( [ name ], said );
	} else {
		say( `${ said }None of its mail is added until it is updated.` );
	}
} );

// Closed and opened again, the dialog finds messages.
mail.addEventListener( 'close', () => showView( false ) );

/** The automatic update while it runs, and the case it is for: an Update asked for meanwhile waits for it, so the two never add the same message at once. */
const automatic = { turn: Promise.resolve(), running: false, caseId: 0 };

/**
 * Adds, without being asked, the mail of the kept addresses, when the site
 * says it is time (includes/mail-keep.php). It never raises an error: a
 * mailbox that cannot be read, or any failure, ends it quietly.
 *
 * @param {Object}   current The open case.
 * @param {Function} onAdded Called with the papers made, once any were.
 * @param {Function} onDone  Called with how many messages were added and how many the case held were given attachments, when either is more than none.
 * @return {Promise<number|undefined>} The seconds the site says to wait before asking again; nothing when it could not be asked.
 */
export const updateKept = ( current, onAdded, onDone ) => {
	// The same case asked for again while its update runs (opened, then chosen) is that update, not a second one beside it.
	if ( automatic.running && automatic.caseId === current.id ) {
		return automatic.turn;
	}
	// A case chosen while another's update runs begins its own; only the latest says when it has ended.
	const turn = runKept( current, onAdded, onDone ).finally( () => {
		if ( automatic.turn === turn ) {
			automatic.running = false;
		}
	} );
	automatic.turn = turn;
	automatic.running = true;
	automatic.caseId = current.id;
	return turn;
};

/**
 * The automatic update itself (see updateKept()).
 *
 * @param {Object}   current The open case.
 * @param {Function} onAdded Called with the papers made, once any were.
 * @param {Function} onDone  Called with how many messages were added and how many the case held were given attachments, when either is more than none.
 * @return {Promise<number|undefined>} What updateKept() answers.
 */
const runKept = async ( current, onAdded, onDone ) => {
	try {
		const turn = await call( '/mail/auto', { method: 'POST', body: JSON.stringify( { case: current.id } ) } );
		if ( ! turn.due ) {
			return turn.wait;
		}
		const papers = [];
		// The messages added, as against those the case held and was given attachments since: a batch lists the added first (includes/mail-update.php).
		const fresh = [];
		let added = 0;
		let completed = 0;
		for ( const one of turn.addresses ) {
			await addFor( current.id, one, '', turn.skip_automated, ( did ) => {
				added += did.added;
				completed += did.completed;
				papers.push( ...did.papers );
				fresh.push( ...did.papers.slice( 0, did.added ).map( ( paper ) => paper.id ) );
			} );
		}
		if ( papers.length ) {
			onAdded( papers, fresh );
		}
		if ( added || completed ) {
			onDone( added, completed );
		}
		return turn.wait;
	} catch ( error ) {
		// Nothing is said: the dialog says why when it is opened.
	}
};

// Closing forgets what was found: nothing of the mailbox stays in the page. Work under way is left to finish what it has sent, and the buttons are free for the next opening.
mail.addEventListener( 'close', () => {
	++closings;
	working = false;
	lockKept( false );
	lock();
	found.replaceChildren();
	open.messages = [];
	say( '' );
	count();
} );

/** Reads the case's choice for Update, and says in the list's place, until a search fills it, how many addresses are kept. */
const readChoices = async () => {
	try {
		const saved = await call( '/mail/saved', {}, `case=${ open.caseId }` );
		quiet.checked = keptQuiet.checked = saved.skip_automated;
		autoBox.checked = saved.auto;
		if ( ! found.firstChild ) {
			found.replaceChildren( el( 'p', { className: 'lexbunker-empty', textContent: saved.kept.length ? `${ plural( saved.kept.length, 'address is', 'addresses are' ) } kept up to date for this case. “Kept addresses” lists them.` : 'No address is kept up to date for this case yet. Add one under Kept addresses.' } ) );
		}
	} catch ( error ) {
		say( error.message, true );
	}
};

/**
 * Opens the dialog for a case, with the keyboard in the address and the
 * address and choices the case was last searched with, when the site kept
 * them. When it closes the browser puts the keyboard back where it was.
 *
 * @param {Object}   current The open case, as the explorer holds it.
 * @param {Function} onAdded Called with the papers made, each as the list shows it, once messages are added.
 */
export const showMail = ( current, onAdded ) => {
	if ( open.caseId !== current.id ) {
		asking.reset();
		roleBoxes.forEach( ( box ) => ( box.checked = true ) );
	}
	open.caseId = current.id;
	open.onAdded = onAdded;
	title.textContent = `Mail for ${ current.name }`;
	tipText( title, title.textContent, true );
	mail.showModal();
	address.focus( { preventScroll: true } );
	readChoices();
};

/* ---- A message in the reader ---- */

const heading = el( 'h2', { className: 'lexbunker-message-subject' } );
const words = el( 'pre', { className: 'lexbunker-message-text' } );
const attached = el( 'ul', { className: 'lexbunker-message-attached', ariaLabel: 'Attachments' } );
// These read as words, as the reader's own "Check the words" does, under a name of their own: that one is the only link of the reader's line.
const remove = el( 'button', { className: 'lexbunker-message-link', type: 'button', textContent: 'Remove from this case' } );
const messageSaid = el( 'span', { className: 'lexbunker-message-said' } );

/** The reader's view of a message: its subject, its words under the headers a reader sees, and what was attached. It takes the keyboard as the PDF's frame does. */
export const message = el( 'article', { className: 'lexbunker-message', tabIndex: 0, hidden: true }, [
	heading,
	words,
	attached,
	el( 'p', { className: 'lexbunker-message-foot' }, [ remove, messageSaid ] ),
] );

/** The message the view holds, and what the explorer asked to be told. */
const shown = { id: 0, onPdf: null, onRemoved: null, corrected: null, pdfs: null };

/** The PDFs that came with a message and are papers of the case, by id: what leaves with it. */
const attachedPapers = ( read ) => read.attachments.map( ( one ) => one.paper ).filter( Boolean );

/** One attachment as the view lists it: a PDF the case holds opens as a paper; anything else is named, with why it is not here. */
const attachment = ( one ) => {
	const why = { listed: 'not a PDF, so not kept', absent: 'not downloaded in Mail when this was added', kept: 'could not be kept', failed: 'could not be kept' }[ one.state ];
	return el( 'li', {}, one.paper
		? [ el( 'button', { className: 'lexbunker-message-link', type: 'button', textContent: one.name, onclick: () => shown.onPdf?.( one.paper ) } ) ]
		: [ one.name, el( 'small', { textContent: ` ${ why }` } ) ] );
};

/**
 * Shows a message of the open case in the reader.
 *
 * @param {number}   id        The message's paper.
 * @param {boolean}  canRemove Whether the person may take it out of the case.
 * @param {Function} onPdf     Called with a paper's id when one of its PDFs is pressed.
 * @param {Function} onRemoved Called with the ids of the papers removed, once the message is taken out.
 * @param {Function} corrected Given the ids of papers, answers how many of their pages a person corrected.
 */
export const showMessage = async ( id, canRemove, onPdf, onRemoved, corrected ) => {
	// The message's PDFs are not known until it is read: null, which is not the same as none.
	Object.assign( shown, { id, onPdf, onRemoved, corrected, pdfs: null } );
	message.hidden = false;
	message.ariaLabel = 'Message';
	heading.textContent = '';
	words.textContent = '';
	attached.replaceChildren();
	attached.hidden = true;
	remove.hidden = ! canRemove;
	remove.disabled = false;
	messageSaid.textContent = '';
	let read;
	try {
		read = await call( `/mail/${ id }` );
	} catch ( error ) {
		if ( shown.id === id ) {
			words.textContent = error.message;
			speak( error.message, true );
		}
		return;
	}
	// The answer is for the message that was asked for.
	if ( shown.id !== id ) {
		return;
	}
	message.ariaLabel = read.cite;
	heading.textContent = read.subject;
	words.textContent = read.text;
	attached.replaceChildren( ...read.attachments.map( attachment ) );
	attached.hidden = ! read.attachments.length;
	shown.pdfs = attachedPapers( read );
	message.scrollTop = 0;
};

/** Puts the message view away. */
export const hideMessage = () => {
	shown.id = 0;
	message.hidden = true;
};

/**
 * What removing the message takes and what it leaves, for the question asked first. Only a PDF the case holds as a paper goes with it; a page of one that a person corrected is named, since that is work Mail cannot give back.
 *
 * @param {number} pdfs      How many PDFs that came with the message are papers of the case.
 * @param {number} corrected How many pages of those a person corrected.
 */
const whatGoes = ( pdfs, corrected ) => [
	pdfs
		? `The message and the ${ pdfs === 1 ? 'PDF' : `${ pdfs.toLocaleString() } PDFs` } that came with it leave this case, and this site deletes its copies of them.`
		: 'The message leaves this case, and this site deletes its copy of it.',
	corrected ? `${ corrected === 1 ? 'The correction you made to 1 page' : `The corrections you made to ${ corrected.toLocaleString() } pages` } of ${ pdfs === 1 ? 'that PDF' : 'those PDFs' } will be lost and cannot be brought back.` : '',
	'Nothing in Apple Mail changes, so the message can be added again while it is still there.',
].filter( Boolean ).join( ' ' );

/** True from the press of "Remove from this case" until it is answered and done, so a second press asks nothing. */
let removing = false;

remove.addEventListener( 'click', async () => {
	const id = shown.id;
	if ( removing ) {
		return;
	}
	removing = true;
	try {
		// The question counts what goes, so a message still being read, or one whose reading failed, is read first; if it cannot be, nothing is asked and nothing removed.
		const pdfs = shown.pdfs || attachedPapers( await call( `/mail/${ id }` ) );
		const yes = shown.id === id && await ask( { title: 'Remove this message from the case?', about: whatGoes( pdfs.length, pdfs.length ? shown.corrected?.( pdfs ) || 0 : 0 ), go: 'Remove it' } );
		// The answer is for the message that was asked about.
		if ( yes && shown.id === id ) {
			remove.disabled = true;
			const { removed } = await call( `/mail/${ id }`, { method: 'DELETE' } );
			shown.onRemoved?.( removed );
		}
	} catch ( error ) {
		if ( shown.id === id ) {
			remove.disabled = false;
			remove.focus( { preventScroll: true } );
			messageSaid.textContent = error.message;
		}
		speak( error.message, true );
	}
	removing = false;
} );
