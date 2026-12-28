/**
 * Talking to the site: the REST routes in includes/explorer.php,
 * includes/ocr.php and includes/words.php, and WordPress's own, asked as
 * the person signed in.
 */

/** What the page was given to start with: where the routes are, and the nonce that signs a request. */
export const api = window.lexbunker;

/** The address of one of this plugin's routes, with a query. rest_url() may already carry a query string (a site without pretty links), so the query joins with whichever mark is free. */
export const withQuery = ( path, query ) => api.rest + path + ( query ? ( api.rest.includes( '?' ) ? '&' : '?' ) + query : '' );

/** What is said when the site does not answer at all: the browser's own words for that ("Failed to fetch") say nothing of what to do. */
const NO_ANSWER = 'The site did not answer. Check that it is still running, then try again.';
/** What is said when the site answers with something other than its routes' JSON, as PHP does when it stops on an error. */
const NO_SENSE = 'The site ran into a problem and could not answer. Reload the page and try again.';
/** What WordPress's own refusals are said as, by their code: its words do not say what to do. */
const REFUSED = {
	rest_cookie_invalid_nonce: 'Your sign-in on this page has run out. Reload the page, then try again.',
	rest_not_logged_in: 'You are signed out of this site. Reload the page and sign in again.',
	rest_forbidden: 'Your account on this site may not do that. Ask an administrator of the site.',
};

/** What an address on this site answers, asked as the person signed in, or an error that carries a sentence saying what went wrong and what to do. */
export const ask = async ( url, options = {} ) => {
	let response;
	try {
		response = await fetch( url, {
			...options,
			headers: { 'X-WP-Nonce': api.nonce, 'Content-Type': 'application/json' },
		} );
	} catch ( error ) {
		throw new Error( NO_ANSWER );
	}
	let body;
	try {
		body = await response.json();
	} catch ( error ) {
		throw new Error( NO_SENSE );
	}
	if ( ! response.ok ) {
		throw new Error( REFUSED[ body?.code ] || body?.message || NO_SENSE );
	}
	return body;
};

/** The answer of one of this plugin's routes. */
export const call = ( path, options = {}, query = '' ) => ask( withQuery( path, query ), options );

/** Where a paper's PDF is served from, signed so a frame or a worker can ask for it. */
export const paperUrl = ( id ) => withQuery( `/file/${ id }`, `_wpnonce=${ api.nonce }` );
