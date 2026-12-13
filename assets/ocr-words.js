/**
 * The words in a picture of a page, read by tesseract.js in a worker of its
 * own, so the screen stays free while it reads. English only. The worker,
 * the engine and the language data all come from the plugin's own folder.
 */

/** Tesseract's neural-net reader alone: the one engine the shipped builds and language data hold. */
const LSTM_ONLY = 1;

let engine = null;

/**
 * Reads the words on a page's picture, starting the engine the first time.
 *
 * @param {string}            vendor Where the plugin serves tesseract.js from.
 * @param {HTMLCanvasElement} image  The page, drawn.
 * @return {Promise<string>} The page's words, a line of the page to a line.
 */
export async function pageWords( vendor, image ) {
	if ( ! engine ) {
		engine = import( `${ vendor }tesseract/tesseract.esm.min.js` ).then( ( tesseract ) =>
			tesseract.default.createWorker( 'eng', LSTM_ONLY, {
				workerPath: `${ vendor }tesseract/worker.min.js`,
				corePath: `${ vendor }tesseract/core`,
				langPath: `${ vendor }tesseract/lang`,
				// The worker is started from its own address, and the language data is left to the browser's ordinary cache.
				workerBlobURL: false,
				cacheMethod: 'none',
			} )
		);
		// An engine that did not start is started afresh for the next page.
		engine.catch( () => {
			engine = null;
		} );
	}
	const { data } = await ( await engine ).recognize( image );
	return data.text;
}

/** Stops the worker and frees the engine. */
export async function closeEngine() {
	const starting = engine;
	engine = null;
	if ( starting ) {
		await starting.then( ( worker ) => worker.terminate() ).catch( () => {} );
	}
}
