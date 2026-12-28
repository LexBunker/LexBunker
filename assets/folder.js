/**
 * Reads a case's folder a few papers at a time.
 *
 * The site has already listed every PDF in the folder as a paper
 * (lexbunker_list_folder() in includes/import.php); what is left is to open
 * each file, which is slow for a large case. So the site is asked to read
 * for a moment and answer, again and again until nothing is left. Between
 * the answers the site is free for a search or a PDF, and each answer says
 * how far the reading has got. What is read is kept as it is read, so a
 * closed tab loses nothing: the next reading takes up what is left.
 */
import { call } from './rest.js';

/** The name of the lock that keeps two tabs of the explorer from reading the same folder at once. */
const LOCK = 'lexbunker-folder';

/** The readings under way or waiting their turn, by case, so a case asked for twice is read once. */
const readings = new Map();
/** The cases whose reading is to stop after the answer it is waiting for, as before the case is removed. */
const halted = new Set();
let line = Promise.resolve();

/**
 * Reads what is left of a case's folder, after any folder already being read.
 *
 * @param {number}   caseId  The case.
 * @param {Function} onBatch Told `{ case, total, left, listed, court, number, papers }` after each answer, and waited for: how many PDFs the folder holds, how many are still to read, whether the court's own list was just read, the case's court and number as they now stand, and the rows of the papers just read.
 * @return {Promise} Settles when nothing is left to read; rejects with the sentence the site gave when it could not read the folder.
 */
export function readFolder( caseId, onBatch ) {
	if ( ! readings.has( caseId ) ) {
		const reading = () => readCase( caseId, onBatch );
		const run = line.then( () => ( navigator.locks ? navigator.locks.request( LOCK, reading ) : reading() ) ).finally( () => {
			readings.delete( caseId );
			halted.delete( caseId );
		} );
		line = run.catch( () => {} );
		readings.set( caseId, run );
	}
	return readings.get( caseId );
}

/**
 * Stops the reading of a case's folder once the request under way has been answered, so nothing more is written for it.
 *
 * @param {number} caseId The case.
 * @return {Promise} Settles when the case's folder is no longer being read.
 */
export function stopReading( caseId ) {
	if ( ! readings.has( caseId ) ) {
		return Promise.resolve();
	}
	halted.add( caseId );
	return readings.get( caseId ).catch( () => {} );
}

async function readCase( caseId, onBatch ) {
	let left = Infinity;
	for ( ;; ) {
		if ( halted.has( caseId ) ) {
			return;
		}
		const batch = await call( '/import/read', { method: 'POST', body: JSON.stringify( { case: caseId } ) } );
		// The screen takes in what was read before more is asked for, so an older answer never lands on a newer one.
		await onBatch( { case: caseId, ...batch } );
		// A folder that has stopped getting shorter holds a file the site cannot get past; asking again would not help.
		if ( ! batch.left || batch.left >= left ) {
			return;
		}
		left = batch.left;
	}
}
