// The made-up case lexbunker.com's pictures are taken of: a New York
// matrimonial action whose papers read like papers, with a caption, a few
// paragraphs and a signature, so the screen in a picture is not an empty
// page. Nothing here is from a real matter: the parties are Roe and Roe, the
// county is Example, and the index number begins with a year that has not
// come. The scorecard does not read this case; bin/lib/generated-case.mjs
// writes the ones it does.
//
//   node bin/lib/shot-case.mjs <folder>

import { mkdirSync, writeFileSync } from 'node:fs';
import { join } from 'node:path';
import { fileURLToPath } from 'node:url';
import { REPORTER, nyscefName, reporterPage, stampRuns } from './generated-case.mjs';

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
	return names;
}

if (process.argv[1] === fileURLToPath(import.meta.url)) {
	const folder = process.argv[2];
	if (!folder) {
		console.error('Say where to write the case: node bin/lib/shot-case.mjs <folder>');
		process.exit(1);
	}
	writeShotCase(folder);
	console.log(`Wrote ${folder}.`);
}
