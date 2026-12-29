_Generated from the code by `node bin/docs.mjs`. To change this page, change the comment in the code and run it again._

# includes/nyscef.php

NYSCEF's Document List: the court's own list of a case's papers.

A New York case folder holds the list as a PDF beside the papers. It says
what a download's name and stamp do not: each paper's type in full, who
filed it, the motion it is under, and the day NYSCEF received it.

## Constants

### LEXBUNKER_NYSCEF_STATUSES

```php
const LEXBUNKER_NYSCEF_STATUSES = 'Processed|Returned For Correction|Deleted|Error';
```

The statuses NYSCEF prints, as it prints them.

### LEXBUNKER_NYSCEF_DAY

```php
const LEXBUNKER_NYSCEF_DAY = '\d{1,2}\/\d{1,2}\/\d{4}';
```

A day as the list writes it.

### LEXBUNKER_NYSCEF_COURT_USER

```php
const LEXBUNKER_NYSCEF_COURT_USER = 'court user';
```

NYSCEF credits a filing with no attorney login to "Court User": an order
the court entered itself, or a bounced paper the clerk sent back.

### LEXBUNKER_NYSCEF_DAY_REACH

```php
const LEXBUNKER_NYSCEF_DAY_REACH = 32;
```

How far left of the "Filed By" column, in characters, a received date may sit and still be the Date Received column.

### LEXBUNKER_NYSCEF_FILER_SLACK

```php
const LEXBUNKER_NYSCEF_FILER_SLACK = 6;
```

How far left of the "Filed By" column, in characters, a filer's name that wraps onto a second line may start.

### LEXBUNKER_NYSCEF_HEADING_LINES

```php
const LEXBUNKER_NYSCEF_HEADING_LINES = 14;
```

How many of a first page's lines, blank ones not counted, the list's heading and the head of its table sit within.

### LEXBUNKER_NYSCEF_INDEX_LABEL

```php
const LEXBUNKER_NYSCEF_INDEX_LABEL = 'Index\s*#\s*:?';
```

What stands before the index number in a Document List's heading, "Index # I2099000123", with or without the colon; a pattern, to be put in another.

## Functions

### lexbunker_is_nyscef_list()

```php
function lexbunker_is_nyscef_list( string $text ): bool
```

Whether a PDF's first page is NYSCEF's Document List, by its heading.

Laid out in columns the heading is one line, "NYSCEF" and "Document List"
at either side of it. Read as plain text, as a first page is, the two
come on lines of their own with the court's name, the caption and the
judge between them. Either way the table's head, "Doc#", follows close
behind, which a paper that only mentions the list does not have.

- `string $text`: The words on the PDF's first page.
- Returns `bool`

### lexbunker_nyscef_list_index()

```php
function lexbunker_nyscef_list_index( string $first ): string
```

The index number a Document List's heading gives, as it is printed there.

The heading's line is "Index # I2099000123    Created on: 10/01/2024",
the line lexbunker_read_nyscef_list() leaves out of the table, and it is
found as that does, by its label and the "Created on:" after the number.
A first page read as plain text can put the number on a line of its own
under the label and the date elsewhere; then it is what follows the label.

- `string $first`: The words on the list's first page.
- Returns `string`: The number as printed, or '' when the heading gives none.

### lexbunker_read_nyscef_list()

```php
function lexbunker_read_nyscef_list( string $text ): array
```

The Document List's text as rows keyed by document number: the type alone,
the day NYSCEF received the paper (yyyy-mm-dd), its motion number (0 when
it is under none), its filer, its status as NYSCEF prints it ('' when the
text gives none), and the note printed under its type.

Entries are found by their numbers. The list runs in document order, and
"Deleted" and "Error" placeholder rows keep their numbers; the loop says
how a number inside a paper's own text (a year, a statute citation) is kept
from opening an entry. Three shapes of text are read: the columns poppler
lays out (padded with spaces), the cells the bundled parser separates with
tabs, and the page's text pasted (single spaces).

- `string $text`: The list's text, every page of it.
- Returns `array<int, array{title: string, filed: string, motion: int, filer: string, status: string, note: string}>`

### lexbunker_nyscef_whole_status()

```php
function lexbunker_nyscef_whole_status( array $lines ): array
```

An entry's lines with its status written whole. "Returned For Correction"
wraps inside the Status column: "Returned For" stays beside the received
date and "Correction" lands on the entry's next line, after whatever that
line holds of the type or the note. It is taken from there and put back
where the status is.

- `string[] $lines`: An entry's lines, each without its filer, its cells still apart.
- Returns `string[]`

### lexbunker_nyscef_parts()

```php
function lexbunker_nyscef_parts( string $entry ): array
```

An entry told apart: its type, with the status, the date and the motion
number still in it, and the note printed under the type.

The note is what follows the received date. A type long enough to wrap
lands its tail there too, and the motion number ends the type, so the note
is what follows the number. The tail of a type is in capitals, as every
type is: words in small letters ahead of a number are a note the number was
written into ("Signed (Motion #5)"), and the type ended on its first line.

- `string $entry`: An entry's lines joined into one.
- Returns `array{type: string, note: string}`

### lexbunker_nyscef_noted_motion()

```php
function lexbunker_nyscef_noted_motion( string $note ): int
```

The motion a note names when the entry's type names none: "Decision and
Order Motion #3", as a clerk describes an order filed under no motion. 0
when the note names no motion, or more than one.

- `string $note`: The note printed under an entry's type.
- Returns `int`

### lexbunker_nyscef_filer_piece()

```php
function lexbunker_nyscef_filer_piece( string $line, int $col ): string
```

The part of a line that sits in the "Filed By" column, or '' when the text
has no columns.

Laid out in columns: the text after the received date when the date is
where the Date Received column is, else whatever extends past the column's
start (a wrapped "Pro Se)"). Cells separated by tabs: the text after the
status and its date, else the last cell of a line that wraps a row, unless
that cell is the second half of a wrapped status.

- `string $line`: One line of the list.
- `int $col`: Where the "Filed By" column starts, in characters; 0 when the text has no columns.
- Returns `string`

### lexbunker_nyscef_type()

```php
function lexbunker_nyscef_type( string $title ): string
```

The document type alone, out of an entry's joined lines: the parenthetical
motion number, the status and date printed on the same line, and
correction marks come off.

- `string $title`: An entry's lines joined into one.
- Returns `string`

### lexbunker_nyscef_filer()

```php
function lexbunker_nyscef_filer( string $filer, string $status, string $title ): string
```

The filer of an entry as NYSCEF printed it. NYSCEF credits a bounced paper
to the clerk who bounced it, which says nothing about who filed it, unless
it is the court's own paper (an order sent back for a corrected caption).

- `string $filer`: The filer as the list printed it.
- `string $status`: The entry's status when it is "Returned For Correction"; '' otherwise.
- `string $title`: An entry's lines joined into one.
- Returns `string`

