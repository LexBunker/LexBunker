/**
 * Where the keyboard is, as a screen reader is told it: the role and name
 * the browser's own accessibility tree gives what has focus, and whether it
 * shows a ring. Asked of Chrome itself (its DevTools protocol), so a name is
 * the one computed from the page and not one a test worked out.
 */

/** Every node under one of the tree's, in the page's order. */
const under = ( byId, node, into = [] ) => {
	into.push( node );
	( node.childIds || [] ).forEach( ( id ) => byId.has( id ) && under( byId, byId.get( id ), into ) );
	return into;
};

/**
 * The helpers for one page.
 *
 * @param {import('@playwright/test').Page} page The page.
 * @return {Promise<Object>} `focus`, `on`, `pressTo`, `tree` and `dialogName`.
 */
export async function keysOf( page ) {
	const chrome = await page.context().newCDPSession( page );
	await chrome.send( 'Accessibility.enable' );

	/** The accessibility node of what an expression in the page gives: its role and name. */
	const nodeOf = async ( expression ) => {
		const { result } = await chrome.send( 'Runtime.evaluate', { expression } );
		if ( ! result.objectId ) {
			return null;
		}
		const { nodes } = await chrome.send( 'Accessibility.getPartialAXTree', { objectId: result.objectId, fetchRelatives: false } );
		await chrome.send( 'Runtime.releaseObject', { objectId: result.objectId } );
		return nodes[ 0 ] ? { role: nodes[ 0 ].role?.value || '', name: nodes[ 0 ].name?.value || '' } : null;
	};

	/** The accessibility tree under an element, every node in order, each with its `role` and `name`. */
	const tree = async ( selector ) => {
		const { result } = await chrome.send( 'Runtime.evaluate', { expression: `document.querySelector( ${ JSON.stringify( selector ) } )` } );
		const { node } = await chrome.send( 'DOM.describeNode', { objectId: result.objectId } );
		const { nodes } = await chrome.send( 'Accessibility.getFullAXTree' );
		const byId = new Map( nodes.map( ( one ) => [ one.nodeId, one ] ) );
		const root = nodes.find( ( one ) => one.backendDOMNodeId === node.backendNodeId );
		return ( root ? under( byId, root ) : [] ).filter( ( one ) => ! one.ignored ).map( ( one ) => ( { role: one.role?.value || '', name: one.name?.value || '' } ) );
	};

	/** What has the keyboard: its role and name in the accessibility tree, and whether it shows a ring (a text box shows its caret). */
	const focus = async () => {
		const seen = await page.evaluate( () => {
			const node = document.activeElement;
			const style = getComputedStyle( node );
			return {
				body: node === document.body || node === document.documentElement,
				what: `${ node.tagName.toLowerCase() }.${ node.className }`,
				text: node.textContent.trim(),
				ring: ( style.outlineStyle !== 'none' && parseFloat( style.outlineWidth ) > 0 ) || style.boxShadow !== 'none' || node.matches( 'textarea' ),
			};
		} );
		const node = seen.body ? null : await nodeOf( 'document.activeElement' );
		return { ...seen, role: node?.role || '', name: node?.name || '' };
	};

	/** After a step, where the keyboard must be: on something named `name`, with a ring. Throws the sentence that says otherwise. */
	const on = async ( step, name ) => {
		const at = await focus();
		if ( at.body ) {
			throw new Error( `${ step }, the keyboard is on nothing (the page's body).` );
		}
		if ( ! at.name || ! at.ring ) {
			throw new Error( `${ step }, the keyboard is on ${ at.what }, which ${ at.name ? `is named "${ at.name }" but shows no focus ring` : 'has no accessible name' }.` );
		}
		if ( name && ! ( name instanceof RegExp ? name.test( at.name ) : at.name === name ) ) {
			throw new Error( `${ step }, the keyboard is on "${ at.name }" (${ at.role }), not ${ name }.` );
		}
		return at;
	};

	/** Presses a key until the keyboard is on what a test in the page accepts. */
	const pressTo = async ( key, accepts, wanted = '', presses = 12 ) => {
		for ( let press = 0; press < presses; press++ ) {
			if ( await page.evaluate( accepts, wanted ) ) {
				return;
			}
			await page.keyboard.press( key );
		}
		throw new Error( `${ presses } presses of ${ key } did not reach ${ wanted || 'what was wanted' }; the keyboard is on ${ ( await focus() ).what }.` );
	};

	const dialogName = ( selector ) => nodeOf( `document.querySelector( ${ JSON.stringify( selector ) } )` );

	return { focus, on, pressTo, tree, dialogName };
}

/** For pressTo: whether the keyboard is on what a selector matches, or on what reads as a text. */
export const onSelector = ( selector ) => document.activeElement.matches( selector );
export const onText = ( text ) => document.activeElement.textContent === text;
