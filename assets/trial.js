/**
 * The Trial set on the screen (includes/trial.php): the choice that keeps
 * the list to it, the words that say where the open paper stands in it, and
 * the one button beside the paper's kind that adds the paper or takes it
 * out. Whether a paper is in comes from the site, with each paper's row: its
 * `trial`, null for a paper that has no place in the set, and
 * `trial_source`, `kind` or `person`.
 */
import { el } from './dom.js';

/** The list's choice for the Trial set. Not a kind's name: none begins with a colon. */
export const TRIAL_SET = ':trial';

/** The Trial set's name, as the list's choice and its count say it. */
export const TRIAL_SET_NAME = 'Trial set';

/** Whether a paper is in the Trial set. */
export const inTrial = ( paper ) => paper.trial === true;

/** What a person said of a paper's place in the Trial set, in words, or nothing when they said nothing: a paper in by its kind is said by its kind, and the list kept to the set shows it. */
export const trialMarked = ( paper ) => {
	if ( paper.trial_source !== 'person' ) {
		return '';
	}
	return paper.trial ? 'In the Trial set, added by you' : 'Taken out of the Trial set by you';
};

/** Where a paper stands in the Trial set, in words, as it is said aloud once a person has added it or taken it out. */
export const trialSaid = ( paper ) => trialMarked( paper ) || ( paper.trial ? 'In the Trial set' : 'Not in the Trial set' );

/** A short mark for the row of a paper a person added, or nothing: a paper in by its kind already says its kind. */
export const trialGiven = ( paper ) => ( paper.trial && paper.trial_source === 'person' ? 'Added to Trial set' : '' );

/**
 * The button beside the open paper's kind: "Add to Trial set" for a paper
 * that is not in, "Take out of Trial set" for one that is. One press says
 * so; while the site answers the button is idle.
 *
 * @param {Function} set Called with the paper's id and `in` or `out`. It answers when the paper has been shown as it then is.
 * @return {Object} `node`, and `show( paper )`, which fills it for a paper, or with none, or one with no place in the set, puts it out of the page.
 */
export function trialSetter( set ) {
	const button = el( 'button', { className: 'lexbunker-link lexbunker-segment', type: 'button' } );
	const node = el( 'span', { className: 'lexbunker-trial-of', hidden: true }, [ button ] );
	let open = 0;
	let said = '';
	button.addEventListener( 'click', async () => {
		if ( button.disabled ) {
			return;
		}
		const within = document.activeElement === button;
		button.disabled = true;
		try {
			await set( open, said );
		} finally {
			button.disabled = false;
		}
		// An idle button lets the keyboard go: it is given back when it was here and is on nothing now.
		const now = document.activeElement;
		if ( within && ! node.hidden && ( ! now || now === document.body ) ) {
			button.focus();
		}
	} );
	const show = ( paper ) => {
		const shown = !! paper && typeof paper.trial === 'boolean';
		node.hidden = ! shown;
		open = shown ? paper.id : 0;
		if ( shown ) {
			said = paper.trial ? 'out' : 'in';
			button.textContent = paper.trial ? 'Take out of Trial set' : 'Add to Trial set';
		}
	};
	return { node, show };
}
