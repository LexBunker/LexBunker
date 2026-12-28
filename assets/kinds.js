/**
 * What a paper is: its kind, from the short fixed list the site reads the
 * court's document types into (includes/kind.php). Two controls: one over
 * the list that keeps it to the papers of one kind, or of the Trial set
 * (assets/trial.js), and one under the open
 * paper that says what it is and where that came from, and lets a person
 * say otherwise or go back to what the court gives.
 *
 * Both are the browser's own select, so the keyboard, a screen reader and a
 * phone each work them as they work every other.
 */
import { api } from './rest.js';
import { el } from './dom.js';
import { TRIAL_SET, TRIAL_SET_NAME, inTrial } from './trial.js';

/** Each kind's name as a person reads it, in the site's order. */
export const KINDS = api.kinds || {};

/** Where a kind came from, as it is said after the kind. */
const FROM = {
	list: 'from the court’s list',
	name: 'from the file’s name',
	pages: 'from its pages',
	person: 'set by you',
};
/** The same in the fewest words, for the one line of a closed select, where a choice too long for a narrow window would be cut short. */
const FROM_SHORT = {
	list: 'court’s list',
	name: 'file’s name',
	pages: 'its pages',
	person: 'set by you',
};
/** What the setter sends to drop a person's choice, and to say a paper is none of the kinds (LEXBUNKER_KIND_COURT and LEXBUNKER_KIND_NONE). */
const COURT = 'court';
const NONE = 'none';

/** Whether a paper is among those the list's choice keeps: of a kind, or in the Trial set. */
export const shownBy = ( chosen ) => ( paper ) => ( chosen === TRIAL_SET ? inTrial( paper ) : paper.paper_kind === chosen );

/** What the list's choice is called: a kind's name, or the Trial set's. */
export const chosenName = ( chosen ) => ( chosen === TRIAL_SET ? TRIAL_SET_NAME : KINDS[ chosen ] );

/** A paper's kind and where it came from, in words: "Order, from the court’s list". */
export const kindSaid = ( paper ) => {
	if ( ! paper.paper_kind ) {
		return paper.kind_source === 'person' ? `No kind, ${ FROM.person }` : 'No kind';
	}
	return `${ KINDS[ paper.paper_kind ] }, ${ FROM[ paper.kind_source ] }`;
};

/** The same as the control under the open paper writes it: "Order (court’s list)". */
const kindChoice = ( paper ) => {
	if ( ! paper.paper_kind ) {
		return paper.kind_source === 'person' ? `No kind (${ FROM_SHORT.person })` : 'No kind';
	}
	return `${ KINDS[ paper.paper_kind ] } (${ FROM_SHORT[ paper.kind_source ] })`;
};

/** The kind a person gave a paper, as a word for its row, or nothing: the title already says what the court called it. */
export const kindGiven = ( paper ) => ( paper.kind_source === 'person' && paper.paper_kind ? KINDS[ paper.paper_kind ] : '' );

/**
 * The control over the list: every paper, the papers of the Trial set, or
 * the papers of one kind. It offers the Trial set and the kinds only where
 * the case has papers of them, each with how many, and is out of the page
 * for a case that has none.
 *
 * @param {Function} chosen Called when a person chooses.
 * @return {Object} `node`; `fill( papers, kind )`, which offers what those papers have with `kind` chosen; and `value()`, the kind chosen, or '' for every paper.
 */
export function kindFilter( chosen ) {
	const select = el( 'select', { className: 'lexbunker-select', ariaLabel: 'Papers shown' } );
	const node = el( 'div', { className: 'lexbunker-filter', hidden: true }, [ select ] );
	let offered = '';
	select.addEventListener( 'change', chosen );
	const fill = ( papers, kind ) => {
		const counts = {};
		let all = 0;
		let trial = 0;
		for ( const paper of papers ) {
			all += paper.mail ? 0 : 1;
			trial += inTrial( paper ) ? 1 : 0;
			if ( paper.paper_kind ) {
				counts[ paper.paper_kind ] = ( counts[ paper.paper_kind ] || 0 ) + 1;
			}
		}
		const options = [ [ '', `All papers (${ all.toLocaleString() })` ] ];
		if ( trial ) {
			options.push( [ TRIAL_SET, `${ TRIAL_SET_NAME } (${ trial.toLocaleString() })` ] );
		}
		for ( const [ name, label ] of Object.entries( KINDS ) ) {
			if ( counts[ name ] ) {
				options.push( [ name, `${ label } (${ counts[ name ].toLocaleString() })` ] );
			}
		}
		// The options are made again only when they differ, so a list being read does not shut the control under a person's hand.
		const now = JSON.stringify( options );
		if ( now !== offered ) {
			offered = now;
			select.replaceChildren( ...options.map( ( [ value, textContent ] ) => el( 'option', { value, textContent } ) ) );
		}
		select.value = kind;
		node.hidden = options.length < 2;
	};
	return { node, fill, value: () => select.value };
}

/**
 * The control under the open paper: what it is and where that came from,
 * with every kind it could be said to be and none of them. Choosing is not
 * saying: a choice is kept only when "Set" is pressed, which is offered
 * once the choice differs from what the paper is. Escape, or the keyboard
 * or pointer gone elsewhere, puts the choice back and keeps nothing, so
 * an arrow key that steps through the choices writes nothing. For a paper
 * a person has set, a second button goes back to what the court gives.
 * While a choice is being kept the three controls are idle.
 *
 * @param {Function} set Called with the paper's id and what to keep: a kind, `none` or `court`. It answers when the paper has been shown as it then is.
 * @return {Object} `node`, and `show( paper )`, which fills it for a paper, or with none puts it out of the page.
 */
export function kindSetter( set ) {
	const select = el( 'select', { className: 'lexbunker-select', ariaLabel: 'What this paper is' } );
	// One of the line's buttons, as "Read again" is: idle it is dimmed and still a button.
	const keep = el( 'button', { className: 'lexbunker-link lexbunker-segment', type: 'button', textContent: 'Set', disabled: true } );
	const back = el( 'button', { className: 'lexbunker-link lexbunker-segment lexbunker-kind-back', type: 'button', textContent: 'Go back to the court’s', hidden: true } );
	const node = el( 'span', { className: 'lexbunker-kind-of', hidden: true }, [ select, keep, back ] );
	let open = 0;
	/** What the paper is, as one of the select's values. */
	let stands = '';
	/** The paper last shown, its kind and where that came from: a paper shown again as it was keeps a choice not yet set. */
	let shown = '';
	/** True from a press on one of the buttons until the keyboard's leaving the select has been heard, so pressing "Set" is not taken for going elsewhere. */
	let pressing = false;
	/** True while a choice is being kept: nothing more is taken until the site has answered, so two answers cannot arrive out of order. */
	let saving = false;
	const putBack = () => {
		select.value = stands;
		keep.disabled = true;
	};
	const save = async ( what ) => {
		if ( saving ) {
			return;
		}
		const within = node.contains( document.activeElement );
		saving = true;
		select.disabled = true;
		keep.disabled = true;
		back.disabled = true;
		try {
			await set( open, what );
		} finally {
			saving = false;
			select.disabled = false;
			back.disabled = false;
		}
		// The keyboard goes to the choice when it was here and still is, or is on nothing because the button it was on went idle or out of the page. Gone elsewhere meanwhile, it is left where the person put it.
		const now = document.activeElement;
		if ( within && ! node.hidden && ( node.contains( now ) || ! now || now === document.body ) ) {
			select.focus();
		}
	};
	select.addEventListener( 'change', () => ( keep.disabled = select.value === stands ) );
	select.addEventListener( 'keydown', ( event ) => event.key === 'Escape' && putBack() );
	// Heard on the two buttons, each of which the keyboard reaches too, and not on what holds them.
	[ keep, back ].forEach( ( button ) => button.addEventListener( 'pointerdown', () => ( pressing = true ) ) );
	node.addEventListener( 'focusout', ( event ) => {
		// While a choice is being kept the controls go idle under the keyboard, which is not the person going elsewhere.
		if ( ! pressing && ! saving && ! node.contains( event.relatedTarget ) ) {
			putBack();
		}
		pressing = false;
	} );
	keep.addEventListener( 'click', () => ! keep.disabled && save( select.value ) );
	back.addEventListener( 'click', () => save( COURT ) );
	const show = ( paper ) => {
		open = paper ? paper.id : 0;
		node.hidden = ! paper;
		if ( ! paper ) {
			shown = '';
			return;
		}
		const mine = paper.kind_source === 'person';
		const is = `${ paper.id } ${ paper.paper_kind } ${ paper.kind_source }`;
		// A paper shown again as it was, as each page OCR reads of it does, keeps a choice made and not yet set. An answer to a choice being kept, kept or refused, starts afresh.
		const chosen = ! saving && is === shown && select.value !== stands ? select.value : null;
		shown = is;
		// A paper nothing gives a kind shows that as a choice of its own; "None of these" is a person saying so.
		const options = paper.paper_kind || mine ? [] : [ [ '', kindChoice( paper ) ] ];
		for ( const [ name, label ] of Object.entries( KINDS ) ) {
			options.push( [ name, paper.paper_kind === name ? kindChoice( paper ) : label ] );
		}
		options.push( [ NONE, mine && ! paper.paper_kind ? kindChoice( paper ) : 'None of these' ] );
		select.replaceChildren( ...options.map( ( [ value, textContent ] ) => el( 'option', { value, textContent } ) ) );
		stands = paper.paper_kind || ( mine ? NONE : '' );
		back.hidden = ! mine;
		putBack();
		if ( null !== chosen ) {
			select.value = chosen;
			keep.disabled = false;
		}
	};
	return { node, show };
}
