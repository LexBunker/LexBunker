/**
 * "Mail": a dialog that finds, in Apple Mail on this Mac, the messages
 * from, to or copied to one address, and adds to the open case the ones the
 * person ticks. What is found is shown and forgotten; only a ticked message
 * is kept (includes/mail.php). Nothing is ticked to begin with.
 *
 * The messages found are one stop for Tab and are walked with the arrow
 * keys; Space ticks the one the keyboard is on. A conversation of several
 * messages has one button that ticks all of it. What the dialog writes
 * under the list is also said aloud.
 *
 * This file also makes the reader's view of a message already in the case
 * (`message`), which the explorer shows in the PDF's place.
 */
import { call } from './rest.js';
import { el } from './dom.js';
import { voice, speak } from './speak.js';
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
const address = el( 'input', { className: 'lexbunker-field', type: 'text', inputMode: 'email', required: true, autocomplete: 'off', spellcheck: false, placeholder: 'name@example.com, several with commas, or @example.com for everyone there', id: 'lexbunker-mail-address' } );
// Left empty, Apple Mail on this Mac is looked through; a path names a mailbox exported from any mail program instead.
const source = el( 'input', { className: 'lexbunker-field', type: 'text', autocomplete: 'off', spellcheck: false, placeholder: 'Apple Mail, or a mailbox file’s path', id: 'lexbunker-mail-box' } );
const keyword = el( 'input', { className: 'lexbunker-field', type: 'text', autocomplete: 'off', placeholder: 'Any', id: 'lexbunker-mail-keyword' } );
const roleBoxes = ROLES.map( ( [ value ] ) => el( 'input', { type: 'checkbox', value, checked: true } ) );
const since = el( 'input', { className: 'lexbunker-field', type: 'date', id: 'lexbunker-mail-since' } );
const until = el( 'input', { className: 'lexbunker-field', type: 'date', id: 'lexbunker-mail-until' } );
const find = el( 'button', { className: 'lexbunker-button', type: 'submit', textContent: 'Find messages' } );
const found = el( 'div', { className: 'lexbunker-found', role: 'group', ariaLabel: 'Messages found' } );
// Always there, so a count and a refusal come and go without moving the buttons under them.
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

/** The dialog itself, for the explorer to place. */
export const mail = el( 'dialog', { className: 'lexbunker-dialog lexbunker-mail' }, [
	title,
	about,
	asking,
	found,
	note,
	reads,
	el( 'div', { className: 'lexbunker-dialog-row' }, [ updating, close, add ] ),
	voice(),
] );
mail.setAttribute( 'aria-labelledby', title.id );
mail.setAttribute( 'aria-describedby', about.id );

/** The case the dialog was opened for, what was last found for it, and what to do once messages are added. */
const open = { caseId: 0, asked: null, messages: [], onAdded: null };

/** Writes the line under the list and says it aloud, a refusal at once. */
const say = ( text, failed = false ) => {
	note.textContent = text;
	note.classList.toggle( 'is-failed', failed );
	speak( text, failed );
};

/** The tick boxes of the messages that can be added. */
const boxes = () => [ ...found.querySelectorAll( 'input[type="checkbox"]:not(:disabled)' ) ];
const ticked = () => boxes().filter( ( box ) => box.checked );

/** Says on the button how many messages it would add, and lets it be pressed only when there are some. */
const count = () => {
	const n = ticked().length;
	add.textContent = n ? `Add ${ plural( n, 'message', 'messages' ) }` : 'Add messages';
	add.disabled = ! n;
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
	if ( message.on_disk === 'absent' ) {
		return 'not downloaded in Mail';
	}
	return message.on_disk === 'partial' && message.attachments ? 'not downloaded in Mail' : '';
};

/** A message found, as one row: a box to tick, then when, who, what, and what there is to flag. The whole row is the box's label. */
const row = ( message, thread ) => {
	const flag = flagOf( message );
	const cannot = !! message.paper || message.on_disk === 'absent';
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
		const all = el( 'button', { className: 'lexbunker-link', type: 'button', textContent: `Tick all ${ thread }`, ariaLabel: `Tick all ${ thread } messages of this conversation` } );
		all.addEventListener( 'click', ( event ) => {
			event.preventDefault();
			const same = boxes().filter( ( other ) => other.dataset.thread === box.dataset.thread );
			const every = same.every( ( other ) => other.checked );
			same.forEach( ( other ) => ( other.checked = ! every ) );
			count();
			speak( `${ plural( ticked().length, 'message', 'messages' ) } ticked` );
		} );
		return el( 'div', { className: 'lexbunker-found-thread' }, [ line, all ] );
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
		const can = held.filter( ( message ) => ! message.paper && message.on_disk !== 'absent' ).length;
		held.forEach( ( message, i ) => rows.push( row( message, i === 0 ? can : 0 ) ) );
	} );
	found.replaceChildren( ...( rows.length ? rows : [ el( 'p', { className: 'lexbunker-empty', textContent: open.mailbox ? 'That mailbox holds no message like that.' : 'Mail on this Mac holds no message like that.' } ) ] ) );
	found.scrollTop = 0;
	// The first message that can be ticked: one already in the case, or not on this Mac, cannot take the keyboard.
	stopAt( boxes()[ 0 ] );
	count();
	const held = answer.messages.filter( ( message ) => message.paper ).length;
	say(
		[
			rows.length ? plural( answer.messages.length, 'message', 'messages' ) + ( answer.more ? ', the newest. Narrow the days to see the rest' : '' ) : '',
			held ? `${ held } already in this case` : '',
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
	find.disabled = true;
	say( source.value.trim() ? 'Looking through the mailbox…' : 'Looking through Mail…' );
	try {
		open.mailbox = source.value.trim();
		open.asked = { address: address.value.trim(), roles: ROLES.map( ( [ value ] ) => value ).filter( ( value, i ) => roleBoxes[ i ].checked ) };
		show( await call( '/mail/find', {}, query() ) );
	} catch ( error ) {
		found.replaceChildren();
		count();
		say( error.message, true );
	}
	find.disabled = false;
} );

found.addEventListener( 'change', count );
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
	const tally = { added: 0, kept: 0, failed: [], papers: [] };
	add.disabled = true;
	find.disabled = true;
	try {
		for ( let at = 0; at < ids.length; at += BATCH ) {
			say( `Adding, ${ at.toLocaleString() } of ${ ids.length.toLocaleString() }…` );
			const did = await call( '/mail/add', { method: 'POST', body: JSON.stringify( { case: open.caseId, ids: ids.slice( at, at + BATCH ), mailbox: open.mailbox || '', ...open.asked } ) } );
			tally.added += did.added.length;
			tally.kept += did.kept;
			tally.failed.push( ...did.failed );
			tally.papers.push( ...did.papers );
		}
	} catch ( error ) {
		say( error.message, true );
	}
	find.disabled = false;
	// What was added is in the case, so its rows say so; the list is asked for again, which also brings a failure's row back as it was.
	if ( tally.added || tally.kept ) {
		open.onAdded?.( tally.papers );
		try {
			const said = note.classList.contains( 'is-failed' ) ? note.textContent : '';
			show( await call( '/mail/find', {}, query() ) );
			const lacking = tally.papers.filter( ( paper ) => paper.mail?.absent ).length;
			say(
				[
					said,
					`${ plural( tally.added, 'message', 'messages' ) } added to this case`,
					lacking ? `${ plural( lacking, 'message', 'messages' ) } came without attachments Mail has not downloaded` : '',
					tally.failed.length ? `${ plural( tally.failed.length, 'message', 'messages' ) } could not be added: ${ tally.failed[ 0 ].why }` : '',
				].filter( Boolean ).join( '. ' ),
				!! said || tally.failed.length > 0
			);
		} catch ( error ) {
			say( error.message, true );
		}
	} else if ( tally.failed.length ) {
		say( `${ plural( tally.failed.length, 'message', 'messages' ) } could not be added: ${ tally.failed[ 0 ].why }`, true );
	}
	count();
} );

/** One address's line of the result Update gives. */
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
	const tally = { added: 0, held: 0, left: 0, failed: [], papers: [], perAddress: [] };
	for ( const button of [ update, add, find ] ) {
		button.disabled = true;
	}
	try {
		const { addresses } = await call( '/mail/saved', {}, `case=${ open.caseId }` );
		for ( const [ at, one ] of addresses.entries() ) {
			let added = 0;
			await addFor( open.caseId, one, source.value.trim(), quiet.checked, ( did ) => {
				added += did.added;
				tally.held += did.held + did.kept;
				tally.left += did.left_out;
				tally.failed.push( ...did.failed );
				tally.papers.push( ...did.papers );
				say( `Updating ${ at + 1 } of ${ plural( addresses.length, 'address', 'addresses' ) }, ${ added.toLocaleString() } added…` );
			} );
			tally.added += added;
			tally.perAddress.push( [ one, added ] );
		}
		found.replaceChildren( ...( tally.perAddress.length ? tally.perAddress.map( ( [ one, added ] ) => updatedRow( one, added ) ) : [ el( 'p', { className: 'lexbunker-empty', textContent: 'No address is kept up to date for this case yet. Add one under Kept addresses.' } ) ] ) );
		say(
			tally.perAddress.length
				? [
					`Added ${ tally.added.toLocaleString() } new from ${ plural( tally.perAddress.length, 'address', 'addresses' ) }. Already in the case: ${ tally.held.toLocaleString() }.`,
					tally.left ? `${ plural( tally.left, 'automated notice', 'automated notices' ) } left out.` : '',
					tally.failed.length ? `${ plural( tally.failed.length, 'message', 'messages' ) } could not be added: ${ tally.failed[ 0 ].why }` : '',
				].filter( Boolean ).join( ' ' )
				: '',
			tally.failed.length > 0
		);
	} catch ( error ) {
		say( error.message, true );
	}
	if ( tally.papers.length ) {
		open.onAdded?.( tally.papers );
	}
	find.disabled = false;
	update.disabled = false;
	count();
} );

/* ---- The addresses kept up to date ---- */

const post = ( path, body ) => call( path, { method: 'POST', body: JSON.stringify( { case: open.caseId, ...body } ) } );
/** Writes one of the case's two choices. A refusal is said under the list. */
const saveChoice = ( choice ) => post( '/mail/settings', choice ).catch( ( error ) => say( error.message, true ) );

const autoBox = el( 'input', { type: 'checkbox', checked: true } );
autoBox.addEventListener( 'change', () => saveChoice( { auto: autoBox.checked } ) );
const keepField = el( 'input', { className: 'lexbunker-field', type: 'text', inputMode: 'email', autocomplete: 'off', spellcheck: false, placeholder: 'name@example.com, or @example.com for everyone there', ariaLabel: 'Address to keep up to date' } );
const keepBoxes = ROLES.map( ( [ value, label ] ) => el( 'label', {}, [ el( 'input', { type: 'checkbox', value, checked: true } ), label ] ) );
const keepAdd = el( 'button', { className: 'lexbunker-button', type: 'button', textContent: 'Keep' } );

/** One kept address: its roles, each a box that changes them, and a button that stops keeping it. */
const keptRow = ( { address: one, roles } ) => el( 'div', { className: 'lexbunker-kept-row' }, [
	el( 'span', { className: 'lexbunker-kept-address', textContent: one } ),
	...ROLES.map( ( [ value, label ] ) => el( 'label', {}, [
		el( 'input', {
			type: 'checkbox',
			value,
			checked: roles.includes( value ),
			onchange: ( event ) => {
				const now = ROLES.map( ( [ r ] ) => r ).filter( ( r ) => ( r === value ? event.target.checked : roles.includes( r ) ) );
				roles = now;
				post( '/mail/keep', { address: one, roles: now } ).catch( ( error ) => say( error.message, true ) );
			},
		} ),
		label,
	] ) ),
	el( 'button', { className: 'lexbunker-button', type: 'button', textContent: 'Remove', ariaLabel: `Remove ${ one }, stop keeping it up to date`, onclick: async () => {
		try {
			await post( '/mail/unkeep', { address: one } );
			showKept();
		} catch ( error ) {
			say( error.message, true );
		}
	} } ),
] );

/** Shows the kept addresses in the list's place, with the one field that adds another and the switch for doing it by itself. */
const showKept = async () => {
	try {
		const saved = await call( '/mail/saved', {}, `case=${ open.caseId }` );
		autoBox.checked = saved.auto;
		quiet.checked = saved.skip_automated;
		found.replaceChildren(
			el( 'p', { className: 'lexbunker-kept-about', textContent: 'These are the only addresses whose mail is added to this case automatically. Adding one here does not add its mail until the next update.' } ),
			...( saved.kept.length ? saved.kept.map( keptRow ) : [ el( 'p', { className: 'lexbunker-empty', textContent: 'No address is kept up to date yet.' } ) ] ),
			el( 'div', { className: 'lexbunker-kept-add' }, [ keepField, ...keepBoxes, keepAdd ] ),
			el( 'label', { className: 'lexbunker-kept-auto' }, [ autoBox, 'Keep these addresses up to date automatically' ] )
		);
	} catch ( error ) {
		say( error.message, true );
	}
};

// What the last search came to is about the messages, which the addresses now stand in place of.
kept.addEventListener( 'click', () => {
	say( '' );
	showKept();
} );
keepAdd.addEventListener( 'click', async () => {
	const roles = keepBoxes.map( ( box ) => box.firstChild ).filter( ( box ) => box.checked ).map( ( box ) => box.value );
	try {
		await post( '/mail/keep', { address: keepField.value, roles } );
		keepField.value = '';
		say( '' );
		await showKept();
		keepField.focus( { preventScroll: true } );
	} catch ( error ) {
		say( error.message, true );
	}
} );
keepField.addEventListener( 'keydown', ( event ) => {
	if ( event.key === 'Enter' ) {
		event.preventDefault();
		keepAdd.click();
	}
} );

/**
 * Adds, without being asked, the mail of the kept addresses, when the site
 * says it is time (includes/mail-keep.php). It never raises an error: a
 * mailbox that cannot be read, or any failure, ends it quietly.
 *
 * @param {Object}   current The open case.
 * @param {Function} onAdded Called with the papers made, once any were.
 * @param {Function} onDone  Called with how many messages were added, when more than none.
 */
export const updateKept = async ( current, onAdded, onDone ) => {
	try {
		const turn = await call( '/mail/auto', { method: 'POST', body: JSON.stringify( { case: current.id } ) } );
		if ( ! turn.due ) {
			return;
		}
		const papers = [];
		let added = 0;
		for ( const one of turn.addresses ) {
			await addFor( current.id, one, '', turn.skip_automated, ( did ) => {
				added += did.added;
				papers.push( ...did.papers );
			} );
		}
		if ( papers.length ) {
			onAdded( papers );
		}
		if ( added ) {
			onDone( added );
		}
	} catch ( error ) {
		// Nothing is said: the dialog says why when it is opened.
	}
};

// Closing forgets what was found: nothing of the mailbox stays in the page.
mail.addEventListener( 'close', () => {
	found.replaceChildren();
	open.messages = [];
	say( '' );
	count();
} );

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
	mail.showModal();
	address.focus( { preventScroll: true } );
	showKept();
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
const shown = { id: 0, onPdf: null, onRemoved: null };

/** One attachment as the view lists it: a PDF the case holds opens as a paper; anything else is named, with why it is not here. */
const attachment = ( one ) => {
	const why = { listed: 'not a PDF, so not kept', absent: 'not downloaded in Mail when this was added', kept: 'could not be kept' }[ one.state ];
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
 */
export const showMessage = async ( id, canRemove, onPdf, onRemoved ) => {
	Object.assign( shown, { id, onPdf, onRemoved } );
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
	message.scrollTop = 0;
};

/** Puts the message view away. */
export const hideMessage = () => {
	shown.id = 0;
	message.hidden = true;
};

remove.addEventListener( 'click', async () => {
	const id = shown.id;
	remove.disabled = true;
	try {
		const { removed } = await call( `/mail/${ id }`, { method: 'DELETE' } );
		shown.onRemoved?.( removed );
	} catch ( error ) {
		remove.disabled = false;
		messageSaid.textContent = error.message;
		speak( error.message, true );
	}
} );
