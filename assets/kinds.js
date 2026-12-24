/**
 * What a paper is: its kind, from the short fixed list the site reads the
 * court's document types into (includes/kind.php). Two controls: one over
 * the list that keeps it to the papers of one kind, and one under the open
 * paper that says what it is and where that came from, and lets a person
 * say otherwise or go back to what the court gives.
 *
 * Both are the browser's own select, so the keyboard, a screen reader and a
 * phone each work them as they work every other.
 */
import { api } from './rest.js';
import { el } from './dom.js';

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
 * The control over the list: every paper, or the papers of one kind. It
 * offers only the kinds the case has, each with how many papers are of it,
 * and is out of the page for a case that has none.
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
		for ( const paper of papers ) {
			all += paper.mail ? 0 : 1;
			if ( paper.paper_kind ) {
				counts[ paper.paper_kind ] = ( counts[ paper.paper_kind ] || 0 ) + 1;
			}
		}
		const options = [ [ '', `All papers (${ all.toLocaleString() })` ] ];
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
 * every kind it could be said to be, none of them, and the way back to
 * what the court gives.
 *
 * @param {Function} set Called with the paper's id and what was chosen: a kind, `none` or `court`.
 * @return {Object} `node`, and `show( paper )`, which fills it for a paper, or with none puts it out of the page.
 */
export function kindSetter( set ) {
	const select = el( 'select', { className: 'lexbunker-select lexbunker-kind-of', ariaLabel: 'What this paper is', hidden: true } );
	let open = 0;
	select.addEventListener( 'change', () => set( open, select.value ) );
	const show = ( paper ) => {
		open = paper ? paper.id : 0;
		select.hidden = ! paper;
		if ( ! paper ) {
			return;
		}
		const mine = paper.kind_source === 'person';
		const options = [ [ COURT, mine ? 'Go back to the court’s' : kindChoice( paper ) ] ];
		for ( const [ name, label ] of Object.entries( KINDS ) ) {
			options.push( [ name, mine && paper.paper_kind === name ? kindChoice( paper ) : label ] );
		}
		options.push( [ NONE, mine && ! paper.paper_kind ? kindChoice( paper ) : 'None of these' ] );
		select.replaceChildren( ...options.map( ( [ value, textContent ] ) => el( 'option', { value, textContent } ) ) );
		select.value = mine ? paper.paper_kind || NONE : COURT;
	};
	return { node: select, show };
}
