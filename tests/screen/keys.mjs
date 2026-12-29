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

	/** The accessibility tree under an element, or of the whole page when none is named: every node in order, each with its `role` and `name`, and a heading with its `level`. */
	const tree = async ( selector ) => {
		const { nodes } = await chrome.send( 'Accessibility.getFullAXTree' );
		const byId = new Map( nodes.map( ( one ) => [ one.nodeId, one ] ) );
		let root = nodes.find( ( one ) => ! one.parentId );
		if ( selector ) {
			const { result } = await chrome.send( 'Runtime.evaluate', { expression: `document.querySelector( ${ JSON.stringify( selector ) } )` } );
			const { node } = await chrome.send( 'DOM.describeNode', { objectId: result.objectId } );
			root = nodes.find( ( one ) => one.backendDOMNodeId === node.backendNodeId );
		}
		return ( root ? under( byId, root ) : [] ).filter( ( one ) => ! one.ignored ).map( ( one ) => ( {
			role: one.role?.value || '',
			name: one.name?.value || '',
			level: one.properties?.find( ( property ) => property.name === 'level' )?.value?.value,
		} ) );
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

/**
 * Writes down everything said aloud on a page from here on: each line added
 * to a place a screen reader listens to, and whether that place is inside a
 * dialog. A dialog's own place is heard only while the dialog is open: a line
 * said into one that is about to close is not heard.
 *
 * @param {import('@playwright/test').Page} page The page, already showing the screen.
 * @return {Promise<Object>} `spokenSo()`, how many lines have been said; `spoken( from )`, what has been said since, not as a failure; `alerts( from )`, what has been said since as a failure; `hears( from, pattern )`, which waits for a line since that matches; `hearsInPage( from, pattern )`, which waits for one said where the page is heard, outside every dialog.
 */
export async function listenTo( page ) {
	await page.evaluate( () => {
		window.spoken = [];
		new MutationObserver( ( changes ) => {
			for ( const change of changes ) {
				for ( const node of change.addedNodes ) {
					const region = ( node.nodeType === 1 ? node : node.parentElement )?.closest( '[role="log"], [role="alert"], [role="status"], [aria-live]' );
					if ( region && node.textContent ) {
						window.spoken.push( { urgent: region.matches( '[role="alert"], [aria-live="assertive"]' ), inDialog: !! region.closest( 'dialog' ), text: node.textContent } );
					}
				}
			}
		} ).observe( document.body, { childList: true, subtree: true } );
	} );
	return {
		spokenSo: () => page.evaluate( () => window.spoken.length ),
		spoken: ( from = 0 ) => page.evaluate( ( at ) => window.spoken.slice( at ).filter( ( one ) => ! one.urgent ).map( ( one ) => one.text ), from ),
		alerts: ( from = 0 ) => page.evaluate( ( at ) => window.spoken.slice( at ).filter( ( one ) => one.urgent ).map( ( one ) => one.text ), from ),
		hears: ( from, pattern, timeout = 60 * 1000 ) => page.waitForFunction( ( [ at, source ] ) => window.spoken.slice( at ).some( ( one ) => new RegExp( source ).test( one.text ) ), [ from, pattern.source ], { timeout } ),
		hearsInPage: ( from, pattern, timeout = 60 * 1000 ) => page.waitForFunction( ( [ at, source ] ) => window.spoken.slice( at ).some( ( one ) => ! one.inDialog && new RegExp( source ).test( one.text ) ), [ from, pattern.source ], { timeout } ),
	};
}

/** Whether a node of the accessibility tree is one of a list's choices. */
export const isOption = ( node ) => /^(option|listboxoption|row)$/i.test( node.role );
