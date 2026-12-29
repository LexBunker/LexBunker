// Six made-up folders, written to a folder the way their papers reach a
// reader, so the import can be run end to end with no real matter in it: a
// New York matrimonial case as NYSCEF names and stamps its downloads, with
// its Document List; a federal bankruptcy as CM/ECF stamps its papers, with
// its docket sheet; a second federal bankruptcy as a person saves its
// papers one at a time, each under its docket number alone; a New York
// case that was heard, with a court reporter's transcripts of two days and
// two papers that only look like one; a folder of scans NYSCEF stamped,
// whose only text is the stamp; and a New York case whose reporter's
// transcripts sit loose in a subfolder, named by the day, one of them with
// its text laid down twice; and a Downloads folder, where the papers of three
// of the cases lie among PDFs that are no court's. Every name, number and
// date is invented.
//
//   node bin/lib/generated-case.mjs <folder>     writes <folder>/nyscef, <folder>/pacer, <folder>/saved, <folder>/hearings, <folder>/stamped, <folder>/loose, <folder>/downloads and <folder>/downloads-reflow

import { mkdirSync, writeFileSync, readFileSync, readdirSync, copyFileSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';
import { runsPdf, layoutPdf, textPdf, picture, blankPicture, stampedScanPdf } from './pdf.mjs';

const here = (name) => fileURLToPath(new URL(name, import.meta.url));
const LEADING = 14;
const TOP = 740;
const LEFT = 72;
/** Where the first line of a court's header sits when it is printed at the foot of a page. */
const FOOT = 64;

/** The New York case: the index number and parties as NYSCEF spells them into file names. */
export const NYSCEF = {
	case_id: 'I2099000123',
	plaintiff: 'Jane_Q_Roe',
	defendant: 'John_Q_Public',
	title: 'Jane Q Roe v. John Q Public',
	// number, type as NYSCEF writes it, filed (the clerk's stamp), filer, motion, the body's lines, and what the page is.
	papers: [
		{ number: 1, type: 'SUMMONS', filed: '01/06/2024', filer: 'Roe, J.', body: ['SUMMONS WITH NOTICE', 'The nature of this action is for a divorce.'] },
		{ number: 2, type: 'NOTICE OF MOTION', filed: '02/01/2024', filer: 'Roe, J.', motion: 1, note: 'MOTION FOR TEMPORARY CUSTODY AND SUPPORT', body: ['PLEASE TAKE NOTICE that the plaintiff will move this Court', 'for an order awarding temporary custody of the children and', 'temporary maintenance pendente lite.'] },
		{ number: 3, type: 'AFFIRMATION IN SUPPORT', filed: '02/01/2024', filer: 'Roe, J.', motion: 1, body: ['Counsel affirms under penalty of perjury that the children', 'have resided with the plaintiff since the parties separated.'] },
		{ number: 4, type: 'AFFIRMATION IN OPPOSITION', filed: '02/20/2024', filer: 'Public, J.', motion: 1, body: ['The defendant opposes the motion for temporary custody.'] },
		{ number: 5, type: 'DECISION + ORDER ON MOTION', filed: '05/20/2024', filer: 'Court User', motion: 1, body: ['ORDERED that the motion for temporary custody is granted', 'to the extent set forth herein.'] },
		{ number: 6, type: 'NOTICE OF MOTION', filed: '06/03/2024', filer: 'Public, J.', motion: 2, note: 'MOTION TO COMPEL DISCOVERY', body: ['PLEASE TAKE NOTICE that the defendant will move this Court', 'for an order compelling the plaintiff to produce bank records.'] },
		{ number: 7, type: 'AFFIDAVIT IN SUPPORT', filed: '06/03/2024', filer: 'Public, J.', motion: 2, body: ['The defendant swears that the records sought have not been produced.'] },
		// A paper where a black box was drawn over a line that is still in the file. The line is long enough to be the page's own text: a few words under the stamp would be taken for a scan the court stamped.
		{ number: 8, type: 'EXHIBIT', filed: '06/03/2024', filer: 'Public, J.', motion: 2, redacted: 'Account number 000-111-222 held at Example Savings in the name of the plaintiff' },
		// A scan: no text layer, read by OCR.
		{ number: 9, type: 'ORDER', filed: '07/01/2024', filer: 'Court User', scan: true },
	],
};

/** The federal case: the docket sheet is the plugin's fixture; these papers are stamped with its entries. */
export const PACER = {
	case_id: '3-24-40125',
	title: 'In re Jane Q. Roe',
	papers: [
		{ number: 1, filed: '05/01/24', body: ['VOLUNTARY PETITION FOR INDIVIDUALS FILING FOR BANKRUPTCY', 'Chapter 7'] },
		{ number: 5, filed: '06/10/24', body: ['STIPULATION TO EXTEND TIME TO OBJECT TO DISCHARGE'] },
		{ number: 6, filed: '06/11/24', body: ['ORDER GRANTING STIPULATION TO EXTEND TIME', 'IT IS ORDERED that the deadline is extended to July 31, 2024.'] },
		{ number: 7, filed: '06/20/24', body: ['MOTION TO AVOID JUDICIAL LIEN ON RESIDENCE', 'The debtor moves under 11 U.S.C. 522(f) to avoid the lien of Riverside Savings Bank.'] },
		{ number: 10, filed: '08/01/24', body: ['OBJECTION TO MOTION TO AVOID LIEN', 'The creditor objects and requests costs.'] },
		{ number: 14, filed: '08/20/24', body: ['MOTION TO RECONSIDER ORDER DENYING MOTION TO AVOID LIEN'] },
		{ number: 15, filed: '09/02/24', body: ['MOTION FOR RELIEF FROM STAY', 'Riverside Savings Bank moves for relief from the automatic stay.'] },
	],
};

/**
 * The second federal case: a folder a person filled from PACER a paper at a
 * time, each saved as "Doc 34.pdf". No name states the case, and there is no
 * docket sheet. What says whose case it is, and each paper's number and day,
 * is the header this bankruptcy court prints on every page: two lines, with
 * commas between its parts. An attachment to an entry carries the entry's
 * number and its own, "5-1", and says what it is where the entry's own
 * document says "Main Document".
 */
export const SAVED = {
	case_id: '3-31-40125-abc',
	papers: [
		// The header at the foot of each page, where a line of the form's own reads between its two lines.
		{
			file: 'Doc 1.pdf',
			number: 1,
			filed: '03/03/31',
			foot: 'Official Form 101 Voluntary Petition for Individuals Filing for Bankruptcy',
			pages: [
				['Official Form 101', 'Voluntary Petition for Individuals Filing for Bankruptcy', 'Case number (if known)'],
				['Part 2: Tell the Court About Your Bankruptcy Case', 'The chapter of the Bankruptcy Code you are choosing to file under: Chapter 13'],
			],
		},
		// The header at the head of the page.
		{ file: 'Doc 5.pdf', number: 5, filed: '03/04/31', pages: [['MOTION TO EXTEND THE AUTOMATIC STAY', 'The debtor moves under 11 U.S.C. 362(c)(3) to extend the stay as to all creditors.']] },
		// The copy the person kept from before it was filed: the name says its number, and the page has no header.
		{ file: 'Doc 9.pdf', pages: [['CHAPTER 13 PLAN', 'The debtor will pay the trustee 300 dollars a month for 60 months.']] },
		// A scan the court stamped: each page is a picture, and the header is all the text it has. The first page's picture has words on it and the second's has none.
		{ file: 'Doc 12.pdf', number: 12, filed: '03/10/31', scan: true, pages: [[], []] },
		// Saved under a name of the person's own: only the header says its number.
		{ file: 'Order on fees.pdf', number: 20, filed: '03/17/31', pages: [['ORDER ON APPLICATION FOR COMPENSATION', 'IT IS ORDERED that the application is granted in the amount requested.']] },
		{ file: 'Doc 34.pdf', number: 34, filed: '03/24/31', pages: [['NOTICE OF HEARING', 'A hearing on confirmation of the plan will be held on April 21, 2031.']] },
		// Not a court paper: no number in its name and no header on its page.
		{ file: 'Hearing notes.pdf', pages: [['Notes for the confirmation hearing.']] },
		// Attachments. The first is numbered by its name and its header alike.
		{ file: 'Doc 5-1.pdf', number: '5-1', filed: '03/04/31', description: 'Exhibit A', pages: [['EXHIBIT A', 'The order dismissing the prior case of the debtor, entered January 6, 2031.']] },
		// Saved under a name of the person's own: only the header says it is the first attachment to entry 1.
		{ file: 'Schedules.pdf', number: '1-1', filed: '03/03/31', description: 'Schedules A/B', pages: [['SCHEDULE A/B: PROPERTY', 'The debtor owns a residence and one vehicle.']] },
		// Kept from before it was filed, and the entry it was attached to is not in the folder: the name alone says its number.
		{ file: 'Doc 8-1.pdf', pages: [['LIQUIDATION ANALYSIS', 'Unsecured creditors would be paid nothing in a case under chapter 7.']] },
		// The second and the tenth attachments to one entry: the tenth comes after the second.
		{ file: 'Doc 12-2.pdf', number: '12-2', filed: '03/10/31', description: 'Exhibit B', pages: [['EXHIBIT B', 'Statement of the mortgage account as of February 28, 2031.']] },
		{ file: 'Doc 12-10.pdf', number: '12-10', filed: '03/10/31', description: 'Certificate of Service', pages: [['CERTIFICATE OF SERVICE', 'The claim and its exhibits were mailed to the debtor on March 10, 2031.']] },
	],
};

/** The first attachment to entry 15 of the federal case, which its docket sheet lists as a notice. The case's own folder does not hold it; the scorecard makes a folder that does. */
export const PACER_ATTACHMENT = { number: '15-1', filed: '09/02/24', body: ['NOTICE OF MOTION', 'The motion for relief from stay will be heard on October 1, 2024.'] };

const lines = (texts, top = TOP) => texts.map((text, i) => ({ x: LEFT, y: top - i * LEADING, text }));

/** The name NYSCEF gives a download: the document number, the index number, the parties, the type, and the number again. */
export const nyscefName = (matter, paper) => `${paper.number}_${matter.case_id}_${matter.plaintiff}_v_${matter.defendant}_${paper.type.replaceAll(' ', '_')}_${paper.number}.pdf`;

/** What NYSCEF stamps on a paper: the clerk's filing line, the index number, the document number and the day it was received. */
export const nyscefStamp = (matter, paper) => [`FILED: EXAMPLE COUNTY CLERK ${paper.filed} 10:00 AM`, `INDEX NO. ${matter.case_id}`, `NYSCEF DOC. NO. ${paper.number}`, `RECEIVED NYSCEF: ${paper.filed}`];

/** Writes the New York case into `folder` and returns the file names written. */
export function writeNyscefCase(folder) {
	mkdirSync(folder, { recursive: true });
	const names = [];
	for (const paper of NYSCEF.papers) {
		const name = nyscefName(NYSCEF, paper);
		names.push(name);
		if (paper.scan) {
			copyFileSync(here('fixtures/scan.pdf'), join(folder, name));
			continue;
		}
		const stamp = nyscefStamp(NYSCEF, paper);
		if (paper.redacted) {
			// The line is still in the content stream; a black rectangle is painted over where it sits.
			const content = [
				...lines(stamp).map(({ x, y, text }) => `BT /F1 12 Tf ${x} ${y} Td (${text}) Tj ET`),
				`BT /F1 12 Tf ${LEFT} 600 Td (${paper.redacted}) Tj ET`,
				`0 g ${LEFT - 2} 596 300 16 re f`,
			].join('\n');
			writeFileSync(join(folder, name), textPdf([{ content }]));
			continue;
		}
		writeFileSync(join(folder, name), runsPdf([lines([...stamp, '', ...paper.body])]));
	}
	writeFileSync(join(folder, 'Document List.pdf'), layoutPdf(documentList()));
	writeFileSync(join(folder, 'notes.pdf'), textPdf(['Not a court paper.']));
	return names;
}

// NYSCEF's Document List export for the case, laid out in its columns.
function documentList() {
	const col = (text, at, line) => line.padEnd(at) + text;
	const row = (parts) => parts.reduce((line, [text, at]) => col(text, at, line), '');
	const out = [
		'NYSCEF Document List',
		`Index # ${NYSCEF.case_id}    Created on: 10/01/2024`,
		`Case Caption: ${NYSCEF.title}`,
		'Judge Name: Hon. Example Judge',
		'',
		row([['Doc#', 0], ['Document Type/Information', 9], ['Status', 63], ['Date Received', 77], ['Filed By', 96]]),
	];
	for (const paper of NYSCEF.papers) {
		const type = paper.motion ? `${paper.type} (Motion #${paper.motion})` : paper.type;
		out.push(row([[String(paper.number), 0], [type, 9], ['Processed', 63], [paper.filed, 77], [paper.filer, 96]]));
		if (paper.note) {
			out.push(row([[paper.note, 9]]));
		}
	}
	return out.join('\n');
}

/** Writes the federal case into `folder` and returns the file names written. */
export function writePacerCase(folder) {
	mkdirSync(folder, { recursive: true });
	const names = PACER.papers.map((paper) => writePacerPaper(folder, paper));
	writeFileSync(join(folder, 'Docket Report.pdf'), layoutPdf(readFileSync(here('fixtures/pacer-docket.txt'), 'utf8')));
	return names;
}

/**
 * How a court reporter sets a page: 25 numbered lines, where the first sits
 * and how far apart they are, the margin the numbers stand in, the stops a
 * line's words begin at, and where the page's own number is printed.
 */
export const REPORTER = { lines: 25, top: 696, leading: 24, margin: 58, text: 100, speaker: 150, said: 262, right: 330, folio: 540, folioY: 742, headY: 722 };

/** The size NYSCEF's stamp is printed at, and where its two columns and the page's place in the file sit. */
const STAMP = { size: 9, left: 40, right: 440, top: 776, leading: 11, footX: 290, footY: 30 };

/**
 * The case that was heard: a New York action with the argument of a motion
 * and a day of trial. The transcript of the argument was filed, so NYSCEF
 * named and stamped it; the day of trial is the reporter's own copy, with no
 * number, and its pages go on from the volume before. An affirmation typed
 * on numbered paper and a reporter's order form are in the folder to be
 * told apart from them.
 */
export const HEARINGS = {
	case_id: 'I2099000222',
	plaintiff: 'Acme_Widgets',
	defendant: 'Sam_Sample',
	title: 'Acme Widgets v. Sam Sample',
	papers: [
		{ number: 1, type: 'SUMMONS + COMPLAINT', filed: '02/03/2031', body: ['SUMMONS AND VERIFIED COMPLAINT', 'The plaintiff demands judgment for the price of goods sold and delivered.'] },
		{ number: 2, type: 'NOTICE OF MOTION', filed: '03/03/2031', body: ['PLEASE TAKE NOTICE that the plaintiff will move this Court', 'for an order granting summary judgment on the first cause of action.'] },
	],
	/** The argument of the motion: filed a few weeks after it was held, its cover set in numbered lines and its pages numbered from 2. */
	argument: {
		number: 3,
		type: 'TRANSCRIPT OF PROCEEDINGS',
		filed: '04/01/2031',
		held: '2031-03-10',
		head: 'ACME WIDGETS v. SAMPLE',
		pages: [
			{
				said: {
					1: 'SUPREME COURT OF THE STATE OF NEW YORK',
					2: 'COUNTY OF EXAMPLE',
					3: '----------------------------------------X',
					4: 'ACME WIDGETS,',
					5: [[REPORTER.right, 'Plaintiff,']],
					6: [[REPORTER.speaker, '-against-'], [REPORTER.right, 'Index No. I2099000222']],
					7: 'SAM SAMPLE,',
					8: [[REPORTER.right, 'Defendant.']],
					9: '----------------------------------------X',
					10: [[REPORTER.speaker, 'MOTION FOR SUMMARY JUDGMENT']],
					12: [[REPORTER.right, 'Example County Courthouse']],
					13: [[REPORTER.right, 'Exampleton, New York']],
					14: [[REPORTER.right, 'March 10, 2031']],
					16: [[REPORTER.text, 'BEFORE:'], [REPORTER.right, 'HON. PAT EXAMPLE']],
					17: [[REPORTER.right, 'Supreme Court Justice']],
					19: [[REPORTER.text, 'APPEARANCES:'], [REPORTER.right, 'ALEX B. DOE, ESQ.']],
					20: [[REPORTER.right, 'Attorney for the Plaintiff']],
					21: [[REPORTER.right, 'MORGAN T. POE, ESQ.']],
					22: [[REPORTER.right, 'Attorney for the Defendant']],
					24: [[REPORTER.text, 'REPORTED BY:'], [REPORTER.right, 'ROBIN Q. SCRIBE, CSR']],
					25: [[REPORTER.right, 'Official Court Reporter']],
				},
			},
			{
				printed: 2,
				said: {
					1: [[REPORTER.speaker, 'THE COURT:'], [REPORTER.said, 'Good morning. This is the matter of']],
					2: 'Acme Widgets against Sample. Counsel, your appearances.',
					3: [[REPORTER.speaker, 'MR. DOE:'], [REPORTER.said, 'Alex Doe for the plaintiff, Your Honor.']],
					4: [[REPORTER.speaker, 'MS. POE:'], [REPORTER.said, 'Morgan Poe for the defendant.']],
					5: [[REPORTER.speaker, 'THE COURT:'], [REPORTER.said, 'The plaintiff moves for summary judgment']],
					6: 'on the first cause of action. Mr. Doe, I will hear you.',
					7: [[REPORTER.speaker, 'MR. DOE:'], [REPORTER.said, 'The invoices are not disputed, Judge. The']],
					8: 'defendant signed for every delivery of the widgets.',
				},
			},
			{
				printed: 3,
				said: {
					1: [[REPORTER.speaker, 'MS. POE:'], [REPORTER.said, 'The widgets were returned as defective. The']],
					2: 'affidavit of Mr. Sample says so at paragraph nine.',
					3: [[REPORTER.speaker, 'THE COURT:'], [REPORTER.said, 'Is there a writing that rejects the goods,']],
					4: 'or only the affidavit?',
					5: [[REPORTER.speaker, 'MS. POE:'], [REPORTER.said, 'There is a letter, Your Honor. It is Exhibit C.']],
				},
			},
			{
				printed: 4,
				said: {
					1: [[REPORTER.speaker, 'THE COURT:'], [REPORTER.said, 'Decision is reserved. We are adjourned.']],
					3: [[REPORTER.speaker, '(Certified to be a true and accurate transcript.)']],
					6: [[REPORTER.right, 'Robin Q. Scribe, CSR']],
					7: [[REPORTER.right, 'Official Court Reporter']],
					// The day the reporter signed, which is not the day of the hearing.
					8: [[REPORTER.right, 'Dated: 03/24/2031']],
				},
			},
		],
	},
	/**
	 * The second day of the trial, as the reporter sent it: a cover that is
	 * not set in numbered lines, with its headings spaced out letter by
	 * letter, pages that go on from 100, the reporter's certificate, and a
	 * word index at the back that has no numbered lines at all.
	 */
	trial: {
		file: 'Trial volume 2.pdf',
		held: '2031-05-12',
		head: 'S. SAMPLE - DIRECT - MS. POE',
		cover: ['SUPREME COURT OF THE STATE OF NEW YORK', 'COUNTY OF EXAMPLE', '', 'ACME WIDGETS, Plaintiff,', '-against-', 'SAM SAMPLE, Defendant.', 'Index No. I2099000222', '', 'TRANSCRIPT OF PROCEEDINGS', 'TRIAL - VOLUME 2', '', 'Example County Courthouse, Exampleton, New York', 'May 12, 2031', '', 'P r e s i d i n g :', 'THE HONORABLE PAT EXAMPLE', 'Supreme Court Justice', '', 'R e p o r t e d   B y :', 'ROBIN Q. SCRIBE, CSR', 'Senior Court Reporter'],
		pages: [
			{
				printed: 101,
				said: {
					1: [[REPORTER.text, 'Q.'], [REPORTER.speaker, 'Mr. Sample, when did the first shipment arrive?']],
					2: [[REPORTER.text, 'A.'], [REPORTER.speaker, 'In the first week of June.']],
					3: [[REPORTER.text, 'Q.'], [REPORTER.speaker, 'Did you inspect the widgets that day?']],
					4: [[REPORTER.text, 'A.'], [REPORTER.speaker, 'I opened two crates. Both held widgets with cracked housings.']],
					5: [[REPORTER.text, 'Q.'], [REPORTER.speaker, 'What did you do then?']],
					6: [[REPORTER.text, 'A.'], [REPORTER.speaker, 'I telephoned Acme, and I wrote to them the same afternoon.']],
					7: [[REPORTER.text, 'Q.'], [REPORTER.speaker, 'Did you sign the delivery receipt?']],
					8: [[REPORTER.text, 'A.'], [REPORTER.speaker, 'I did, before the crates were opened.']],
					10: [[REPORTER.speaker, 'MR. DOE:'], [REPORTER.said, 'Objection. Leading.']],
					11: [[REPORTER.speaker, 'THE COURT:'], [REPORTER.said, 'Overruled. The answer stands.']],
				},
			},
			{
				printed: 102,
				said: {
					1: [[REPORTER.text, 'Q.'], [REPORTER.speaker, 'I show you what is marked Exhibit C. Do you know it?']],
					2: [[REPORTER.text, 'A.'], [REPORTER.speaker, 'It is my letter to Acme rejecting the shipment.']],
					3: [[REPORTER.text, 'Q.'], [REPORTER.speaker, 'Was an answer ever sent to you?']],
					4: [[REPORTER.text, 'A.'], [REPORTER.speaker, 'No. The next thing I received was the summons.']],
				},
			},
			{
				printed: 103,
				said: {
					1: [[REPORTER.speaker, 'THE COURT:'], [REPORTER.said, 'We will resume tomorrow at ten.']],
					4: [[REPORTER.said, 'C E R T I F I C A T E']],
					6: 'I, Robin Q. Scribe, a Senior Court Reporter, do hereby certify',
					7: 'that the foregoing is a true and accurate transcript of my',
					8: 'stenographic notes in the above-entitled matter.',
					11: [[REPORTER.right, 'Robin Q. Scribe, CSR']],
				},
			},
		],
		index: ['WORD INDEX', '', 'Acme 101:6, 102:2', 'cracked 101:4', 'crates 101:4, 101:8', 'delivery 101:7', 'housings 101:4', 'shipment 101:1, 102:2', 'summons 102:4', 'widgets 101:3, 101:4'],
	},
	/**
	 * An affirmation typed on paper with numbered lines, as some courts ask,
	 * which speaks of the transcript and the reporter in its own words. It
	 * has a transcript's margin and is not one.
	 */
	affirmation: {
		number: 4,
		type: 'AFFIRMATION',
		filed: '04/15/2031',
		pages: [
			{
				1: 'SUPREME COURT OF THE STATE OF NEW YORK',
				2: 'COUNTY OF EXAMPLE',
				4: 'ACME WIDGETS, Plaintiff, against SAM SAMPLE, Defendant.',
				6: [[REPORTER.speaker, 'AFFIRMATION IN OPPOSITION']],
				8: 'Morgan T. Poe, an attorney admitted to practice in this State,',
				9: 'affirms the following under the penalties of perjury.',
				11: "The court reporter's transcript of the hearing held before the",
				12: 'Honorable Pat Example on March 10, 2031 shows that the motion',
				13: 'was argued and that decision was reserved.',
			},
			{
				1: 'The defendant rejected the goods in writing. His letter is',
				2: 'Exhibit C to his affidavit, and nothing in the moving papers',
				3: 'answers it.',
			},
			{
				1: 'The motion should be denied in all respects.',
				4: [[REPORTER.right, 'Morgan T. Poe']],
			},
		],
	},
	/**
	 * The reporter's order form for the trial's transcript. It says
	 * everything a transcript's cover says and has no numbered line on it.
	 */
	order: {
		file: 'Transcript request.pdf',
		pages: [
			['ROBIN Q. SCRIBE, CSR', 'Senior Court Reporter', 'Example County Courthouse, Exampleton, New York', '', 'TRANSCRIPT OF PROCEEDINGS', 'ORDER FORM', '', 'ACME WIDGETS v. SAM SAMPLE, Index No. I2099000222', 'BEFORE: HON. PAT EXAMPLE', 'Date of proceeding: May 12, 2031', 'REPORTED BY: ROBIN Q. SCRIBE, CSR', 'Ordered by: Morgan T. Poe, Esq.', 'Pages: 101 to 103'],
			['Payment is due when the transcript is delivered.', 'Thank you for your order.'],
		],
	},
};

/**
 * One page set as a reporter sets it, as runs for runsPdf(): the page's own
 * number at the top right, a running head, and each line's number in the
 * margin with its words beside it. `said` gives a line's words by its
 * number: a string from where a line begins, or `[[x, text], …]` at stops.
 */
export function reporterPage({ printed = 0, head = '', said = {} }) {
	const runs = [];
	if (printed) {
		runs.push({ x: REPORTER.folio, y: REPORTER.folioY, text: String(printed) }, { x: REPORTER.text, y: REPORTER.headY, text: head });
	}
	for (let n = 1; n <= REPORTER.lines; n++) {
		const y = REPORTER.top - (n - 1) * REPORTER.leading;
		// A number of one figure stands under the second figure of a number of two.
		runs.push({ x: REPORTER.margin + (n < 10 ? 7 : 0), y, text: String(n) });
		const words = said[n] || [];
		for (const [x, text] of typeof words === 'string' ? [[REPORTER.text, words]] : words) {
			runs.push({ x, y, text });
		}
	}
	return runs;
}

/** NYSCEF's stamp as it sits on each page of a filed paper: two lines across the top, and the page's place in the file at the foot. */
export function stampRuns(matter, paper, at, of) {
	const [clerk, index, doc, received] = nyscefStamp(matter, paper);
	const run = (x, y, text) => ({ x, y, text, size: STAMP.size });
	return [run(STAMP.left, STAMP.top, clerk), run(STAMP.right, STAMP.top, index), run(STAMP.left, STAMP.top - STAMP.leading, doc), run(STAMP.right, STAMP.top - STAMP.leading, received), run(STAMP.footX, STAMP.footY, `${at} of ${of}`)];
}

/** Writes the case that was heard into `folder` and returns the file names written. */
export function writeHearingsCase(folder) {
	mkdirSync(folder, { recursive: true });
	const names = [];
	const write = (name, pdf) => {
		names.push(name);
		writeFileSync(join(folder, name), pdf);
	};
	// The stamp is laid over a page after the page was made, so it comes last in the page's content.
	const stamped = (paper, pages) => runsPdf(pages.map((page, i) => [...page, ...stampRuns(HEARINGS, paper, i + 1, pages.length)]));
	for (const paper of HEARINGS.papers) {
		write(nyscefName(HEARINGS, paper), runsPdf([lines([...nyscefStamp(HEARINGS, paper), '', ...paper.body])]));
	}
	const { argument, trial, affirmation, order } = HEARINGS;
	write(nyscefName(HEARINGS, argument), stamped(argument, argument.pages.map((page) => reporterPage({ head: argument.head, ...page }))));
	write(trial.file, runsPdf([lines(trial.cover), ...trial.pages.map((page) => reporterPage({ head: trial.head, ...page })), lines(trial.index)]));
	write(nyscefName(HEARINGS, affirmation), stamped(affirmation, affirmation.pages.map((said) => reporterPage({ said }))));
	write(order.file, runsPdf(order.pages.map((page) => lines(page))));
	return names;
}

/**
 * A New York case whose reporter's transcripts were saved loose in a
 * subfolder, TRANSCRIPTS, each named by the day of its hearing, beside what
 * NYSCEF gave. The hearing of 9 June was also filed, so it is in the folder
 * twice. The reporter's copy of it has its text laid down twice, a little
 * apart, as a program that draws every word twice leaves it: a reader gives
 * each word or line with its copy beside it. The conference of 2 June has a
 * cover that writes no day, so only its file's name says when it was held.
 */
export const LOOSE = {
	case_id: 'I2099000444',
	plaintiff: 'Lee_Example',
	defendant: 'Kim_Example',
	papers: [{ number: 1, type: 'SUMMONS + COMPLAINT', filed: '05/01/2031', body: ['SUMMONS AND VERIFIED COMPLAINT', 'The plaintiff demands an accounting of the legal bills paid from the joint account.'] }],
	/** The hearing of 9 June: filed as document 2, and the reporter's copy in the subfolder. */
	hearing: {
		number: 2,
		type: 'TRANSCRIPT OF PROCEEDINGS',
		filed: '06/30/2031',
		file: '2031-06-09.pdf',
		held: '2031-06-09',
		head: 'EXAMPLE v. EXAMPLE',
		pages: [
			{
				said: {
					1: 'SUPREME COURT OF THE STATE OF NEW YORK',
					2: 'COUNTY OF EXAMPLE',
					4: 'LEE EXAMPLE, Plaintiff, -against- KIM EXAMPLE, Defendant.',
					6: [[REPORTER.right, 'Index No. I2099000444']],
					8: [[REPORTER.speaker, 'TRANSCRIPT OF PROCEEDINGS']],
					10: [[REPORTER.right, 'June 9, 2031']],
					12: [[REPORTER.text, 'BEFORE:'], [REPORTER.right, 'HON. DANA EXAMPLE']],
					13: [[REPORTER.right, 'Supreme Court Justice']],
					15: [[REPORTER.text, 'REPORTED BY:'], [REPORTER.right, 'ROBIN Q. SCRIBE, CSR']],
				},
			},
			{
				printed: 2,
				said: {
					1: [[REPORTER.speaker, 'THE COURT:'], [REPORTER.said, 'We are here on the motion for fees.']],
					2: [[REPORTER.speaker, 'MR. DOE:'], [REPORTER.said, 'The legal bills were paid in full']],
					3: 'from the joint account in April, Your Honor.',
					4: [[REPORTER.speaker, 'THE COURT:'], [REPORTER.said, 'Then the accounting will show it.']],
				},
			},
			{
				printed: 3,
				said: {
					1: [[REPORTER.speaker, 'THE COURT:'], [REPORTER.said, 'Decision is reserved.']],
					3: 'I certify that the foregoing is a true and accurate transcript',
					4: 'of my stenographic notes.',
					6: [[REPORTER.right, 'Robin Q. Scribe, CSR']],
				},
			},
		],
	},
	/** The conference of 2 June, never filed: its cover names the judge and the reporter and writes no day. */
	conference: {
		file: '06-02-2031 conference.pdf',
		held: '2031-06-02',
		head: 'EXAMPLE v. EXAMPLE',
		cover: ['SUPREME COURT OF THE STATE OF NEW YORK', 'COUNTY OF EXAMPLE', '', 'LEE EXAMPLE v. KIM EXAMPLE', 'Index No. I2099000444', '', 'TRANSCRIPT OF PROCEEDINGS', 'PRELIMINARY CONFERENCE', '', 'BEFORE: HON. DANA EXAMPLE, Justice', 'REPORTED BY: ROBIN Q. SCRIBE, CSR'],
		pages: [
			{
				printed: 2,
				said: {
					1: [[REPORTER.speaker, 'THE COURT:'], [REPORTER.said, 'Discovery is to close in ninety days.']],
					2: [[REPORTER.speaker, 'MS. POE:'], [REPORTER.said, 'The bank statements will follow.']],
				},
			},
			{
				printed: 3,
				said: {
					1: [[REPORTER.speaker, 'THE COURT:'], [REPORTER.said, 'So ordered.']],
					3: 'I certify that the foregoing is a true and accurate transcript',
					4: 'of my stenographic notes.',
				},
			},
		],
	},
};

/** How far the second copy of a doubled text layer sits from the first, in points: near enough to overlap, too far for a reader to take the two as one. */
const DOUBLED_OFFSET = 2;

/** A page's runs drawn twice, each copy straight after the first and a little to its right. */
const doubled = (runs) => runs.flatMap((run) => [run, { ...run, x: run.x + DOUBLED_OFFSET }]);

/** Writes the case with loose transcripts into `folder` and returns the file names written, the subfolder's with it. */
export function writeLooseCase(folder) {
	const sub = 'TRANSCRIPTS';
	mkdirSync(join(folder, sub), { recursive: true });
	const names = [];
	const write = (name, pdf) => {
		names.push(name);
		writeFileSync(join(folder, name), pdf);
	};
	for (const paper of LOOSE.papers) {
		write(nyscefName(LOOSE, paper), runsPdf([lines([...nyscefStamp(LOOSE, paper), '', ...paper.body])]));
	}
	const { hearing, conference } = LOOSE;
	const pages = hearing.pages.map((page) => reporterPage({ head: hearing.head, ...page }));
	write(nyscefName(LOOSE, hearing), runsPdf(pages.map((page, i) => [...page, ...stampRuns(LOOSE, hearing, i + 1, pages.length)])));
	write(join(sub, hearing.file), runsPdf(pages.map(doubled)));
	write(join(sub, conference.file), runsPdf([lines(conference.cover), ...conference.pages.map((page) => reporterPage({ head: conference.head, ...page }))]));
	return names;
}

/** Writes one paper of the federal case into `folder`, named and stamped as CM/ECF does it, and returns its file's name. */
export function writePacerPaper(folder, paper) {
	const name = `${PACER.case_id} ECF ${paper.number}.pdf`;
	const stamp = `Case ${PACER.case_id}    Doc ${paper.number}    Filed ${paper.filed}    Entered ${paper.filed} 12:00:00    Page 1 of 1`;
	writeFileSync(join(folder, name), runsPdf([lines([stamp, '', ...paper.body])]));
	return name;
}

/** Writes the saved federal case into `folder` and returns the file names written. */
export function writeSavedCase(folder) {
	mkdirSync(folder, { recursive: true });
	for (const paper of SAVED.papers) {
		const pages = paper.pages.map((body, i) => savedPage(paper, body, i + 1));
		writeFileSync(join(folder, paper.file), paper.scan ? stampedScanPdf(pages.map((runs, i) => ({ picture: i ? blankSheet() : scanned(), runs }))) : runsPdf(pages));
	}
	return SAVED.papers.map((paper) => paper.file);
}

// One page of a saved paper: its own lines, and the court's header at its head or, for a paper with a line to read between the header's two, at its foot. A paper with no number was never filed, so it has no header.
function savedPage(paper, body, page) {
	if (!paper.number) {
		return lines(body);
	}
	const header = [
		`Case ${SAVED.case_id}, Doc ${paper.number}, Filed ${paper.filed}, Entered ${paper.filed} 12:00:00,`,
		`Description: ${paper.description ?? 'Main Document '}, Page ${page} of ${paper.pages.length}`,
	];
	return paper.foot ? [...lines(body), ...lines([header[0], paper.foot, header[1]], FOOT)] : lines([...header, '', ...body]);
}

/** The picture of the made-up scan (fixtures/scan.pdf): a line of print, "ORDER OF THE COURT", as a scanner saw it. */
const scanned = () => picture(readFileSync(here('fixtures/scan.pdf')));
/** A scanned sheet with nothing on it, the size of that picture. */
const blankSheet = () => blankPicture(scanned().width, scanned().height);

/** How wide, in points, the mark on a letterhead is set: small beside a page 612 wide. */
const LETTERHEAD_WIDTH = 60;
/** A paragraph of print, well over a short block's letters (LEXBUNKER_SCAN_BLOCK in includes/read.php). */
const LETTERHEAD_PARAGRAPH = Array.from({ length: 8 }, () => 'The parties met on the third of the month and agreed that the delivery would be made in the spring.');

/** A scanned sheet with nothing on it that fills a letter page: a scan's picture, as another program wraps it. */
const fullSheet = () => blankPicture(SHEET_PIXELS_WIDE, SHEET_PIXELS_HIGH);
/** Its size in pixels: 100 to the inch on 8.5 by 11 inches. */
const SHEET_PIXELS_WIDE = 850;
const SHEET_PIXELS_HIGH = 1100;

/**
 * The folder of stamped scans: papers NYSCEF stamped, saved under names of a
 * person's own, so only the stamp numbers and dates them. The stamp is all
 * the text a scan's page has; what the page says is in its picture.
 */
export const STAMPED = {
	case_id: 'I2099000222',
	papers: [
		// A scan with words in its picture: OCR reads them, and the stamp stays as the court set it.
		{ file: 'Stamped order.pdf', number: 12, filed: '07/01/2031', picture: 'words' },
		// A scan of an empty sheet: OCR finds nothing beyond the stamp.
		{ file: 'Stamped blank.pdf', number: 13, filed: '07/02/2031', picture: 'blank' },
		// Print, not a scan: a cover sheet of two words under the stamp, with no picture on the page.
		{ file: 'Exhibit cover.pdf', number: 14, filed: '07/03/2031', body: ['EXHIBIT A'] },
		// A short page nobody stamped: nothing says it is a scan.
		{ file: 'A note.pdf', body: ['Call the clerk.'] },
		// A scan another program has put a line of its own over: no court's stamp, a picture across the page.
		{ file: 'Header scan.pdf', picture: 'sheet', body: ['Scanned by Example Imaging'] },
		// Print with a small picture on it, a letterhead's mark: a paragraph, and a picture that covers little of the page.
		{ file: 'Letterhead print.pdf', picture: 'blank', drawn: LETTERHEAD_WIDTH, body: LETTERHEAD_PARAGRAPH },
	],
};

/** Writes the folder of stamped scans into `folder` and returns the file names written. */
export function writeStampedCase(folder) {
	mkdirSync(folder, { recursive: true });
	for (const paper of STAMPED.papers) {
		const runs = lines([...(paper.number ? [...nyscefStamp(STAMPED, paper), ''] : []), ...(paper.body ?? [])]);
		writeFileSync(join(folder, paper.file), paper.picture ? stampedScanPdf([{ picture: 'words' === paper.picture ? scanned() : 'sheet' === paper.picture ? fullSheet() : blankSheet(), runs, drawn: paper.drawn }]) : runsPdf([runs]));
	}
	return STAMPED.papers.map((paper) => paper.file);
}

/**
 * A person's Downloads folder, with what NYSCEF let them download of three
 * cases and PDFs that are no court's, none of it tidied: five of the New
 * York case's nine papers at the top, the fourth in a folder inside, the
 * sixth, seventh and eighth not downloaded, its Document List under the
 * name a browser gives a second copy; the four papers of the case that was
 * heard; one paper of the case with loose transcripts; and six PDFs of the
 * person's own. It is made from the cases already written in `cases`.
 * Seventeen PDFs lie in the folder and one in the folder inside it.
 */
export function writeDownloadsFolder(folder, cases) {
	const put = (from, to) => {
		mkdirSync(dirname(join(folder, to)), { recursive: true });
		copyFileSync(join(cases, from), join(folder, to));
	};
	const paper = (matter, number) => `${matter}/${readdirSync(join(cases, matter)).find((name) => name.startsWith(`${number}_`))}`;
	for (const number of [1, 2, 3, 5, 9]) {
		put(paper('nyscef', number), paper('nyscef', number).split('/')[1]);
	}
	put(paper('nyscef', 4), `Case papers/${paper('nyscef', 4).split('/')[1]}`);
	put('nyscef/Document List.pdf', 'NYSCEF Document List (1).pdf');
	for (const number of [1, 2, 3, 4]) {
		put(paper('hearings', number), paper('hearings', number).split('/')[1]);
	}
	put(paper('loose', 1), paper('loose', 1).split('/')[1]);
	put('nyscef/notes.pdf', 'notes.pdf');
	put('hearings/Transcript request.pdf', 'Transcript request.pdf');
	put('hearings/Trial volume 2.pdf', 'Trial volume 2.pdf');
	for (const at of [1, 2, 3]) {
		put('nyscef/notes.pdf', `Bank statement ${at}.pdf`);
	}
}

if (process.argv[1] === fileURLToPath(import.meta.url)) {
	const folder = process.argv[2];
	if (!folder) {
		console.error('usage: node bin/lib/generated-case.mjs <folder>');
		process.exit(2);
	}
	writeNyscefCase(join(folder, 'nyscef'));
	writePacerCase(join(folder, 'pacer'));
	writeSavedCase(join(folder, 'saved'));
	writeHearingsCase(join(folder, 'hearings'));
	writeStampedCase(join(folder, 'stamped'));
	writeLooseCase(join(folder, 'loose'));
	writeDownloadsFolder(join(folder, 'downloads'), folder);
	// bin/reflow-check.mjs runs beside bin/a11y-check.mjs on one site, and each adds a case from a Downloads folder and takes it off again: a folder of its own for each, so that neither takes off the case the other holds.
	writeDownloadsFolder(join(folder, 'downloads-reflow'), folder);
	console.log(`Wrote ${join(folder, 'nyscef')}, ${join(folder, 'pacer')}, ${join(folder, 'saved')}, ${join(folder, 'hearings')}, ${join(folder, 'stamped')}, ${join(folder, 'loose')}, ${join(folder, 'downloads')} and ${join(folder, 'downloads-reflow')}.`);
}
