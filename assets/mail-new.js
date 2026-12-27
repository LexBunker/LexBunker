/**
 * Which messages of a case were added by the automatic update and have not
 * been opened since: the "new" flags and the count on the Mail button.
 *
 * What is new is kept in this browser (localStorage), for each signed-in
 * user and each case, because "seen" is a fact about a person reading and
 * not about the case: the site holds the case for everyone who may read it,
 * and one person opening a message must not clear it for another. A browser
 * that is cleared forgets it, and the messages are then simply not new: the
 * mail itself is never lost. Ids of messages since taken out of the case
 * are dropped whenever the list is counted against the papers.
 */
import { api } from './rest.js';

/** The most ids kept for one case, so a case that is never opened does not fill the browser's storage. */
const MOST_KEPT = 500;

const keyOf = ( caseId ) => `lexbunker-new-mail-${ api.user || 0 }-${ caseId }`;

const read = ( caseId ) => {
	try {
		const ids = JSON.parse( localStorage.getItem( keyOf( caseId ) ) || '[]' );
		return Array.isArray( ids ) ? ids.filter( Number.isInteger ) : [];
	} catch ( e ) {
		return [];
	}
};

const write = ( caseId, ids ) => {
	try {
		if ( ids.length ) {
			localStorage.setItem( keyOf( caseId ), JSON.stringify( ids.slice( -MOST_KEPT ) ) );
		} else {
			localStorage.removeItem( keyOf( caseId ) );
		}
	} catch ( e ) {}
};

/**
 * Notes that these messages arrived by themselves.
 *
 * @param {number}   caseId The case.
 * @param {number[]} ids    The messages' papers.
 */
export const noteNew = ( caseId, ids ) => write( caseId, [ ...new Set( [ ...read( caseId ), ...ids ] ) ] );

/**
 * Whether a message is still new.
 *
 * @param {number} caseId The case.
 * @param {number} id     The message's paper.
 * @return {boolean} Whether it is.
 */
export const isNew = ( caseId, id ) => read( caseId ).includes( id );

/**
 * Lets go of messages: opened, or all of the case's.
 *
 * @param {number}    caseId The case.
 * @param {number[]=} ids    The messages to let go; every one of the case when none are given.
 */
export const clearNew = ( caseId, ids ) => write( caseId, ids ? read( caseId ).filter( ( id ) => ! ids.includes( id ) ) : [] );

/**
 * How many messages of the case are new, counting only those the case still holds.
 *
 * @param {number}   caseId The case.
 * @param {Object[]} papers The case's papers.
 * @return {number} The count.
 */
export const countNew = ( caseId, papers ) => {
	const held = new Set( papers.filter( ( paper ) => paper.mail ).map( ( paper ) => paper.id ) );
	const ids = read( caseId );
	const still = ids.filter( ( id ) => held.has( id ) );
	if ( still.length !== ids.length ) {
		write( caseId, still );
	}
	return still.length;
};
