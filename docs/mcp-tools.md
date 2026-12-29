_Generated from the code by `node bin/docs.mjs`. To change this page, change the comment in the code and run it again._

# MCP tools

The papers of a court case kept on this site, and the mail a person chose to add to it: where the case stands, full-text search by page, any page word for word, the filings, hearings and mail in order, the court's orders with the notices of entry its list ties to them, the Trial set, and citations. It reads and never writes, and it does not reach the mailbox: only messages already added to a case.

|  |  |
| --- | --- |
| Server | LexBunker 0.6.1 |
| Endpoint | `https://example.test/wp-json/lexbunker/mcp` |
| Permission | `lexbunker_can_read()`. Who may read a case: someone signed in who can edit posts, or the command line. |
| The agent's password | `lexbunker_is_agent_password()`. Whether an application password is the one "Connect an agent…" makes: it carries the plugin's mark, or goes by one of the names the dialog gives, as one made before the mark does. Refuses the agent's password as it signs in, unless the request is a REST request for the MCP server. Refuses a REST request signed in with the agent's password before any route but the MCP server's answers it. |

## lexbunker-case-status

Where a case stands: how many papers are on file, the first and last filing, the last order, document numbers missing from the folder (`missing_on_file` says how many of them the case still knows something of, from the court's Document List, a message in its mail, or a PDF attached to one: ask the document or cite tool for those), pages nothing could read, and how many mail messages have been added to the case. Start here. On a site that holds several cases, leave `case` out and the answer is the cases themselves, each with its name and how many papers it has.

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

Every page that holds the words, best first, each with its citation, page number and the passage as written around the match. Use it to find a phrase or a subject; for everything from or to a person, use the emails tool with `name` or `address`. Read the counts first: `total` pages in `total_papers` papers, and `papers`, the papers that hold the words, each with how many of its pages do (`matches`). `passages` is `limit` of the pages from `offset`; while `more` is true, ask again with a higher `offset`. One long paper has only a few passages before every other paper has had its own, so to read every page of one paper that holds the words, give its `number` or `file`. `titles` lists the papers whose title uses the words. Mail added to the case is searched too, by its subject, who it is from and to, and its words; a message comes with `file`, the name to open it by.

Known to WordPress as the ability `lexbunker/search` ("Search").

### Takes

| Input | Type | Required | Default | What it is |
| --- | --- | --- | --- | --- |
| `query` | string | yes |  | Words to find. A page must contain all of them. Words in double quotes are found only as that exact phrase, across line breaks and hyphenated line ends. Without quotes, a page holding the words as one phrase ranks first, then one holding them close together, then one holding them anywhere; and a word typed in small letters is also found in its other regular forms ("adjourned" finds adjourn, adjourns, adjourning and adjournment), after every page that has it as typed. `total_as_typed` counts the pages that have the words as typed, and `marks` shows them as the page has them. A word in double quotes, or typed with a capital, is found only as written. |
| `limit` | integer |  |  | How many passages to answer with, at most 100. 20 when left out. |
| `offset` | integer |  |  | How many passages to skip, for the next part of the result. |
| `per_paper` | integer |  |  | How many passages one paper may have before the rest of its passages wait behind every other paper's. 3 when left out; 0 for every passage in order of how well it holds the words, however many are of one paper. |
| `kind` | string |  |  | Where to look: `papers` (the PDFs of the case's folder), `mail` (the messages added to the case) or `attachments` (the PDFs that came with those messages). Several may be given with commas between them. All three when left out. `by_kind` in the answer gives the counts for each. |
| `paper_kind` | string |  |  | Only papers of this kind: one or more of `order`, `proposed-order`, `order-to-show-cause`, `proposed-order-to-show-cause`, `notice-of-entry`, `service`, `net-worth`, `trial-exhibit-list`, `trial-witness-list`, `trial-stipulated-facts`, `trial-minutes`, `transcript`, with commas between them. A kind is read from the document type the court's Document List gives the paper, or, for a number the list has no entry for, from the name of the court's download; a `transcript` is also told by its pages; and a person at the screen can say what a paper is, which outranks the rest. No paper's words are read to decide one except a transcript's. A paper whose type is none of these has no kind, which is not a mistake, and is left out, as is every mail message. In a federal case only a transcript, or a paper a person set, has a kind. A paper that has a kind says so in `paper_kind`, with `kind_source`: `person`, `list`, `name` or `pages`. |
| `from` | string |  |  | First day, yyyy-mm-dd: the day a paper was filed or a message was sent. With `from` or `to`, a paper that has no day is left out, and `undated` says how many were. |
| `to` | string |  |  | Last day, yyyy-mm-dd. |
| `number` | integer or string |  |  | To search inside one paper: the document number the court gave it, as the document tool takes it. |
| `file` | string |  |  | To search inside one paper that has no document number, or one mail message: its `file`, as the document tool takes it. |
| `papers_limit` | integer |  |  | How many rows of `papers` to answer with, at most 100. 20 when left out. |
| `papers_offset` | integer |  |  | How many rows of `papers` to skip, when `total_papers` is more than were listed. |
| `case` | string |  |  | Which case: its name, case number or slug. Leave out when the site holds one case. |

### Answers with

The search looks in every paper of the case, or only in those its filters
leave (lexbunker_search_scope()): `kind`, `paper_kind`, `from` and `to`, and `number` or
`file` for one paper.

The answer holds `titles`, the papers looked in whose title holds the
words, each as lexbunker_tool_row() gives it; `total`, how many pages hold
them, and `total_papers`, how many papers those pages are in;
`total_as_typed`, when a word of the query has other forms that were
looked for too (lexbunker_search_forms()), how many of the pages hold the
words as typed; `by_kind`,
the same two counts for each kind looked in; `papers`, the papers that
hold them, the paper with the best page first, `papers_limit` of them from
`papers_offset`, each as lexbunker_tool_row() gives it with its `kind`,
`matches`, how many of its pages hold the words, and `best_page`;
`passages`, `limit` of the pages from `offset`, each with its `cite`
pinned to the page, the paper's `title`, `filed`, `motion` and `kind`,
the `page`, the `passage` as written around the place the page holds them
best, `marks`, the words found there as the passage has them, and `paper`,
the paper's id; and `more`, true when more pages hold them than the answer
has reached. `undated` is there when days were asked for: how many papers
of the kinds looked in have no day and so were left out.

No paper has more than `per_paper` passages before every other paper has
had its own (lexbunker_search_pages()); one paper named is searched with
no such number, so its pages come in order of how well they hold the
words.

A passage on a page of a transcript that reads by line also has
`transcript` (lexbunker_tool_lines()), citing the first line of what was
found. A passage of a mail message is cited as the message is, with
`file`, the name the document tool opens it by; one of a PDF that came
with a message has `attached_to`, how that message is cited
(lexbunker_tool_mail()).

Answered by `lexbunker_tool_search()`.

### Annotations

| Annotation | Value |
| --- | --- |
| `readOnlyHint` | `true` |
| `idempotentHint` | `true` |

## lexbunker-document

One page of one paper, word for word, with how many pages the paper has. read_by says whose words are quoted: text is the court's own, ocr is OCR's reading of a scan, edited is a person's correction of that reading, none means the page was not read. The transcript of a hearing is found by its day with the timeline tool; on a page of one that reads by line, `transcript` gives the page's own number and how to cite it by page and line. For a number the folder does not hold, the answer is an error that says what the case still knows of it (the court's Document List, a message in the mail that names it, or a PDF attached to one, each with its source) and that the paper must be downloaded from the court and added to the folder.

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
| `paper_kind` | string |  |  | Only papers of this kind: one or more of `order`, `proposed-order`, `order-to-show-cause`, `proposed-order-to-show-cause`, `notice-of-entry`, `service`, `net-worth`, `trial-exhibit-list`, `trial-witness-list`, `trial-stipulated-facts`, `trial-minutes`, `transcript`, with commas between them. A kind is read from the document type the court's Document List gives the paper, or, for a number the list has no entry for, from the name of the court's download; a `transcript` is also told by its pages; and a person at the screen can say what a paper is, which outranks the rest. No paper's words are read to decide one except a transcript's. A paper whose type is none of these has no kind, which is not a mistake, and is left out, as is every mail message. In a federal case only a transcript, or a paper a person set, has a kind. A paper that has a kind says so in `paper_kind`, with `kind_source`: `person`, `list`, `name` or `pages`. With it the timeline holds no mail, and a hearing only from a paper of the kind. |
| `case` | string |  |  | Which case: its name, case number or slug. Leave out when the site holds one case. |

### Answers with

The answer holds `rows`, at most LEXBUNKER_TIMELINE_LIMIT, each a paper as
lexbunker_tool_row() gives it with two things before: `date`, the day the
row is listed on, and `event`, which is `filing`, `hearing` or `mail`; a hearing
has `dated`, `cover` or `name` for where its day was read (a cover that
writes no day leaves the day its file is named for, lexbunker_keep_transcript()),
and one found in more than one paper `also`, how each of the others is cited;
and `more`, true when the span holds more than were returned.

With `paper_kind` the rows are only of papers of those kinds
(includes/kind.php), so there is no mail among them.

Answered by `lexbunker_tool_timeline()`.

### Annotations

| Annotation | Value |
| --- | --- |
| `readOnlyHint` | `true` |
| `idempotentHint` | `true` |

## lexbunker-cite

The citation for papers, written the way the court writes it; a mail message, named by its `file`, is cited by who it is from and to, its day and its subject. A passage of a transcript is cited by page and line: give the PDF `page` and the `line` (and `last_line`), and `transcript` is "Tr. 12:7-15", to the number the reporter printed on the page. For a number the folder does not hold, the entry has an empty `cite` and an `error` (and `not_in_folder`) saying what the case still knows of it, from the court's Document List, a message in the mail, or a PDF attached to one (a copy to read by its file name, never the paper itself), each marked with its source.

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

## lexbunker-orders

Each decision, order and judgment of the court, oldest first, with the notices of entry tied to it and, for each notice, the affidavits and affirmations of service the court's Document List puts under the same motion number and received on or after the notice. A notice is tied to an order (`tied_by`: `motion`) only when the court's Document List puts the notice under a motion number and exactly one order under that motion was filed on or before the notice; every other notice of entry is in `untied`. The tool does not know what a paper of service served: `service_after` is only what the list puts under the motion after the notice. No paper's words are read: what a paper is comes from the type the court's list gives it, or, for a paper the list does not name, from the name of the court's download. A paper the list names that the folder lacks is listed from the list and marked not in the folder. `looked_in` says what an order with no notice rests on: the court's list and how far it runs, or only the folder and how many numbers it lacks. It gives the days filed and nothing else: no deadline, and no judgment of whether a notice or its service was proper. For a federal case it lists the orders alone, since notices of entry are not read from a federal docket.

Known to WordPress as the ability `lexbunker/orders` ("Orders").

### Takes

| Input | Type | Required | Default | What it is |
| --- | --- | --- | --- | --- |
| `case` | string |  |  | Which case: its name, case number or slug. Leave out when the site holds one case. |

### Answers with

The answer holds `orders`, at most LEXBUNKER_ORDERS_LIMIT, oldest first
(an order with no day last), each with `order`, the paper, and `notices`,
the notices of entry tied to it, each a paper with `tied_by` (`motion`)
and `service_after`, the affidavits and affirmations of service the
court's list puts under the notice's motion number and received on or
after its day, which says nothing of what each one served; `untied`, the
notices of entry that could not be tied to exactly one order, each with
its `motion` when it has one and its `service_after`; `looked_in`, what an
order with no notice rests on: `source` `list` with `runs_to`, the highest
number on the court's list, and `received`, the latest day it gives, or
`folder` with `missing`, how many document numbers below the folder's
highest it lacks, and `highest`, each with `say`, a sentence saying the
same; and `more`, true when there were more orders, untied notices, notices
of one order or papers of service after one notice than were returned,
each list being cut at the same limit. A paper in the folder is as lexbunker_tool_row() gives it,
with `filer` and `in_folder` true; one the list names that the folder
lacks has an empty `cite`, `received` in place of `filed`, `in_folder`
false, `source`, and `say`. In a federal case `notices` and `untied` are
null and `looked_in` has `source` `federal`.

Answered by `lexbunker_tool_orders()`.

### Annotations

| Annotation | Value |
| --- | --- |
| `readOnlyHint` | `true` |
| `idempotentHint` | `true` |

## lexbunker-trial

The papers of a case that a trial commonly rests on, each with its citation, `why` it is in, and `from`, where that came from. `orders`: every decision, order and judgment, and every order to show cause the court's type does not mark proposed, oldest first. `net_worth`: every statement of net worth, by party, each with its `status`: `latest`, the party's newest by filing day; `superseded`, with `superseded_by`; `same_day`, when the party filed more than one on its latest day and which came later is not known; `not_compared`, when who filed it or its day is not known; or `returned`, when the court's Document List marks it returned for correction, which supersedes nothing. `party` is who the paper is for and `party_from` says how that is known: `counsel` (the list's filer is written as counsel for a side), `pro-se` (the filer appears for themselves), `note` (the list's note names one side) or `filer`, when nothing better is known and the paper is grouped by whoever filed it, often counsel and not the party. `filer` is whoever filed it, as the court's list names them. `trial_papers`: trial exhibit lists, witness lists, stipulated facts, minutes and transcripts, by their kind, which says nothing of which hearing they are of. `exhibit_lists`: each trial exhibit list in the set, with its `party` and `status` (`latest`, `superseded` by that party's newer one, `same_day` or `not_compared`), and its `exhibits`, each line that begins as an exhibit does, with `label`, `description` as read, `page`, `cite` to that page, and `tie`: `person` (a person said which paper, which outranks the rest), `named` (the line names a document number), `suggested` (one order was filed on the day it gives, not a tie until a person confirms it) or `none`, with `tied_to`; `unread` counts lines that mention an exhibit and were not read, with their pages. A listed exhibit is not a received one, and many exhibits are never filed. `added`: papers a person put in at the screen. `taken_out`: papers a person took out at the screen, which stay out whatever their kind. What a paper is comes from the court's Document List, the name of the court's download, a transcript's pages, or a person (`from`: `list`, `name`, `pages` or `person`); no paper's words are read except an exhibit list's lines. A paper the list names that the folder lacks is listed from the list, with `in_folder` false and `received`, the day the court's system took it, in place of `filed`. `looked_in` says how far the court's Document List runs and what may lie past it: read it before taking the set as whole. The set is not a finding of what the court received, admitted or may consider, and an exhibit on a list is not a received one. A federal case has no Trial set yet, and is answered with `federal` true.

Known to WordPress as the ability `lexbunker/trial` ("Trial set").

### Takes

| Input | Type | Required | Default | What it is |
| --- | --- | --- | --- | --- |
| `case` | string |  |  | Which case: its name, case number or slug. Leave out when the site holds one case. |

### Answers with

The answer holds `orders`, `net_worth`, `trial_papers`, `added` and
`taken_out` (and `exhibit_lists`, as lexbunker_exhibit_lists() gives them), each at most LEXBUNKER_TRIAL_LIMIT papers, each paper as
lexbunker_order_row() gives it with `why`, a sentence, and `from`, the
source of its kind (`list`, `name`, `pages`, `person`) or `person` for a
paper a person added or took out; a statement of net worth also has its
`status`, and `superseded_by` when it is superseded. `looked_in` has
`source` (`list`, `folder` or `none`), with `runs_to`, `latest` and
`past` for a list, and `say`. `say` is what the set is and is not, and
`more` is true when a part had more papers than it lists. A federal case
is answered with `federal` true, `say`, and the parts null.

Answered by `lexbunker_tool_trial()`.

### Annotations

| Annotation | Value |
| --- | --- |
| `readOnlyHint` | `true` |
| `idempotentHint` | `true` |

## lexbunker-emails

The mail messages a person added to the case, oldest first, found by who is on them (`address`, or `name` when only the name is known, each with `role`), the days, the words of the subject, whether they have a file attached, and the words in them. This is the tool for everything from or to a person; to find where a phrase is used, in mail and court papers alike, use the search tool. The answer starts with `total`, and `limit` and `offset` reach the rest. Each row has who it is from, to, cc and bcc (every person, a name and an address), its thread_id, whether its parent is missing from the case, whether it was answered (reply_status: replied, no_reply_on_file or unknown, with the reason), and its attachments (name, file, pages, text_readable; `stored` is false for one that is only listed, and `not_stored` says why: not a PDF, or not downloaded in Mail). With `text`, a message is found by its subject, its body and the words of its attachments, and each row says where (`matched_in`); `unread_attachments` counts the attachments among the messages searched that have no words in the record, which were not searched, so a phrase missing from them is not known to be missing. This is only mail added to the case: to know whether the case holds all of an address's mail, use the email-coverage tool.

Known to WordPress as the ability `lexbunker/emails` ("Mail messages").

### Takes

| Input | Type | Required | Default | What it is |
| --- | --- | --- | --- | --- |
| `address` | string |  |  | An email address, or `*@domain` for everyone at a domain. Several may be given with commas between them. |
| `role` | string |  |  | Where the address or the name is on the message: from, to, cc, or any (the default, which includes bcc). |
| `name` | string |  |  | A person's name or part of it, in any case of letter: the messages that have, in `role`, a person whose name and address together hold every word given. It is not looked for in the subject or the body. |
| `subject` | string |  |  | Words to find in the subject alone: every word, in any order, or as an exact phrase when in double quotes. |
| `since` | string |  |  | First day sent, yyyy-mm-dd. |
| `until` | string |  |  | Last day sent, yyyy-mm-dd. |
| `kind` | string |  |  | mail for every message (the default), or attachments for the messages that have a file attached. |
| `exclude_automated` | boolean |  |  | Leave out what a machine sent: auto-replies, bulk and list mail, delivery failures and replies to calendar invitations. |
| `text` | string |  |  | A phrase to find in the subject, the body or the words of the attachments, in any case of letter. A person's name given here finds every message that mentions them, in a signature or a quoted reply too; for the messages they sent or were sent, use `name`. |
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

For each address the person has searched Mail for: how many messages Mail held (mailbox_matches, null when never counted: unknown is not zero), how many the case holds (messages_added), the gap between them, the day of the last message in the case, `attachments_not_stored` (attachments of those messages that are only listed, so their contents are not in the case), and when the person last looked through what Mail found (reviewed_at). When `since` is a day, the person keeps only the mail of that address from that day on, and both counts and `complete` speak only of messages sent on or after it: older mail may be missing on purpose. Say there is nothing after a date only for an address with complete: true; any other row means the case may be missing mail. This tool does not read Mail; it reads what the person's own searches wrote down.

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

