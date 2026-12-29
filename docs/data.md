_Generated from the code by `node bin/docs.mjs`. To change this page, change the comment in the code and run it again._

# The record

The record: what WordPress keeps about a case.

A case is a term (lexbunker_case) that remembers its folder. A paper is a
post (lexbunker_paper) that remembers the PDF it stands for; the PDF stays
where it is and is never copied. A mail message a person added to the
case is a paper too, and the one thing that is copied: the message, and
the PDFs sent with it, into a folder of the site's own (includes/mail.php). The words on each page live in one table,
a row per page, so a search answers with the page and a list never loads
text.

## A case

A court case: one folder of PDFs. Its name is the caption in a NYSCEF download's name, or else the folder's name.

Kept as the taxonomy `lexbunker_case` (`LEXBUNKER_CASE`), labelled "Cases". It is not public and not in WordPress's own REST routes.

| Meta key | Type | What it holds |
| --- | --- | --- |
| `folder` | string | The full path of the folder the case's PDFs are in. The folder is linked, never copied, and it is how a folder read again finds its case. A folder is one case, or several limited to different index numbers (`only`), and never two cases that would read the same PDF: a second path to a folder that is already a case is refused. |
| `only` | string | The index number the case is limited to, for a case made from a part of a folder such as the Downloads folder: only the PDFs in `folder`, and in the folders directly inside it, whose NYSCEF names carry this number belong to the case, with the court's Document List whose first page names it (`lists`). Not kept for a case of a whole folder, which reads every PDF under it. The same folder may keep several cases limited to different numbers, never two with the same number. |
| `lists` | object | For a case limited to an index number: the Document Lists found for it, by the PDF's path, each with the file's size and the moment it last changed (`size:mtime`). A list's name need not carry the number, so a PDF is opened to tell (lexbunker_only_files() in includes/downloads.php), and only when the folder is listed, never when it is read; a list found is kept while its file is as it was. |
| `passed` | integer | For a case limited to an index number: how many PDFs the folder held, within the limits of what is looked at, that are not the case's, as of the last time the folder was listed or read. |
| `court` | string | Whose case it is: `nyscef` (New York state courts) or `pacer` (federal courts), as the names the court's system gave the downloads say, or else `pacer` once one of its papers carries a federal header; empty when neither says. It decides how a paper is cited. |
| `number` | string | The case number as the downloads' names give it (a NYSCEF index number such as I2099000123, or a federal number such as 3-24-40125), or else as the federal header on one of its papers states it (3-31-40125-abc); empty when neither gives one. |
| `defendant` | string | The defendant as the NYSCEF downloads' names spell it, underscores kept (JOHN_Q_PUBLIC): the words every name in the folder shares after "_v_". It says where the party ends and the type begins in a name written all in capitals. Empty for a party in mixed case, a folder of fewer than three such names, or any other court. |
| `begun` | object | The file being read into the case, there only while it is read: `file`, its path and size, and `tries`, how many requests have begun it. A request the file ends leaves it behind, and that is how a file that has ended two is known and set aside as not opened (lexbunker_import_paper_begun() in includes/import.php). |
| `mail` | object | What Mail was last searched with for this case, kept when messages are added so the screen can offer it again: `address`, one email address, and `roles`, which of `from`, `to` and `cc` counted. Not kept until a message has been added. |
| `mail_coverage` | object | What the Mail screen found when it searched for one address or domain with no days and no word to narrow it, by that address: `matches`, how many messages Mail held; `exact`, false when Mail held more than the search shows; `roles`, which of `from`, `to` and `cc` counted; `counted_at`, when it counted; and `reviewed_at`, when the person last looked through what it found or added from it. An address never searched has no entry, which says nothing was counted, not that none was found. |
| `mail_keep` | object | The choices for keeping a case's mail up to date: `auto`, whether the explorer adds mail for the kept addresses by itself when it opens the case (on unless turned off); `skip_automated`, whether that and Update leave out messages a machine sent; and `auto_at`, when the last automatic update began, as a Unix time; the option `lexbunker_mail_auto_<case id>` holds the same time as the turn itself, so two askers at once get one turn, and goes with the case. The kept addresses are the entries of `mail_coverage`. |
| `mine` | array | The person's own email addresses in this case, in small letters, as they gave them. They say which messages are the person's own, so a search of an exported mailbox can say which of those were never answered. Not kept until given. |
| `never` | array | The email addresses, and whole domains written `@example.com`, this case never takes mail from, in small letters. A message is refused, whichever way it comes in, when any of its own From, To, Cc or Bcc headers names one. Messages the case already holds are not removed when an address is added. Not kept until given. |

## A paper

One PDF in a case's folder. Its title is what the court calls it: the type on the court's own list, or else the type in the download's name, or else the file's name.

Kept as the post type `lexbunker_paper` (`LEXBUNKER_PAPER`), labelled "Papers". It is not public and not in WordPress's own REST routes.

| Meta key | Type | What it holds |
| --- | --- | --- |
| `_lexbunker_path` | string | The full path of the PDF the paper stands for. The file stays where it is. On a mail message, and on a PDF that came with one, the path of the copy the site keeps in its own folder. |
| `_lexbunker_mark` | string | The file's size and the moment it last changed, as they were when it was read (`size:mtime`). A file whose mark differs is asked what it holds (`_lexbunker_hash`) and read again only if that differs too; a paper with no mark has not been read. |
| `_lexbunker_hash` | string | What the file held when it was read, as a SHA-256 of its bytes. A file whose mark has moved but which still holds this was only touched, and is not read again. |
| `_lexbunker_reader` | string | The version of the reader the paper was read with (`LEXBUNKER_READER`). A paper read with an older one is read again once, keeping the words OCR or a person gave its scanned pages when its file is still the same. |
| `_lexbunker_waiting` | boolean | Present while the paper is listed from its file's name and its file has not been read as it now is, or while a paper an older reader read waits for the newer one, its pages kept and searched meanwhile; removed when it is read. |
| `_lexbunker_failed` | string | Present when the file could not be opened the last time it was tried: its size and time then (`size:mtime`). The paper is not marked as read and keeps what it had. The file is tried again when it changes or the folder is listed again, and the key is removed when it is read. |
| `_lexbunker_gone` | boolean | Present when the paper's file was no longer in the folder the last time the folder was listed, or was there and no longer one of the case's PDFs: for a case limited to an index number, a list that came to hold another case's. The paper is kept, with its pages and any correction of them, and left out of what the tools and search answer; removed when the folder is listed with the file back as the case's. |
| `_lexbunker_number` | string | The document number the court gave the paper: from the name the court's system gave the download, or else the stamp on its first page, or else a name that states the number and nothing else (`Doc 34.pdf`). An attachment to a federal docket entry keeps the entry's number and its own, as the court writes them: `5-1`. Empty for a file that carries none of them. |
| `_lexbunker_filed` | string | The day the paper was filed, from the stamp on its first page, as yyyy-mm-dd; empty when the page has no stamp. |
| `_lexbunker_received` | string | The day the court's list says the paper was received or filed, as yyyy-mm-dd. It dates a paper whose pages carry no stamp. |
| `_lexbunker_motion` | string | The motion the court's list puts the paper under: its motion number on a NYSCEF list, the motion's own entry number on a federal docket. Empty when the list names none. |
| `_lexbunker_filer` | string | Who filed the paper, as the court's list names them. |
| `_lexbunker_kind` | string | What the paper is, where that is known: `transcript` for a court reporter's transcript, told by the numbered lines down most of its pages together with a reporter's cover or certificate (`lexbunker_is_transcript()`), and `mail` for a mail message a person added to the case. Not kept on any other paper. |
| `_lexbunker_kind_set` | string | What a person said the paper is, at the screen or with `wp lexbunker kind`: one of the kinds in `LEXBUNKER_KINDS`, or `none` for a paper they said is none of them. Only on a paper a person has said this of, and nothing else writes it, so it stands when the folder is read again or the court's list changes. The kind the court's list or a download's name gives is not kept at all: it is worked out each time the paper is listed (`lexbunker_paper_kind()`). |
| `_lexbunker_trial_set` | string | What a person said of the paper's place in the Trial set, at the screen: `in` for a paper they added that its kind does not put in, `out` for one they took out. Kept only where it differs from what the paper's kind gives (`lexbunker_set_paper_trial()`), and nothing else writes it, so a paper taken out stays out when the folder is read again or the court's list changes. |
| `_lexbunker_hearing` | string | Only on a transcript: the day the proceeding was held, as yyyy-mm-dd, from its cover. Not kept when the cover names no judge it was held before (a deposition), or more than one day; nor for a file that holds several days' transcripts. A cover that writes no day at all leaves the day the file's name gives, if any, marked by `_lexbunker_heard_by`. |
| `_lexbunker_heard_by` | string | Only on a transcript whose hearing day is not its cover's: `name`, for the day its file's name gives (`lexbunker_transcript_named_hearing()`). |
| `_lexbunker_pages` | integer | How many pages the PDF has; 0 until the file is read. |
| `_lexbunker_unread` | integer | How many of its pages nothing has read: scanned pages, with no text layer or with the court's stamp for one, that OCR has not reached. 1 for a file not opened yet or one whose pages cannot be counted. |
| `_lexbunker_settled` | array | The numbers of its pages that carry the court's stamp and next to no other text, and on which OCR found nothing more: each is kept as its text layer, and is not read again while the file is the same. |
| `_lexbunker_ocr` | integer | How many of its pages OCR read. |
| `_lexbunker_edited` | integer | How many of its pages a person corrected after OCR read them. |
| `_lexbunker_set_aside` | object | Corrections the paper's file was read again without, by page number: the words a person typed, kept when a changed file left a corrected page to OCR again, so they can be put back (lexbunker_restore_words()). A page whose correction is put back leaves it. |
| `_lexbunker_list` | array | Only on the court's own list of the case (a NYSCEF Document List or a federal docket sheet): what the list says of each paper, by document number. |
| `_lexbunker_from` | object | Only on a mail message: who it is from, as its From header names them: `name` and `address`. |
| `_lexbunker_to` | array | Only on a mail message: the people it is to, in the order its To header names them, each a `name` and an `address`. |
| `_lexbunker_cc` | array | Only on a mail message: the people it was copied to, each a `name` and an `address`. |
| `_lexbunker_sent` | string | Only on a mail message: the moment it was sent, as yyyy-mm-ddThh:mm:ss with its distance from UTC, on the mail clock (`lexbunker_mail_zone()`). Its day is the day the message is listed and cited on. |
| `_lexbunker_message_id` | string | Only on a mail message: its Message-ID, without the angle brackets, which is how the same message found again is known to be in the case already. |
| `_lexbunker_headers` | object | Only on a mail message added after these were kept: `bcc`, who it was blind-copied to, each a `name` and an `address`; `in_reply_to`, the Message-ID it answers; `references`, the Message-IDs of the conversation before it; and `automated`, whether a machine sent it. |
| `_lexbunker_attachments` | array | Only on a mail message: what was attached, each with its `name`, its `state` (`kept`, a PDF read as a paper of its own; `listed`, another kind of file, named and not kept; `absent`, one Mail had not downloaded; `failed`, a PDF the site could not write its copy of) and, when kept, the id of its `paper`. |
| `_lexbunker_partial` | integer | Only on a mail message: how many of its attachments Mail had not downloaded when the message was added, less those an update or adding it again has given it since; 0 for a message that came whole. |
| `_lexbunker_mail_seen` | string | Only on a mail message that lacks an attachment: a mark of what Apple Mail had of it when it was last read (whether the message was whole, and the name and size of each file beside it), so an update reads it again only once Mail has something new of it. |
| `_lexbunker_mail_of` | integer | Only on a PDF that came attached to a mail message: the id of the message's paper. |

## A page

The columns of the pages table, in order: how each is declared and what it
holds. A row is one page of one paper, and the two columns that name it,
`paper_id` and `page`, are the table's key.

Kept in the table `{prefix}lexbunker_pages`, where `{prefix}` is the site's table prefix.

| Column | Declared as | What it holds |
| --- | --- | --- |
| `paper_id` | `bigint(20) unsigned NOT NULL` | The paper the page belongs to: the id of its post. |
| `page` | `int(10) unsigned NOT NULL` | The page's number within the PDF, the first being 1. |
| `source` | `varchar(8) NOT NULL DEFAULT 'text'` | How the words were read: `text` (the PDF's own text layer), `ocr`, `edited` (a person corrected what OCR read) or `none` (not read yet). |
| `body` | `longtext NOT NULL` | The words on the page as search and the tools quote them; empty for a page not read. |
| `original` | `longtext` | On a corrected page, what OCR read before the correction, so it can be put back; null on every other page. |
| `folded` | `longblob` | The page's words as a search looks through them (lexbunker_fold()): in one case of letter, and again with the words a line's end broke joined. Written whenever `body` is (lexbunker_write_page()); null on a page written before the column was, until it is folded. |

## Schema version

`LEXBUNKER_SCHEMA` is `4`. The version of what the record keeps, held in the option `lexbunker_schema`.
Bumped when the pages table changes shape or a paper keeps something new
about its pages; lexbunker_install() runs again on the next load.
