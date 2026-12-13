/**
 * A list that keeps in the page only the rows near what is in view, so a
 * case of five thousand papers costs the browser about what fifty do.
 *
 * Every row has the same height, which is what lets a row's place be worked
 * out instead of measured. The scrolling box holds one element as tall as
 * all the rows together, which gives the scrollbar its true length, and
 * inside it the few rows in the page, moved down to where they belong. As
 * the box scrolls, the rows are made again a few at a time.
 *
 * One row can be kept in the page wherever the view is: the chosen one,
 * which the list names to a screen reader and so must always be there. The
 * elements that only hold and place the rows are marked as presentation,
 * so a screen reader finds the rows directly inside the list.
 */
import { el } from './dom.js';

/** Rows kept ready above and below the ones in view, so a scroll shows rows and not a gap. The rows are made again each time the view has moved this many. */
const SPARE_ROWS = 8;

/**
 * Makes a scrolling element into a windowed list: it keeps in the page only
 * the rows in view and a few either side, however many rows there are.
 *
 * @param {HTMLElement} box The element that scrolls.
 * @return {Object} `show`, `redraw`, `keep`, `reveal` and `at`, below.
 */
export function windowed( box ) {
	const slice = el( 'div', { className: 'lexbunker-slice', role: 'presentation' } );
	// Holds the kept row, at its own place, while that is outside the slice.
	const apart = el( 'div', { className: 'lexbunker-slice', role: 'presentation' } );
	const all = el( 'div', { className: 'lexbunker-rows', role: 'presentation' }, [ slice ] );
	let kept = -1;
	let count = 0;
	let height = 1;
	let make = null;
	let from = 0;
	let to = -1;

	/** Makes the rows the view now needs, when they are not the ones in the page, or whatever they are when `anew`. */
	const render = ( anew ) => {
		const top = Math.floor( box.scrollTop / height );
		const first = Math.max( 0, ( Math.floor( top / SPARE_ROWS ) - 1 ) * SPARE_ROWS );
		const last = Math.min( count, first + Math.ceil( box.clientHeight / height ) + 3 * SPARE_ROWS ) - 1;
		if ( ! anew && first === from && last === to ) {
			return;
		}
		from = first;
		to = last;
		const nodes = [];
		for ( let index = first; index <= last; index++ ) {
			nodes.push( make( index ) );
		}
		slice.style.transform = `translateY(${ first * height }px)`;
		slice.replaceChildren( ...nodes );
		// The kept row, when the slice does not hold it, goes before or after the slice, as it is in the list.
		if ( kept >= 0 && kept < count && ( kept < first || kept > last ) ) {
			apart.style.transform = `translateY(${ kept * height }px)`;
			apart.replaceChildren( make( kept ) );
			all.insertBefore( apart, kept < first ? slice : null );
		} else {
			apart.remove();
		}
	};

	box.addEventListener( 'scroll', () => make && render( false ), { passive: true } );
	new ResizeObserver( () => make && render( false ) ).observe( box );

	return {
		/**
		 * Lists rows in the box, where it is scrolled to.
		 *
		 * @param {number}   rows      How many there are.
		 * @param {number}   rowHeight The height of each, in pixels.
		 * @param {Function} makeRow   Given a row's place, counted from 0, makes its element.
		 */
		show( rows, rowHeight, makeRow ) {
			count = rows;
			height = rowHeight;
			make = makeRow;
			all.style.height = `${ rows * rowHeight }px`;
			if ( all.parentNode !== box || box.children.length !== 1 ) {
				box.replaceChildren( all );
			}
			render( true );
		},

		/** Makes the rows in the page again, after what they show has changed. */
		redraw() {
			if ( make && all.parentNode === box ) {
				render( true );
			}
		},

		/** Names the row to keep in the page however far the view moves from it, or -1 for none. It takes effect when the rows are next made. */
		keep( index ) {
			kept = index;
		},

		/** Scrolls the box no further than it takes to bring a row wholly into view. */
		reveal( index ) {
			const top = index * height;
			if ( top < box.scrollTop ) {
				box.scrollTop = top;
			} else if ( top + height > box.scrollTop + box.clientHeight ) {
				box.scrollTop = top + height - box.clientHeight;
			}
			render( false );
		},

		/** The place of the row at a height of the window, as a click reports it, or -1 where there is none. */
		at( clientY ) {
			const index = Math.floor( ( clientY - box.getBoundingClientRect().top + box.scrollTop ) / height );
			return all.parentNode === box && index >= 0 && index < count ? index : -1;
		},
	};
}
