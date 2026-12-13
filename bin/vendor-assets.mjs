#!/usr/bin/env node
/**
 * Puts what the browser needs to read a scanned page into assets/vendor/:
 * pdf.js to draw the page, tesseract.js to read it, and the English language
 * data. The plugin serves them from its own folder, so reading a page asks
 * nothing of any other site.
 *
 *   npm install && node bin/vendor-assets.mjs [folder]
 *
 * With a folder named they are put there instead, which is how
 * bin/release.mjs fills a release without touching this tree.
 *
 * Only the files named here are copied. pdf.js's modules are copied as .js:
 * many hosts do not serve .mjs as a script, and a browser refuses a module
 * that is not served as one.
 */
import { cpSync, mkdirSync, rmSync, statSync } from 'node:fs';
import { dirname, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';

const plugin = resolve( dirname( fileURLToPath( import.meta.url ) ), '..' );
const from = resolve( plugin, 'node_modules' );
const to = resolve( process.argv[ 2 ] || resolve( plugin, 'assets/vendor' ) );

/** Each file the browser loads, or a licence that travels with one: where npm put it, and where the plugin serves it. */
const FILES = [
	[ 'pdfjs-dist/build/pdf.min.mjs', 'pdfjs/pdf.min.js' ],
	[ 'pdfjs-dist/build/pdf.worker.min.mjs', 'pdfjs/pdf.worker.min.js' ],
	[ 'pdfjs-dist/LICENSE', 'pdfjs/LICENSE' ],
	// The decoders for the two ways a scan is usually packed (JBIG2, JPEG 2000) and for colour profiles.
	[ 'pdfjs-dist/wasm/jbig2.wasm', 'pdfjs/wasm/jbig2.wasm' ],
	[ 'pdfjs-dist/wasm/jbig2_nowasm_fallback.js', 'pdfjs/wasm/jbig2_nowasm_fallback.js' ],
	[ 'pdfjs-dist/wasm/openjpeg.wasm', 'pdfjs/wasm/openjpeg.wasm' ],
	[ 'pdfjs-dist/wasm/openjpeg_nowasm_fallback.js', 'pdfjs/wasm/openjpeg_nowasm_fallback.js' ],
	[ 'pdfjs-dist/wasm/qcms_bg.wasm', 'pdfjs/wasm/qcms_bg.wasm' ],
	[ 'pdfjs-dist/wasm/LICENSE_JBIG2', 'pdfjs/wasm/LICENSE_JBIG2' ],
	[ 'pdfjs-dist/wasm/LICENSE_OPENJPEG', 'pdfjs/wasm/LICENSE_OPENJPEG' ],
	[ 'pdfjs-dist/wasm/LICENSE_QCMS', 'pdfjs/wasm/LICENSE_QCMS' ],
	[ 'pdfjs-dist/wasm/LICENSE_PDFJS_JBIG2', 'pdfjs/wasm/LICENSE_PDFJS_JBIG2' ],
	[ 'pdfjs-dist/wasm/LICENSE_PDFJS_OPENJPEG', 'pdfjs/wasm/LICENSE_PDFJS_OPENJPEG' ],
	[ 'pdfjs-dist/wasm/LICENSE_PDFJS_QCMS', 'pdfjs/wasm/LICENSE_PDFJS_QCMS' ],

	[ 'tesseract.js/dist/tesseract.esm.min.js', 'tesseract/tesseract.esm.min.js' ],
	[ 'tesseract.js/dist/worker.min.js', 'tesseract/worker.min.js' ],
	[ 'tesseract.js/LICENSE.md', 'tesseract/LICENSE.md' ],
	// The engine, built three ways; the worker takes the fastest one the browser can run.
	[ 'tesseract.js-core/tesseract-core-relaxedsimd-lstm.wasm.js', 'tesseract/core/tesseract-core-relaxedsimd-lstm.wasm.js' ],
	[ 'tesseract.js-core/tesseract-core-simd-lstm.wasm.js', 'tesseract/core/tesseract-core-simd-lstm.wasm.js' ],
	[ 'tesseract.js-core/tesseract-core-lstm.wasm.js', 'tesseract/core/tesseract-core-lstm.wasm.js' ],
	[ 'tesseract.js-core/LICENSE', 'tesseract/core/LICENSE' ],
	[ '@tesseract.js-data/eng/4.0.0_best_int/eng.traineddata.gz', 'tesseract/lang/eng.traineddata.gz' ],

	// The font a PDF of a case's mail is set in (includes/pdf-write.php). It is PHP that reads it, not the browser.
	[ 'pdfjs-dist/standard_fonts/LiberationSans-Regular.ttf', 'fonts/LiberationSans-Regular.ttf' ],
	[ 'pdfjs-dist/standard_fonts/LICENSE_LIBERATION', 'fonts/LICENSE_LIBERATION' ],
];

rmSync( to, { recursive: true, force: true } );
let bytes = 0;
for ( const [ source, target ] of FILES ) {
	mkdirSync( dirname( resolve( to, target ) ), { recursive: true } );
	cpSync( resolve( from, source ), resolve( to, target ) );
	bytes += statSync( resolve( to, target ) ).size;
}
console.log( `${ FILES.length } files, ${ ( bytes / 1024 / 1024 ).toFixed( 1 ) } MB, in ${ to }` );
