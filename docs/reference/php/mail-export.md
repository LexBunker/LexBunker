_Generated from the code by `node bin/docs.mjs`. To change this page, change the comment in the code and run it again._

# includes/mail-export.php

What a case's mail is written out as, for an exhibit: each message as a
PDF with the message itself beside it, all of them as one PDF in the order
they were sent, every file that was attached to them, and a list that
says where each file came from.

Only messages a person added to the case are written out. Each is read
again from the copy the site kept of it as it was sent, so a file here is
the sender's own bytes, and the list gives the SHA-256 of each to show it.

Written twice, the folder is the same: a file's name is made from its
message and its own name, nothing in a file or the list is the time of
writing, and a file already there with the same bytes is left as it is.

The folder is, unless another is named, `Correspondence` in the case's own
folder, under the address asked for, and for a case limited to an index
number, under that number first, so that two cases of one folder do not
write into each other's folder or list. Everything in that folder is the
court's papers but this: the import passes over each file an export's
list names (lexbunker_folder_pdfs()), so nothing written here comes back
as a paper, and a PDF a person put in `Correspondence` by hand is read as
it always was.

## Constants

### LEXBUNKER_MANIFEST_CSV

```php
const LEXBUNKER_MANIFEST_CSV = 'manifest.csv';
```

The list written beside the files for a spreadsheet.

### LEXBUNKER_MANIFEST_JSON

```php
const LEXBUNKER_MANIFEST_JSON = 'manifest.json';
```

The same list for a program: the same rows, each with every column by name.

### LEXBUNKER_MANIFEST_COLUMNS

```php
const LEXBUNKER_MANIFEST_COLUMNS = array( 'file', 'kind', 'name', 'sent', 'from', 'subject', 'message_id', 'message_file', 'bytes', 'sha256', 'inline', 'note', 'error' );
```

What a row of the list holds, in the order the spreadsheet's columns run.

### LEXBUNKER_EXPORT_ATTACHMENT

```php
const LEXBUNKER_EXPORT_ATTACHMENT = 'attachment';
```

A row's `kind` for a file that was attached to a message.

### LEXBUNKER_EXPORT_PDF

```php
const LEXBUNKER_EXPORT_PDF = 'message';
```

A row's `kind` for a message written as a PDF.

### LEXBUNKER_EXPORT_EML

```php
const LEXBUNKER_EXPORT_EML = 'original';
```

A row's `kind` for the message itself, as it was sent (`.eml`).

### LEXBUNKER_EXPORT_COMBINED

```php
const LEXBUNKER_EXPORT_COMBINED = 'combined';
```

A row's `kind` for the one PDF of all the messages.

### LEXBUNKER_EXPORT_FOLDER

```php
const LEXBUNKER_EXPORT_FOLDER = 'Correspondence';
```

The folder in a case's own folder that exports are written under.

### LEXBUNKER_EXPORT_ALL

```php
const LEXBUNKER_EXPORT_ALL = 'All mail';
```

The name of the folder for every message, when no address was asked for.

### LEXBUNKER_EXPORT_COMBINED_NAME

```php
const LEXBUNKER_EXPORT_COMBINED_NAME = 'All messages.pdf';
```

The name of the one PDF that holds every message written out.

### LEXBUNKER_EXPORT_SUBJECT

```php
const LEXBUNKER_EXPORT_SUBJECT = 80;
```

The most letters of a subject a file's name takes.

### LEXBUNKER_EXPORT_FONT

```php
const LEXBUNKER_EXPORT_FONT = '/assets/vendor/fonts/LiberationSans-Regular.ttf';
```

The font PDFs are set in, inside the plugin's folder (bin/vendor-assets.mjs puts it there).

### LEXBUNKER_UNSAFE_NAME

```php
const LEXBUNKER_UNSAFE_NAME = '/[\x00-\x1F\x7F\/\\\\:*?"<>|]/';
```

Letters a file's name may not hold on one system or another, and the marks that would make a name a path; each is written as "_".

## Functions

### lexbunker_safe_name()

```php
function lexbunker_safe_name( string $name ): string
```

A name a sender gave a file, made safe to write: no folder before it, no
letter a file system refuses, no dot at its start. It is otherwise the
sender's, in whatever alphabet.

- `string $name`: The name as the message gives it.
- Returns `string`: The name; '' when nothing of it is left.

### lexbunker_case_mail()

```php
function lexbunker_case_mail( int $case_id, array $who = array() ): array
```

The messages a case holds, the oldest first, and of them only those from,
to or copied to the addresses asked for when any are.

- `int $case_id`: The case.
- `string[] $who`: Addresses and domains, as lexbunker_mail_who() gives them; none for every message.
- Returns `list<array>`: Each as lexbunker_paper_row() gives a paper, with its file's `path`.

### lexbunker_mail_extract()

```php
function lexbunker_mail_extract( int $case_id, string $folder, array $who = array(), bool $inline = false, bool $listed = true )
```

Writes every file attached to a case's messages into one folder, and the
list of them beside (`manifest.csv` and `manifest.json`).

A file is named for when its message was sent, a mark that is the
message's own, and the name the sender gave it: "2031-03-10 1432 1a2b3c4d
Order to show cause.pdf". Two files of one name in one message are told
apart by a number. The picture in a signature, and any other picture set
among a message's words, is left out unless asked for.

The list has a row for each file: the name it was written under, the name
the sender gave it, when its message was sent, who sent it, the subject,
the Message-ID, the name of the site's copy of the message, the file's
size, its SHA-256, and whether it was a picture among the words. What
could not be written has a row too, with `error` saying why, and the rest
is written all the same: a message whose copy can no longer be read, and
an attachment Mail had not downloaded when the message was added.

- `int $case_id`: The case.
- `string $folder`: The folder to write into; made when it is not there.
- `string[] $who`: Only the messages from, to or copied to these addresses and domains; none for every message.
- `bool $inline`: Whether the pictures set among a message's words are written too.
- `bool $listed`: Whether the list is written here. It is not when this is one part of a fuller export, which writes the list of everything itself.
- Returns `array{folder: string, messages: int, written: int, errors: int, rows: list<array<string, string|int>>}|WP_Error`

### lexbunker_manifest_rows()

```php
function lexbunker_manifest_rows( string $folder ): array
```

The rows of the list an export left in a folder, each with every column.

- `string $folder`: The folder.
- Returns `list<array<string, string|int>>`: The rows; none for a folder no export wrote in, or a list that is not of this making.

### lexbunker_manifest_write()

```php
function lexbunker_manifest_write( string $folder, array &$rows, array $keep = array() ): bool
```

Writes the two lists of what an export wrote, beside the files:
`manifest.csv` for a spreadsheet and `manifest.json` for a program, the
same rows in each.

The folder is left holding what the list names and nothing else of an
export's. A file an earlier export wrote that this one did not (a message
since taken out of the case, the one PDF of everything when it is not
asked for again) is deleted, when it still holds what that export wrote;
a file changed since is someone's own and is left. A file of a kind this
writing does not make is kept and stays on the list.

- `string $folder`: The export's folder.
- `list<array<string, string|int>> $rows`: The rows, each with every column of LEXBUNKER_MANIFEST_COLUMNS in that order; the rows kept from the list before are added to them.
- `string[] $keep`: The kinds of file this writing does not make, whose rows and files stay.
- Returns `bool`: Whether both were written.

### lexbunker_manifest_names()

```php
function lexbunker_manifest_names( string $folder ): array
```

The names of the files in a folder that an export wrote there, by its
list: what the import passes over when the folder is inside a case's.

- `string $folder`: The folder.
- Returns `array<string, true>`: The names, in small letters; none for a folder no export wrote in.

### lexbunker_export_folder()

```php
function lexbunker_export_folder( int $case_id, array $who )
```

Where a case's mail is written out when no folder is named:
`Correspondence` in the case's own folder, under the address asked for
("sam@example.com", "example.com" for a whole domain, several joined with
" + "), or "All mail" when none was. A case limited to an index number
(lexbunker_import_folder()) has a folder of its own in `Correspondence`,
named for the number, as the folder may be the case of another number too.

- `int $case_id`: The case.
- `string[] $who`: The addresses and domains asked for.
- Returns `string|WP_Error`: The folder's path.

### lexbunker_mail_section()

```php
function lexbunker_mail_section( array $paper, string $raw ): array
```

A message as a section of a PDF (lexbunker_pdf_write()): who it is from
and to, when it was sent on the mail clock, its subject, the names of what
was attached, and then its words as the sender wrote them.

- `array $paper`: The message, as lexbunker_case_mail() gives it.
- `string $raw`: The message as it was sent.
- Returns `array{title: string, head: list<string>, body: string}`

### lexbunker_mail_export()

```php
function lexbunker_mail_export( int $case_id, string $folder = '', array $who = array(), bool $combined = false, bool $inline = false )
```

Writes a case's mail out for an exhibit, the oldest message first: each
message as a PDF (who it is from and to, when, its subject, what was
attached, its words) with the message itself beside it as `.eml`; every
file attached to them (lexbunker_mail_extract()); when asked, one PDF of
all the messages with a bookmark for each; and the list of all of it.

A message's two files are named as its attachments are, with its subject:
"2031-03-10 1432 1a2b3c4d Hearing on the motion.pdf". The list has a row
for each file written, of a `kind`: `message`, `original`, `attachment`
or `combined`. A PDF that could not draw some of a message's characters
says how many in its row's `note`; the `.eml` beside it has them all.

- `int $case_id`: The case.
- `string $folder`: The folder to write into; '' for the case's own (lexbunker_export_folder()).
- `string[] $who`: Only the messages from, to or copied to these addresses and domains; none for every message.
- `bool $combined`: Whether one PDF of all the messages is written too.
- `bool $inline`: Whether the pictures set among a message's words are written too.
- Returns `array{folder: string, messages: int, written: int, errors: int, rows: list<array<string, string|int>>}|WP_Error`

