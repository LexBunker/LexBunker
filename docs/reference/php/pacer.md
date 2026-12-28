_Generated from the code by `node bin/docs.mjs`. To change this page, change the comment in the code and run it again._

# includes/pacer.php

PACER's Docket Report: a federal court's own list of a case's entries.

A federal case folder holds the docket sheet as a PDF beside the papers.
Its table has three columns: Filing Date, # and Docket Text. The sheet
says what a paper's stamp does not: what each entry is, the earlier
entries it relates to, and the motion each is under.

Three shapes of text are read: the columns poppler lays out (padded with
spaces), the cells the bundled parser separates with tabs, and poppler's
plain text, which puts every cell on a line of its own.

## Constants

### LEXBUNKER_PACER_DASHES

```php
const LEXBUNKER_PACER_DASHES = array( "\u{2212}", "\u{2013}", "\u{2014}", "\u{2010}", "\u{2011}" );
```

The dashes a PDF's text layer uses where CM/ECF printed a hyphen.

### LEXBUNKER_PACER_QUOTES

```php
const LEXBUNKER_PACER_QUOTES = array( "\u{2018}", "\u{2019}" );
```

The curly apostrophes a PDF's standard font gives back for a typed one ("Trustee's").

### LEXBUNKER_PACER_DAY

```php
const LEXBUNKER_PACER_DAY = '\d{1,2}\/\d{1,2}\/\d{4}';
```

A day as the docket writes it.

### LEXBUNKER_PACER_PAGES_RE

```php
const LEXBUNKER_PACER_PAGES_RE = '\(\d+\s+pgs?(?:;\s*\d+\s+docs?)?\)';
```

The page count CM/ECF prints under an entry's number when the entry has a paper: "(48 pgs)", "(3 pgs; 2 docs)".

### LEXBUNKER_PACER_COLUMN_SLACK

```php
const LEXBUNKER_PACER_COLUMN_SLACK = 6;
```

How far from the "#" column a number may sit and still be an entry's.

### LEXBUNKER_PACER_PAGES_SLACK

```php
const LEXBUNKER_PACER_PAGES_SLACK = 12;
```

How far past the "#" column a page count may start and still be the entry's own, not words in its text.

### LEXBUNKER_PACER_DATE_INDENT

```php
const LEXBUNKER_PACER_DATE_INDENT = 8;
```

Leading spaces a filing date may have and still be in the date column.

### LEXBUNKER_PACER_LONG_TYPE

```php
const LEXBUNKER_PACER_LONG_TYPE = 80;
```

A type longer than this that names itself before a colon is what precedes the colon.

### LEXBUNKER_PACER_EDGES

```php
const LEXBUNKER_PACER_EDGES = " .,;:-\t";
```

The characters trimmed off the ends of a type.

### LEXBUNKER_PACER_ROLES_RE

```php
const LEXBUNKER_PACER_ROLES_RE = 'Counter[\s-]?Claimant|Counter[\s-]?Defendant|Joint Debtor|Debtor In Possession|Debtor|Assistant U\.?\s?S\.? Trustee|U\.?\s?S\.? Trustee|Chapter \d+ Trustee|Trustee|Creditor|Plaintiff|Defendant|Petitioner|Respondent|Interested Party|Intervenor';
```

The roles a docket names a filer by.

### LEXBUNKER_PACER_LOGIN_RE

```php
const LEXBUNKER_PACER_LOGIN_RE = '[A-Z][A-Za-z\'\-]+,\s*[A-Z][a-z][A-Za-z\'\-]*';
```

The CM/ECF login of a lawyer or trustee who entered a paper, as the docket prints it in parentheses: "Roe, Richard". A clerk's is initials.

### LEXBUNKER_PACER_CITED_RE

```php
const LEXBUNKER_PACER_CITED_RE = '(?:\d{1,6}(?:,|\s+and)?\s+)+(?=(?-i:[A-Z]))';
```

The ECF numbers a district entry cites, one or a run ("17", "22 23", "45, 46", "45 and 46"), up to the capitalised name of what they are.

### LEXBUNKER_PACER_DECIDING_VERBS

```php
const LEXBUNKER_PACER_DECIDING_VERBS = 'granting|denying|terminating|striking|vacating|withdrawing|mooting|approving|sustaining|overruling|finding\s+as\s+moot';
```

The verbs a district order uses on the papers it names.

### LEXBUNKER_PACER_RULING_RE

```php
const LEXBUNKER_PACER_RULING_RE = '\b(?:' . LEXBUNKER_PACER_DECIDING_VERBS . '|adopting|referring)(?:\s+(?:in\s+part|as\s+(?:modified|moot|unopposed)|with(?:out)?\s+prejudice))*';
```

The words a district order rules with, just before the papers it rules on; adopting or referring cites without deciding.

### LEXBUNKER_PACER_NUMBERS_RE

```php
const LEXBUNKER_PACER_NUMBERS_RE = '\d{1,6}(?:\s*(?:,|&|\band\b)\s*(?:and\s+)?\d{1,6})*(?![\d\/:]|\.\d)';
```

A run of ECF numbers in an order's own sentence ("21, 22, 23", "45 and 46"), and not a date, a time or a figure.

### LEXBUNKER_PACER_MOTIONS_NAMED_RE

```php
const LEXBUNKER_PACER_MOTIONS_NAMED_RE = '(?:(?:all|the|any)\s+)?(?:(?:remaining|pending|other|outstanding)\s+)*motions?\s+(?:(?:at|ECF|Dkt\.?|Docket|Nos?\.?)\s*)*';
```

The words that say the numbers after a ruling are motions.

### LEXBUNKER_PACER_RULED_RE

```php
const LEXBUNKER_PACER_RULED_RE = '(?:hereby\s+)?(?:deemed\s+|administratively\s+)?(?:granted|denied|terminated|stricken|struck|vacated|withdrawn|mooted|moot|sustained|overruled|approved)\b';
```

How a text order says a numbered motion came out, after its number.

### LEXBUNKER_PACER_RULED_NUMBERS_RE

```php
const LEXBUNKER_PACER_RULED_NUMBERS_RE = '(?<![\d\/:.$])\b(' . LEXBUNKER_PACER_NUMBERS_RE . ')\s+(?:is|are)\s+' . LEXBUNKER_PACER_RULED_RE;
```

Numbers, then how they came out: "9 is GRANTED". The numbers are its one group.

### LEXBUNKER_PACER_MOTION_QUALIFIERS_RE

```php
const LEXBUNKER_PACER_MOTION_QUALIFIERS_RE = 'FIRST|SECOND|THIRD|FOURTH|FIFTH|SIXTH|EMERGENCY|EXPEDITED|EX PARTE|RENEWED|JOINT|CONSENT|AMENDED|SUPPLEMENTAL|CORRECTED|GENERIC';
```

The words that qualify a motion without changing what it is.

### LEXBUNKER_PACER_ORDINALS_RE

```php
const LEXBUNKER_PACER_ORDINALS_RE = 'FIRST|SECOND|THIRD|FOURTH|FIFTH|SIXTH';
```

The count a docket puts before an amended motion.

### LEXBUNKER_PACER_OUTCOMES_RE

```php
const LEXBUNKER_PACER_OUTCOMES_RE = 'GRANTED|DENIED|DISMISSED|WITHDRAWN|MOOT|SUSTAINED|OVERRULED|APPROVED';
```

The words a hearing's docket entry reports its outcome with.

## Functions

### lexbunker_is_pacer_docket()

```php
function lexbunker_is_pacer_docket( string $text ): bool
```

Whether a PDF's text is a CM/ECF docket sheet, by the case PACER heads one with.

- `string $text`: The words on the PDF's first page.
- Returns `bool`

### lexbunker_read_pacer_docket()

```php
function lexbunker_read_pacer_docket( string $text ): array
```

The docket sheet's text as entries keyed by ECF number: the docket text on
one line without its closing "(Entered: …)", the day the entry was filed
and the day it was entered (yyyy-mm-dd, '' when the sheet does not say),
the earlier entries it relates to, and the motion it is under (its own
number when it brings one, 0 when it is under none).

An entry with no paper (a text event) has a number like any other.

- `string $text`: The sheet's text, every page of it.
- Returns `array<int, array{title: string, filed: string, entered: string, related: list<int>, motion: int}>`

### lexbunker_pacer_sheet()

```php
function lexbunker_pacer_sheet( string $text ): array
```

The sheet's parties and the rows of its table, as printed.

The head above the table names each party, the role on one line and the
name on the next. A row opens at a number in the "#" column higher than
the last one; every line up to the next number is the row's. `loose` holds
the filing dates printed before the first row.

What the browser printed on every page is passed over: the line with the
time of printing and the page's title, the address, and the page count.
The sheet ends at PACER's receipt.

- `string $text`: The sheet's text, every page of it.
- Returns `array{parties: list<array{role: string, name: string}>, rows: list<array{number: int, dates: list<string>, pages: bool, text: list<string>}>, loose: list<string>}`

### lexbunker_pacer_party()

```php
function lexbunker_pacer_party( array $parties, string $line ): array
```

The parties so far, with what a line of the sheet's head adds: a role on
a line of its own opens a party, and the next line names them. A party's
lawyer is printed beside them ("represented by …") and is not their name.

- `list<array{role: string, name: string}> $parties`: The parties found so far.
- `string $line`: One line of the sheet's head.
- Returns `list<array{role: string, name: string}>`

### lexbunker_pacer_cells()

```php
function lexbunker_pacer_cells( string $line, int $hash, int $after ): array
```

What one line of the table holds: a filing date (yyyy-mm-dd), whether it
has the page count of a paper, the number of an entry it opens (0 when it
opens none), and the docket text left.

A number opens an entry only when it is higher than the last entry's, so a
number in an entry's own text opens nothing.

- `string $line`: One line of the table.
- `int $hash`: Where the "#" column starts, in characters; 0 when the text has no columns.
- `int $after`: The number of the last entry opened; 0 before the first.
- Returns `array{date: string, pages: bool, number: int, text: string}`

### lexbunker_pacer_column_cells()

```php
function lexbunker_pacer_column_cells( string $line, int $hash, int $after ): array
```

A line laid out in columns. The date is at the left margin, the number
sits under the "#" with the page count under it, and a wrapped line of
text is indented past both. The date and the page count land on whichever
line of the entry the print put them.

- `string $line`: One line of the table.
- `int $hash`: Where the "#" column starts, in characters.
- `int $after`: The number of the last entry opened; 0 before the first.
- Returns `array{date: string, pages: bool, number: int, text: string}`

### lexbunker_pacer_loose_cells()

```php
function lexbunker_pacer_loose_cells( string $line, int $after ): array
```

A line with no columns: its cells are separated by tabs, or it is one cell
alone. The date, the number and the page count are each a whole cell, in
that order, ahead of the text; a date or a number inside a line of text is
the text's own.

- `string $line`: One line of the table.
- `int $after`: The number of the last entry opened; 0 before the first.
- Returns `array{date: string, pages: bool, number: int, text: string}`

### lexbunker_pacer_filed()

```php
function lexbunker_pacer_filed( array $rows, array $loose ): array
```

The day each row was filed, in the rows' order.

Where the text keeps a row together, a row's date is on one of its lines.
Plain text does not: it prints the Filing Date cells apart from their
rows, still in the rows' order. So when a date came before the first row
or a row holds two, the dates are dealt out in order, and only when the
sheet printed exactly one for every row. Otherwise no row is dated.

- `list<array{dates: list<string>}> $rows`: The rows of the table, each with the dates printed on its lines.
- `string[] $loose`: The dates printed before the first row.
- Returns `list<string>`

### lexbunker_pacer_flat()

```php
function lexbunker_pacer_flat( string $text ): string
```

One space for any run of whitespace, trimmed.

- `string $text`: The text.
- Returns `string`

### lexbunker_pacer_entry_type()

```php
function lexbunker_pacer_entry_type( string $text, array $parties = array() ): string
```

What a docket entry is, from its text: the words before the docket starts
saying who filed it, what it relates to, or when it was signed. A hearing
entry keeps its outcome ("Hearing Held - Denied"). A ruling keeps its verb
and loses the numbers: "ORDER by Judge Jane Q. Doe DENYING". A plain "by"
ends a type only before the name of one of the docket's parties.

- `string $text`: The entry's docket text.
- `list<array{role: string, name: string}> $parties`: From the sheet's head.
- Returns `string`

### lexbunker_pacer_related()

```php
function lexbunker_pacer_related( string $text, int $number ): array
```

The earlier entries an entry relates to: "(RE: related doc(s) 27 Generic
Motion, 64 Response …)", "(related documents 12 …)", "Related document(s)
15 …", "(re: Doc# 1 …)". A district court cites by "re" and by the ruling:
"(re 68 MOTION to Dismiss )", "DENYING 70 Motion", "TERMINATING Remaining
Motions 21, 22, 23", "9 is GRANTED". Only numbers lower than the entry's
own; a docket only ever looks back.

- `string $text`: The entry's docket text.
- `int $number`: The entry's own ECF number.
- Returns `list<int>`

### lexbunker_pacer_motion()

```php
function lexbunker_pacer_motion( int $number, string $type, array $related, array $entries ): int
```

The motion an entry is under. A motion or application is its own, by its
ECF number, and so is an amended motion that asks for something by name.
Anything else is under the motion of the first entry it relates to that
has one (a response, the order, the certificate of mailing for the
order), or under none: 0. An amended motion with nothing to amend on this
docket stands on its own.

- `int $number`: The entry's ECF number.
- `string $type`: What the entry is, as lexbunker_pacer_entry_type() gives it.
- `int[] $related`: The entries it relates to.
- `array<int, array{motion: int}> $entries`: The entries before it, their motions set.
- Returns `int`

### lexbunker_pacer_motion_relief()

```php
function lexbunker_pacer_motion_relief( string $type ): string
```

The relief a motion's type asks for, with the words that only qualify it
stripped and the rest folded flat: "AMENDED MOTION to Dismiss" and "MOTION
to Dismiss" both come to "to dismiss". Empty when the type brings no
motion, or brings one without saying what for ("Amended Motion").

- `string $type`: What the entry is, as lexbunker_pacer_entry_type() gives it.
- Returns `string`

### lexbunker_pacer_amends_motion()

```php
function lexbunker_pacer_amends_motion( string $type ): bool
```

Whether a docket type brings a motion asked again: "AMENDED MOTION to
Dismiss", "Second Amended Motion for Summary Judgment". An amended motion
that names no relief of its own ("Amended Motion") says only that a paper
was filed again, and stays in the thread of the motion it amends.

- `string $type`: What the entry is, as lexbunker_pacer_entry_type() gives it.
- Returns `bool`

