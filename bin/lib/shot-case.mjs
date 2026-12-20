// The made-up case lexbunker.org's pictures are taken of: a New York
// matrimonial action whose papers read like papers, with a caption, a few
// paragraphs and a signature, so the screen in a picture is not an empty
// page. Nothing here is from a real matter: the parties are Roe and Roe, the
// county is Example, and the index number begins with a year that has not
// come. The scorecard does not read this case; bin/lib/generated-case.mjs
// writes the ones it does.
//
//   node bin/lib/shot-case.mjs <folder>
//
// One paper is a scan: the conference order, a picture of the whole sheet
// under the court's stamp, with no words but the stamp's until OCR reads it.
// Its picture is kept in fixtures/shot-order.pdf, so writing the case needs
// nothing but Node. The picture is made again, after a change to the order's
// words, with Poppler's pdftoppm on the path:
//
//   node bin/lib/shot-case.mjs --scan

import { execFileSync } from 'node:child_process';
import { mkdirSync, mkdtempSync, readFileSync, rmSync, writeFileSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';
import { REPORTER, nyscefName, reporterPage, stampRuns } from './generated-case.mjs';
import { imagePdf, picture, stampedScanPdf } from './pdf.mjs';

/** The picture of the scanned order, as `--scan` made it. */
const SCAN_FIXTURE = join(dirname(fileURLToPath(import.meta.url)), 'fixtures/shot-order.pdf');
/**
 * How the order's sheet is made to look scanned: the dots per inch it is
 * drawn at, the grey of the paper, how far the sheet lay off square on the
 * glass (in radians), and the pen of the signature (its grey, and half its
 * width in dots).
 */
const SCAN = { dpi: 200, paper: 0xf4, skew: 0.004, ink: 0x38, pen: 1.6 };
/**
 * The judge's signature, in points: where it starts from the line's left end
 * and how far over the line it sits, how far it runs, the height of its tall
 * strokes and how much of that is lost by its end, the size of its loops, how
 * many times each turns (in radians along the stroke), and the step the pen
 * moves by.
 */
const SIGNATURE = { in: 14, over: 9, run: 150, tall: 9, fade: 0.75, loop: 7, loopRise: 3, turns: 29, loopTurns: 58, lean: 0.6, step: 0.0004 };
/** How far a rule sits over the foot of its line of type, in points. */
const RULE_OVER = 3;
/** The caption's rules on the scanned sheet, which are drawn as lines, since OCR reads a row of typed dashes as letters: where each starts and ends, in points. */
const RULE = { left: 72, right: 330 };

/** The page: letter paper, one-inch margins, twelve-point type on a fifteen-point line. */
const PAGE = { left: 72, right: 540, top: 706, size: 12, leading: 15, wrap: 84, indent: 36, columnRight: 330 };

export const SHOT = {
	case_id: 'I2099000456',
	plaintiff: 'Jane_Q_Roe',
	defendant: 'Richard_R_Roe',
	title: 'Jane Q Roe v. Richard R Roe',
	papers: [
		{ number: 1, type: 'SUMMONS WITH NOTICE', filed: '01/08/2024', heading: 'SUMMONS WITH NOTICE', by: 'ALEX B. DOE, ESQ.', role: 'Attorney for the Plaintiff', said: ['To the above-named defendant: You are hereby summoned to serve a notice of appearance on the plaintiff\'s attorney within twenty days after the service of this summons, exclusive of the day of service.', 'The nature of this action is to dissolve the marriage between the parties on the ground that the relationship has broken down irretrievably for a period of at least six months.', 'The relief sought is a judgment of absolute divorce, custody of the children of the marriage, child support, maintenance and the equitable distribution of marital property.'] },
		{ number: 2, type: 'COMPLAINT', filed: '01/08/2024', heading: 'VERIFIED COMPLAINT', by: 'ALEX B. DOE, ESQ.', role: 'Attorney for the Plaintiff', said: ['The plaintiff, by her attorney, complaining of the defendant, alleges as follows.', 'The parties were married on June 14, 2014, in Exampleton, New York. There are two children of the marriage, born in 2016 and 2019.', 'The plaintiff has resided in this State for a continuous period of more than two years immediately before the commencement of this action.', 'The relationship between the parties has broken down irretrievably for a period of at least six months.'] },
		{ number: 3, type: 'AFFIDAVIT OF SERVICE', filed: '01/22/2024', heading: 'AFFIDAVIT OF SERVICE', by: 'SAM SERVER', role: 'Process Server', said: ['The deponent, being duly sworn, says that the deponent is over the age of eighteen years and is not a party to this action.', 'On January 15, 2024, at 6:40 in the evening, at 12 Example Lane, Exampleton, New York, the deponent served the summons with notice on the defendant by delivering a true copy to the defendant personally.'] },
		{ number: 4, type: 'ANSWER', filed: '02/12/2024', heading: 'VERIFIED ANSWER', by: 'MORGAN T. POE, ESQ.', role: 'Attorney for the Defendant', said: ['The defendant, by his attorney, answers the verified complaint as follows.', 'The defendant admits the allegations of the first, second and third paragraphs of the complaint.', 'The defendant denies that the plaintiff is entitled to sole custody of the children and asks that the parties share custody and that the children reside with each parent in alternating weeks.'] },
		{ number: 5, type: 'NOTICE OF MOTION', filed: '03/04/2024', heading: 'NOTICE OF MOTION', by: 'ALEX B. DOE, ESQ.', role: 'Attorney for the Plaintiff', said: ['PLEASE TAKE NOTICE that, on the affirmation of Alex B. Doe and the affidavit of the plaintiff, the plaintiff will move this Court on April 8, 2024, at 9:30 in the forenoon, for an order:', '(a) awarding the plaintiff temporary custody of the children of the marriage while this action is pending;', '(b) directing the defendant to pay temporary child support and temporary maintenance; and', '(c) granting such other relief as the Court finds just.'] },
		{ number: 6, type: 'AFFIRMATION IN SUPPORT', filed: '03/04/2024', heading: 'AFFIRMATION IN SUPPORT', by: 'ALEX B. DOE, ESQ.', role: 'Attorney for the Plaintiff', said: ['Alex B. Doe, an attorney admitted to practice in the courts of this State, affirms the following under the penalties of perjury.', 'I am the attorney for the plaintiff and make this affirmation in support of her motion for temporary custody and support.', 'The children have resided with the plaintiff in the marital residence since the parties separated in October 2023, and they attend school a short walk from it.'] },
		{ number: 7, type: 'AFFIDAVIT IN SUPPORT', filed: '03/04/2024', heading: 'AFFIDAVIT OF THE PLAINTIFF', by: 'JANE Q ROE', role: 'Plaintiff', said: ['The plaintiff, being duly sworn, says as follows.', 'I have taken the children to school each morning and collected them each afternoon since October 2023. The defendant has seen them on alternate weekends.', 'I ask for temporary custody so that the children\'s school week stays as it has been while this action is decided.'] },
		{ number: 8, type: 'EXHIBIT', filed: '03/04/2024', heading: 'EXHIBIT A', by: 'ALEX B. DOE, ESQ.', role: 'Attorney for the Plaintiff', said: ['School attendance record for the 2023 to 2024 school year, kept by Example Elementary School, showing the days each child attended and the adult who collected the child at the end of the day.'] },
		{ number: 9, type: 'AFFIRMATION IN OPPOSITION', filed: '03/25/2024', heading: 'AFFIRMATION IN OPPOSITION', by: 'MORGAN T. POE, ESQ.', role: 'Attorney for the Defendant', said: ['Morgan T. Poe, an attorney admitted to practice in the courts of this State, affirms the following under the penalties of perjury.', 'The defendant opposes the motion for temporary custody. Both parents have cared for the children throughout the marriage, and nothing in the moving papers shows that an equal schedule would harm them.', 'The defendant does not oppose an order of temporary child support in the guideline amount.'] },
		{ number: 10, type: 'AFFIDAVIT IN OPPOSITION', filed: '03/25/2024', heading: 'AFFIDAVIT OF THE DEFENDANT', by: 'RICHARD R ROE', role: 'Defendant', said: ['The defendant, being duly sworn, says as follows.', 'I moved out of the marital residence in October 2023 and have rented an apartment four blocks from the children\'s school.', 'I ask the Court to deny temporary custody to either parent alone and to set a schedule of alternating weeks.'] },
		{ number: 11, type: 'REPLY AFFIRMATION', filed: '04/01/2024', heading: 'REPLY AFFIRMATION', by: 'ALEX B. DOE, ESQ.', role: 'Attorney for the Plaintiff', said: ['Alex B. Doe affirms the following under the penalties of perjury, in reply to the opposition and in further support of the motion.', 'The opposition does not dispute the attendance record at Exhibit A or that the plaintiff has had the children on every school day since October 2023.'] },
		{ number: 12, type: 'DECISION + ORDER ON MOTION', filed: '05/20/2024', heading: 'DECISION AND ORDER', judge: true, said: ['The plaintiff moves for an order awarding her temporary custody of the parties\' two children and directing the defendant to pay temporary child support and maintenance. The defendant opposes the motion as to custody and asks for a schedule of alternating weeks.', 'The Court has read the notice of motion, the affirmations and affidavits in support and in opposition, the reply, and Exhibit A, and heard counsel on April 8, 2024.', 'The children have lived in the marital residence with the plaintiff on every school day since October 2023. A temporary order should disturb a settled school week as little as it can, and the record gives no reason to change it before trial.', 'Accordingly, it is hereby', 'ORDERED that the motion for temporary custody is granted to the extent that the children shall reside with the plaintiff during the school week, and the defendant shall have the children on alternate weekends and each Wednesday evening; and it is further', 'ORDERED that the defendant shall pay temporary child support in the guideline amount, beginning June 1, 2024; and it is further', 'ORDERED that so much of the motion as seeks temporary maintenance is referred to the trial of this action.'] },
		{ number: 14, type: 'NOTICE OF ENTRY', filed: '05/28/2024', heading: 'NOTICE OF ENTRY', by: 'ALEX B. DOE, ESQ.', role: 'Attorney for the Plaintiff', said: ['PLEASE TAKE NOTICE that the within is a true copy of a decision and order of this Court, entered in the office of the Clerk of the County of Example on May 20, 2024.'] },
	],
	/** The order after the preliminary conference: a sheet the court signed and scanned, so its page is a picture. Its words keep clear of the ones the search picture looks for. */
	scanned: {
		number: 15,
		type: 'ORDER',
		filed: '06/10/2024',
		heading: 'CONFERENCE ORDER',
		judge: true,
		said: [
			'The parties and their counsel appeared before the Court on June 10, 2024, for a preliminary conference. On the consent of both sides, it is hereby',
			'ORDERED that each party shall serve a sworn statement of net worth, with the tax returns of the last three years and the bank statements of the last twelve months, on or before July 15, 2024; and it is further',
			'ORDERED that all demands for documents shall be served on or before August 1, 2024, and answered within thirty days after service; and it is further',
			'ORDERED that the depositions of both parties shall be completed on or before October 31, 2024; and it is further',
			'ORDERED that the parties shall attend one session of the mediation program of this Court on the question of maintenance before the next conference; and it is further',
			'ORDERED that counsel shall appear for a compliance conference on November 18, 2024, at 9:30 in the forenoon, in Part 3 of the Example County Courthouse.',
			'A party who does not comply with this order may be precluded from offering at trial the proof that was not produced.',
		],
	},
	/** The argument of the motion, as the reporter set it: a cover in numbered lines, then pages numbered from 2. */
	argument: {
		number: 13,
		type: 'TRANSCRIPT OF PROCEEDINGS',
		filed: '05/22/2024',
		head: 'ROE v. ROE',
		pages: [
			{
				said: {
					1: 'SUPREME COURT OF THE STATE OF NEW YORK',
					2: 'COUNTY OF EXAMPLE',
					3: '----------------------------------------X',
					4: 'JANE Q ROE,',
					5: [[REPORTER.right, 'Plaintiff,']],
					6: [[REPORTER.speaker, '-against-'], [REPORTER.right, 'Index No. I2099000456']],
					7: 'RICHARD R ROE,',
					8: [[REPORTER.right, 'Defendant.']],
					9: '----------------------------------------X',
					10: [[REPORTER.speaker, 'MOTION FOR TEMPORARY CUSTODY']],
					12: [[REPORTER.right, 'Example County Courthouse']],
					13: [[REPORTER.right, 'Exampleton, New York']],
					14: [[REPORTER.right, 'April 8, 2024']],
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
					1: [[REPORTER.speaker, 'THE COURT:'], [REPORTER.said, 'Good morning. This is Roe against Roe,']],
					2: 'the plaintiff\'s motion for temporary custody and support.',
					3: [[REPORTER.speaker, 'MR. DOE:'], [REPORTER.said, 'Alex Doe for the plaintiff, Your Honor.']],
					4: [[REPORTER.speaker, 'MS. POE:'], [REPORTER.said, 'Morgan Poe for the defendant.']],
					5: [[REPORTER.speaker, 'THE COURT:'], [REPORTER.said, 'Mr. Doe, where have the children been']],
					6: 'living since the parties separated?',
					7: [[REPORTER.speaker, 'MR. DOE:'], [REPORTER.said, 'With my client, Judge, in the marital']],
					8: 'residence, on every school day since October. The attendance',
					9: 'record at Exhibit A shows who collected them each afternoon.',
					10: [[REPORTER.speaker, 'THE COURT:'], [REPORTER.said, 'Ms. Poe, is that disputed?']],
					11: [[REPORTER.speaker, 'MS. POE:'], [REPORTER.said, 'The record is not disputed, Your Honor.']],
					12: 'What it means for a schedule is.',
				},
			},
			{
				printed: 3,
				said: {
					1: [[REPORTER.speaker, 'MS. POE:'], [REPORTER.said, 'My client lives four blocks from the']],
					2: 'school and asks for alternating weeks.',
					3: [[REPORTER.speaker, 'THE COURT:'], [REPORTER.said, 'I will keep the school week as it is for']],
					4: 'now and give the defendant alternate weekends and Wednesday',
					5: 'evenings. A written decision will follow.',
				},
			},
		],
	},
};

const titleCase = (name) => name.replaceAll('_', ' ').toUpperCase();

/** Breaks a paragraph into lines of at most PAGE.wrap characters. */
function wrap(text, width = PAGE.wrap) {
	const out = [];
	let line = '';
	for (const word of text.split(' ')) {
		if (line && (line + ' ' + word).length > width) {
			out.push(line);
			line = word;
		} else {
			line = line ? line + ' ' + word : word;
		}
	}
	return [...out, line];
}

/** One paper's page: the court and county, the caption in its box, the paper's own heading, its paragraphs, and who signed. */
function paperRuns(paper) {
	const runs = [];
	let y = PAGE.top;
	const put = (x, text, font = 'F2') => runs.push({ x, y, text, font, size: PAGE.size });
	const down = (lines = 1) => (y -= PAGE.leading * lines);
	put(PAGE.left, 'SUPREME COURT OF THE STATE OF NEW YORK');
	down();
	put(PAGE.left, 'COUNTY OF EXAMPLE');
	down();
	put(PAGE.left, '--------------------------------------------------------------x');
	down();
	put(PAGE.left, `${titleCase(SHOT.plaintiff)},`);
	down();
	put(PAGE.left + 150, 'Plaintiff,');
	put(PAGE.columnRight + 30, `Index No. ${SHOT.case_id}`);
	down();
	put(PAGE.left + 60, '-against-');
	down();
	put(PAGE.left, `${titleCase(SHOT.defendant)},`);
	put(PAGE.columnRight + 30, paper.heading, 'F3');
	down();
	put(PAGE.left + 150, 'Defendant.');
	down();
	put(PAGE.left, '--------------------------------------------------------------x');
	down(2);
	for (const paragraph of paper.said) {
		const ordered = paragraph.startsWith('ORDERED');
		wrap(paragraph).forEach((line, i) => {
			if (ordered && i === 0) {
				put(PAGE.left + PAGE.indent, 'ORDERED', 'F3');
				put(PAGE.left + PAGE.indent + 62, line.slice('ORDERED '.length));
			} else {
				put(PAGE.left + (i === 0 ? PAGE.indent : 0), line);
			}
			down();
		});
		down(0.6);
	}
	down();
	put(PAGE.left, `Dated: ${dated(paper.filed)}`);
	down();
	put(PAGE.left + 42, 'Exampleton, New York');
	down(2);
	if (paper.judge) {
		put(PAGE.columnRight, 'ENTER:');
		down(2.4);
		put(PAGE.columnRight, '______________________________');
		down();
		put(PAGE.columnRight, 'HON. PAT EXAMPLE, J.S.C.');
	} else {
		put(PAGE.columnRight, '______________________________');
		down();
		put(PAGE.columnRight, paper.by);
		down();
		put(PAGE.columnRight, paper.role);
	}
	return runs;
}

const MONTHS = ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'];
/** 05/20/2024 as a paper writes it: May 20, 2024. */
const dated = (filed) => {
	const [month, day, year] = filed.split('/').map(Number);
	return `${MONTHS[month - 1]} ${day}, ${year}`;
};

const escapeText = (text) => text.replace(/[()\\]/g, '\\$&');

/** A PDF whose pages are positioned runs in Helvetica (F1, the stamp and the reporter's pages), Times (F2) and Times bold (F3). */
function pdf(pages) {
	const objects = [];
	const add = (body) => objects.push(body) && objects.length;
	const fonts = ['Helvetica', 'Times-Roman', 'Times-Bold'].map((face) => add(`<< /Type /Font /Subtype /Type1 /BaseFont /${face} >>`));
	const resources = `<< /Font << ${fonts.map((id, i) => `/F${i + 1} ${id} 0 R`).join(' ')} >> >>`;
	const pagesId = objects.length + 1 + pages.length * 2;
	const pageIds = [];
	for (const runs of pages) {
		const stream = runs.map(({ x, y, text, size = 12, font = 'F1' }) => `BT /${font} ${size} Tf ${x} ${y} Td (${escapeText(text)}) Tj ET`).join('\n');
		const content = add(`<< /Length ${stream.length} >>\nstream\n${stream}\nendstream`);
		pageIds.push(add(`<< /Type /Page /Parent ${pagesId} 0 R /MediaBox [0 0 612 792] /Resources ${resources} /Contents ${content} 0 R >>`));
	}
	add(`<< /Type /Pages /Kids [${pageIds.map((id) => `${id} 0 R`).join(' ')}] /Count ${pageIds.length} >>`);
	const catalog = add(`<< /Type /Catalog /Pages ${pagesId} 0 R >>`);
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

/**
 * The case's mail, as a mailbox exported from a mail program: counsel and
 * client writing about the motion. Every address ends in .example. The site's
 * Mail pictures find it at Roe-mail.mbox in the case's folder.
 */
export const SHOT_MAIL = {
	file: 'Roe-mail.mbox',
	counsel: 'Alex B. Doe <alex@doe-law.example>',
	client: 'Jane Q Roe <jane@roe.example>',
	messages: [
		{ id: 'roe-1@doe-law.example', from: 'counsel', date: 'Mon, 04 Mar 2024 17:12:00 -0500', subject: 'Motion papers filed', body: ['Jane,', 'The notice of motion, my affirmation, your affidavit and the attendance record went in this afternoon. The motion is returnable April 8 at 9:30.', 'Alex'] },
		{ id: 'roe-2@roe.example', from: 'client', date: 'Tue, 05 Mar 2024 08:40:00 -0500', subject: 'Re: Motion papers filed', replyTo: 'roe-1@doe-law.example', body: ['Thank you. Do I need to be there on April 8?', 'Jane'] },
		{ id: 'roe-3@doe-law.example', from: 'counsel', date: 'Tue, 26 Mar 2024 10:05:00 -0400', subject: 'Opposition papers', body: ['Jane,', 'The opposition came in yesterday. It does not dispute the attendance record. I will file a reply by April 1.', 'Alex'] },
		{ id: 'roe-4@doe-law.example', from: 'counsel', date: 'Tue, 21 May 2024 09:15:00 -0400', subject: 'Decision on the motion', body: ['Jane,', 'The Court decided the motion yesterday. The children stay with you during the school week. I will serve notice of entry this week.', 'Alex'] },
		{ id: 'roe-5@roe.example', from: 'client', date: 'Wed, 27 Mar 2024 19:22:00 -0400', subject: 'Re: Opposition papers', replyTo: 'roe-3@doe-law.example', body: ['Is there anything you need from me for the reply?', 'Jane'] },
		{ id: 'roe-6@doe-law.example', from: 'counsel', date: 'Mon, 08 Apr 2024 12:30:00 -0400', subject: 'After the argument', body: ['Jane,', 'The motion was argued this morning. The judge said a written decision will follow.', 'Alex'] },
		{ id: 'roe-7@roe.example', from: 'client', date: 'Tue, 21 May 2024 11:02:00 -0400', subject: 'Re: Decision on the motion', replyTo: 'roe-4@doe-law.example', body: ['That is a relief. Thank you, Alex.', 'Jane'] },
		{ id: 'roe-8@doe-law.example', from: 'counsel', date: 'Tue, 28 May 2024 16:45:00 -0400', subject: 'Notice of entry served', body: ['Jane,', 'Notice of entry was served and filed today.', 'Alex'] },
		{ id: 'roe-9@doe-law.example', from: 'counsel', date: 'Mon, 10 Jun 2024 15:10:00 -0400', subject: 'Conference order and dates', body: ['Jane,', 'The conference order is attached to the file. Your statement of net worth is due July 15, so please send me your tax returns and bank statements by the end of the month.', 'Alex'] },
		{ id: 'roe-10@roe.example', from: 'client', date: 'Wed, 12 Jun 2024 07:55:00 -0400', subject: 'Re: Conference order and dates', replyTo: 'roe-9@doe-law.example', body: ['I will bring them to your office on Friday.', 'Jane'] },
	],
};

/** The mailbox as one .mbox file: each message after a "From " line, its body's paragraphs parted by a blank line. */
function mbox({ counsel, client, messages }) {
	const people = { counsel, client };
	const address = (who) => people[who].match(/<(.*)>/)[1];
	return messages.map((m) => {
		const to = m.from === 'counsel' ? 'client' : 'counsel';
		const when = new Date(m.date).toUTCString().replace(/^(\w+), (\d+) (\w+) (\d+) (\S+) GMT$/, '$1 $3 $2 $5 $4');
		return [
			`From ${address(m.from)} ${when}`,
			`From: ${people[m.from]}`,
			`To: ${people[to]}`,
			`Subject: ${m.subject}`,
			`Date: ${m.date}`,
			`Message-ID: <${m.id}>`,
			...(m.replyTo ? [`In-Reply-To: <${m.replyTo}>`] : []),
			'Content-Type: text/plain; charset=utf-8',
			'',
			m.body.join('\n\n'),
			'',
		].join('\n');
	}).join('\n');
}

/** A dark dot of the pen's width on the sheet, at (cx, cy) dots. */
function dot(gray, width, height, cx, cy) {
	const reach = Math.ceil(SCAN.pen);
	for (let y = Math.max(0, Math.floor(cy) - reach); y <= Math.min(height - 1, Math.ceil(cy) + reach); y++) {
		for (let x = Math.max(0, Math.floor(cx) - reach); x <= Math.min(width - 1, Math.ceil(cx) + reach); x++) {
			if (Math.hypot(x - cx, y - cy) <= SCAN.pen) {
				gray[y * width + x] = Math.min(gray[y * width + x], SCAN.ink);
			}
		}
	}
}

/**
 * Makes the picture of the scanned order again: its page is set in print,
 * drawn by pdftoppm, signed over the judge's line with a looping stroke, then
 * turned a little and greyed as a sheet on a scanner's glass comes out.
 */
function makeScan() {
	const all = paperRuns(SHOT.scanned);
	const ruled = all.filter(({ text }) => text.startsWith('---'));
	const runs = all.filter((run) => !ruled.includes(run));
	const scratch = mkdtempSync(join(tmpdir(), 'shot-order-'));
	try {
		writeFileSync(join(scratch, 'order.pdf'), pdf([runs]));
		execFileSync('pdftoppm', ['-gray', '-r', String(SCAN.dpi), '-singlefile', join(scratch, 'order.pdf'), join(scratch, 'order')]);
		const pgm = readFileSync(join(scratch, 'order.pgm'));
		// A binary PGM: "P5", the width, the height and the brightest value, each ended by white space, then the dots.
		const head = /^P5\s+(\d+)\s+(\d+)\s+(\d+)\s/.exec(pgm.subarray(0, 40).toString('latin1'));
		const [width, height] = [Number(head[1]), Number(head[2])];
		const flat = Buffer.from(pgm.subarray(head[0].length));
		const scale = SCAN.dpi / 72;
		for (const { y } of ruled) {
			for (let x = RULE.left * scale; x <= RULE.right * scale; x++) {
				dot(flat, width, height, x, (792 - y - RULE_OVER) * scale);
			}
		}
		// The signature: loops that lean forward and die away along the judge's line.
		const line = runs.find(({ text }) => text.startsWith('____'));
		const pen = SIGNATURE;
		const [left, base] = [(line.x + pen.in) * scale, (792 - line.y - pen.over) * scale];
		for (let t = 0; t <= 1; t += pen.step) {
			const swing = 1 - pen.fade * t;
			dot(flat, width, height, left + (pen.run * t + pen.loop * Math.sin(t * pen.loopTurns)) * scale, base - (pen.tall * swing * Math.sin(t * pen.turns + pen.lean) + pen.loopRise * Math.cos(t * pen.loopTurns)) * scale);
		}
		// Each dot of the scan is found on the flat sheet turned about its middle, between its four nearest dots; off the sheet is paper.
		const gray = Buffer.alloc(width * height);
		const [cos, sin] = [Math.cos(SCAN.skew), Math.sin(SCAN.skew)];
		const at = (x, y) => (x < 0 || y < 0 || x >= width || y >= height ? 0xff : flat[y * width + x]);
		for (let y = 0; y < height; y++) {
			for (let x = 0; x < width; x++) {
				const fx = cos * (x - width / 2) - sin * (y - height / 2) + width / 2;
				const fy = sin * (x - width / 2) + cos * (y - height / 2) + height / 2;
				const [x0, y0] = [Math.floor(fx), Math.floor(fy)];
				const [dx, dy] = [fx - x0, fy - y0];
				const value = at(x0, y0) * (1 - dx) * (1 - dy) + at(x0 + 1, y0) * dx * (1 - dy) + at(x0, y0 + 1) * (1 - dx) * dy + at(x0 + 1, y0 + 1) * dx * dy;
				gray[y * width + x] = Math.round((value * SCAN.paper) / 0xff);
			}
		}
		writeFileSync(SCAN_FIXTURE, imagePdf(gray, width, height));
	} finally {
		rmSync(scratch, { recursive: true, force: true });
	}
}

/** Writes the case into `folder` and returns the file names written. */
export function writeShotCase(folder) {
	mkdirSync(folder, { recursive: true });
	const names = [];
	const write = (paper, pages) => {
		const name = nyscefName(SHOT, paper);
		names.push(name);
		// The stamp is laid over a page after the page was made, so it comes last in the page's content.
		writeFileSync(join(folder, name), pdf(pages.map((page, i) => [...page, ...stampRuns(SHOT, paper, i + 1, pages.length)])));
	};
	for (const paper of SHOT.papers) {
		write(paper, [paperRuns(paper)]);
	}
	const { argument } = SHOT;
	write(argument, argument.pages.map((page) => reporterPage({ head: argument.head, ...page })));
	// The scan: the sheet's picture across the whole page, and over it the stamp, the only words the file has.
	const { scanned } = SHOT;
	names.push(nyscefName(SHOT, scanned));
	writeFileSync(join(folder, nyscefName(SHOT, scanned)), stampedScanPdf([{ picture: picture(readFileSync(SCAN_FIXTURE)), runs: stampRuns(SHOT, scanned, 1, 1), top: 0 }]));
	writeFileSync(join(folder, SHOT_MAIL.file), mbox(SHOT_MAIL));
	names.push(SHOT_MAIL.file);
	return names;
}

if (process.argv[1] === fileURLToPath(import.meta.url)) {
	const folder = process.argv[2];
	if (!folder) {
		console.error('Say where to write the case: node bin/lib/shot-case.mjs <folder>');
		process.exit(1);
	}
	if (folder === '--scan') {
		makeScan();
		console.log(`Wrote ${SCAN_FIXTURE}.`);
	} else {
		writeShotCase(folder);
		console.log(`Wrote ${folder}.`);
	}
}
