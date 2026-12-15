// A made-up case as large as a real one gets, so the screen can be looked at
// the way a person works in it for hours: a long caption in capitals, a few
// hundred papers under the long types NYSCEF gives them, papers of many
// pages, and a Document List that runs to several pages. The small cases
// (generated-case.mjs, shot-case.mjs) fit every row and every line; this one
// is where a title is cut short, a list scrolls and a bar runs out of room.
//
// Nothing here is from a real matter: the parties are Montgomery-Roe and
// Montgomery-Roe, the county is Example, and the index number begins with a
// year that has not come. The same papers are written every time.
//
//   node bin/lib/stress-case.mjs <folder>

import { copyFileSync, mkdirSync, writeFileSync } from 'node:fs';
import { join } from 'node:path';
import { fileURLToPath } from 'node:url';
import { stampRuns } from './generated-case.mjs';
import { layoutPdf, runsPdf } from './pdf.mjs';

/** How many papers the case holds. */
export const STRESS_PAPERS = 320;

export const STRESS = {
	case_id: 'I2099000789',
	plaintiff: 'ALEXANDER_J_MONTGOMERY-ROE_III',
	defendant: 'CATHERINE_R_MONTGOMERY-ROE',
	title: 'ALEXANDER J MONTGOMERY-ROE III v. CATHERINE R MONTGOMERY-ROE',
};

/** The types a motion's papers come under, as NYSCEF writes them, in the order a motion is made, opposed and decided. */
const MOTION_PAPERS = [
	'NOTICE OF MOTION',
	'AFFIRMATION/AFFIDAVIT IN SUPPORT OF MOTION FOR PENDENTE LITE MAINTENANCE, CHILD SUPPORT AND INTERIM COUNSEL FEES',
	'AFFIDAVIT OR AFFIRMATION IN SUPPORT OF MOTION',
	'EXHIBIT(S) - A',
	'EXHIBIT(S) - B',
	'EXHIBIT(S) - C',
	'MEMORANDUM OF LAW IN SUPPORT',
	'STATEMENT OF NET WORTH',
	'AFFIRMATION/AFFIDAVIT IN OPPOSITION TO MOTION FOR PENDENTE LITE RELIEF AND IN SUPPORT OF CROSS-MOTION',
	'NOTICE OF CROSS-MOTION',
	'EXHIBIT(S) - AA',
	'EXHIBIT(S) - BB',
	'MEMORANDUM OF LAW IN OPPOSITION',
	'AFFIRMATION/AFFIDAVIT IN REPLY AND IN FURTHER SUPPORT OF MOTION',
	'AFFIDAVIT OF SERVICE',
	'DECISION + ORDER ON MOTION',
	'NOTICE OF ENTRY',
];

/** The papers that come between motions. */
const OTHER_PAPERS = [
	'ORDER - PRELIMINARY CONFERENCE',
	'ORDER - COMPLIANCE CONFERENCE',
	'STIPULATION - ADJOURNMENT OF MOTION',
	'STIPULATION - SO ORDERED',
	'LETTER / CORRESPONDENCE TO JUDGE',
	'NOTICE OF APPEARANCE (POST RJI)',
	'ORDER TO SHOW CAUSE ( PROPOSED )',
	'ORDER TO SHOW CAUSE',
	'TRANSCRIPT OF PROCEEDINGS',
	'CONSENT TO CHANGE ATTORNEY (POST RJI)',
	'SUBPOENA DUCES TECUM, SO ORDERED',
	'NOTE OF ISSUE - WITHOUT JURY',
];

/** What a filer writes under a type, in small letters, which the list prints and a paper's title leaves out. */
const NOTES = [
	'Statement of the joint account for the twelve months before the action began',
	'Lease of the apartment the defendant has rented since the parties separated',
	'Letter of the school to both parents about the coming year',
	'Proposed parenting schedule for the summer recess',
	'Retainer agreement and the statement of client rights',
];

/** What a page says: lines a search for custody, maintenance, the account or the school finds. */
const SAID = [
	'The children have resided in the marital residence with the plaintiff on every school day.',
	'The defendant asks for temporary maintenance pendente lite and for interim counsel fees.',
	'The statement of the joint account at Example Savings shows the transfers in dispute.',
	'The parties appeared by counsel for the preliminary conference and the matter was adjourned.',
	'The school attendance record shows who collected each child at the end of the day.',
	'Nothing in the moving papers shows that an equal schedule would harm the children.',
	'The appraisal of the marital residence was exchanged under the preliminary conference order.',
];

/** A number that is the same every run: the papers are made up once and never change. */
const numbered = (seed) => {
	let at = seed;
	return () => {
		at = (at * 1103515245 + 12345) % 2147483648;
		return at / 2147483648;
	};
};

const two = (n) => String(n).padStart(2, '0');

/** Every paper: its number, its type, the day it was filed, who filed it, its motion, how many pages it has, and whether it is the scan. */
export function stressPapers() {
	const next = numbered(789);
	const papers = [];
	const opening = ['SUMMONS WITH NOTICE', 'COMPLAINT', 'AFFIDAVIT OF SERVICE', 'NOTICE OF APPEARANCE', 'ANSWER WITH COUNTERCLAIM(S)', 'REPLY TO COUNTERCLAIM(S)', 'RJI -RE: REQUEST FOR PRELIMINARY CONFERENCE'];
	let day = Date.UTC(2030, 0, 7);
	let motion = 0;
	let inMotion = [];
	while (papers.length < STRESS_PAPERS) {
		const number = papers.length + 1;
		let type;
		let of = 0;
		if (opening.length) {
			type = opening.shift();
		} else if (inMotion.length) {
			type = inMotion.shift();
			of = motion;
		} else if (next() < 0.35) {
			type = OTHER_PAPERS[Math.floor(next() * OTHER_PAPERS.length)];
		} else {
			motion += 1;
			// A motion is its papers in order, with some left out, so no two motions are alike.
			inMotion = MOTION_PAPERS.filter((paper, i) => i === 0 || next() < 0.8);
			type = inMotion.shift();
			of = motion;
		}
		// Papers of one filing share a day; the next filing is days later.
		if (!of || type === MOTION_PAPERS[0] || /OPPOSITION|REPLY|DECISION|ENTRY/.test(type)) {
			day += Math.ceil(next() * 9) * 86400000;
		}
		const when = new Date(day);
		const court = /^(ORDER|DECISION|TRANSCRIPT)/.test(type) && !/PROPOSED/.test(type);
		const theirs = /OPPOSITION|CROSS|ANSWER|AA$|BB$/.test(type);
		const long = /EXHIBIT|TRANSCRIPT|NET WORTH|MEMORANDUM/.test(type);
		papers.push({
			number,
			type,
			motion: of,
			filed: `${two(when.getUTCMonth() + 1)}/${two(when.getUTCDate())}/${when.getUTCFullYear()}`,
			filer: court ? 'Court User' : theirs ? 'Montgomery-Roe, C.' : 'Montgomery-Roe, A.',
			pages: long ? 2 + Math.floor(next() * (next() < 0.15 ? 60 : 12)) : 1 + Math.floor(next() * 3),
			note: /EXHIBIT/.test(type) ? NOTES[Math.floor(next() * NOTES.length)] : '',
			// One paper is a scan with no text of its own, so there is a page whose words OCR read.
			scan: number === 12,
		});
	}
	return papers;
}

/** The name NYSCEF gives a download. A name holds no slash, bracket or comma, so the type in it is the type's letters and figures alone. */
export const stressName = (paper) => {
	const type = paper.type.replace(/[^A-Z0-9+]+/g, '_').replace(/^_+|_+$/g, '').slice(0, 80);
	return `${paper.number}_${STRESS.case_id}_${STRESS.plaintiff}_v_${STRESS.defendant}_${type}_${paper.number}.pdf`;
};

/** Where NYSCEF's Document List starts each column, and how many characters of a type fit before it wraps. */
const LIST = { type: 9, status: 63, received: 77, filer: 96, wrap: 50 };

/** A type broken where the list's column ends, as the list prints a long one over two or three lines. */
function wrapped(text) {
	const out = [];
	let line = '';
	for (const word of text.split(' ')) {
		if (line && (line + ' ' + word).length > LIST.wrap) {
			out.push(line);
			line = word;
		} else {
			line = line ? line + ' ' + word : word;
		}
	}
	return [...out, line];
}

/** NYSCEF's Document List for the case, laid out in its columns, a head on every page. */
function documentList(papers) {
	const row = (parts) => parts.reduce((line, [text, at]) => line.padEnd(at) + text, '');
	const head = row([['Doc#', 0], ['Document Type/Information', LIST.type], ['Status', LIST.status], ['Date Received', LIST.received], ['Filed By', LIST.filer]]);
	const out = ['NYSCEF Document List', `Index # ${STRESS.case_id}    Created on: 12/01/2031`, `Case Caption: ${STRESS.title}`, 'Judge Name: Hon. Pat Example', '', head];
	for (const paper of papers) {
		const [first, ...rest] = wrapped(paper.motion ? `${paper.type} (Motion #${paper.motion})` : paper.type);
		out.push(row([[String(paper.number), 0], [first, LIST.type], ['Processed', LIST.status], [paper.filed, LIST.received], [paper.filer, LIST.filer]]));
		for (const more of rest) {
			out.push(row([[more, LIST.type]]));
		}
		if (paper.note) {
			out.push(row([[paper.note, LIST.type]]));
		}
	}
	return out.join('\n');
}

/** One page of a paper: its type as a heading, the page's place, and a few lines of what it says. */
function pageRuns(paper, at) {
	const next = numbered(paper.number * 100 + at);
	const lines = [paper.type.slice(0, 70), `Page ${at} of ${paper.pages}`, '', ...Array.from({ length: 6 }, () => SAID[Math.floor(next() * SAID.length)])];
	return [...lines.map((text, i) => ({ x: 72, y: 700 - i * 16, text })), ...stampRuns(STRESS, paper, at, paper.pages)];
}

/** Writes the case into `folder` and returns the file names written. */
export function writeStressCase(folder) {
	mkdirSync(folder, { recursive: true });
	const papers = stressPapers();
	for (const paper of papers) {
		const file = join(folder, stressName(paper));
		if (paper.scan) {
			copyFileSync(fileURLToPath(new URL('fixtures/scan.pdf', import.meta.url)), file);
		} else {
			writeFileSync(file, runsPdf(Array.from({ length: paper.pages }, (unused, i) => pageRuns(paper, i + 1))));
		}
	}
	writeFileSync(join(folder, 'Document List.pdf'), layoutPdf(documentList(papers)));
	return papers.map(stressName);
}

if (process.argv[1] === fileURLToPath(import.meta.url)) {
	const folder = process.argv[2];
	if (!folder) {
		console.error('Say where to write the case: node bin/lib/stress-case.mjs <folder>');
		process.exit(1);
	}
	console.log(`Wrote ${writeStressCase(folder).length} papers and the Document List to ${folder}.`);
}
