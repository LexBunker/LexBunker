_Generated from the code by `node bin/docs.mjs`. To change this page, change the comment in the code and run it again._

# includes/record.php

The record: what WordPress keeps about a case.

A case is a term (lexbunker_case) that remembers its folder. A paper is a
post (lexbunker_paper) that remembers the PDF it stands for; the PDF stays
where it is and is never copied. A mail message a person added to the
case is a paper too, and the one thing that is copied: the message, and
the PDFs sent with it, into a folder of the site's own (includes/mail.php). The words on each page live in one table,
a row per page, so a search answers with the page and a list never loads
text.

## Constants

### LEXBUNKER_PAPER

```php
const LEXBUNKER_PAPER = 'lexbunker_paper';
```

The post type of a paper: one PDF in a case's folder.

### LEXBUNKER_CASE

```php
const LEXBUNKER_CASE = 'lexbunker_case';
```

The taxonomy whose terms are the cases; a paper is in the case whose folder holds its PDF.

### LEXBUNKER_SCHEMA

```php
const LEXBUNKER_SCHEMA = '4';
```

The version of what the record keeps, held in the option `lexbunker_schema`.
Bumped when the pages table changes shape or a paper keeps something new
about its pages; lexbunker_install() runs again on the next load.

### LEXBUNKER_READ_TEXT

```php
const LEXBUNKER_READ_TEXT = 'text';
```

A page's source when its words are the PDF's own text layer: the court's text, never changed.

### LEXBUNKER_READ_OCR

```php
const LEXBUNKER_READ_OCR = 'ocr';
```

A page's source when it is a scan, with no text layer or with the court's stamp for one, and OCR read its words.

### LEXBUNKER_READ_NONE

```php
const LEXBUNKER_READ_NONE = 'none';
```

A page's source when it is a scan and nothing has read it yet: its words are none, or the court's stamp alone.

### LEXBUNKER_READ_EDITED

```php
const LEXBUNKER_READ_EDITED = 'edited';
```

A page's source when OCR read it and a person then corrected the words (includes/words.php).

### LEXBUNKER_KIND_TRANSCRIPT

```php
const LEXBUNKER_KIND_TRANSCRIPT = 'transcript';
```

A paper's kind when its pages are a court reporter's transcript (includes/transcript.php).

### LEXBUNKER_KIND_MAIL

```php
const LEXBUNKER_KIND_MAIL = 'mail';
```

A paper's kind when it is a mail message a person added to the case (includes/mail.php).

### LEXBUNKER_FOLD_TURN

```php
const LEXBUNKER_FOLD_TURN = 60;
```

How long a load holds the turn to fold, in seconds, if it never gives it back.

### LEXBUNKER_FOLD_MANY

```php
const LEXBUNKER_FOLD_MANY = "\n\f\f\n";
```

What ends the folded copy of a page on which two or more broken lines are followed by what may be a transcript's line number: a figure broken across both can be read too many ways to keep each, so a search for figures reads such a page itself.

### LEXBUNKER_FOLD_SECONDS

```php
const LEXBUNKER_FOLD_SECONDS = 2.0;
```

How long one load of the site spends folding the pages written before a search had its own copy of them.

### LEXBUNKER_FOLD_BATCH

```php
const LEXBUNKER_FOLD_BATCH = 50;
```

How many pages are read at a time to be folded.

### LEXBUNKER_FOLD_BREAK

```php
const LEXBUNKER_FOLD_BREAK = '-\h*\n[\h>]*';
```

What a line's end is, with what may stand before a word that was broken there: spaces after the hyphen, and at the next line's start spaces and the ">" of a quoted reply.

### LEXBUNKER_FOLD_NUMBER

```php
const LEXBUNKER_FOLD_NUMBER = '\d{1,2}(?=\s)';
```

What may be a transcript's line number after a broken line, as lexbunker_search_pattern() takes one.

### LEXBUNKER_FIRST_PAGES_BATCH

```php
const LEXBUNKER_FIRST_PAGES_BATCH = 2000;
```

How many papers' first pages are asked for in one query.

## Functions

### lexbunker_pages_table()

```php
function lexbunker_pages_table(): string
```

The name of the table that holds the words on each page, with this site's prefix.

- Returns `string`

### lexbunker_pages_columns()

```php
function lexbunker_pages_columns(): array
```

The columns of the pages table, in order: how each is declared and what it
holds. A row is one page of one paper, and the two columns that name it,
`paper_id` and `page`, are the table's key.

- Returns `array<string, array{sql: string, description: string}>`

### lexbunker_install()

```php
function lexbunker_install(): void
```

Makes the pages table, or brings it to its present shape, and records the
schema version. Runs when the plugin is activated and whenever
LEXBUNKER_SCHEMA is newer than the version the site recorded.

### lexbunker_maybe_install()

```php
function lexbunker_maybe_install(): void
```

Runs lexbunker_install() when the record's shape is newer than the one this site recorded.

### lexbunker_folds()

```php
function lexbunker_folds(): bool
```

Whether pages have a folded copy on this site: the record is in this
version's shape, so the column is there, and PHP can fold a letter's case
(the mbstring extension itself; a stand-in for it has no simple folding).
Where it is false a search looks through the pages as they are.

- Returns `bool`

### lexbunker_fold()

```php
function lexbunker_fold( string $body ): string
```

A page's words as a search looks through them: every letter in the one
case a search in any case finds (as the `i` of a pattern does), and, for a
page with a word broken by a hyphen at a line's end, the words again with
the broken ones joined, and once more with what may be a transcript's
line number taken from between the halves. The words as they are stay first, so
nothing on the page is lost to the joining: a search's run of letters or
figures that the page's pattern (lexbunker_search_pattern()) can find is
in what this gives.

- `string $body`: The page's words.
- Returns `string`

### lexbunker_fold_asks()

```php
function lexbunker_fold_asks( string $run ): array
```

What a search asks the folded copy for, to find a run of letters and
figures: each stretch of two or more letters, and each of two or more
figures, on its own. A stretch of letters broken across lines is in one
of the copy's forms however it was broken; a stretch of figures is too,
unless it was broken at two line numbers, which LEXBUNKER_FOLD_MANY
marks.

- `string $run`: The run, as the query has it.
- Returns `list<array{0: string, 1: bool}>`: Each stretch, folded, and whether it is of figures.

### lexbunker_write_page()

```php
function lexbunker_write_page( int $paper_id, int $page, array $fields, bool $whole = false ): void
```

Writes a page, and with its words the copy of them a search looks through
(lexbunker_fold()). Every writing of a page's words goes through here, so
the two cannot differ.

- `int $paper_id`: The paper.
- `int $page`: The page, the first being 1.
- `array<string, string|null> $fields`: The columns to write: `source`, `body`, `original`.
- `bool $whole`: Whether the page is written over whatever row it had, with every column not given left at its default; otherwise only the columns given change, on a row that is there.

### lexbunker_fold_waiting()

```php
function lexbunker_fold_waiting( float $seconds ): int
```

Folds pages written before a search had its own copy of them, for as long
as `$seconds`, and says how many still wait. A page written meanwhile has
its copy already and is left alone.

- `float $seconds`: How long to go on.
- Returns `int`: How many pages still have no copy; -1 where the database could not say.

### lexbunker_case_meta()

```php
function lexbunker_case_meta(): array
```

What a case keeps beside its name, by term meta key: the key's type and
what it holds. Every one is set when the case is made from its folder
(lexbunker_case_for_folder() in includes/import.php), except `only`,
`lists` and `passed`, which only a case limited to an index number keeps
(includes/downloads.php); `defendant` is read again each time the folder
is (lexbunker_case_defendant()), and `court` and `number`, where the
files' names gave neither, are told by the header on a paper when it is
read (lexbunker_case_from_stamp()).

- Returns `array<string, array{type: string, description: string}>`

### lexbunker_paper_meta()

```php
function lexbunker_paper_meta(): array
```

What a paper keeps beside its title, by post meta key: the key's type and
what it holds. Nothing here is a guess: each value comes from the file,
its name, the stamp on its first page, or the court's own list.

- Returns `array<string, array{type: string, description: string}>`

### lexbunker_register_record()

```php
function lexbunker_register_record(): void
```

Tells WordPress what the record is made of: the paper post type, the case
taxonomy, and the meta keys of each with what they hold. Neither is public
or in WordPress's own REST routes; the plugin's routes and tools are the
only way in.

### lexbunker_forget_pages()

```php
function lexbunker_forget_pages( int $post_id ): void
```

A deleted paper takes its pages with it: their rows leave the pages table. The PDF is not touched.

- `int $post_id`: The post being deleted.

### lexbunker_cases()

```php
function lexbunker_cases(): array
```

Every case, by name.

- Returns `list<array{id: int, slug: string, name: string, court: string, number: string, folder: string, only: string, passed: int, papers: int, listed: bool}>`

### lexbunker_case_row()

```php
function lexbunker_case_row( WP_Term $term ): array
```

A case as the record keeps it: its name, its court, its case number, its
folder, the index number it is limited to (`only`, '' for a case of the
whole folder) and how many PDFs it passed over, how many papers it has,
and whether its folder holds the court's own list (`listed`).

- `WP_Term $term`: The case's term.
- Returns `array{id: int, slug: string, name: string, court: string, number: string, folder: string, only: string, passed: int, papers: int, listed: bool}`

### lexbunker_find_case()

```php
function lexbunker_find_case( string $said = '' ): ?array
```

The case a caller means: by id, slug, name or case number. With nothing
said and one case on the site, that case. Words that name more than one
case (lexbunker_cases_named()) mean none: one of them is never taken for
the others.

- `string $said`: What the caller called the case: its id, slug, name or case number.
- Returns `array{id: int, slug: string, name: string, court: string, number: string, folder: string, only: string, passed: int, papers: int, listed: bool}|null`

### lexbunker_cases_named()

```php
function lexbunker_cases_named( string $said ): array
```

The cases a caller's words name: the one whose id or slug they are, and
failing that every case with that name or case number. More than one
case may have either: a folder holds a case for each of several index
numbers that may be captioned alike, and a case number may be read from
a folder of downloads and again from a folder of its own.

- `string $said`: What the caller called the case.
- Returns `list<array{id: int, slug: string, name: string, court: string, number: string, folder: string, only: string, passed: int, papers: int, listed: bool}>`

### lexbunker_case_choices()

```php
function lexbunker_case_choices( array $cases ): string
```

Cases as a person chooses between them, in a sentence: each case's name, and
for a case that shares its name or case number with another the id and the
number that tell them apart (the index number a case is limited to, else
its case number); the id is what to say to mean it. The folder is left
out: this is what an agent is told, and where on this computer a case's
PDFs are kept is not for it to learn.

- `array<int, array{id: int, slug: string, name: string, number: string, only: string}> $cases`: The cases to choose between.
- Returns `string`

### lexbunker_paper_ids()

```php
function lexbunker_paper_ids( int $case_id, string $meta_key = '' ): array
```

The ids of a case's papers, oldest in the record first, which is the
order their files have in the folder.

- `int $case_id`: The case.
- `string $meta_key`: Only the papers that keep something under this key, when given.
- Returns `list<int>`

### lexbunker_prime_papers()

```php
function lexbunker_prime_papers( int $case_id, array $ids ): void
```

Fetches papers of a case and all their meta into WordPress's own caches,
as _prime_post_caches() does with its meta, so a list of the case's papers
asks the site nothing more. The rows are found by the case's term, not by
a list of the papers' ids: on the SQLite database WordPress runs on in
Playground, a list of hundreds of ids took longer to read than the rows
did. What is cached is what core would cache, in the same shape, so every
later get_post() and get_post_meta() answers as it would, and core clears
it on every write to a paper.

- `int $case_id`: The case.
- `int[] $ids`: Its papers to fetch, as lexbunker_paper_ids() gives them.

### lexbunker_papers()

```php
function lexbunker_papers( int $case_id, bool $gone = false ): array
```

A case's papers in the court's order: numbered papers by number, an
attachment after the entry it is attached to, then the folder's other
files by name, then the mail added to the case, oldest first. The papers are those the folder holds: one whose file had
left it when the folder was last read (`gone`) is kept in the record and
left out here, so the tools, search and the command line answer from the
folder as it is. The file explorer's list asks for them too, and shows
each as a file not found.

- `int $case_id`: The case.
- `bool $gone`: Whether to list the papers whose files have left the folder as well.
- Returns `list<array>`: Each as lexbunker_paper_row() gives it.

### lexbunker_meta_of()

```php
function lexbunker_meta_of( int $id ): Closure
```

Reads a paper's meta as get_post_meta( $id, $key, true ) would, from one
fetch of all of it: a list of hundreds of papers reads each key of each
paper, and asking WordPress once a key took longer than the rest of the
list. A key the paper does not have reads as '', as it does there, since
no meta of a paper is registered with a default. Where something filters
how meta is read, each key is asked of WordPress.

- `int $id`: The paper.
- Returns `Closure(string):`: mixed

### lexbunker_paper_row()

```php
function lexbunker_paper_row( int $id, ?string $court = null, ?array $given = null ): array
```

A paper as the record keeps it. Its filed date is the stamp's; a paper
with no stamp (a scan) takes the day the court's list says it was received.
`unread`, `ocr` and `edited` count its pages by how they were read
(lexbunker_tally_paper()); a page counted in none of them has the court's
own text. `aside` counts the corrections its file was read again without,
which can be put back (lexbunker_set_aside()). `waiting` is a paper listed from its file's name whose file has
not been read as it now is (includes/import.php). `again` is a waiting
paper that has been read before, by an older reader than this one
(`LEXBUNKER_READER`): the pages it was given stay in the record, and are
searched and quoted, until the newer reader has gone through it. `gone` is a paper whose
file had left the folder when the folder was last read
(lexbunker_mark_gone()); `missing` is that, or a file that cannot be read
at this moment. `failed` is a paper whose file could not be opened the
last time it was tried (lexbunker_unopened_paper()). `not_pdf` is a file
named as a PDF that holds something else, which no reader can open. `kind`
is `transcript` for a court reporter's transcript and empty for any other
paper, `hearing` the day a transcript's hearing was held, and `dated`
where that day was read: `cover`, or `name` for a cover that writes no day
and a file named for one. `paper_kind` is what the paper is, from the
fixed list in includes/kind.php, and `kind_source` where that came from
(lexbunker_paper_kind()); both are empty for a paper nothing gives a kind.
`kind` is not that: it is only what the reader made of the file.
`trial` is whether the paper is in the Trial set (includes/trial.php),
null for a paper that has no place in it, and `trial_source` why:
`kind`, or `person` for a paper a person added or took out.

A mail message (`kind` is `mail`) has no document number and is dated by
the day it was sent; `mail` is what it says of itself
(lexbunker_mail_envelope() in includes/mail.php) and null on any other
paper. A PDF that came attached to one has no number either, whatever a
stamp on it says, since it is not the court's copy; `mail_of` is the
message's paper, and 0 on any other paper.

- `int $id`: The paper.
- `string|null $court`: The court of its case, when the caller knows it; looked up otherwise.
- `array|null $given`: What its case gives its papers' kinds (lexbunker_kind_given()), when the caller has it; looked up otherwise.
- Returns `array{id: int, number: int|string|null, cite: string, title: string, filed: string, motion: int|null, filer: string, kind: string, paper_kind: string, kind_source: string, trial: bool|null, trial_source: string, hearing: string, dated: string, mail: array|null, mail_of: int, pages: int, unread: int, ocr: int, edited: int, aside: int, waiting: bool, again: bool, file: string, gone: bool, missing: bool, failed: bool, not_pdf: bool}`

### lexbunker_paper_court()

```php
function lexbunker_paper_court( int $paper_id ): string
```

The court of the case a paper is in: 'nyscef', 'pacer', or '' when neither its folder's names nor a header on its papers said.

- `int $paper_id`: The paper.
- Returns `string`

### lexbunker_tally_paper()

```php
function lexbunker_tally_paper( int $paper_id ): int
```

Counts a paper's pages by how they were read and keeps the counts on the
paper, so a list says how a paper was read without opening its pages.
Called wherever a paper's pages change: the import, OCR's words, a
correction and its putting back.

- `int $paper_id`: The paper.
- Returns `int`: Pages no reader got words from.

### lexbunker_read_by()

```php
function lexbunker_read_by( array $paper ): string
```

How a paper's pages were read, in one word, the least read first: `none`
when any page is unread, else `edited` when a person corrected one, else
`ocr` when OCR read one, else `text`, the court's own text throughout.

- `array $paper`: The paper, as lexbunker_paper_row() gives it.
- Returns `string`

### lexbunker_paper_by_number()

```php
function lexbunker_paper_by_number( int $case_id, int|string $number ): ?array
```

The paper in a case that carries a document number, or null.

- `int $case_id`: The case.
- `int|string $number`: The document number, as lexbunker_number() gives it.
- Returns `array|null`: The paper, as lexbunker_paper_row() gives it.

### lexbunker_papers_by_file()

```php
function lexbunker_papers_by_file( int $case_id, string $file ): array
```

The papers of a case whose file goes by a name, with or without its
".pdf" (or, for a mail message, its ".eml") and in any case of letter. A folder may hold the same name in two
of its folders, so there can be more than one.

- `int $case_id`: The case.
- `string $file`: The file's name, as a search or the list of papers gives it.
- Returns `list<array>`: Rows as lexbunker_paper_row() makes them.

### lexbunker_page()

```php
function lexbunker_page( int $paper_id, int $page ): ?array
```

One page of one paper.

- `int $paper_id`: The paper.
- `int $page`: The page's number within the paper, the first being 1.
- Returns `array{body: string, source: string}|null`

### lexbunker_first_pages()

```php
function lexbunker_first_pages( array $paper_ids ): array
```

The words on the first page of each of many papers, by paper; a paper
with no first page is left out. Asked in batches, so a case's mail is
read in a query or two and not in one for each message.

- `int[] $paper_ids`: The papers.
- Returns `array<int, string>`

### lexbunker_page_bodies()

```php
function lexbunker_page_bodies( int $paper_id ): array
```

The words on every page of a paper, first page first; '' for a page nothing has read.

- `int $paper_id`: The paper.
- Returns `list<string>`

### lexbunker_cite()

```php
function lexbunker_cite( string $court, int|string $number, int $page = 0 ): string
```

How the court cites a paper: "NYSCEF Doc. No. 5" in New York, "ECF No. 5" in federal court and "ECF No. 5-1" for an attachment there, with "at 2" for a page.

- `string $court`: The court of the paper's case: 'pacer' for a federal one, anything else for New York.
- `int|string $number`: The paper's document number, as lexbunker_number() gives it.
- `int $page`: A page to pin the citation to; 0 for the paper as a whole.
- Returns `string`

### lexbunker_forget_case()

```php
function lexbunker_forget_case( int $case_id, bool $force = false )
```

Removes a case from the record: its papers, the words on their pages, and
the case itself. Only the record goes. The PDFs and their folder are not
touched, so reading the folder again brings the case back, without any
corrections made to its scanned pages. Mail added to the case goes with
it, the site's copies too (lexbunker_forget_mail_files()); Mail itself is
not touched, so the messages can be found and added again. What an agent
has read of the case (lexbunker_clear_reads()) and the case's turn at
adding mail by itself go too; the case's other settings are term meta and
go with the case.

A case whose folder is being read is refused, since the reading would put
back what was removed, unless `$force` says to remove it anyway; the
reading then stops at the next paper (lexbunker_read_folder()).

- `int $case_id`: The case.
- `bool $force`: Whether to remove the case although it is being read.
- Returns `array{name: string, folder: string, papers: int, pages: int, mail: int, reads: int}|WP_Error`: What was removed; `papers` counts the messages too, `mail` says how many of them.

