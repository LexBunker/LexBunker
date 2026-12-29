/**
 * How the text is shown, for a reader who needs more than the browser's own
 * settings give (WCAG 1.4.8): how large the text that is read is, how long
 * its running lines are, and the colours of the whole screen. The choice is
 * kept in the browser and set on the screen's root, where assets/explorer.css
 * takes it up: the colours everywhere, the size in the words, a message and
 * Help, and the line length in those and the found passages. The court's PDF
 * is shown by the browser's own viewer, which keeps its colours.
 *
 * One choice, offered in two places: the words pane's Text button opens it in
 * the pane, beside the words it changes, and "Text and colours…" in the More
 * menu opens it as a dialog from anywhere on the screen.
 */
import { el } from './dom.js';
import { speak, voice } from './speak.js';

/** The sizes of the text, as a multiple of the page's text. The first is the one a reader starts with. */
const SIZES = [ 1, 1.25, 1.5, 2, 2.5 ];
/** The lengths of a running line, in characters, none past the 80 that WCAG 1.4.8 allows. The first is the one a reader starts with. */
const WIDTHS = [ 72, 60, 48, 36 ];
/** The colours the screen may be shown in: a name the stylesheet knows (assets/explorer.css, every pair checked by bin/contrast.mjs), and what the choice is called. The first is the theme's own. */
const COLOURS = [
	[ '', 'Default' ],
	[ 'cream', 'Dark on cream' ],
	[ 'dusk', 'Light on dark' ],
	[ 'black', 'Yellow on black' ],
];
// The keys are those the words pane kept the choice under, so a choice made there before is kept.
const SIZE_KEY = 'lexbunker-words-size';
const COLOUR_KEY = 'lexbunker-words-colours';
const WIDTH_KEY = 'lexbunker-words-width';
const SCALE_VAR = '--lexbunker-reading-scale';
const MEASURE_VAR = '--lexbunker-reading-measure';
/** The width of a character of running text (assets/explorer.css), which a line's length is counted in. */
const CHARACTER_VAR = '--lexbunker-character';

const recall = ( key, count ) => {
	try {
		const at = Number( localStorage.getItem( key ) );
		return Number.isInteger( at ) && at >= 0 && at < count ? at : 0;
	} catch ( e ) {
		return 0;
	}
};
const remember = ( key, at ) => {
	try {
		localStorage.setItem( key, String( at ) );
	} catch ( e ) {}
};

/** The choice, one for the whole screen. */
const chosen = {
	size: recall( SIZE_KEY, SIZES.length ),
	width: recall( WIDTH_KEY, WIDTHS.length ),
	colours: recall( COLOUR_KEY, COLOURS.length ),
};
const sizeSaid = () => `${ Math.round( SIZES[ chosen.size ] * 100 ) }%`;
const widthSaid = () => `${ WIDTHS[ chosen.width ] } characters`;

/** Where the choice is set (readOn()). */
let root = null;
/** Each control's way of showing the choice as it now is. */
const views = new Set();

/** Sets the choice on the screen and shows it in every control. */
const paint = () => {
	if ( root ) {
		root.style.setProperty( SCALE_VAR, String( SIZES[ chosen.size ] ) );
		root.style.setProperty( MEASURE_VAR, `calc(${ WIDTHS[ chosen.width ] } * var(${ CHARACTER_VAR }))` );
		if ( COLOURS[ chosen.colours ][ 0 ] ) {
			root.dataset.colours = COLOURS[ chosen.colours ][ 0 ];
		} else {
			delete root.dataset.colours;
		}
	}
	views.forEach( ( show ) => show() );
};

/**
 * Sets the choice on the screen's root, now and on every change.
 *
 * @param {HTMLElement} node The screen's root.
 */
export function readOn( node ) {
	root = node;
	paint();
}

/** Moves a choice a step, up being larger text or longer lines. Sizes grow along their list and widths shrink along theirs. */
const change = ( which, by ) => {
	if ( which === 'size' ) {
		chosen.size = Math.min( SIZES.length - 1, Math.max( 0, chosen.size + by ) );
		remember( SIZE_KEY, chosen.size );
	} else {
		chosen.width = Math.min( WIDTHS.length - 1, Math.max( 0, chosen.width - by ) );
		remember( WIDTH_KEY, chosen.width );
	}
	paint();
	speak( which === 'size' ? sizeSaid() : widthSaid() );
};

/**
 * The three choices, as rows: text size and line length, each with what it
 * is now and two buttons, and the colours.
 *
 * @param {string} colourId The colours' select's id, for its label.
 * @param {Object} props    The group's own properties.
 * @return {HTMLElement} The group.
 */
const choices = ( colourId, props ) => {
	const sizeName = el( 'span', { className: 'lexbunker-text-value' } );
	const widthName = el( 'span', { className: 'lexbunker-text-value' } );
	// At the end of its range a step is marked unavailable, not disabled, so it keeps the keyboard: a disabled button lets it fall to the page, where Escape closes the pane.
	const step = ( label, text, onclick ) => {
		const button = el( 'button', { className: 'lexbunker-step', type: 'button', textContent: text, ariaLabel: label } );
		button.addEventListener( 'click', () => button.getAttribute( 'aria-disabled' ) !== 'true' && onclick() );
		return button;
	};
	const end = ( button, at ) => ( at ? button.setAttribute( 'aria-disabled', 'true' ) : button.removeAttribute( 'aria-disabled' ) );
	/** One choice: what it is called and what it is now, which go one under the other where the room is narrow, then the two buttons that change it. */
	const row = ( name, value, less, more ) => el( 'div', { className: 'lexbunker-text-row' }, [
		el( 'span', { className: 'lexbunker-text-name' }, [ el( 'span', { textContent: name } ), value ] ),
		el( 'span', { className: 'lexbunker-steps' }, [ less, more ] ),
	] );
	const smaller = step( 'Smaller text', '−', () => change( 'size', -1 ) );
	const larger = step( 'Larger text', '+', () => change( 'size', 1 ) );
	const narrower = step( 'Shorter lines', '−', () => change( 'width', -1 ) );
	const wider = step( 'Longer lines', '+', () => change( 'width', 1 ) );
	const colour = el( 'select', { id: colourId, className: 'lexbunker-select lexbunker-text-colours' },
		COLOURS.map( ( [ value, textContent ], at ) => el( 'option', { value: String( at ), textContent } ) ) );
	colour.addEventListener( 'change', () => {
		chosen.colours = Number( colour.value );
		remember( COLOUR_KEY, chosen.colours );
		paint();
	} );
	views.add( () => {
		colour.value = String( chosen.colours );
		sizeName.textContent = sizeSaid();
		widthName.textContent = widthSaid();
		end( smaller, chosen.size === 0 );
		end( larger, chosen.size === SIZES.length - 1 );
		end( narrower, chosen.width === WIDTHS.length - 1 );
		end( wider, chosen.width === 0 );
	} );
	const group = el( 'div', props, [
		row( 'Text size', sizeName, smaller, larger ),
		row( 'Line length', widthName, narrower, wider ),
		el( 'div', { className: 'lexbunker-text-row' }, [
			el( 'label', { className: 'lexbunker-text-name', htmlFor: colour.id, textContent: 'Colours' } ),
			colour,
		] ),
	] );
	paint();
	return group;
};

/**
 * Makes the control for the words pane: a button for the pane's head, and
 * the choices in a row of the pane under it.
 *
 * @param {HTMLElement} pane The pane; Escape in it puts the choices away first.
 * @return {{button: HTMLElement, panel: HTMLElement}} The button that opens the choices, and the choices.
 */
export function textControl( pane ) {
	const button = el( 'button', { className: 'lexbunker-button lexbunker-text-open', type: 'button', textContent: 'Text', ariaExpanded: 'false' } );
	button.setAttribute( 'aria-controls', 'lexbunker-text-panel' );
	const panel = choices( 'lexbunker-text-colours', { id: 'lexbunker-text-panel', className: 'lexbunker-text-panel', role: 'group', ariaLabel: 'Text and colours', hidden: true } );
	const close = () => {
		panel.hidden = true;
		button.ariaExpanded = 'false';
	};
	button.addEventListener( 'click', () => {
		panel.hidden = ! panel.hidden;
		button.ariaExpanded = String( ! panel.hidden );
	} );
	// Escape puts the control away first, and does not close the pane.
	pane.addEventListener( 'keydown', ( event ) => {
		if ( event.key === 'Escape' && ! panel.hidden ) {
			event.stopPropagation();
			close();
			button.focus();
		}
	} );
	return { button, panel };
}

const title = el( 'h2', { id: 'lexbunker-text-title', textContent: 'Text and colours' } );

/** "Text and colours…": the same choices as a dialog, named by its heading, for the explorer to place. Escape or Close puts it away, and the browser puts the keyboard back where it was. */
export const textDialog = el( 'dialog', { className: 'lexbunker-dialog lexbunker-text-dialog' }, [
	el( 'form', { method: 'dialog' }, [
		title,
		el( 'p', { textContent: 'Kept in this browser for every case. The PDFs are shown in the browser’s own viewer, which keeps their colours.' } ),
		choices( 'lexbunker-text-colours-dialog', { className: 'lexbunker-text-choices' } ),
		el( 'div', { className: 'lexbunker-dialog-row' }, [ el( 'button', { className: 'lexbunker-button', type: 'submit', textContent: 'Close' } ) ] ),
		// The rest of the page is shut off while the dialog is open, so a size or length chosen here is said from here.
		voice(),
	] ),
] );
textDialog.setAttribute( 'aria-labelledby', title.id );

/** Opens the dialog over the explorer, with the keyboard on its first choice. */
export const showText = () => textDialog.showModal();
