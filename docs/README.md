_Generated from the code by `node bin/docs.mjs`. To change this page, change the comment in the code and run it again._

# LexBunker

A court case's papers in one place: browse the files, search every page, scans included, and let an agent read them over MCP.

The whole plugin does two things. It keeps a record of the PDFs in a case
folder (includes/record.php, read.php, kind.php, nyscef.php, pacer.php, list.php,
transcript.php, import.php, ocr.php, words.php) and of the mail a person
adds to the case from Apple Mail (includes/mail.php, mail-store.php,
mime.php), and it shows that record
two ways: to a person as a file explorer (includes/explorer.php) and to
an agent as MCP tools (includes/tools.php, mail-tools.php, orders.php, trial.php), which
includes/connect.php helps an agent reach and includes/reads.php keeps a
line of, so a person sees what the agent has read, and includes/presence.php
keeps in the Presence API plugin whether it is reading right now. The
command line asks the same questions the tools answer (includes/class-lexbunker-cli.php,
`wp lexbunker`), and includes/doctor.php says what the host can do. A
feature that serves none of these does not belong here.

|  |  |
| --- | --- |
| Version | 0.7.2 |
| Requires WordPress | 7.2 |
| Requires PHP | 8.4 |
| Requires plugins | Presence API 0.20.0 or later (presence-api) |
| License | GPL-2.0-or-later |

## Pages

| Page | What it holds |
| --- | --- |
| [Commands](cli.md) | Reads court papers into WordPress and answers questions about them. |
| [MCP tools](mcp-tools.md) | The papers of a court case kept on this site, and the mail a person chose to add to it: where the case stands, full-text search by page, any page word for word, the filings, hearings and mail in order, the court's orders with the notices of entry its list ties to them, the Trial set, and citations. |
| [REST routes](rest.md) | The plugin's REST routes, which the file explorer is built on, all live under this namespace. |
| [The record](data.md) | The record: what WordPress keeps about a case. |
| [Hooks](hooks.md) | The filters and actions the plugin fires. |

## Reference

[Every function, constant and class](reference/README.md), by name, with a link to its entry.

| File | What it is |
| --- | --- |
| [lexbunker.php](reference/php/lexbunker.md) | The whole plugin does two things. |
| [includes/class-lexbunker-cli.php](reference/php/class-lexbunker-cli.md) | The command line: `wp lexbunker`, a command for every question the tools answer and for the work a screen does by itself (reading a folder, reading scanned pages, choosing mail), plus removing a case and saying what this host can do. |
| [includes/connect.php](reference/php/connect.md) | What "Connect an agent…" in the explorer needs to know of this site: where the MCP server answers, who is signed in, where WordPress makes an application password for them, and, when it will not make one, why; and how far that password reaches, which is the MCP server and nothing else. |
| [includes/doctor.php](reference/php/doctor.md) | What this computer and this site can do for the plugin, asked in one place: which programs read PDFs here, whether an agent can be given a password, where the MCP server answers, and how much the record holds. |
| [includes/downloads.php](reference/php/downloads.md) | A case made from part of a folder: the PDFs in it that carry one index number. |
| [includes/exhibits.php](reference/php/exhibits.md) | The exhibit lists of the Trial set: what each party's trial exhibit list names, line by line, with the page it is on, and which paper of the case a line may be. |
| [includes/explorer.php](reference/php/explorer.md) | The file explorer: the site's front page. |
| [includes/import.php](reference/php/import.md) | Import: a folder of PDFs becomes a case. |
| [includes/kind.php](reference/php/kind.md) | What a paper is: its kind, from a short fixed list, and where the kind came from. |
| [includes/list.php](reference/php/list.md) | The court's own list of a case's papers, whichever court kept it: NYSCEF's Document List or a federal docket sheet. |
| [includes/login-item.php](reference/php/login-item.md) | "Start when this Mac starts", in the explorer's More menu: a login item that starts this site again with the Mac, for a person who runs it on their own Mac with PHP's built-in server (`php -S`). |
| [includes/mail-coverage.php](reference/php/mail-coverage.md) | How much of a mailbox a case holds, address by address. |
| [includes/mail-export.php](reference/php/mail-export.md) | What a case's mail is written out as, for an exhibit: each message as a PDF with the message itself beside it, all of them as one PDF in the order they were sent, every file that was attached to them, and a list that says where each file came from. |
| [includes/mail-headers.php](reference/php/mail-headers.md) | What a message's headers say that the envelope does not: who it was blind-copied to, which messages it answers, and whether a machine sent it. |
| [includes/mail-index.php](reference/php/mail-index.md) | The mail a case holds, as one list the mail tools read: each message with everyone on it, what was attached and whether the words of each attachment can be searched. |
| [includes/mail-keep.php](reference/php/mail-keep.md) | The addresses a case's mail is kept up to date for, and the two choices that go with them. |
| [includes/mail-never.php](reference/php/mail-never.md) | The addresses a case never takes mail from. |
| [includes/mail-store.php](reference/php/mail-store.md) | Apple Mail's own store on this Mac, read where it is. |
| [includes/mail-threads.php](reference/php/mail-threads.md) | Which messages of a case belong to one conversation, which of them name an earlier message the case does not hold, and which were answered. |
| [includes/mail-tools.php](reference/php/mail-tools.md) | The mail tools an agent reads a case's messages with: a filtered list, one conversation, and how much of a mailbox the case holds. |
| [includes/mail-update.php](reference/php/mail-update.md) | "Update" in the Mail dialog: the mail already available for the addresses a case has been searched for, added in one click. |
| [includes/mail.php](reference/php/mail.md) | Mail in a case: the messages a person chose, kept as papers. |
| [includes/mailbox.php](reference/php/mailbox.md) | A mailbox a person exported, read where it is: one `.mbox` file, one `.eml` file, or a folder that holds either, however deep. |
| [includes/mime.php](reference/php/mime.md) | Reading a mail message as it was sent: its headers, the people it names, its words and what was attached. |
| [includes/missing.php](reference/php/missing.md) | What a case knows of a paper it does not hold. |
| [includes/nyscef.php](reference/php/nyscef.md) | NYSCEF's Document List: the court's own list of a case's papers. |
| [includes/ocr.php](reference/php/ocr.md) | Scanned pages read in the reader's browser. |
| [includes/orders.php](reference/php/orders.md) | The orders tool: each order of the court, oldest first, with the notices of entry the court's own list ties to it and the papers of service listed after each notice. |
| [includes/pacer.php](reference/php/pacer.md) | PACER's Docket Report: a federal court's own list of a case's entries. |
| [includes/pdf-write.php](reference/php/pdf-write.md) | Writing a PDF of plain words: headed sections, each beginning a page, with a bookmark for each and the page's number at its foot. |
| [includes/presence.php](reference/php/presence.md) | Whether an agent is reading right now, kept in the Presence API plugin, which LexBunker requires (the `Requires Plugins` line of lexbunker.php). |
| [includes/read.php](reference/php/read.md) | Reading a PDF: the words on each page, and what the court put on the file. |
| [includes/reads.php](reference/php/reads.md) | What an agent has read: a line for each answer one of the tools gave over MCP, kept on this site so the person whose case it is can see what was asked for and when. |
| [includes/record.php](reference/php/record.md) | The record: what WordPress keeps about a case. |
| [includes/search.php](reference/php/search.md) | How the words a person or an agent searches for are found on a page and ranked, for the search tool and the explorer's search box alike (lexbunker_tool_search()). |
| [includes/tools.php](reference/php/tools.md) | The tools an agent reads a case with, as WordPress abilities, and the MCP server that offers them at /wp-json/lexbunker/mcp. |
| [includes/transcript.php](reference/php/transcript.md) | A court reporter's transcript: the record of a hearing or a trial, set in numbered lines so that any passage of it is cited by page and line. |
| [includes/trial.php](reference/php/trial.md) | The Trial set: the papers of a case that a trial commonly rests on, each with why it is in and where that came from. |
| [includes/updates.php](reference/php/updates.md) | Updates from the plugin's GitHub releases, for a site that did not get the plugin from WordPress.org. |
| [includes/words.php](reference/php/words.md) | Correcting what OCR read. |
| [assets/ask.js](reference/js/ask.md) | The question asked before the screen takes away something it cannot bring back: a message out of a case, a correction off a page. |
| [assets/connect.js](reference/js/connect.md) | "Connect an agent…": a dialog that makes the settings an agent's app needs to read this site's cases, in one step. |
| [assets/dom.js](reference/js/dom.md) | Making an element: its tag, its properties, and what goes inside it. |
| [assets/explorer.js](reference/js/explorer.md) | The file explorer screen. |
| [assets/folder.js](reference/js/folder.md) | Reads a case's folder a few papers at a time. |
| [assets/help.js](reference/js/help.md) | "Help…": the one place the screen explains itself. |
| [assets/kinds.js](reference/js/kinds.md) | What a paper is: its kind, from the short fixed list the site reads the court's document types into (includes/kind.php). |
| [assets/login-item.js](reference/js/login-item.md) | "Start when this Mac starts", in the More menu, for an administrator of a site run on their own Mac with PHP's built-in server (includes/login-item.php). |
| [assets/mail-new.js](reference/js/mail-new.md) | Which messages of a case were added by the automatic update and have not been opened since: the "new" flags and the count on the Mail button. |
| [assets/mail-watch.js](reference/js/mail-watch.md) | Asks for the automatic update of a case's kept mail again while the screen stays open and in view. |
| [assets/mail.js](reference/js/mail.md) | "Mail": a dialog that finds, in Apple Mail on this Mac, the messages from, to or copied to one address, and adds to the open case the ones the person ticks. |
| [assets/menu.js](reference/js/menu.md) | A button that opens a menu, as the keyboard and a screen reader expect one (the WAI-ARIA menu button): Enter, Space or the down arrow opens it with the first item ready, the arrows, Home, End and a letter move among the items, Escape closes it and goes back to the button, Tab closes it and moves on, and a click anywhere else closes it. |
| [assets/missing.js](reference/js/missing.md) | "Not here yet": the papers NYSCEF's Document List names that the case's folder does not hold. |
| [assets/ocr-page.js](reference/js/ocr-page.md) | A picture of one page of a PDF, drawn by pdf.js at the size OCR reads best. pdf.js takes the file apart in its own worker; only the drawing is done here. |
| [assets/ocr-words.js](reference/js/ocr-words.md) | The words in a picture of a page, read by tesseract.js in a worker of its own, so the screen stays free while it reads. |
| [assets/ocr.js](reference/js/ocr.md) | Reads the scanned pages of a case, so nobody has to ask for OCR. |
| [assets/read-again.js](reference/js/read-again.md) | The button under the reader that reads the open paper's pages again: the ones nothing has read and the scans that carry only a header as text. |
| [assets/reads.js](reference/js/reads.md) | Showing that an agent is reading: the mark in the bar lights its three slots while an answer has just been given over MCP, a line beside it says what was read, and pressing that line lists everything the agent has read. |
| [assets/rest.js](reference/js/rest.md) | Talking to the site: the REST routes in includes/explorer.php, includes/ocr.php and includes/words.php, and WordPress's own, asked as the person signed in. |
| [assets/rove.js](reference/js/rove.md) | Which of a set of items a key moves to, for the things on screen that are walked with the arrow keys: the More menu's items and the folder chooser's folders. |
| [assets/speak.js](reference/js/speak.md) | Saying aloud, to someone using a screen reader, what the screen shows happening: how many pages a search found, how far a reading has got, that something failed. |
| [assets/terms.js](reference/js/terms.md) | The words and abbreviations the screen's own copy uses that a person who is not a lawyer or an engineer may not know, each with what it means on this screen in a sentence or two. |
| [assets/text-control.js](reference/js/text-control.md) | How the text is shown, for a reader who needs more than the browser's own settings give (WCAG 1.4.8): how large the text that is read is, how long its running lines are, and the colours of the whole screen. |
| [assets/tip.js](reference/js/tip.md) | The tip a word or a button carries for the pointer and the keyboard, in place of the browser's title tooltip, which cannot be put away, cannot be moved onto and goes by itself (WCAG 1.4.13). |
| [assets/trial.js](reference/js/trial.md) | The Trial set on the screen (includes/trial.php): the choice that keeps the list to it, the words that say where the open paper stands in it, and the one button beside the paper's kind that adds the paper or takes it out. |
| [assets/which.js](reference/js/which.md) | "Which case is this?": the step of the folder chooser that asks which case to add when the folder holds the papers of more than one, as a Downloads folder does, or of one among many other PDFs. |
| [assets/window.js](reference/js/window.md) | A list that keeps in the page only the rows near what is in view, so a case of five thousand papers costs the browser about what fifty do. |
| [assets/words.js](reference/js/words.md) | The words pane: one page's words in a plain box, to correct what OCR misread. |

