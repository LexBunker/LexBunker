/**
 * A picture of one page of a PDF, drawn by pdf.js at the size OCR reads best.
 * pdf.js takes the file apart in its own worker; only the drawing is done
 * here. The last PDF stays open, so a paper's pages are drawn from one copy.
 */

/** A PDF measures a page in points, 72 to the inch; a scan is read best at 300 dots to the inch. */
const POINTS_PER_INCH = 72;
const OCR_DPI = 300;

/** The longest side a picture may have, in pixels, so a plan-sized page does not ask for more memory than a browser gives a canvas. */
const LONGEST_SIDE = 4000;

/** How far past a line of text the paint goes on each side, and how far a letter's tail hangs under its line, as parts of the letters' height. */
const COVER_PAST = 0.15;
const COVER_TAIL = 0.3;

let pdfjs = null;
let open = { url: '', task: null };

/**
 * Draws one page of a PDF as a picture OCR can read, opening the PDF first
 * when it is not the one already open.
 *
 * @param {string} vendor Where the plugin serves pdf.js from.
 * @param {string} url    The PDF.
 * @param {number} number The page, counted from 1.
 * @return {Promise<HTMLCanvasElement>} The page, drawn.
 */
export async function pageImage( vendor, url, number ) {
	if ( ! pdfjs ) {
		pdfjs = await import( `${ vendor }pdfjs/pdf.min.js` );
		pdfjs.GlobalWorkerOptions.workerSrc = `${ vendor }pdfjs/pdf.worker.min.js`;
	}
	if ( open.url !== url ) {
		await closePdf();
		const response = await fetch( url );
		if ( ! response.ok ) {
			throw new Error( response.statusText );
		}
		open = { url, task: pdfjs.getDocument( { data: await response.arrayBuffer(), wasmUrl: `${ vendor }pdfjs/wasm/`, isEvalSupported: false } ) };
	}
	const page = await ( await open.task.promise ).getPage( number );
	const size = page.getViewport( { scale: 1 } );
	const viewport = page.getViewport( { scale: Math.min( OCR_DPI / POINTS_PER_INCH, LONGEST_SIDE / Math.max( size.width, size.height ) ) } );
	const canvas = Object.assign( document.createElement( 'canvas' ), { width: Math.ceil( viewport.width ), height: Math.ceil( viewport.height ) } );
	await page.render( { canvas, viewport } ).promise;
	await coverText( page, viewport, canvas );
	page.cleanup();
	return canvas;
}

/**
 * Paints over the page's own text, which is the court's stamp on a scan it
 * stamped. The record has those words exactly, from the text layer, so OCR
 * is asked only for what the picture says. Left in, a few small crisp lines
 * above a scan can make the engine take the scan's print for a figure and
 * read none of it.
 *
 * @param {Object}            page     The page, as pdf.js holds it.
 * @param {Object}            viewport The size it was drawn at.
 * @param {HTMLCanvasElement} canvas   The page, drawn.
 */
async function coverText( page, viewport, canvas ) {
	const { items } = await page.getTextContent();
	const paint = canvas.getContext( '2d' );
	paint.save();
	paint.fillStyle = '#fff';
	for ( const item of items ) {
		if ( ! item.str || ! item.str.trim() ) {
			continue;
		}
		const [ , , across, up, x, y ] = pdfjs.Util.transform( viewport.transform, item.transform );
		const tall = Math.hypot( across, up );
		// From above the tallest letter to below the lowest tail, and a little past each end.
		paint.fillRect( x - tall * COVER_PAST, y - tall * ( 1 + COVER_PAST ), item.width * viewport.scale + 2 * tall * COVER_PAST, tall * ( 1 + COVER_TAIL + 2 * COVER_PAST ) );
	}
	paint.restore();
}

/** Lets go of the open PDF and the memory it holds. */
export async function closePdf() {
	const { task } = open;
	open = { url: '', task: null };
	if ( task ) {
		await task.destroy().catch( () => {} );
	}
}
