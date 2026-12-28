/**
 * The words pane's reading control: how large the words are, how wide a
 * line runs and the colours they are shown in, for a reader who needs more
 * than the browser's own settings give (WCAG 1.4.8). The choice is kept in
 * the browser and applies to the pane only; the court's PDF is shown by the
 * browser's own viewer.
 */
import { el } from './dom.js';
import { speak } from './speak.js';

/** The sizes of the words, as a multiple of the page's text. The first is the one a reader starts with. */
const SIZES = [ 1, 1.25, 1.5, 2, 2.5 ];
/** The widths of a line of the words, in characters, none past the 80 that WCAG 1.4.8 allows. The first is the one a reader starts with. */
const WIDTHS = [ 72, 60, 48, 36 ];
/** The colours the words may be shown in: a name the stylesheet knows (assets/explorer.css, each pair at 7:1 or more), and what the choice is called. The first is the screen's own. */
const COLOURS = [
	[ '', 'Default' ],
	[ 'cream', 'Dark on cream' ],
	[ 'dusk', 'Light on dark' ],
	[ 'black', 'Yellow on black' ],
];
const SIZE_KEY = 'lexbunker-words-size';
const COLOUR_KEY = 'lexbunker-words-colours';
const WIDTH_KEY = 'lexbunker-words-width';
const SCALE_VAR = '--lexbunker-words-scale';
const MEASURE_VAR = '--lexbunker-words-measure';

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

/**
 * Makes the control for a box of words.
 *
 * @param {HTMLElement} pane The pane the words are in; the choices are set on it.
 * @return {{button: HTMLElement, panel: HTMLElement}} The button that opens the control, for the pane's head, and the control, for the pane.
 */
export function textControl( pane ) {
	let size = recall( SIZE_KEY, SIZES.length );
	let width = recall( WIDTH_KEY, WIDTHS.length );
	let colours = recall( COLOUR_KEY, COLOURS.length );
	const button = el( 'button', { className: 'lexbunker-button lexbunker-text-open', type: 'button', textContent: 'Text', ariaExpanded: 'false' } );
	button.setAttribute( 'aria-controls', 'lexbunker-text-panel' );
	const sizeName = el( 'span', { className: 'lexbunker-text-value' } );
	const widthName = el( 'span', { className: 'lexbunker-text-value' } );
	const step = ( label, text, onclick ) => el( 'button', { className: 'lexbunker-step', type: 'button', textContent: text, ariaLabel: label, onclick } );
	/** One choice: what it is called and what it is now, which go one under the other where the pane is narrow, then the two buttons that change it. */
	const row = ( name, value, less, more ) => el( 'div', { className: 'lexbunker-text-row' }, [
		el( 'span', { className: 'lexbunker-text-name' }, [ el( 'span', { textContent: name } ), value ] ),
		el( 'span', { className: 'lexbunker-steps' }, [ less, more ] ),
	] );
	const smaller = step( 'Smaller text', '−', () => change( 'size', -1 ) );
	const larger = step( 'Larger text', '+', () => change( 'size', 1 ) );
	const narrower = step( 'Shorter lines', '−', () => change( 'width', -1 ) );
	const wider = step( 'Longer lines', '+', () => change( 'width', 1 ) );
	const colour = el( 'select', { id: 'lexbunker-text-colours', className: 'lexbunker-select lexbunker-text-colours' },
		COLOURS.map( ( [ value, textContent ], at ) => el( 'option', { value: String( at ), textContent } ) ) );
	colour.addEventListener( 'change', () => {
		colours = Number( colour.value );
		remember( COLOUR_KEY, colours );
		apply();
	} );
	const panel = el( 'div', { id: 'lexbunker-text-panel', className: 'lexbunker-text-panel', role: 'group', ariaLabel: 'How the words are shown', hidden: true }, [
		row( 'Text size', sizeName, smaller, larger ),
		row( 'Line length', widthName, narrower, wider ),
		el( 'div', { className: 'lexbunker-text-row' }, [
			el( 'label', { className: 'lexbunker-text-name', htmlFor: colour.id, textContent: 'Colours' } ),
			colour,
		] ),
	] );

	/** Shows the choices, and sets them on the pane. */
	const apply = () => {
		pane.style.setProperty( SCALE_VAR, String( SIZES[ size ] ) );
		pane.style.setProperty( MEASURE_VAR, `${ WIDTHS[ width ] }ch` );
		if ( COLOURS[ colours ][ 0 ] ) {
			pane.dataset.colours = COLOURS[ colours ][ 0 ];
		} else {
			delete pane.dataset.colours;
		}
		colour.value = String( colours );
		sizeName.textContent = `${ Math.round( SIZES[ size ] * 100 ) }%`;
		widthName.textContent = `${ WIDTHS[ width ] } characters`;
		smaller.disabled = size === 0;
		larger.disabled = size === SIZES.length - 1;
		narrower.disabled = width === WIDTHS.length - 1;
		wider.disabled = width === 0;
	};
	/** Moves a choice a step, up being larger text or longer lines. Sizes grow along their list and widths shrink along theirs. */
	const change = ( which, by ) => {
		if ( which === 'size' ) {
			size = Math.min( SIZES.length - 1, Math.max( 0, size + by ) );
			remember( SIZE_KEY, size );
		} else {
			width = Math.min( WIDTHS.length - 1, Math.max( 0, width - by ) );
			remember( WIDTH_KEY, width );
		}
		apply();
		speak( which === 'size' ? sizeName.textContent : widthName.textContent );
	};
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
	apply();
	return { button, panel };
}
