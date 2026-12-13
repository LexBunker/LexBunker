/**
 * Making an element: its tag, its properties, and what goes inside it.
 */
export const el = ( tag, props = {}, kids = [] ) => {
	const node = Object.assign( document.createElement( tag ), props );
	node.append( ...kids );
	return node;
};
