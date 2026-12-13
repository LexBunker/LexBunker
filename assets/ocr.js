/**
 * Reads the scanned pages of a case, so nobody has to ask for OCR.
 *
 * When a case is opened the site is asked which of its pages no reader got
 * words from: scans, among them the ones the court stamped, whose only text
 * is the stamp. Each is drawn (ocr-page.js), read (ocr-words.js) and sent
 * back to be kept, one page at a time; the site puts what was read under the
 * stamp, or keeps the stamp alone when nothing more was found. A page is kept the moment it is read, so
 * closing the tab loses at most the page in hand; the next visit asks again
 * and gets only what is still unread. A page that has words is never asked
 * for, and the site would refuse it.
 */
import { api, call, paperUrl } from './rest.js';
import { pageImage, closePdf } from './ocr-page.js';
import { pageWords, closeEngine } from './ocr-words.js';

/** The name of the lock that keeps two tabs of the explorer from reading the same pages at once. */
const LOCK = 'lexbunker-ocr';

/** The newest case asked for. An older case's reading stops at its next page. */
let latest = 0;
let line = Promise.resolve();

/**
 * Starts reading a case's unread pages, after any reading already under way
 * has stopped.
 *
 * @param {number}   caseId     The case.
 * @param {Function} onProgress Told `{ paper, at, of }` as each page starts, and `null` when there is nothing left.
 * @param {Function} onPaper    Told the paper's row, as the record now has it, after each page is kept, whichever case is open by then.
 */
export function readScans( caseId, onProgress, onPaper ) {
	const run = ++latest;
	onProgress( null );
	if ( ! api.ocr || ! caseId ) {
		return;
	}
	const reading = () => readCase( caseId, () => run === latest, onProgress, onPaper );
	line = line.then( () => ( navigator.locks ? navigator.locks.request( LOCK, reading ) : reading() ) ).catch( () => {} );
}

async function readCase( caseId, wanted, onProgress, onPaper ) {
	if ( ! wanted() ) {
		return;
	}
	const { pages } = await call( '/unread', {}, `case=${ caseId }` );
	await readPages( pages, wanted, onProgress, onPaper );
}

/**
 * Reads the pages it is given, one at a time, each kept the moment it is read.
 *
 * @param {Array}    pages      Each `{ paper, page }`.
 * @param {Function} wanted     Returns false once the reading should stop at the next page.
 * @param {Function} onProgress Told `{ paper, at, of }` as each page starts, and `null` at the end while the reading is still wanted.
 * @param {Function} onPaper    Told the paper's row after each page is kept.
 */
async function readPages( pages, wanted, onProgress, onPaper ) {
	try {
		for ( const [ index, { paper, page } ] of pages.entries() ) {
			if ( ! wanted() ) {
				return;
			}
			onProgress( { paper, at: index + 1, of: pages.length } );
			try {
				const words = await pageWords( api.ocr, await pageImage( api.ocr, paperUrl( paper ), page ) );
				const row = await call( `/papers/${ paper }/pages/${ page }`, { method: 'POST', body: JSON.stringify( { words } ) } );
				onPaper( row );
			} catch ( error ) {
				// A page that cannot be drawn or read stays unread; the rest are still read.
			}
		}
	} finally {
		if ( wanted() ) {
			onProgress( null );
		}
		if ( pages.length ) {
			await closePdf();
			await closeEngine();
		}
	}
}

/**
 * Which pages of one paper need reading: those nothing has read and the
 * scans that carry only a header or a stamp as text.
 *
 * @param {number} paperId The paper.
 * @return {Promise<number[]>} The pages' numbers, first page first.
 */
export async function pagesToRead( paperId ) {
	const { pages } = await call( `/papers/${ paperId }/unread` );
	return pages;
}

/**
 * Reads the given pages of one paper on request, after any reading already
 * under way has stopped, and resolves when it has finished or been stopped.
 *
 * @param {number}   paperId    The paper.
 * @param {number[]} pages      The pages' numbers.
 * @param {Function} stopped    Returns true once the reading should stop at the next page.
 * @param {Function} onProgress Told `{ paper, at, of }` as each page starts.
 * @param {Function} onPaper    Told the paper's row after each page is kept.
 */
export function readPaperPages( paperId, pages, stopped, onProgress, onPaper ) {
	const reading = () => readPages( pages.map( ( page ) => ( { paper: paperId, page } ) ), () => ! stopped(), onProgress, onPaper );
	const turn = line.then( () => ( navigator.locks ? navigator.locks.request( LOCK, reading ) : reading() ) );
	line = turn.catch( () => {} );
	return turn;
}
