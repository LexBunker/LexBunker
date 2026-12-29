_Generated from the code by `node bin/docs.mjs`. To change this page, change the comment in the code and run it again._

# includes/class-lexbunker-cli.php

The command line: `wp lexbunker`, a command for every question the tools
answer and for the work a screen does by itself (reading a folder,
reading scanned pages, choosing mail), plus removing a case and saying
what this host can do.

Each command is a thin wrapper. What it answers with comes from the same
function the MCP tool or the REST route of that name calls, so the three
never disagree. Loaded only when WP-CLI is running.

## Functions

### class Lexbunker_CLI

```php
class Lexbunker_CLI
```

Reads court papers into WordPress and answers questions about them.

A case is a folder of PDFs downloaded from NYSCEF or PACER. `import` reads
the folder; the other commands answer from what was read. Where a command
takes a case, name it by its name, case number, slug or id; on a site
that holds one case it can be left out.

### Lexbunker_CLI::import()

```php
public function import( array $args, array $assoc_args ): void
```

Reads a folder of PDFs into its case.

The folder is linked, not copied. The first time, the case is made and
named from the files; after that only files that are new or changed
are read, so it is safe to run after every download. A file that cannot
be opened is named in a warning and tried again the next time.

A folder that holds the papers of more than one case, or of one case
among more than a few other PDFs, as the Downloads folder does, is not
read until you say which: name the case's index number with --number,
and only the PDFs in the folder and the folders directly inside it
whose NYSCEF names carry that number are read, with the case's Document
List, which is found by its first page. Every other PDF stays where it
is, unread, and is counted. The same folder may be read again for
another number as a case of its own.

- `array $args`: The folder.
- `array $assoc_args`: The index number, or all.

### Lexbunker_CLI::missing()

```php
public function missing( array $args, array $assoc_args ): void
```

Lists the papers NYSCEF's Document List names that the case's folder lacks.

Each is a document number the list names and the folder holds no paper
for, with its type and the day NYSCEF received it, as the list gives
them. Download each from NYSCEF, signed in as you are there, into the
case's folder, then read the folder again with `import`. Only a NYSCEF
case with its Document List in the folder has such a list; nothing is
guessed from the numbers the folder does hold.

- `array $args`: The case, when given.
- `array $assoc_args`: The format.

### Lexbunker_CLI::reread()

```php
public function reread( array $args, array $assoc_args ): void
```

Reads again the papers that an older version of the reader read.

After the plugin is updated, a paper read the old way (court papers and
the PDFs that came with mail) is read again by the new one, keeping its
title, its link to its message and any correction made to a page.
Opening a case on the screen does the same; this does it with no one
there, so it can be run on a schedule. A paper read is not read twice:
with --box, each run does what its time allows and the next takes up
the rest.

- `array $args`: Unused.
- `array $assoc_args`: The time box.

### Lexbunker_CLI::cases()

```php
public function cases( array $args, array $assoc_args ): void
```

Lists every case on the site.

- `array $args`: Unused.
- `array $assoc_args`: The format.

### Lexbunker_CLI::status()

```php
public function status( array $args, array $assoc_args ): void
```

Says where a case stands.

How many papers are on file, the first and last filing, the last order,
document numbers missing from the folder, and papers with pages nothing
has read. It is the answer of the case-status tool. With no case named
on a site that holds several, that answer is the cases themselves, and
they are listed to choose from.

- `array $args`: The case, when given.
- `array $assoc_args`: The format.

### Lexbunker_CLI::orders()

```php
public function orders( array $args, array $assoc_args ): void
```

Lists the court's orders, oldest first, with the notices of entry tied to each.

A notice of entry is tied to an order only when the court's Document
List puts it under a motion number with exactly one order filed on or
before it. Under each notice are the affidavits and affirmations of
service the list puts under that motion on or after the notice's day;
what each served is not known. Notices that could not be tied are listed
after the orders, and the last line says what an order with none rests
on. It is the answer of the orders tool, and it gives no deadline.

- `array $args`: The case, when given.
- `array $assoc_args`: The format.

### Lexbunker_CLI::trial()

```php
public function trial( array $args, array $assoc_args ): void
```

Lists the Trial set: the papers a trial commonly rests on, and why each is in.

Every order and every order to show cause not marked proposed, every
statement of net worth, by the party it is for (the filer only when the
court's list does not say), with each party's latest by filing day and
the older ones superseded, each trial exhibit list with the exhibits it
names and the paper each is tied to, if any, and the papers of the kinds a trial or a
hearing gives, then the papers a person added at the screen and those a
person took out, which stay out. What a paper is comes from the court's
Document List, the name of the court's download, a transcript's pages or
a person; no paper's words are read but an exhibit list's lines. The last
lines say how far the court's list runs, and what the set is not. It is the answer of the
trial tool. A federal case has no Trial set yet.

- `array $args`: The case, when given.
- `array $assoc_args`: The format.

### Lexbunker_CLI::papers()

```php
public function papers( array $args, array $assoc_args ): void
```

Lists a case's papers in the court's order.

Numbered papers by document number, then the folder's other files by
name. `read` says how a paper's pages were read: `text` is the court's
own text, `ocr` a scan read by OCR, `edited` a scan a person corrected,
`none` a paper with a page nothing has read. A paper whose file has left
the folder is not listed; `status` counts those as files not found.
`kind` is what the paper is, where the court's type for it is one of a
fixed list, and `kind_source` where that came from: `list` (the court's
Document List), `name` (the name of the court's download), `pages` (a
transcript, told by its pages) or `person` (set with `wp lexbunker kind`
or at the screen). A paper with neither has a type that is none of the
kinds.

- `array $args`: The case, when given.
- `array $assoc_args`: The kinds and the format.

### Lexbunker_CLI::kind()

```php
public function kind( array $args, array $assoc_args ): void
```

Shows what a paper is, sets it, or goes back to what the court gives.

A paper's kind is read from the document type the court's Document List
gives it, or, for a number the list has no entry for, from the name of
the court's download. A type that is none of the kinds leaves a paper
with none. What is set here is kept as a person's word, outranks both,
and stands when the folder is read again or the list changes.

- `array $args`: The paper and, to set it, the kind.
- `array $assoc_args`: The case, and whether to go back to the court's.

### Lexbunker_CLI::search()

```php
public function search( array $args, array $assoc_args ): void
```

Searches a case: titles first, then every page that uses all the words.

A row whose `page` is empty is a paper whose title uses the words. Every
other row is a page, with the passage as written. It is the answer of
the search tool.

- `array $args`: The words.
- `array $assoc_args`: The case and the format.

### Lexbunker_CLI::document()

```php
public function document( array $args, array $assoc_args ): void
```

Prints one page of one paper, word for word.

The first line says which page it is and whose words they are: `text`
is the court's own, `ocr` is OCR's reading of a scan, `edited` is a
person's correction of that reading, `none` means the page was not
read. It is the answer of the document tool.

- `array $args`: The document number, or the file's name.
- `array $assoc_args`: The page, the case and the format.

### Lexbunker_CLI::timeline()

```php
public function timeline( array $args, array $assoc_args ): void
```

Lists what was filed and what was heard between two days, oldest first.

A `filing` is a numbered paper on the day it was filed; a `hearing` is
a transcript on the day its cover says the hearing was held, so the
transcript of a hearing is found by asking for its day. Leave both
days out for the whole case. It is the answer of the timeline tool.

- `array $args`: Unused.
- `array $assoc_args`: The days, the case and the format.

### Lexbunker_CLI::cite()

```php
public function cite( array $args, array $assoc_args ): void
```

Writes the citation for papers the way the court writes it.

"NYSCEF Doc. No. 5" in a New York case, "ECF No. 5" in a federal one,
with "at 2" for a page. It is the answer of the cite tool. A number the
folder does not hold is named and the command fails.

- `array $args`: The document numbers.
- `array $assoc_args`: The page, the case and the format.

### Lexbunker_CLI::ocr()

```php
public function ocr( array $args ): void
```

Reads, on this computer, the scanned pages nothing has read yet.

Needs tesseract and poppler installed here. Without them the pages are
read in the browser while the case is open. Only scanned pages are
read, a scan the court stamped among them, whose only text is the
stamp: a page with the court's own text, and a page a person
corrected, are never touched.

- `array $args`: The case, when given.

### Lexbunker_CLI::mail()

```php
public function mail( array $args, array $assoc_args ): void
```

Finds mail in Apple Mail to or from an address, and adds the messages chosen to a case.

Without `--add` or `--remove` it only looks: the messages on this Mac
from, to or copied to the address are listed, the newest first, and
nothing is kept. `--add` copies the messages named into the case: each
as it was sent, its words as a page that search and the tools read, and
every PDF attached to it as a paper of its own. Mail itself is never
changed, and nothing is asked of the network.

The address is matched whole. With none of `--from`, `--to` and `--cc`
all three count; with any of them, only those. `on_disk` says whether
Mail has the message on this Mac `whole`, without its attachments
(`partial`) or not at all (`absent`); `in_case` is the message's file
name in the case when it is already there.

macOS lets a program read Mail's folder only with Full Disk Access
(System Settings, Privacy & Security): give it to the terminal this
runs in.

- `array $args`: The case, when given.
- `array $assoc_args`: The address, which of From, To and Cc count, the days, the exported mailbox and keyword, your own addresses, what to add or remove, the order and the format.

### Lexbunker_CLI::forget()

```php
public function forget( array $args, array $assoc_args ): void
```

Removes a case from the record.

Its papers, the words on their pages and the case itself leave
WordPress. The PDFs and the folder are never touched, so `import` of
the same folder brings the case back, without any corrections made to
its scanned pages. Mail added to the case leaves with it, the site's
copies too; Mail itself is never touched.

- `array $args`: The case.
- `array $assoc_args`: Whether to ask first, and whether to remove a case that is being read.

### Lexbunker_CLI::reads()

```php
public function reads( array $args, array $assoc_args ): void
```

Lists what an agent has read over MCP, newest first.

Each line is one answer a tool gave: when, which case, and what was
asked for. The answers themselves are not kept. Nothing asked on the
screen or at this command line is listed.

- `array $args`: The case, when one is named.
- `array $assoc_args`: Whether to clear, and the format.

### Lexbunker_CLI::doctor()

```php
public function doctor( array $args, array $assoc_args ): void
```

Says what this computer and this site can do, one line each.

The PHP and WordPress versions; whether poppler (pdftotext, pdftoppm)
and tesseract are installed; whether WordPress will make the
application password an agent signs in with; the MCP endpoint's address;
the pages table and its schema version; and how many cases, papers and
unread pages the record holds.

- `array $args`: Unused.
- `array $assoc_args`: The format.

### Lexbunker_CLI::mail_never()

```php
private function mail_never( array $case, array $assoc_args ): void
```

Changes or prints the case's never-add list, and says how many messages already in the case name an address on it.

- `array $case`: The case.
- `array $assoc_args`: The `never`, `allow` and `never-list` given.

### Lexbunker_CLI::mail_keep()

```php
private function mail_keep( array $case, array $assoc_args ): string
```

Keeps the address given by `--keep`, with its roles and first day, and says so.

- `array $case`: The case.
- `array $assoc_args`: The `keep`, `from`, `to`, `cc` and `since` given; `since` is `all` for all of its mail.
- Returns `string`: The address as kept.

### Lexbunker_CLI::mail_unkeep()

```php
private function mail_unkeep( array $case, string $typed ): void
```

Stops keeping the address given by `--unkeep`, and says so; an address not kept is refused.

- `array $case`: The case.
- `string $typed`: The address, as typed.

### Lexbunker_CLI::mail_kept()

```php
private function mail_kept( array $case, array $assoc_args ): void
```

Lists the addresses kept for the case, with what it holds of each.

- `array $case`: The case.
- `array $assoc_args`: The `format` given.

### Lexbunker_CLI::mail_update()

```php
private function mail_update( array $case, array $assoc_args ): void
```

Prints what `mail --update` did for each address kept for the case, and the totals.

- `array $case`: The case.
- `array $assoc_args`: The `address`, `mailbox` and `skip-automated` given.

### Lexbunker_CLI::attachments()

```php
public function attachments( array $args, array $assoc_args ): void
```

Writes every file attached to a case's mail into one folder, with a list of them.

Only the messages added to the case are written out. Each file keeps the name its sender gave it, after when its message was sent and a mark that is the message's own, so no two share a name. Beside them `manifest.csv` and `manifest.json` list each file with its message, when it was sent, who sent it, its size and its SHA-256. Run twice, the folder is the same.

- `array $args`: The case, when given.
- `array $assoc_args`: The folder, the addresses, and whether pictures among the words are written.

### Lexbunker_CLI::correspondence()

```php
public function correspondence( array $args, array $assoc_args ): void
```

Writes a case's mail out for an exhibit: each message as a PDF, the message itself, and what was attached.

Only the messages added to the case are written, the oldest first. Each becomes a PDF that shows who it is from and to, when it was sent, its subject, what was attached and its words, with the message as it was sent beside it (`.eml`) and its attachments after it. `manifest.csv` and `manifest.json` list every file with its message, its size and its SHA-256. Run twice, the folder is the same.

- `array $args`: The case, when given.
- `array $assoc_args`: The addresses, the folder, and whether one PDF of everything and the pictures among the words are written.

### Lexbunker_CLI::login_item()

```php
public function login_item( array $args ): void
```

Says whether this site starts when the Mac starts, or stops it from
starting then.

The login item is written from the More menu on the site, and only
there: it runs the same PHP, address and router as the server that is
running now, and only that server knows them. The command line is not
that server, so it cannot write one; it finds the items that serve this
site's folder in ~/Library/LaunchAgents, and can say what each runs or
take it away.

- `array $args`: The action.

### Lexbunker_CLI::answer()

```php
private static function answer( $answer )
```

What a shared function answered, or the command's end: a failure stops
the command with the function's own sentence and a non-zero exit.

- `mixed $answer`: What the function returned.
- Returns `mixed`: The answer, when it is not an error.

### Lexbunker_CLI::said()

```php
private static function said( WP_Error $error ): string
```

An error's words for the person at the command line. The tools tell
cases that share a name or number apart by id and index number, as an
agent is told, and an error that names such cases carries their ids:
the person running the command may also be told where each is kept.

- `WP_Error $error`: The error.
- Returns `string`

### Lexbunker_CLI::cases_card()

```php
private static function cases_card( array $cases ): array
```

The case-status tool's answer when no case was named and the site does
not hold exactly one: the cases to choose from, a line each.

- `array $cases`: The `cases` lexbunker_tool_case_status() answered with.
- Returns `list<string>`

### Lexbunker_CLI::orders_card()

```php
private static function orders_card( array $orders ): array
```

The orders tool's answer as lines to read: each order, its notices
indented under it and their service under them, then the notices that
could not be tied, then what an order with none rests on.

- `array $orders`: What lexbunker_tool_orders() answered.
- Returns `list<string>`

### Lexbunker_CLI::paper_line()

```php
private static function paper_line( array $row ): string
```

A paper of the orders or trial tool's answer as a line: its citation,
title and day. A paper the folder lacks is named as the list names it,
never cited as if it were held.

- `array $row`: The paper, as lexbunker_order_row() gives it.
- Returns `string`

### Lexbunker_CLI::status_card()

```php
private static function status_card( array $status ): array
```

The case-status tool's answer as a few lines to read, numbers first.

- `array $status`: What lexbunker_tool_case_status() answered.
- Returns `list<string>`

