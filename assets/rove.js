/**
 * Which of a set of items a key moves to, for the things on screen that are
 * walked with the arrow keys: the More menu's items and the folder
 * chooser's folders. The keys are the ones a menu or a list answers to
 * everywhere: the arrows, Home and End, and a letter for the next item that
 * begins with it.
 */

/**
 * The item a key moves to.
 *
 * @param {HTMLElement[]} items The items, in order.
 * @param {Element}       from  The item the keyboard is at, or anything else when it is at none.
 * @param {string}        key   The key pressed, as a keyboard event names it.
 * @param {boolean}       wrap  Whether a step past the last item comes round to the first, as in a menu.
 * @return {?HTMLElement} The item, or null when the key moves nowhere.
 */
export function moved( items, from, key, wrap ) {
	const count = items.length;
	const at = items.indexOf( from );
	if ( ! count ) {
		return null;
	}
	const step = ( by ) => {
		const to = at < 0 ? ( by > 0 ? 0 : count - 1 ) : at + by;
		return items[ wrap ? ( to + count ) % count : Math.min( count - 1, Math.max( 0, to ) ) ];
	};
	switch ( key ) {
		case 'ArrowDown':
			return step( 1 );
		case 'ArrowUp':
			return step( -1 );
		case 'Home':
			return items[ 0 ];
		case 'End':
			return items[ count - 1 ];
	}
	// A letter: the next item after this one that begins with it, round to the top.
	if ( key.length === 1 && key.trim() ) {
		for ( let ahead = 1; ahead <= count; ahead++ ) {
			const item = items[ ( Math.max( at, 0 ) + ahead ) % count ];
			if ( item.textContent.trim().toLowerCase().startsWith( key.toLowerCase() ) ) {
				return item;
			}
		}
	}
	return null;
}
