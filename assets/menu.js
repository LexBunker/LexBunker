/**
 * A button that opens a menu, as the keyboard and a screen reader expect
 * one (the WAI-ARIA menu button): Enter, Space or the down arrow opens it
 * with the first item ready, the arrows, Home, End and a letter move among
 * the items, Escape closes it and goes back to the button, Tab closes it
 * and moves on, and a click anywhere else closes it. Choosing an item
 * closes it too, with the keyboard back on the button, so whatever the item
 * opens can return there.
 */
import { moved } from './rove.js';

/** How many menus have been made, for each to have an id its button can name. */
let made = 0;

/**
 * Makes a button and a menu into a menu button. The menu's items are the
 * elements in it with the role `menuitem`, buttons or links.
 *
 * @param {HTMLElement} button The button.
 * @param {HTMLElement} menu   The menu, which starts hidden.
 * @param {Function}    opened Told each time the menu opens, for an item that reads what it says afresh.
 * @return {Object} `close()`, which shuts the menu and, when the keyboard was in it, goes back to the button; and `isOpen()`.
 */
export function menuButton( button, menu, opened = () => {} ) {
	menu.id = menu.id || `lexbunker-menu-${ ++made }`;
	button.setAttribute( 'aria-haspopup', 'menu' );
	button.setAttribute( 'aria-controls', menu.id );
	button.setAttribute( 'aria-expanded', 'false' );
	const items = () => [ ...menu.querySelectorAll( '[role="menuitem"]' ) ];
	// The items are reached by the arrows, not by Tab.
	items().forEach( ( item ) => ( item.tabIndex = -1 ) );

	const show = ( open ) => {
		menu.hidden = ! open;
		button.setAttribute( 'aria-expanded', String( open ) );
	};
	const open = ( atLast = false ) => {
		show( true );
		opened();
		const all = items();
		all[ atLast ? all.length - 1 : 0 ]?.focus();
	};
	const close = () => {
		const within = menu.contains( document.activeElement );
		show( false );
		if ( within ) {
			button.focus();
		}
	};

	// Enter and Space press the button, so they arrive here as a click too.
	button.addEventListener( 'click', () => ( menu.hidden ? open() : close() ) );
	button.addEventListener( 'keydown', ( event ) => {
		if ( event.key === 'ArrowDown' || event.key === 'ArrowUp' ) {
			event.preventDefault();
			open( event.key === 'ArrowUp' );
		}
	} );

	menu.addEventListener( 'keydown', ( event ) => {
		if ( event.metaKey || event.ctrlKey || event.altKey ) {
			return;
		}
		if ( event.key === 'Escape' ) {
			event.preventDefault();
			close();
		} else if ( event.key === 'Tab' ) {
			// Back on the button, from where Tab goes on to what follows the menu and Shift+Tab to what comes before it.
			close();
		} else if ( event.key === ' ' && event.target.matches( 'a' ) ) {
			// A link in a menu is chosen by Space as a button is.
			event.preventDefault();
			event.target.click();
		} else {
			const to = moved( items(), document.activeElement, event.key, true );
			if ( to ) {
				event.preventDefault();
				to.focus();
			}
		}
	} );

	// Before the item's own listener hears the click, so what the item opens finds the keyboard on the button.
	menu.addEventListener( 'click', ( event ) => event.target.closest( '[role="menuitem"]' ) && close(), true );

	const both = [ button, menu ];
	document.addEventListener( 'click', ( event ) => {
		if ( ! both.some( ( part ) => part.contains( event.target ) ) ) {
			show( false );
		}
	} );
	// The keyboard gone elsewhere, by "/" to the search box, leaves no menu open behind it.
	menu.addEventListener( 'focusout', ( event ) => {
		if ( event.relatedTarget && ! both.some( ( part ) => part.contains( event.relatedTarget ) ) ) {
			show( false );
		}
	} );

	return { close, isOpen: () => ! menu.hidden };
}
