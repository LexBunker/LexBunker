_Generated from the code by `node bin/docs.mjs`. To change this page, change the comment in the code and run it again._

# REST routes

The plugin's REST routes, which the file explorer is built on, all live under this namespace.
The application password "Connect an agent…" makes is refused on every one of them (includes/connect.php). Each route below is under `https://example.test/wp-json/lexbunker/v1`.

## GET `/lexbunker/v1/cases`

Every case on the site, by name, each with its court, case number, folder and how many papers it has.

Permission: `lexbunker_can_read()`. Who may read a case: someone signed in who can edit posts, or the command line.

Takes no arguments.

Answered by `lexbunker_route_cases()`.

## DELETE `/lexbunker/v1/cases/<id>`

Removes a case from the site's record, as "Remove this case…" asks
(lexbunker_forget_case()): its papers, their words, corrections and the
mail added to it. The PDFs, their folder and Apple Mail are not touched.
Answers with what was removed.

Permission: `lexbunker_can_forget()`. Who may remove a case from the screen: an administrator, signed in to this site in a browser.

| Argument | Type | In the | Required | Default | What it is |
| --- | --- | --- | --- | --- | --- |
| `id` | integer | address |  |  | The case, by id. |

Answered by `lexbunker_route_forget()`.

## GET `/lexbunker/v1/file/<id>`

The PDF a paper stands for, sent as it is on disk: the whole file, or the
one run of bytes a viewer asks for, so a long file starts to show before
all of it has arrived.

Permission: `lexbunker_can_read()`. Who may read a case: someone signed in who can edit posts, or the command line.

| Argument | Type | In the | Required | Default | What it is |
| --- | --- | --- | --- | --- | --- |
| `id` | integer | address |  |  | The paper, by id. |

Answered by `lexbunker_route_file()`.

## GET `/lexbunker/v1/folders`

One folder on this computer for the folder chooser: the folders inside it
and how many PDFs each holds, so the case's folder is recognisable before
it is opened. With no folder named, the home folder.

Permission: `lexbunker_can_import()`. Who may add a case or have a folder read: an administrator, since it names a folder on the server's own disk.

| Argument | Type | In the | Required | Default | What it is |
| --- | --- | --- | --- | --- | --- |
| `in` | string | request |  |  | The full path of the folder to look in. The home folder when left out. |

Answered by `lexbunker_route_folders()`.

## POST `/lexbunker/v1/import`

Lists a folder as its case, making the case the first time, and answers
with the case, how many PDFs the folder holds and how many are still to
read. The reading itself is asked for after, a few papers at a time. A
folder that is already a case under another path is refused (409).

A folder that holds the papers of several cases, or of one among many
other PDFs, makes no case: it answers `choose`, the question the screen
asks (the folder, each case's index number, caption and papers, how many
other PDFs there are, whether the folder was more than is looked at, and
whether the whole folder may be chosen as the case, which it may not while
a case limited to an index number keeps the folder), and is asked again
with the `number` chosen, or with `whole`.

Permission: `lexbunker_can_import()`. Who may add a case or have a folder read: an administrator, since it names a folder on the server's own disk.

| Argument | Type | In the | Required | Default | What it is |
| --- | --- | --- | --- | --- | --- |
| `folder` | string | request | yes |  | The full path of the folder the case's PDFs are in. |
| `number` | string | request |  |  | The NYSCEF index number to limit the case to, as the downloads' names write it (I2099000123): only the PDFs in the folder and the folders directly inside it that carry it, with the court's Document List for it, are the case. Left out, a folder of one case is every PDF under it, and a folder that holds several cases is asked about (`choose`). |
| `whole` | boolean | request |  | `false` | Make every PDF under the folder one case, whatever else is in it, without asking which case. |

Answered by `lexbunker_route_import()`.

## POST `/lexbunker/v1/import/read`

Reads a case's folder for as long as one request may, and answers with
how far the reading has got and the papers just gone through as the list
shows them, one whose file could not be opened among them (`failed`).
`listed` says the court's list was among them, so every row may have
changed. `court` and `number` are the case's own as they now stand: the
header on a paper just read may have told the case either.

Permission: `lexbunker_can_import()`. Who may add a case or have a folder read: an administrator, since it names a folder on the server's own disk.

| Argument | Type | In the | Required | Default | What it is |
| --- | --- | --- | --- | --- | --- |
| `case` | integer | request | yes |  | The case, by id. |

Answered by `lexbunker_route_read()`.

## GET `/lexbunker/v1/login-item`

Answers with the login item's status (lexbunker_login_item_status()).

Permission: `lexbunker_can_set_login_item()`. Who may read or change the login item: an administrator, in person, which is signed in to this site in a browser on a request the screen signed, on a site where one can work.

Takes no arguments.

Answered by `lexbunker_route_login_item_status()`.

## POST `/lexbunker/v1/login-item`

Turns the login item on or off, and answers with its status after.

Permission: `lexbunker_can_set_login_item()`. Who may read or change the login item: an administrator, in person, which is signed in to this site in a browser on a request the screen signed, on a site where one can work.

| Argument | Type | In the | Required | Default | What it is |
| --- | --- | --- | --- | --- | --- |
| `on` | boolean | request | yes |  | True to write the login item, or write it again; false to take it away. |

Answered by `lexbunker_route_login_item()`.

## GET `/lexbunker/v1/mail/<id>`

One message of a case, for the reader: its `subject`, who it is `from`,
`to` and `cc`, when it was `sent`, how it is cited (`cite`), its `text`,
the page of words kept for it, and its `attachments`, each with its name,
its paper when it is a PDF the site kept, and its state.

Permission: `lexbunker_can_read()`. Who may read a case: someone signed in who can edit posts, or the command line.

| Argument | Type | In the | Required | Default | What it is |
| --- | --- | --- | --- | --- | --- |
| `id` | integer | address |  |  | The message's paper, by id. |

Answered by `lexbunker_route_mail_message()`.

## DELETE `/lexbunker/v1/mail/<id>`

Takes a message out of its case, and answers with the papers removed.

Permission: `lexbunker_can_mail()`. Who may look through Mail and choose from it: an administrator, signed in to this site in a browser, and nobody else.

| Argument | Type | In the | Required | Default | What it is |
| --- | --- | --- | --- | --- | --- |
| `id` | integer | address |  |  | The message's paper, by id. |

Answered by `lexbunker_route_mail_remove()`.

## POST `/lexbunker/v1/mail/add`

Adds the messages ticked to a case, and answers with what
lexbunker_add_mail() did and the papers made, each as the list shows it:
the messages and the PDFs that came with them.

Permission: `lexbunker_can_mail()`. Who may look through Mail and choose from it: an administrator, signed in to this site in a browser, and nobody else.

| Argument | Type | In the | Required | Default | What it is |
| --- | --- | --- | --- | --- | --- |
| `case` | integer | request | yes |  | The case, by id. |
| `ids` | array | request | yes |  | The messages ticked, by the id the search gave each: Mail's number, or the short name a search of an exported mailbox gives. |
| `mailbox` | string | request |  |  | The exported mailbox the messages were found in, when it was not Apple Mail. |
| `address` | string | request |  |  | The address they were found by, kept with the case to be offered again. |
| `roles` | array | request |  | `[]` | Which of From, To and Cc counted. |

Answered by `lexbunker_route_mail_add()`.

## POST `/lexbunker/v1/mail/auto`

Whether to update the case now, as lexbunker_mail_auto_claim() says.

Permission: `lexbunker_can_mail()`. Who may look through Mail and choose from it: an administrator, signed in to this site in a browser, and nobody else.

| Argument | Type | In the | Required | Default | What it is |
| --- | --- | --- | --- | --- | --- |
| `case` | integer | request | yes |  | The case, by id. |

Answered by `lexbunker_route_mail_auto()`.

## GET `/lexbunker/v1/mail/find`

The messages in Mail from, to or copied to an address, the newest first,
for a person to tick: `messages`, each as lexbunker_mail_find() gives it
with `paper`, its paper when the case already holds it and 0 otherwise,
and `refused`, true when it names an address the case never takes mail
from (it stays in the list, marked, so a person sees why it cannot be
added);
`more`, true when Mail holds more than were shown; and `asked`, what the
case was last searched with. Nothing of what is found is kept.

Permission: `lexbunker_can_mail()`. Who may look through Mail and choose from it: an administrator, signed in to this site in a browser, and nobody else.

| Argument | Type | In the | Required | Default | What it is |
| --- | --- | --- | --- | --- | --- |
| `case` | integer | request | yes |  | The case, by id. |
| `address` | string | request | yes |  | The addresses to look for, with commas between them; a whole domain as `@example.com`. |
| `keyword` | string | request |  |  | Words the subject or the message's own words must hold. |
| `mailbox` | string | request |  |  | The path, on this computer, of a mailbox exported from any mail program (a `.mbox` file, a `.eml` file, or a folder of them) to look in instead of Apple Mail. |
| `from` | boolean | request |  | `true` | Whether messages from the address count. |
| `to` | boolean | request |  | `true` | Whether messages to the address count. |
| `cc` | boolean | request |  | `true` | Whether messages copied to the address count. |
| `since` | string | request |  |  | The first day to look in, yyyy-mm-dd. |
| `until` | string | request |  |  | The last day to look in, yyyy-mm-dd. |

Answered by `lexbunker_route_mail_find()`.

## POST `/lexbunker/v1/mail/keep`

Keeps an address for a case.

Permission: `lexbunker_can_mail()`. Who may look through Mail and choose from it: an administrator, signed in to this site in a browser, and nobody else.

| Argument | Type | In the | Required | Default | What it is |
| --- | --- | --- | --- | --- | --- |
| `case` | integer | request | yes |  | The case, by id. |
| `address` | string | request | yes |  | One address, or @example.test for everyone at a domain. |
| `roles` | array | request |  | `["from","to","cc"]` | Which of from, to and cc the address counts in. |
| `since` | string | request |  |  | The first day of its mail to keep, yyyy-mm-dd; empty for all of it. Left out, the day kept stays as it was. |

Answered by `lexbunker_route_mail_keep()`.

## GET `/lexbunker/v1/mail/never`

The list a case never takes mail from, as a GET; changed first, as a POST.
Answers with `never`, the list now kept, and `held`, how many messages the
case already holds that name any address on it. Those are not removed.

Permission: `lexbunker_can_mail()`. Who may look through Mail and choose from it: an administrator, signed in to this site in a browser, and nobody else.

| Argument | Type | In the | Required | Default | What it is |
| --- | --- | --- | --- | --- | --- |
| `case` | integer | request | yes |  | The case, by id. |

Answered by `lexbunker_route_mail_never()`.

## POST `/lexbunker/v1/mail/never`

The list a case never takes mail from, as a GET; changed first, as a POST.
Answers with `never`, the list now kept, and `held`, how many messages the
case already holds that name any address on it. Those are not removed.

Permission: `lexbunker_can_mail()`. Who may look through Mail and choose from it: an administrator, signed in to this site in a browser, and nobody else.

| Argument | Type | In the | Required | Default | What it is |
| --- | --- | --- | --- | --- | --- |
| `case` | integer | request | yes |  | The case, by id. |
| `add` | string | request |  |  | Addresses to refuse mail naming, with commas between them; a whole domain as `@example.com`. |
| `remove` | string | request |  |  | Addresses to take off the list, as typed when they were added. |

Answered by `lexbunker_route_mail_never()`.

## GET `/lexbunker/v1/mail/saved`

The addresses kept for a case, which Update looks through again, and its
two choices. Asked for `coverage`, each kept address also carries what
lexbunker_mail_coverage_row() says of it: how many of its messages the
case holds, the day of the newest, and what Mail held when it was last
counted. That reads every message of the case, so it is done only when
asked for.

Permission: `lexbunker_can_mail()`. Who may look through Mail and choose from it: an administrator, signed in to this site in a browser, and nobody else.

| Argument | Type | In the | Required | Default | What it is |
| --- | --- | --- | --- | --- | --- |
| `case` | integer | request | yes |  | The case, by id. |
| `coverage` | boolean | request |  | `false` | Whether to say, for each kept address, what the case holds of its mail beside what Mail held. |

Answered by `lexbunker_route_mail_saved()`.

## POST `/lexbunker/v1/mail/settings`

Sets the case's choices.

Permission: `lexbunker_can_mail()`. Who may look through Mail and choose from it: an administrator, signed in to this site in a browser, and nobody else.

| Argument | Type | In the | Required | Default | What it is |
| --- | --- | --- | --- | --- | --- |
| `case` | integer | request | yes |  | The case, by id. |
| `auto` | boolean | request |  |  | Whether the explorer updates the kept addresses by itself. |
| `skip_automated` | boolean | request |  |  | Whether Update leaves out messages a machine sent. |

Answered by `lexbunker_route_mail_settings()`.

## POST `/lexbunker/v1/mail/unkeep`

Stops keeping an address for a case.

Permission: `lexbunker_can_mail()`. Who may look through Mail and choose from it: an administrator, signed in to this site in a browser, and nobody else.

| Argument | Type | In the | Required | Default | What it is |
| --- | --- | --- | --- | --- | --- |
| `case` | integer | request | yes |  | The case, by id. |
| `address` | string | request | yes |  | One address, or @example.test for everyone at a domain. |

Answered by `lexbunker_route_mail_unkeep()`.

## POST `/lexbunker/v1/mail/update`

Adds one batch of the messages a case lacks for one saved address, and
answers with `added`, `completed` (messages the case held that were given
attachments they lacked, from Mail or the export), `kept`, `left_out`, `refused` and
`failed` counts, `held` (the messages of the address the case already
held, told on the first batch only), `next` (where the following request
starts), `more`, and `papers`: the rows of the messages added, then of
those completed, so the first `added` rows are the new messages. When the last batch is done the address's record is written
again.

Permission: `lexbunker_can_mail()`. Who may look through Mail and choose from it: an administrator, signed in to this site in a browser, and nobody else.

| Argument | Type | In the | Required | Default | What it is |
| --- | --- | --- | --- | --- | --- |
| `case` | integer | request | yes |  | The case, by id. |
| `address` | string | request | yes |  | One of the addresses the case was searched for. |
| `mailbox` | string | request |  |  | The exported mailbox to look in, when it is not Apple Mail. |
| `skip_automated` | boolean | request |  | `false` | Whether to leave out messages a machine sent. |
| `offset` | integer | request |  | `0` | How many of the messages the case lacks were left out or failed in earlier requests. |

Answered by `lexbunker_route_mail_update()`.

## GET `/lexbunker/v1/missing`

What a case's Document List names that its folder does not hold yet, for
the line under the list: the papers (lexbunker_missing_listed()), each
with its number, type, the day NYSCEF received it, its motion and its
status, and what the person is to do about them: the folder to download
into. With them the folder, the index number the case is limited to (`only`,
empty for a whole folder), and how many PDFs it passed over.

Permission: `lexbunker_can_read()`. Who may read a case: someone signed in who can edit posts, or the command line.

| Argument | Type | In the | Required | Default | What it is |
| --- | --- | --- | --- | --- | --- |
| `case` | integer | request | yes |  | The case, by id. |

Answered by `lexbunker_route_missing()`.

## GET `/lexbunker/v1/papers`

A case's papers, or with words to find, the titles and pages that use
them. The list holds every paper of the record, one whose file has left
the folder among them, marked `missing`; a search looks only in the papers
the folder holds. Asked for the list by someone who may read the folder, it
also queues the papers an older reader read to be read again
(lexbunker_queue_old_readers()), so they show as waiting.

Permission: `lexbunker_can_read()`. Who may read a case: someone signed in who can edit posts, or the command line.

| Argument | Type | In the | Required | Default | What it is |
| --- | --- | --- | --- | --- | --- |
| `case` | integer | request | yes |  | The case, by id. |
| `q` | string | request |  |  | Words to find. With none, the answer is the case's papers. |
| `paper_kind` | string | request |  |  | Only papers of this kind, or of these with commas between them (`LEXBUNKER_KINDS`); a kind there is none of is refused. With none, papers of every kind and of no kind. |
| `trial` | boolean | request |  | `false` | With `q`, only the papers of the Trial set (includes/trial.php) are searched. The list of papers is always whole: each paper says whether it is in the set. |

Answered by `lexbunker_route_papers()`.

## POST `/lexbunker/v1/papers/<id>/exhibit-tie`

Keeps which paper a person says an exhibit is (lexbunker_set_exhibit_tie()).

Permission: `lexbunker_can_tie_exhibit()`. Who may tie an exhibit to a paper: a person, as for setting a paper's kind (lexbunker_in_person()).

| Argument | Type | In the | Required | Default | What it is |
| --- | --- | --- | --- | --- | --- |
| `id` | integer | address |  |  | The exhibit list, by paper id. |
| `exhibit` | string | request | yes |  | The exhibit line, by the `tie_id` the Trial set gives it. |
| `number` |  | request | yes |  | The document number of the paper the exhibit is, or 0 to clear the tie. A person's word outranks a number the line names. |

Answered by `lexbunker_route_tie_exhibit()`.

## POST `/lexbunker/v1/papers/<id>/kind`

Keeps what a person at the screen says a paper is
(lexbunker_set_paper_kind()), and answers with the paper as it now is.

Permission: `lexbunker_can_set_kind()`. Who may say what a paper is: someone who may change the record (lexbunker_can_write()), in person, which is signed in to this site in a browser on a request the screen signed.

| Argument | Type | In the | Required | Default | What it is |
| --- | --- | --- | --- | --- | --- |
| `id` | integer | address |  |  | The paper, by id. |
| `kind` | string | request | yes |  | What the paper is: one of `LEXBUNKER_KINDS`, `none` for a paper that is none of them, or `court` to drop the choice and go back to what the court's list or the download's name gives. |

Answered by `lexbunker_route_set_kind()`.

## POST `/lexbunker/v1/papers/<id>/pages/<page>`

Keeps the words the browser's OCR read from one page, and answers with
the paper as the list now shows it. Refused for a page that has the
court's own text or a person's correction.

Permission: `lexbunker_can_change_words()`. Who may change a page's words: someone who may change the record (lexbunker_can_write()), in person, which is signed in to this site in a browser on a request the screen signed.

| Argument | Type | In the | Required | Default | What it is |
| --- | --- | --- | --- | --- | --- |
| `id` | integer | address |  |  | The paper, by id. |
| `page` | integer | address |  |  | The page's number within the paper. |
| `words` | string | request | yes |  | The words OCR read on the page; empty for a page it found blank. |

Answered by `lexbunker_route_fill_page()`.

## POST `/lexbunker/v1/papers/<id>/trial`

Keeps what a person at the screen says of a paper's place in the Trial
set (lexbunker_set_paper_trial()), and answers with the paper as it now is.

Permission: `lexbunker_can_set_trial()`. Who may add a paper to the Trial set or take one out: a person, as for setting a paper's kind (lexbunker_in_person()).

| Argument | Type | In the | Required | Default | What it is |
| --- | --- | --- | --- | --- | --- |
| `id` | integer | address |  |  | The paper, by id. |
| `trial` | string | request | yes |  | `in` to add the paper to the Trial set, `out` to take it out. A person's word is kept only where it differs from what the paper's kind gives. |

Answered by `lexbunker_route_set_trial()`.

## GET `/lexbunker/v1/papers/<id>/unread`

The pages of one paper that need reading, for the browser to read on
request: `pages`, their numbers.

Permission: `lexbunker_can_write()`. Who may change the words the record keeps for a page, by keeping what OCR read in their browser, correcting it or putting it back: someone signed in who can edit what others wrote, since a paper belongs to the site and not to whoever is reading it.

| Argument | Type | In the | Required | Default | What it is |
| --- | --- | --- | --- | --- | --- |
| `id` | integer | address |  |  | The paper, by id. |

Answered by `lexbunker_route_paper_unread()`.

## GET `/lexbunker/v1/papers/<id>/words`

The pages of a paper that can be corrected, each with its words and how
they were read: its scanned pages.

Permission: `lexbunker_can_read()`. Who may read a case: someone signed in who can edit posts, or the command line.

| Argument | Type | In the | Required | Default | What it is |
| --- | --- | --- | --- | --- | --- |
| `id` | integer | address |  |  | The paper, by id. |

Answered by `lexbunker_route_words()`.

## POST `/lexbunker/v1/papers/<id>/words/<page>`

Keeps a person's correction of one page, and answers with the page as it
now is and its paper as the list shows it. Refused for a page that has
the court's own text.

Permission: `lexbunker_can_change_words()`. Who may change a page's words: someone who may change the record (lexbunker_can_write()), in person, which is signed in to this site in a browser on a request the screen signed.

| Argument | Type | In the | Required | Default | What it is |
| --- | --- | --- | --- | --- | --- |
| `id` | integer | address |  |  | The paper, by id. |
| `page` | integer | address |  |  | The page's number within the paper. |
| `words` | string | request | yes |  | The page's words as the person corrected them. |

Answered by `lexbunker_route_save_words()`.

## POST `/lexbunker/v1/papers/<id>/words/<page>/put-back`

Puts back what OCR read on a corrected page, and answers with the page as
it now is and its paper as the list shows it.

Permission: `lexbunker_can_change_words()`. Who may change a page's words: someone who may change the record (lexbunker_can_write()), in person, which is signed in to this site in a browser on a request the screen signed.

| Argument | Type | In the | Required | Default | What it is |
| --- | --- | --- | --- | --- | --- |
| `id` | integer | address |  |  | The paper, by id. |
| `page` | integer | address |  |  | The page's number within the paper. |

Answered by `lexbunker_route_put_back_words()`.

## POST `/lexbunker/v1/papers/<id>/words/<page>/restore`

Puts back the correction a page's file was read again without, and
answers with the page as it now is and its paper as the list shows it.

Permission: `lexbunker_can_change_words()`. Who may change a page's words: someone who may change the record (lexbunker_can_write()), in person, which is signed in to this site in a browser on a request the screen signed.

| Argument | Type | In the | Required | Default | What it is |
| --- | --- | --- | --- | --- | --- |
| `id` | integer | address |  |  | The paper, by id. |
| `page` | integer | address |  |  | The page's number within the paper. |

Answered by `lexbunker_route_restore_words()`.

## GET `/lexbunker/v1/reads`

Answers the screen: `last`, the newest line or null; `ago`, the seconds
since it by this site's own clock, or null; `reading`, whether an agent
answered in the last LEXBUNKER_AGENT_HERE seconds, as the Presence API
keeps it (lexbunker_agent_is_here()); `kept`, how many lines there are;
and `rows`, the newest of them, as many as were asked for.

Permission: `lexbunker_can_see_reads()`. Who may see what an agent has read: someone who may read the cases, signed in to this site in a browser.

| Argument | Type | In the | Required | Default | What it is |
| --- | --- | --- | --- | --- | --- |
| `rows` | integer | request |  | `0` | How many of the newest lines to give. With none, the answer is only the last line and how long ago it was. |

Answered by `lexbunker_route_reads()`.

## DELETE `/lexbunker/v1/reads`

Clears the lines, and says how many there were.

Permission: `lexbunker_can_clear_reads()`. Who may clear what an agent has read: someone who may change the record (lexbunker_can_write()), in person as lexbunker_can_see_reads() means it.

Takes no arguments.

Answered by `lexbunker_route_clear_reads()`.

## GET `/lexbunker/v1/unread`

The pages of a case nothing has read yet, for the browser to read with
OCR: `pages`, each with its `paper` and `page`.

Permission: `lexbunker_can_read()`. Who may read a case: someone signed in who can edit posts, or the command line.

| Argument | Type | In the | Required | Default | What it is |
| --- | --- | --- | --- | --- | --- |
| `case` | integer | request | yes |  | The case, by id. |

Answered by `lexbunker_route_unread()`.

