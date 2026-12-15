_Generated from the code by `node bin/docs.mjs`. To change this page, change the comment in the code and run it again._

# MCP tools

The papers of a court case kept on this site, and the mail a person chose to add to it: where the case stands, full-text search by page, any page word for word, the filings, hearings and mail in order, and citations. It reads and never writes, and it does not reach the mailbox: only messages already added to a case.

|  |  |
| --- | --- |
| Server | LexBunker 0.1.1 |
| Endpoint | `https://example.test/wp-json/lexbunker/mcp` |
| Permission | `lexbunker_can_read()`. Who may read a case: someone signed in who can edit posts, or the command line. |

## lexbunker-case-status

Where a case stands: how many papers are on file, the first and last filing, the last order, document numbers missing from the folder (`missing_on_file` says how many of them the case still knows something of, from the court's Document List or a message in its mail: ask the document or cite tool for those), pages nothing could read, and how many mail messages have been added to the case. Start here. On a site that holds several cases, leave `case` out and the answer is the cases themselves, each with its name and how many papers it has.

Known to WordPress as the ability `lexbunker/case-status` ("Case status").

### Takes

| Input | Type | Required | Default | What it is |
| --- | --- | --- | --- | --- |
| `case` | string |  |  | Which case: its name, case number or slug. Leave out when the site holds one case, or to be told which cases it holds. |

### Answers with

The answer holds `case` and `case_number`; `papers`, how many carry a
document number, and `other_files`, how many do not, a PDF that came with
a mail message among them; `messages`, how many mail messages a person
has added to the case, which none of the other figures count; `pages` in all;
`first_filed` and `last_filed`, as yyyy-mm-dd; `last_order`, the court's
latest decision, order or judgment, as lexbunker_tool_row() gives a paper,
or null; `missing_numbers`,
the document numbers below the highest that the folder does not hold, an
entry whose attachment alone is there among them;
`unread`, the citation or file name of each paper with a page nothing has
read or whose file could not be opened as it now is; and
`files_not_found`, how many papers' PDFs are no longer where
they were. A paper whose file has left the folder is counted there and
nowhere else in the answer.

With no case named on a site that does not hold exactly one, there is no
case to report on and nothing wrong in the asking, so the answer holds
only `cases`: every case on the site, each with its `name` and how many
`papers` its folder holds, and none when nothing has been added yet.

Answered by `lexbunker_tool_case_status()`.

### Annotations

| Annotation | Value |
| --- | --- |
| `readOnlyHint` | `true` |
| `idempotentHint` | `true` |

## lexbunker-search

Papers whose title uses the words, then every page that uses all of them, best first, each with its citation, page number and the passage as written around the match. Words in double quotes are an exact phrase, matched across line breaks and hyphenated line ends; without quotes, a page holding the words as one phrase ranks first, then one holding them close together, then one holding them anywhere. Mail added to the case is searched too: a message is found by its subject, by who it is from and to, and by its words, and comes with `file`, the name to open it by.

Known to WordPress as the ability `lexbunker/search` ("Search").

### Takes

| Input | Type | Required | Default | What it is |
| --- | --- | --- | --- | --- |
| `query` | string | yes |  | Words to find. A page must contain all of them. Put words in double quotes to find them only as that exact phrase. |
| `case` | string |  |  | Which case: its name, case number or slug. Leave out when the site holds one case. |

### Answers with

The answer holds `titles`, the papers whose title holds the words, each as
lexbunker_tool_row() gives it; `passages`, the pages that hold them, at
most LEXBUNKER_SEARCH_LIMIT, each with its `cite` pinned to the page, the
paper's `title`, `filed` and `motion`, the `page`, the `passage` as
written around the place the page holds them best, `marks`, the words found
there as the passage has them, and `paper`, the paper's id; and `more`,
true when more pages hold them than were returned. A passage on a page of
a transcript that reads by line also has `transcript`
(lexbunker_tool_lines()), citing the first line of what was found.
A passage of a mail message is cited as the message is, with `file`, the
name the document tool opens it by; one of a PDF that came with a message
has `attached_to`, how that message is cited (lexbunker_tool_mail()).

Answered by `lexbunker_tool_search()`.

### Annotations

| Annotation | Value |
| --- | --- |
| `readOnlyHint` | `true` |
| `idempotentHint` | `true` |

## lexbunker-document

One page of one paper, word for word, with how many pages the paper has. read_by says whose words are quoted: text is the court's own, ocr is OCR's reading of a scan, edited is a person's correction of that reading, none means the page was not read. The transcript of a hearing is found by its day with the timeline tool; on a page of one that reads by line, `transcript` gives the page's own number and how to cite it by page and line. For a number the folder does not hold, the answer is an error that says what the case still knows of it (the court's Document List, or a message in the mail that names it, each with its source) and that the paper must be downloaded from the court and added to the folder.

Known to WordPress as the ability `lexbunker/document` ("Document").

### Takes

| Input | Type | Required | Default | What it is |
| --- | --- | --- | --- | --- |
| `number` | integer or string |  |  | The document number the court gave the paper: 5, or "5-1" for the first attachment to entry 5 of a federal docket. Left out for a paper that has none. |
| `file` | string |  |  | For a paper with no document number (a transcript, a letter, an email saved as a PDF): its file's name, which is its `cite` on the timeline and what search gives in `cite` before " at ". For a mail message added to the case: the `file` its row gives on the timeline and in search. |
| `page` | integer |  | `1` | Page to read. The first when left out. |
| `case` | string |  |  | Which case: its name, case number or slug. Leave out when the site holds one case. |

### Answers with

The answer holds `cite`, pinned to the page; the paper's `title` and `filed`
date; `page`, the page read, and `pages`, how many the paper has;
`read_by`, whose words they are (`text`, `ocr`, `edited` or `none`); and
`text`, the page's words, empty for a page nothing has read. On a page of
a transcript that reads by line, `transcript` is added
(lexbunker_tool_lines()), citing the whole page by its own number. A mail
message is one page: the headers a reader sees, then its words; `filed`
is the day it was sent.

Answered by `lexbunker_tool_document()`.

### Annotations

| Annotation | Value |
| --- | --- |
| `readOnlyHint` | `true` |
| `idempotentHint` | `true` |

## lexbunker-timeline

What was filed, heard and written between two days, oldest first. Each row is a `filing`, a numbered paper on the day it was filed; a `hearing`, a transcript on the day its cover says the hearing was held, or where its cover writes no day, the day its file is named for, with `dated` saying which (`cover` or `name`); or `mail`, a message a person added to the case, on the day it was sent, cited by who it is from and to, and read with the document tool by its `file`. A hearing is listed once; `also` names the other papers that hold a transcript of it. To find the transcript of a hearing, ask for its day and read the paper its row cites with the document tool. Leave both days out for the whole case.

Known to WordPress as the ability `lexbunker/timeline` ("Timeline").

### Takes

| Input | Type | Required | Default | What it is |
| --- | --- | --- | --- | --- |
| `from` | string |  |  | First day, yyyy-mm-dd. |
| `to` | string |  |  | Last day, yyyy-mm-dd. |
| `case` | string |  |  | Which case: its name, case number or slug. Leave out when the site holds one case. |

### Answers with

The answer holds `rows`, at most LEXBUNKER_TIMELINE_LIMIT, each a paper as
lexbunker_tool_row() gives it with two things before: `date`, the day the
row is listed on, and `event`, which is `filing`, `hearing` or `mail`; a hearing
has `dated`, `cover` or `name` for where its day was read (a cover that
writes no day leaves the day its file is named for, lexbunker_keep_transcript()),
and one found in more than one paper `also`, how each of the others is cited;
and `more`, true when the span holds more than were returned.

Answered by `lexbunker_tool_timeline()`.

### Annotations

| Annotation | Value |
| --- | --- |
| `readOnlyHint` | `true` |
| `idempotentHint` | `true` |

## lexbunker-cite

The citation for papers, written the way the court writes it; a mail message, named by its `file`, is cited by who it is from and to, its day and its subject. A passage of a transcript is cited by page and line: give the PDF `page` and the `line` (and `last_line`), and `transcript` is "Tr. 12:7-15", to the number the reporter printed on the page. For a number the folder does not hold, the entry has an empty `cite` and an `error` (and `not_in_folder`) saying what the case still knows of it, from the court's Document List or a message in the mail, each marked with its source.

Known to WordPress as the ability `lexbunker/cite` ("Cite").

### Takes

| Input | Type | Required | Default | What it is |
| --- | --- | --- | --- | --- |
| `numbers` | array of integer or string |  |  | Document numbers to cite: 5, or "5-1" for an attachment to entry 5 of a federal docket. |
| `file` | string |  |  | For a paper with no document number: its file's name, in place of `numbers`. |
| `page` | integer |  |  | A page to pin the citation to, counted from the first page of the PDF. |
| `line` | integer |  |  | On a transcript, the first numbered line of the passage on that page. |
| `last_line` | integer |  |  | On a transcript, the last numbered line of the passage. The same as `line` when left out. |
| `case` | string |  |  | Which case: its name, case number or slug. Leave out when the site holds one case. |

### Answers with

The answer holds `cites`, one for each number in the order asked and then
one for the file named: its `cite`, pinned to the page when one was given,
with the paper's `title` and `filed` date; or, for a paper the folder does
not hold, an empty `cite` and an `error` that says so. A paper with no
number is cited by its file's name, as search and the timeline cite it,
and a mail message, named by its `file`, by who it is from and to, its
day and its subject.
On a page of a transcript that reads by line, `transcript` is added
(lexbunker_tool_lines()), citing the lines asked for or the whole page.

Answered by `lexbunker_tool_cite()`.

### Annotations

| Annotation | Value |
| --- | --- |
| `readOnlyHint` | `true` |
| `idempotentHint` | `true` |

## lexbunker-emails

The mail messages a person added to the case, oldest first, found by who is on them, the days, whether they have a file attached, and the words in them. Each row has who it is from, to, cc and bcc (every person, a name and an address), its thread_id, whether its parent is missing from the case, whether it was answered (reply_status: replied, no_reply_on_file or unknown, with the reason), and its attachments (name, file, pages, text_readable; `stored` is false for one that is only listed, and `not_stored` says why: not a PDF, or not downloaded in Mail). The answer starts with `total`. With `text`, a message is found by its subject, its body and the words of its attachments, and each row says where (`matched_in`); `unread_attachments` counts the attachments among the messages searched that have no words in the record, which were not searched, so a phrase missing from them is not known to be missing. This is only mail added to the case: to know whether the case holds all of an address's mail, use the email-coverage tool.

Known to WordPress as the ability `lexbunker/emails` ("Mail messages").

### Takes

| Input | Type | Required | Default | What it is |
| --- | --- | --- | --- | --- |
| `address` | string |  |  | An email address, or `*@domain` for everyone at a domain. Several may be given with commas between them. |
| `role` | string |  |  | Where the address is on the message: from, to, cc, or any (the default, which includes bcc). |
| `since` | string |  |  | First day sent, yyyy-mm-dd. |
| `until` | string |  |  | Last day sent, yyyy-mm-dd. |
| `kind` | string |  |  | mail for every message (the default), or attachments for the messages that have a file attached. |
| `exclude_automated` | boolean |  |  | Leave out what a machine sent: auto-replies, bulk and list mail, delivery failures and replies to calendar invitations. |
| `text` | string |  |  | A phrase to find in the subject, the body or the words of the attachments, in any case of letter. |
| `limit` | integer |  |  | How many rows to answer with, at most 100. 25 when left out. |
| `offset` | integer |  |  | How many matching messages to skip, for the next page. |
| `case` | string |  |  | Which case: its name, case number or slug. Leave out when the site holds one case. |

### Answers with

The mail of a case, filtered: `total` messages pass; `offset` and `limit`
say which are in `rows`; with `text`, `unread_attachments` counts the
attachments of the messages that passed the other filters that have no
words in the record, which the phrase was not looked for in.

Answered by `lexbunker_tool_emails()`.

### Annotations

| Annotation | Value |
| --- | --- |
| `readOnlyHint` | `true` |
| `idempotentHint` | `true` |

## lexbunker-email-thread

Every message of one conversation in the case, oldest first, in full: who is on each, what was attached, whether it was answered; an attachment that is listed but not kept has `stored` false and `not_stored` says why. `missing_parent` is true when the conversation has a message that answers one the case does not hold, so the case may lack earlier mail. Name the conversation by its `thread_id`, or by the `file` of any message in it.

Known to WordPress as the ability `lexbunker/email-thread` ("Mail thread").

### Takes

| Input | Type | Required | Default | What it is |
| --- | --- | --- | --- | --- |
| `thread_id` | string |  |  | The thread_id a row of the emails tool gives. |
| `file` | string |  |  | The file of a message, in place of the thread_id. |
| `case` | string |  |  | Which case: its name, case number or slug. Leave out when the site holds one case. |

### Answers with

One conversation of a case, oldest first.

Answered by `lexbunker_tool_email_thread()`.

### Annotations

| Annotation | Value |
| --- | --- |
| `readOnlyHint` | `true` |
| `idempotentHint` | `true` |

## lexbunker-email-coverage

For each address the person has searched Mail for: how many messages Mail held (mailbox_matches, null when never counted: unknown is not zero), how many the case holds (messages_added), the gap between them, the day of the last message in the case, `attachments_not_stored` (attachments of those messages that are only listed, so their contents are not in the case), and when the person last looked through what Mail found (reviewed_at). Say there is nothing after a date only for an address with complete: true; any other row means the case may be missing mail. This tool does not read Mail; it reads what the person's own searches wrote down.

Known to WordPress as the ability `lexbunker/email-coverage` ("Mail coverage").

### Takes

| Input | Type | Required | Default | What it is |
| --- | --- | --- | --- | --- |
| `address` | string |  |  | One address or `*@domain`. Leave out for every address the person has searched for. |
| `case` | string |  |  | Which case: its name, case number or slug. Leave out when the site holds one case. |

### Answers with

How much of Mail the case holds, for each address the Mail screen has
counted or the person has added messages by.

Answered by `lexbunker_tool_email_coverage()`.

### Annotations

| Annotation | Value |
| --- | --- |
| `readOnlyHint` | `true` |
| `idempotentHint` | `true` |

