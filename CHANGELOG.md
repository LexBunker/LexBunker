# Changelog

## 0.7.2

- Both readmes are reworded in plainer, whole sentences.
- readme.txt counts the three things in its list, where it said two, and its first install step says to download the zip and then upload it, where it said "or".

## 0.7.1

- The plugin's one-line description, on the Plugins screen and in its update details, says every page is searched, scans included, and both readmes say near the top that scanned pages are read with OCR for you, with nothing else to install.
- The screen's tests run on four runners in about a third of the time, are skipped for a change to nothing but the docs, the notes, readme.txt or the website's picture scripts, and keep their traces when one fails.
- Two of the screen's tests no longer fail by chance, and the website's pictures wait for the chosen case's papers before one is taken.

## 0.7.0

- The Trial set groups statements of net worth by the party each is for when the court's Document List says so (a filer written as counsel for a side, a party appearing for themselves, or a note naming one side), and by the filer only when it does not, which each paper's `party_from` says.
- The Trial set tool and `wp lexbunker trial` list each trial exhibit list with the exhibits it names and the page of each, the newest of a party's lists told from the older, and the paper each exhibit is tied to when the line names a document number or a person said which.
- An exhibit line that gives the day of one order is only suggested that order, a line that mentions an exhibit and cannot be read is counted with its page, and nothing says an exhibit named on a list was received.
- The first visit, before any case, has "Help…" and "Text and colours…" under its one button, opening the same dialogs as the More menu.
- The first visit's screen is the page's main landmark, and the skip link is put away while there is no list to skip to.
- Help reads true before a case exists: its steps say "Once a case is added" where they need the list, search, Mail or the More menu, and it says where to start.
- The accessibility page marks Identify Purpose (1.3.6) Met, with how the landmarks, names and fields were checked.
- The − and + buttons of Text and colours keep the keyboard at the end of their range, marked unavailable, where a disabled button had let it fall to the page, so that Escape closed the words pane and not the control.
- A folder that holds the papers of more than one case, as a Downloads folder does, asks "Which case is this?" when it is added, with each index number, its caption and how many papers it has, and "The whole folder" for what adding a folder always did. Only the PDFs in the folder and in the folders directly inside it, up to 10,000 files, whose NYSCEF names carry the chosen number are read, with the case's Document List, which is found by its first page; every other PDF stays where it is, unread, and is counted in the case's record. The same folder can be added again for another number as a case of its own, without "The whole folder", which it can no longer be, and a folder of one case with five other PDFs or fewer, counted in every folder inside it however deep, is added at once, as before. `wp lexbunker import <folder> --number=<index number>` does the same from the command line, and `--all` reads every PDF under the folder as one case.
- The foot of the list says "3 papers not here yet" when NYSCEF's Document List names papers the case's folder lacks. Pressing it lists each with its type and the day NYSCEF received it, and says what to do: download them from NYSCEF yourself into the folder, as LexBunker never connects to NYSCEF, and read the folder again, or ask an administrator of the site to, for an account that cannot add a folder. The line is left as it was when the question cannot be answered, and goes, with its list, when every paper is in the folder, which is said aloud; another case never shows it. `wp lexbunker missing` and the new `GET /missing` route say the same.
- A case name that two cases share, or a case number that two cases have, no longer finds the first of them: an agent's tools refuse it and list the cases, each with its id, to say which. A case read from part of a folder keeps its mail export in `Correspondence/<index number>/`, so two cases of one folder do not share a folder of exports.

## 0.6.1

- Removing a case while its folder is being read is refused with "This case is being read right now. Try again when the reading finishes." by "Remove this case…" and by `wp lexbunker forget`, which takes `--force` to remove it anyway, and a reading that carries on after its case is removed writes nothing and answers that the case is gone, where before it could leave papers that belong to no case.
- Removing a case now also clears the list of what an agent has read of it, which kept the case's name, the agent's search words and the pages it read, and the question and `wp lexbunker forget` name everything that goes.
- Deactivating or deleting LexBunker now removes the application password "Connect an agent…" made, for every user that has one, since the limit that keeps it to the agent's tools works only while the plugin is on; the dialog and the readme say so.
- A PDF that came with a message is no longer taken for the court's Document List or docket, so a mailed copy cannot rename, re-date or re-file the case's papers.
- Reading a scanned page with the host's own OCR no longer stops with an error during the screen's import.
- The routes that change a page's words, put them back or fill them in with OCR refuse an application password with a 403, as they refuse a request the screen did not sign; the screen's own saving and OCR are unchanged.

## 0.6.0

- The application password "Connect an agent…" makes now reaches the MCP tools and nothing else. On every other REST route, the plugin's own included, the site refuses it with a 403 and "This password is for your agent's tools only.", and XML-RPC refuses to sign it in. Before, WordPress let it reach everything its user could, which is usually an administrator's whole site. It is known by a mark WordPress keeps on it when it is made. Settings made before this change keep working for MCP: their password has no mark, so it is known by its name and limited the same way. An application password made for anything else is left as it was.
- The accessibility page has a VoiceOver test, step by step with what should be heard, and says that Chrome's accessibility tree was read state by state while no screen reader has been run yet.
- The developer docs have an index, `docs/reference/README.md`, of every function, constant, class and script export by name with its one-line summary and a link to its entry, and `node bin/docs.mjs` now fails when a function declares a return type but its docblock has no `@return` or one that cannot be that type.
- A tenth tool, `lexbunker-trial`, and `wp lexbunker trial <case>` list the Trial set: every order and every order to show cause not marked proposed, every statement of net worth, by filer, with each filer's latest by filing day and the older ones listed as superseded, and the trial's own papers (exhibit and witness lists, stipulated facts, minutes and transcripts), each with its citation, why it is in and where that came from. A paper the court's Document List names that the folder lacks is listed from the list. The answer says how far the list runs and that trial papers may lie past it, and says it is not a finding of what the court received or may consider. A federal case is answered that it has no Trial set yet.
- Beside the open paper's kind, "Add to Trial set" or "Take out of Trial set" puts a paper in the Trial set or takes it out, for the accounts that may set a kind; an application password may not. A person's word outranks the paper's kind: an order taken out stays out, and is listed as taken out by a person, when the folder is read again or the list changes. The paper's line says "In the Trial set, added by you" or "Taken out of the Trial set by you", a paper a person added is marked in its row, and the list's choice of kind offers "Trial set", which a search made meanwhile keeps to as well.
- Each pane of the screen opens with a heading a screen reader lists, under the case's: "Papers", or "Pages found" while searching, the open paper's name, and the words pane's "Words on page 2 of 5", which is now a real heading. The list's is on screen, a quiet line over the list with the kinds beside it; the open paper's is not, since the line under the paper names it.
- "Text and colours…" in the More menu, and the words pane's Text button, change how the whole screen's text is shown, kept in the browser: Dark on cream, Light on dark or Yellow on black for every colour on the screen, each pair 7:1 or more; a larger text size for the words, a message and Help; and shorter lines for those and the found passages. A line's length is counted in characters of running text, so the 72 characters it starts at hold about 72 of prose, where before they held about 96. The PDF keeps the browser viewer's colours.
- Under forced colours, the chosen row's words are drawn in the highlight's text colour, where before they were dark on dark.
- A field's placeholder, such as search's "Search every page of this case", is quiet text at 7:1 in either theme and in a reader's colours, where before it was the browser's own grey.
- The slots beside the mark sweep for two passes when an agent starts reading, under five seconds, and then stay lit and still while it reads on, as they do for someone who asked for less movement. Before, they swept for as long as the agent read.
- "Turn off live updates" in the More menu holds the screen's self-updating lines still: the screen stops asking what the agent has read, the line beside the mark says "What your agent has read" and still opens the list, the line under the list says what is being read without counting, and the list's rows stay as they are until a reading ends. The choice is kept in the browser; "Turn on live updates" brings them back.
- "Connect an agent…" says that making the settings again ends the ones made before. When settings were made here before, the button asks "End the settings you made before?" first, with the keyboard on "Keep them".
- "Remove this case…" in the More menu takes a case off the site after a question that names its papers, the pages corrected and the mail added to it, which go, and the PDFs, their folder and Apple Mail, which stay. Adding the folder again brings the papers back. The route (`DELETE /lexbunker/v1/cases/<id>`) refuses an application password.
- A PDF that changed and was read again, where OCR now reads a page a person corrected differently, no longer loses the correction: the page takes the new reading, the correction is set aside, its row in the list and the reader's line say "correction set aside", and "Put back my earlier correction" in the words pane puts it back over what OCR now reads.
- Errors say what to do. The site not answering, an error page from PHP, a sign-in that has run out and WordPress's own refusals are said in plain words in place of the browser's, such as "Failed to fetch". A case, paper or page that has gone says to reload the page; a moved PDF or folder says to put it back; a folder WordPress may not open, a write that failed and a mailbox path that is wrong each say what to check.

## 0.5.2

- Search, the list of papers and every tool that lists them are faster: a case's papers and their details are fetched by the case, not by naming each of its papers in the query, and each paper's details are read once. In a made-up case of about 600 papers and messages on WordPress Playground, a search takes about 65 to 100 ms in PHP where it took 180 to 220, and finds the same pages, in the same order, with the same passages.
- A PDF Mail has downloaded since its message was added, but that the site cannot write its copy of, is said as "could not be added" by the update that tried it, and is not tried or said again until Mail has something new of that message. Before, every update tried it again and said nothing.
- A message added from an exported mailbox that held an attachment's part named and empty is given the attachment by an Update from a later export that carries it, and counted as completed. Before, only Apple Mail could complete a message. One the export still carries no more of is not read again. Update, and `wp lexbunker mail --update`, now say "Missing attachments were added to 1 message" and "1 completed with missing attachments", where they said the attachments came from Mail.
- The log the login item writes, `site-<port>.log`, is cut to its newest 64 KB once it grows past 256 KB, so it no longer grows without end and a recent failed start stays in it.

## 0.5.1

- Once an agent has read something, the line about it beside the mark is as wide as what it says while nothing is being read, in every window wide enough to show it, so the case's name has the rest of the bar where some of it lay empty. "Your agent last read less than a minute ago" now reads "Your agent last read just now". The line still keeps one width whatever it says, so the bar does not move as its words change.
- A message whose attachments Mail has downloaded since but which could not be given them is said as "could not be added" by the update that tried it, and is not tried or said again until Mail has something new of that message.
- An automatic update that only gave messages the case already held their attachments says so in the status bar, such as "Mail: attachments added to 2 messages", where it said nothing.
- `wp lexbunker mail <case> --unkeep=<address>` stops keeping an address, as "Stop keeping" in the Mail dialog does. The messages already added stay in the case.
- The `wp lexbunker mail --update` example in the command's help shows the count of messages completed with attachments Mail downloaded since, as the command prints it.
- The accessibility check tests the list kept to one kind in the first case that has kinds, where it failed on a site whose first case is federal.

## 0.5.0

- A screen left open now picks up new mail for a case's kept addresses by itself: it asks again when the site says it is time (every ten minutes) and when the page is shown again, and asks nothing while it is hidden. What came is counted on the Mail button ("Mail, 3 new messages"), said once to a screen reader, and each such message is marked "New" in the list until it is opened; "Mark new mail as read" in the menu lets them all go. Messages a person added by hand are not marked, and what is new is kept in the browser, for each user and case.
- A message added while Apple Mail had not yet downloaded its attachments is given them by the next Update, `wp lexbunker mail --update` or automatic update once Mail has them: each PDF as a paper of its own, and a file that is not a PDF by its name, no longer marked as not downloaded. Such a message is read again only when Mail has something new of it, so one whose attachments Mail never downloads is not read on every update. The update says how many messages were completed this way, apart from those added (`completed` in its answer), and does not complete a message that names an address the case never takes mail from.
- A kept address can start from a day. Under "Since" in Kept addresses, when keeping it or on its row, or with `wp lexbunker mail --keep=<address> --since=<day>`, Update, `--update` and the automatic update add only its mail sent on or after that day, and "Mail held N, M more than this case holds" counts only messages from that day on, so older mail left out on purpose is not counted as missing. Messages the case already holds from before the day stay, and are still given attachments Apple Mail has downloaded since. `wp lexbunker mail --kept` lists the kept addresses with their days, and the email-coverage tool says each address's day.
- On a Mac, a site served by PHP's built-in server (`php -S`) and marked local can start again when the Mac starts. "Start when this Mac starts" in the More menu says whether it does (On, Off, or Out of date when PHP, its php.ini or the router has changed since), and choosing it says what will be written to ~/Library/LaunchAgents and what it runs before writing or removing it. The login item runs the same PHP (Homebrew's by its link, such as /opt/homebrew/bin/php, so `brew upgrade` neither breaks it nor makes it out of date), php.ini, address, folder and router as the running server, starts it at login only and never restarts it. It is offered only to an administrator in a browser; the route refuses an application password. `wp lexbunker login-item` says what it runs and `wp lexbunker login-item off` removes it; it is turned on only from the menu, since only the running server knows its address and router.
- The foot of the More menu and of Help says which LexBunker this is, such as "LexBunker 0.5.0", in quiet text that is not a menu item. A copy running from a git checkout adds its short commit, read from the plugin's own `.git` without running git, so someone running it from source can tell which code is live.
- In the words pane, "Text" is a boxed button like the page buttons beside it, and the control it opens takes a row of its own between the head and the words, so the words stay in view while their size and line length are changed. Its two rows of buttons no longer touch, and the box of words is as wide as the pane at every line length, so its scrollbar is at the pane's edge and not part-way across it.
- The case's name in the bar has the room the line about your agent used to hold empty until an agent had read something, so a long name is cut later or not at all.
- In a narrow window the bar is two rows, the case and then search with Mail and the menu beside it, where Mail and the menu had a third row to themselves.
- In the list, "not read" and the other flags stand in one line at the end of the title's column, where each followed its own title. A paper with no day shows a quiet dash in that column, which is not read out.
- In a narrow window a paper's row is two lines, its title across the row and the day and pages under it in small type, where the title had about a third of the row.
- A found passage stands a little under the line that says which paper and page it is from, where the two all but touched.
- The line under the open paper is laid out by the reader's width. In a wide reader it is one row; in a narrower one what is said of the paper has the first row, and the kind, "Set", "Read again" and "Check the words" share the rows under it, each reaching both edges. "Set" is one of the line's buttons, ruled off as the others are, where it was a box of its own. A button of that line with the keyboard shows its whole ring.
- Every dialog ends the same way: a rule, then its buttons, with what the dialog last did beside them. "Add a case" says what it could not do there, where it kept an empty band under the folders.
- A list in a dialog that holds nothing says so in the middle of its box. In "Mail" that line stood left of the middle, in "What your agent has read" at the top of a tall empty box, and the two lists of "Kept addresses" said it two ways; the addresses left out are now in a box as the kept ones are.
- "Connect an agent…" says where the settings go before they are made as well as after, and "Copy" stands in its place beside Close, waiting until there are settings to copy. Close used to stand short of the dialog's edge over an empty band.
- In "Mail", "Tick all messages" is a boxed button with what the dialog last did beside it, over the list; the words to look for are as wide as the day under them; a long case name takes two lines of the heading at most, and is said whole in its tip; and the rule over the last row is darker and thicker while more of the dialog lies under it.
- The heading "Never add mail naming" is now "Addresses to leave out".
- "Kept addresses" is no longer ringed when a click opens it; the keyboard still brings the ring. Help's text, which takes the keyboard as it opens, is ringed inside its own edge as the panes are. In "Add a case", a folder's ring stands as far from the list's right edge as from its left, where it stopped short of the right edge at the room kept for a scrollbar.
- In a dialog, a button that cannot be pressed yet, such as "Copy", "Add messages" or "Tick all messages", is drawn plain with readable words and a dashed edge, where it was faded to half its strength.
- In a narrow window the question "Clear all … lines?" has a line of its own over its buttons, where it was squeezed beside them and cut off.
- The accessibility check counts the words pane as open only once it shows, trying the next paper when a click lands while the list moves; and the screen tests of what the screen asks of the site wait for the browser's reading of scans and for the reader's own ask for a PDF before they count.
- The accessibility check no longer counts the workers that read scanned pages as windows a page opened on its own (WCAG 3.2.5), which failed it while a case was being read.

## 0.4.0

- Every numbered paper of a New York case now says what kind it is, where the court's document type for it is one of a short fixed list: an order, a proposed order, an order to show cause (signed or proposed), a notice of entry, proof of service, a statement of net worth, a trial exhibit list, witness list, stipulated facts or minutes, or a transcript. The kind is read from the type on the court's Document List, or, for a number the list has no entry for, from the name of the court's download; no paper's words are read to decide one, except that a transcript is still also told by its pages. A type that is not on the list leaves a paper with no kind, and a download name cut too short to tell two kinds apart gives none. A federal paper has a kind only if it is a transcript.
- A tool's row for a paper has `paper_kind` and `kind_source` (`list`, `name`, `pages` or `person`) when the paper has a kind. Search and the timeline take a `paper_kind` filter, `wp lexbunker papers` takes `--kind` and prints both columns, and a kind there is none of is refused with the list of those there are. Search's own `kind` still means where to look (papers, mail, attachments).
- On the screen a control over the list keeps it to the papers of one kind, offering only the kinds the case has with how many papers are of each; the open paper stays open. Under the open paper a second control says what the paper is and where that came from, and lets a person choose another kind, or none of them, and press "Set" to keep it; a choice is kept only by that press, and a button beside it goes back to what the court gives. A download name that fills the 19 characters NYSCEF allows gives no kind where a longer type of another kind begins the same way, so a name alone never calls a paper an order or an order to show cause that may be a proposed one. `wp lexbunker kind <paper> [<kind>|none] [--court]` does the same. What a person says is kept, outranks the court's type, and stands when the folder is read again or the Document List changes. An agent cannot set a kind: no tool does, and the route refuses an application password.
- The orders tool and the last order in case-status ask the same table of types, so "an order" is one rule in one place; their answers are as they were.
- A search looks through a copy of each page's words kept for it, in one case of letter and with the words a line's end broke already joined, so the database no longer joins and compares every page as it is asked. The copy is written whenever a page's words are; pages already in the record are given theirs a few at a time on the site's next loads, and are searched as before until then (`wp lexbunker doctor` says how many wait).
- A word broken at a line's end is now found where spaces follow the hyphen, where the next line is indented or quoted more than once, and in a transcript where a line number stands between its halves. The database's shortlist left such pages out.
- A search of a large case is quicker, and finds the same pages. Only a page with a line that ends in a hyphen is joined before it is looked in, where every page was; and the pages found are read a batch after the last, where each batch went over the earlier ones again.
- Where a case stands (case-status) and the answer for a paper the folder lacks no longer ask the database once for each mail message: a case's messages are read together, in a query or two however many there are.
- Every control a pointer presses is now 44 by 44 pixels or more. The line in the bar that says what an agent last read, "Remove from this case" and the name of a PDF under an open message, "Done" in the words pane and the To and Cc tick boxes of the Mail dialog were smaller. A new test, `tests/screen/targets.spec.mjs`, measures every control in each state of the screen at 1288 and 390 wide.
- The kept addresses are all in the Mail dialog to be read, where two of them showed in a box of their own, and the row that closes the dialog stays on screen in a window of any height.
- In a narrow window a paper or a message pressed in the list is brought into the window; it used to open below the fold.
- A status line keeps its words off its edges when they take two lines, and in a narrow window its buttons go under the words.
- In a narrow Mail dialog each field has the whole width under its label. What else the address field takes is said under it, and "Tick all" no longer touches the list.
- Every message's subject begins at one place down the list.
- "Clear the list" is a boxed button, as Close beside it is.

## 0.3.0

- A ninth tool, orders, and `wp lexbunker orders` list the court's orders oldest first, each with the notices of entry tied to it. A notice is tied only when the court's Document List puts it under a motion number with exactly one order filed on or before it; every other notice is listed untied, with its motion. Under each notice are the affidavits and affirmations of service the list puts under the same motion on or after the notice's day, without saying what each served. No paper's words are read, and no deadline is given. The answer says what an order with no notice rests on: how far the court's list runs, or, without it, how many numbers the folder lacks. A federal case lists its orders alone.

## 0.2.5

- Asking for a paper number the folder lacks no longer says the case has nothing on file when a PDF attached to one of its messages carries the court's file name for that number and this case's number. The answer names the message, says the PDF is a copy that came with it and not the court's download, gives the `file` to read it by, and still says the paper itself must be downloaded and added. `missing_on_file` in case-status counts these numbers too.

## 0.2.4

- A message whose adding ended early, while a PDF that came with it was read or before its words were written, was held with neither and never added again. It is now held only once its words are written: until then a search offers it, an update takes it for new, and adding it again finishes it on the paper it has, with no second paper for a PDF already read. A message begun less than five minutes ago is left to the request that began it. Messages left this way by earlier versions are mended the same way.
- A paper read again had its pages deleted and then written one at a time, so a request that ended in between lost a correction on a page not yet written. Each page is now written over the one it replaces.
- A PDF that ends the request reading it, by outlasting what the host allows, was offered first on every request, and its folder was never finished. After ending two requests it is recorded as not opened, the rest of the folder is read, and it is tried again when the folder is next listed.
- The Mail dialog does one piece of work at a time: ticking a message while others are added no longer offers to add again, and Find, Add and Update wait for one another. Work keeps the case it was begun for, and a dialog closed meanwhile is left as it is when the answer comes.
- A second press of Next in the words pane no longer skips a page. A folder being added is the only one opened or added. A password made for a "Connect an agent" dialog since closed is not shown in it. A failed ask for the pages to read is said, where it was taken for none to read. A paper opened while a message is removed stays open.
- An attached PDF the site could not write its copy of is recorded as that (`failed`), where it was recorded as a file that is not a PDF; it is still kept when the message is added again.
- `node bin/scorecard.mjs --only=host,release,wordpress,screen` runs one or more parts of the scorecard.

## 0.2.3

- The plugin's page, its author's page, the homepage an update's details give and the address security reports go to are at lexbunker.org.
- The Kept addresses check fails when the automatic update added nothing, where it had taken an empty status bar for success.

## 0.2.2

- A case opened and then chosen at once had its automatic update run twice, and held each new message twice. Each turn now goes to one asker, and the explorer starts no second update for a case whose update is running.
- Stop keeping an address asks first, and says the messages already added stay in the case.
- The accessibility check keeps an address of its own, so it no longer fails beside the reflow check.

## 0.2.1

- A case can refuse mail that names chosen addresses or whole domains in its From, To, Cc or Bcc, whichever way the mail comes in: the Mail dialog, `wp lexbunker mail --add` and `--update`, the automatic update and an exported mailbox. Set it in Kept addresses or with `wp lexbunker mail --never`, `--allow` and `--never-list`; `--except` leaves such messages out of one list or add. Messages already in the case stay until removed, and the refused are counted.
- `wp lexbunker mail --by-address` says who at a domain the mail names: for each address, how many messages, how many the case holds, how many Mail has not downloaded, and the first and last day.
- A message Mail's index gives no Message-ID is known to be in the case once added, in the list, the Mail dialog and Update, which no longer offers it again.
- CI and the release workflow fail when the docs no longer match the code.

## 0.2.0

- Attachments that came with mail are kept with their message, including a PDF Mail left beside a message it had not fully downloaded.
- Kept addresses is a view of its own in the Mail dialog: each address says how many of its messages the case holds, has its own From, To and Cc boxes, Update and Stop keeping, and an address Mail found nothing for says to check its spelling.
- An address kept or let go while an update runs stays as it was left, and Update waits for the automatic update instead of adding the same messages beside it.
- `wp lexbunker mail --update` brings a case's mail up to date from its kept addresses.
- One button in the Mail dialog ticks every message listed that can be added, and removing a message asks first and says what goes and what stays.
- Search says how many pages and papers hold the words, pages through them, lists the papers, and can be kept to a kind of paper, a span of days or one paper. A word outside quotes is also found in its other regular forms.
- The emails tool finds mail by a person's name and by the words of its subject.
- Papers read by an older version, the PDFs that came with mail too, are read again. A text layer that is not valid UTF-8 is kept as valid text, and putting back what OCR read asks first.
- Help in the More menu explains the screen and its words.
- Accessibility: the chosen row carries a bar as well as a colour, progress and changes are said aloud, and the accessibility check tests thirteen more WCAG criteria.

## 0.1.1

- Search finds words in double quotes as an exact phrase, ranks pages by how close the words are, and shows each passage around its match.
- A transcript whose text layer is doubled is read once, so it is known as a transcript, dated, and cited by page and line. A transcript whose cover writes no day is dated by its file name, and the timeline says so.
- A document number missing from the folder answers with what the case knows of it, from the court's list and from mail that names it. An attachment that was listed and not kept says why.
- The screen is finished for large cases: lighter rules between rows, a clearer list of what an agent has read, a wider Mail dialog, and a bar that holds one row.
- The Mail dialog and the readme say that only a hosted agent's reading goes to the company that runs it.
- The tools are reached through the MCP server alone, where each answer is listed.

## 0.1.0

First public version.

- A file explorer for a case's papers in the court's order, with one search across every page, scanned pages included.
- Eight MCP tools an agent reads a case with (three of them for mail), and a line on screen of what it read.
- Mail chosen from Apple Mail or an exported mailbox, added to the case.
- OCR for scanned pages, in the browser or with `tesseract` on the server.
- Updates from GitHub releases on the Plugins screen, which can be turned off.
