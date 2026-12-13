/**
 * Talking to the site: the REST routes in includes/explorer.php,
 * includes/ocr.php and includes/words.php, and WordPress's own, asked as
 * the person signed in.
 */

/** What the page was given to start with: where the routes are, and the nonce that signs a request. */
export const api = window.lexbunker;

/** The address of one of this plugin's routes, with a query. rest_url() may already carry a query string (a site without pretty links), so the query joins with whichever mark is free. */
export const withQuery = ( path, query ) => api.rest + path + ( query ? ( api.rest.includes( '?' ) ? '&' : '?' ) + query : '' );

/** What an address on this site answers, asked as the person signed in, or an error that carries the sentence the site gave. */
export const ask = async ( url, options = {} ) => {
	const response = await fetch( url, {
		...options,
		headers: { 'X-WP-Nonce': api.nonce, 'Content-Type': 'application/json' },
	} );
	const body = await response.json();
	if ( ! response.ok ) {
		throw new Error( body.message || response.statusText );
	}
	return body;
};

/** The answer of one of this plugin's routes. */
export const call = ( path, options = {}, query = '' ) => ask( withQuery( path, query ), options );

/** Where a paper's PDF is served from, signed so a frame or a worker can ask for it. */
export const paperUrl = ( id ) => withQuery( `/file/${ id }`, `_wpnonce=${ api.nonce }` );
