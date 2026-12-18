// Small PDFs written by hand so the tests need no PDF library of their own:
// lines of text laid out on a page, a page's raw content stream, one page
// that is only a picture, as a scan is, pages with nothing on them, or the
// start of a PDF and no more. pdf.js rebuilds the cross-reference table
// itself, so the offsets need not be exact.

import { deflateSync, inflateSync } from 'node:zlib';

/** The type size the pages are set in. */
export const TYPE_SIZE = 12;
/** Where a page's single line of text starts: one inch in, one inch down. */
const MARGIN_X = 72;
const TOP_Y = 720;

/** One line of text per page, or `{ content }` with a page's raw content stream (`/F1` is Helvetica). */
export function textPdf(pages) {
	return pdfFromStreams(pages.map((page) => (typeof page === 'string' ? runStream([{ x: MARGIN_X, y: TOP_Y, text: page }]) : page.content)));
}

/**
 * Positioned runs per page: `[[{ x, y, text, size? }]]`, so a test can lay
 * columns out the way a court's list export does.
 */
export function runsPdf(pages) {
	return pdfFromStreams(pages.map(runStream));
}

/**
 * A PDF of `count` pages with nothing on them. No page has a text layer, so
 * the file reads as a scan of that many pages does before OCR reaches it.
 */
export function blankPdf(count) {
	return pdfFromStreams(Array.from({ length: count }, () => ''));
}

/** How many of a PDF's first bytes are kept by a download that was cut short: its header and the start of its first object, and nothing a reader can open. */
const CUT_SHORT_BYTES = 120;

/** The start of a PDF and no more, as a download that was cut short leaves it: named as a PDF and begun as one, which no reader can open. */
export function cutShortPdf() {
	return textPdf(['A paper that did not finish arriving.']).subarray(0, CUT_SHORT_BYTES);
}

function runStream(runs) {
	return runs.map(({ x, y, text, size = TYPE_SIZE }) => `BT /F1 ${size} Tf ${x} ${y} Td (${escapeText(text)}) Tj ET`).join('\n');
}

/** A PDF with one Helvetica font (/F1) and the given content stream per page. */
export function pdfFromStreams(streams) {
	const objects = [];
	const add = (body) => objects.push(body) && objects.length;
	const font = add('<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>');
	const pageIds = [];
	const pagesId = objects.length + 1 + streams.length * 2;
	for (const stream of streams) {
		const content = add(`<< /Length ${stream.length} >>\nstream\n${stream}\nendstream`);
		pageIds.push(add(`<< /Type /Page /Parent ${pagesId} 0 R /MediaBox [0 0 612 792] /Resources << /Font << /F1 ${font} 0 R >> >> /Contents ${content} 0 R >>`));
	}
	const pages = add(`<< /Type /Pages /Kids [${pageIds.map((id) => `${id} 0 R`).join(' ')}] /Count ${pageIds.length} >>`);
	const catalog = add(`<< /Type /Catalog /Pages ${pages} 0 R >>`);
	let out = '%PDF-1.4\n';
	const offsets = [];
	objects.forEach((body, i) => {
		offsets.push(out.length);
		out += `${i + 1} 0 obj\n${body}\nendobj\n`;
	});
	const xref = out.length;
	out += `xref\n0 ${objects.length + 1}\n0000000000 65535 f \n`;
	for (const offset of offsets) {
		out += `${String(offset).padStart(10, '0')} 00000 n \n`;
	}
	out += `trailer\n<< /Size ${objects.length + 1} /Root ${catalog} 0 R >>\nstartxref\n${xref}\n%%EOF\n`;
	return Buffer.from(out, 'latin1');
}

function escapeText(text) {
	return text.replace(/[()\\]/g, '\\$&');
}

/**
 * A one-page PDF whose only content is an 8-bit grey image of `width` by
 * `height` pixels, top row first, drawn across the width of a letter page.
 * There is no text layer: the page reads as a scan does.
 */
export function imagePdf(gray, width, height) {
	const pixels = deflateSync(gray);
	const drawnHeight = Math.round((612 * height) / width);
	const content = `q 612 0 0 ${drawnHeight} 0 ${792 - 72 - drawnHeight} cm /Im1 Do Q`;
	const objects = [
		'<< /Type /Catalog /Pages 2 0 R >>',
		'<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
		'<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] /Resources << /XObject << /Im1 4 0 R >> >> /Contents 5 0 R >>',
		Buffer.concat([
			Buffer.from(`<< /Type /XObject /Subtype /Image /Width ${width} /Height ${height} /ColorSpace /DeviceGray /BitsPerComponent 8 /Filter /FlateDecode /Length ${pixels.length} >>\nstream\n`, 'latin1'),
			pixels,
			Buffer.from('\nendstream', 'latin1'),
		]),
		`<< /Length ${content.length} >>\nstream\n${content}\nendstream`,
	];
	const parts = [Buffer.from('%PDF-1.4\n', 'latin1')];
	const offsets = [];
	let length = parts[0].length;
	objects.forEach((body, i) => {
		offsets.push(length);
		const chunk = Buffer.concat([Buffer.from(`${i + 1} 0 obj\n`, 'latin1'), Buffer.isBuffer(body) ? body : Buffer.from(body, 'latin1'), Buffer.from('\nendobj\n', 'latin1')]);
		parts.push(chunk);
		length += chunk.length;
	});
	let trailer = `xref\n0 ${objects.length + 1}\n0000000000 65535 f \n`;
	for (const offset of offsets) {
		trailer += `${String(offset).padStart(10, '0')} 00000 n \n`;
	}
	trailer += `trailer\n<< /Size ${objects.length + 1} /Root 1 0 R >>\nstartxref\n${length}\n%%EOF\n`;
	parts.push(Buffer.from(trailer, 'latin1'));
	return Buffer.concat(parts);
}

/**
 * The picture in a PDF imagePdf() wrote: its grey pixels, top row first,
 * and its width and height. For a scan to be put on another page.
 */
export function picture(pdf) {
	const head = pdf.indexOf('/Subtype /Image');
	const said = pdf.subarray(head, pdf.indexOf('stream\n', head)).toString('latin1');
	const start = pdf.indexOf('stream\n', head) + 'stream\n'.length;
	const length = Number(/\/Length (\d+)/.exec(said)[1]);
	return { gray: inflateSync(pdf.subarray(start, start + length)), width: Number(/\/Width (\d+)/.exec(said)[1]), height: Number(/\/Height (\d+)/.exec(said)[1]) };
}

/** A picture of `width` by `height` pixels with nothing on it: white paper, as the back of a scanned sheet is. */
export function blankPicture(width, height) {
	return { gray: Buffer.alloc(width * height, 0xff), width, height };
}

/** How far under the top of the page a stamped scan's picture starts, in points: below the lines the court's system prints at the head of the page. */
const STAMPED_PICTURE_TOP = 180;

/** The width of a letter page in points, which a scan's picture fills. */
const PAGE_WIDTH = 612;

/**
 * A scan the court's system stamped: each page is a picture, as a scan's is,
 * with the stamp's lines set over it as text, which is all the text layer
 * the page has. `pages` is `[{ picture: { gray, width, height }, runs: [{ x, y, text, size? }], drawn?, top? }]`;
 * `drawn` is the width in points the picture is set at, the page's width when left out, and
 * `top` how far under the top of the page it starts, 0 for a scan of the whole sheet.
 */
export function stampedScanPdf(pages) {
	const objects = [];
	const add = (body) => objects.push(body) && objects.length;
	const font = add('<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>');
	const pageIds = [];
	const pagesId = objects.length + 1 + pages.length * 3;
	for (const { picture: { gray, width, height }, runs, drawn = PAGE_WIDTH, top = STAMPED_PICTURE_TOP } of pages) {
		const pixels = deflateSync(gray);
		const image = add(Buffer.concat([
			Buffer.from(`<< /Type /XObject /Subtype /Image /Width ${width} /Height ${height} /ColorSpace /DeviceGray /BitsPerComponent 8 /Filter /FlateDecode /Length ${pixels.length} >>\nstream\n`, 'latin1'),
			pixels,
			Buffer.from('\nendstream', 'latin1'),
		]));
		const drawnHeight = Math.round((drawn * height) / width);
		const stream = `q ${drawn} 0 0 ${drawnHeight} 0 ${792 - top - drawnHeight} cm /Im1 Do Q\n${runStream(runs)}`;
		const content = add(`<< /Length ${stream.length} >>\nstream\n${stream}\nendstream`);
		pageIds.push(add(`<< /Type /Page /Parent ${pagesId} 0 R /MediaBox [0 0 612 792] /Resources << /Font << /F1 ${font} 0 R >> /XObject << /Im1 ${image} 0 R >> >> /Contents ${content} 0 R >>`));
	}
	const kids = add(`<< /Type /Pages /Kids [${pageIds.map((id) => `${id} 0 R`).join(' ')}] /Count ${pageIds.length} >>`);
	const catalog = add(`<< /Type /Catalog /Pages ${kids} 0 R >>`);
	const parts = [Buffer.from('%PDF-1.4\n', 'latin1')];
	const offsets = [];
	let length = parts[0].length;
	objects.forEach((body, i) => {
		offsets.push(length);
		const chunk = Buffer.concat([Buffer.from(`${i + 1} 0 obj\n`, 'latin1'), Buffer.isBuffer(body) ? body : Buffer.from(body, 'latin1'), Buffer.from('\nendobj\n', 'latin1')]);
		parts.push(chunk);
		length += chunk.length;
	});
	let trailer = `xref\n0 ${objects.length + 1}\n0000000000 65535 f \n`;
	for (const offset of offsets) {
		trailer += `${String(offset).padStart(10, '0')} 00000 n \n`;
	}
	trailer += `trailer\n<< /Size ${objects.length + 1} /Root ${catalog} 0 R >>\nstartxref\n${length}\n%%EOF\n`;
	parts.push(Buffer.from(trailer, 'latin1'));
	return Buffer.concat(parts);
}

/** The type size and character pitch laid-out text is set at, so a line of 135 columns fits a letter page (pdf.js drops text past the page's edge). */
const LAYOUT_SIZE = 5.8;
const LAYOUT_PITCH = 4.2;
const LAYOUT_MARGIN = 36;
const LAYOUT_LEADING = 10;
const LAYOUT_LINES_PER_PAGE = 70;

/**
 * Laid-out text (columns as runs of spaces, the way `pdftotext -layout`
 * prints a court's list) as a PDF whose runs sit at those columns, so
 * reading it back gives the same layout. Pages break every
 * LAYOUT_LINES_PER_PAGE lines, or at a form feed.
 */
export function layoutPdf(text) {
	const pages = [];
	let lines = [];
	const flush = () => { if (lines.length) { pages.push(lines); lines = []; } };
	for (const line of text.split(/\r\n|\r|\n/)) {
		if (line.includes('\f')) {
			flush();
		}
		lines.push(line.replace(/\f/g, ''));
		if (lines.length >= LAYOUT_LINES_PER_PAGE) {
			flush();
		}
	}
	flush();
	return runsPdf(pages.map((pageLines) => pageLines.flatMap((line, row) => {
		const runs = [];
		for (const m of line.matchAll(/\S+(?: \S+)*/g)) {
			runs.push({ x: LAYOUT_MARGIN + m.index * LAYOUT_PITCH, y: 792 - LAYOUT_MARGIN - (row + 1) * LAYOUT_LEADING, text: m[0], size: LAYOUT_SIZE });
		}
		return runs;
	})));
}
