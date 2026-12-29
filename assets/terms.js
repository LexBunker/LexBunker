/**
 * The words and abbreviations the screen's own copy uses that a person who
 * is not a lawyer or an engineer may not know, each with what it means on
 * this screen in a sentence or two. Help lists them all (help.js), and a
 * control that carries one of them takes its meaning from here as its tip,
 * so a word is explained in the same words wherever it is met.
 *
 * A word is here only if the screen shows it. The court's own text, a
 * paper's title among it, is the record and is not explained.
 */

/** Each word as the screen writes it, then what it means here. In the order of the alphabet. */
export const TERMS = [
	[ 'Agent', 'A program that answers questions by reading what it is allowed to read. Here it means one you have connected to this site, which can read the cases and cannot change them.' ],
	[ 'Application password', 'A password WordPress makes for a program to sign in with, in place of your own. “Connect an agent…” makes one for your agent, and WordPress lists it in your profile, where you can take it away.' ],
	[ 'Cc', 'Short for carbon copy: someone a message was also sent to, besides the people it was written to.' ],
	[ 'Citation', 'The short name of one paper, or one page of it, written the way the court writes it, so that anyone with the case can find the same page. “NYSCEF Doc. No. 5 at 2” is page 2 of document 5 in a New York state court case, and “ECF No. 5 at 2” is the same in a federal one.' ],
	[ 'Conversation', 'Email messages that answer one another.' ],
	[ 'Corrected', 'A scanned page whose words someone changed with “Check the words”. Search uses the corrected words, and the PDF is not changed.' ],
	[ 'Docket sheet', 'A federal court’s list of everything filed in a case, in order, each with its number and date. Saved from PACER as a PDF into the case’s folder, it gives this screen each paper’s title and any date a paper lacks.' ],
	[ 'Document List', 'NYSCEF’s list of every paper filed in a New York state court case, with its number, who filed it and the motion it belongs to. Saved as a PDF into the case’s folder, it gives the case those details.' ],
	[ 'Document number', 'The number the court gives a paper when it is filed. A New York state court writes it “NYSCEF Doc. No. 5” and a federal court writes it “ECF No. 5”.' ],
	[ 'ECF', 'Electronic Case Files, the federal courts’ filing system. “ECF No. 5” is the paper numbered 5 on a federal case’s docket sheet.' ],
	[ 'Filed', 'The day a paper was filed with the court, as the court recorded it. A paper with no date the court recorded shows none.' ],
	[ 'Hosted agent', 'An agent run by a company, which receives what the agent reads. An agent whose model runs on your own computer keeps it there.' ],
	[ 'Index number', 'The number a New York court gives a case. NYSCEF writes it in the name of every paper it lets you download, so a folder that holds the papers of more than one case, such as Downloads, can be told apart by it.' ],
	[ 'Kept addresses', 'The email addresses you have asked a case to keep up to date: their mail is added without asking about each message, when you choose Update or, if you ask for it, automatically. Mail of any other address is added only when you tick it.' ],
	[ 'Kind', 'What a paper is, from a short list: an order, a notice of entry, a statement of net worth and so on. It comes from the type the court gave the paper, on its Document List or in the name of its download, and a transcript is also told by its pages. A paper whose type is not on the short list has no kind. You can say what the open paper is in the line under it, and what you say is kept.' ],
	[ 'Mailbox file', 'A file or folder of saved email messages, as a mail program exports them. Mail can look through one in place of Apple Mail.' ],
	[ 'MCP', 'Model Context Protocol, a common way for an agent’s app to ask another program for what it holds. This site answers an agent over MCP, and any agent that speaks it can connect.' ],
	[ 'Motion', 'A written request that asks the court to order something. A New York state court numbers the motions in a case, and NYSCEF’s Document List says which one a paper belongs to; a federal court numbers every filing, a motion among them.' ],
	[ 'NYSCEF', 'New York State Courts Electronic Filing, the website where papers in New York’s state courts are filed and downloaded.' ],
	[ 'OCR', 'Optical character recognition: a computer reading the words off a picture of a page. OCR can misread a word, so a page it read can be checked against the page itself and corrected.' ],
	[ 'PACER', 'Public Access to Court Electronic Records, the website where papers filed in federal courts are downloaded.' ],
	[ 'Paper', 'One document in a case, most often a PDF filed with the court. An email added to the case is listed as a paper too, and so is each PDF attached to it.' ],
	[ 'PDF', 'Portable Document Format, the kind of file courts keep papers in. It looks the same on every computer.' ],
	[ 'Read', 'Here, the site reads a PDF when it takes the words off each page so that they can be searched. A paper this has not happened to yet says so, and “Read this folder again” picks up PDFs added to the folder since.' ],
	[ 'Scanned page', 'A page that is a picture of paper, with no words in it that a computer can search until OCR reads them.' ],
	[ 'Transcript', 'The written record of what was said in court. It is cited by the page and lines its reporter numbered: “Tr. 12:7-15” is page 12, lines 7 to 15.' ],
	[ 'WordPress', 'The website software this screen runs in. “WordPress admin” opens its own screens, for whoever runs the site.' ],
];

/** What a word means, for the tip of a control that carries it. */
export const means = ( word ) => TERMS.find( ( [ term ] ) => term === word )?.[ 1 ] || '';
