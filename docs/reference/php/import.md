_Generated from the code by `node bin/docs.mjs`. To change this page, change the comment in the code and run it again._

# includes/import.php

Import: a folder of PDFs becomes a case.

The folder is linked, not copied. Reading it has two steps. Listing it
(lexbunker_list_folder()) makes the case and a paper for every PDF from
what the file's name says, which takes no time to speak of. Reading it
(lexbunker_read_folder()) opens each PDF that is new or changed and leaves
the rest, so it is safe to run after every download. A paper whose file
has left the folder is marked as gone and kept (lexbunker_mark_gone()); a
folder that cannot be read changes nothing. A file that cannot be opened
is recorded as that, not as read, and is tried again the next time the
folder is listed (lexbunker_unopened_paper()). The command line
(`wp lexbunker import`, in includes/class-lexbunker-cli.php) does both in
one go; the file explorer lists, then reads a few papers at a time
(assets/folder.js), so its screen never waits on a long request and a
reading cut short is taken up where it stopped.

A folder is one case of every PDF under it, or else, for a folder that
holds the papers of several cases or one case among other PDFs such as
the Downloads folder, a case limited to an index number: only the PDFs
whose NYSCEF names carry the number, with the court's list for it, are
its files (includes/downloads.php). Listing, reading and marking papers
as gone all work from lexbunker_case_files(), the files a case is made
of, so a case limited to a number never reads, or gives up, anything else.

## Constants

### LEXBUNKER_IMPORT_BOX

```php
const LEXBUNKER_IMPORT_BOX = 2.0;
```

Seconds one request from the file explorer spends reading papers before
it answers. A paper begun is kept, but its scanned pages are read by OCR
only while the box lasts: the ones it leaves no time for wait for OCR to
reach them afterwards (includes/ocr.php), so a scan of any length takes
one request no longer than a short one.

### LEXBUNKER_READ_TRIES

```php
const LEXBUNKER_READ_TRIES = 2;
```

How many requests a file may end, by outlasting what the host allows a request, before it is set aside as not opened (lexbunker_import_paper_begun()).

### LEXBUNKER_READING_FOR

```php
const LEXBUNKER_READING_FOR = 60;
```

Seconds a case counts as being read after the last sign of it: a reading that ends clears the sign, one that is cut short leaves it to run out (lexbunker_case_reading()).

## Functions

### lexbunker_case_reading()

```php
function lexbunker_case_reading( int $case_id ): bool
```

Whether a case is being read right now: a reading of its folder
(lexbunker_read_folder()) has begun or finished a paper within
LEXBUNKER_READING_FOR seconds and has not ended. A case whose papers only
wait to be read is not being read; nothing is under way for them.

- `int $case_id`: The case.
- Returns `bool`

### lexbunker_case_stands()

```php
function lexbunker_case_stands( int $case_id ): bool
```

Whether the case is still in the database, asked of the database itself:
a reading that began before the case was removed in another request
would otherwise be told by a cache it filled before.

- `int $case_id`: The case.
- Returns `bool`

### lexbunker_import_folder()

```php
function lexbunker_import_folder( string $folder, string $number = '', bool $whole = false )
```

Reads a folder into its case in one go, making the case the first time.

- `string $folder`: The folder's path.
- `string $number`: The index number to limit the case to; '' to let the folder say (lexbunker_folder_scope()).
- `bool $whole`: Whether to read every PDF under the folder as one case, whatever else is in it.
- Returns `array{case: int, name: string, added: int, changed: int, kept: int, unread: int, total: int, left: int, read: list<int>, failed: list<int>, listed: bool}|WP_Error`

### lexbunker_list_folder()

```php
function lexbunker_list_folder( string $folder, string $number = '', bool $whole = false )
```

Lists a folder as its case, making the case the first time: every PDF in
it gets a paper, told by its file's name alone, and each one that is new
or has changed is marked as waiting to be read. A paper whose file is no
longer there is marked as gone, and one whose file is back is not. A
file that could not be opened the last time is put back in line, so each
listing of the folder tries it once more. A folder that is not there, or
gives up no PDF, is refused before anything is marked.

A folder that holds the papers of more than one case, or of one among
many other PDFs, is not made a case until it is said which: it answers
with the question (lexbunker_which_case()), and is listed again with the
`$number` chosen. With `$number` the case is limited to that index
number's PDFs (lexbunker_only_files()); `$whole` says the whole folder is
the case anyway.

- `string $folder`: The folder's path.
- `string $number`: The index number to limit the case to; '' to let the folder say (lexbunker_folder_scope()).
- `bool $whole`: Whether to read every PDF under the folder as one case, whatever else is in it.
- Returns `array{case: int, name: string, only: string, passed: int, total: int, left: int}|WP_Error`: `only` is the index number the case is limited to, '' for the whole folder, and `passed` how many PDFs in the folder are not the case's.

### lexbunker_read_folder()

```php
function lexbunker_read_folder( int $case_id, float $box = 0.0, ?callable $ocr = null )
```

Reads the PDFs of a case's folder that are new or changed, the court's
own list among the first, and stops when none is left or, given a time
box, when the box is spent. A folder that is not there, or gives up no
PDF, is an error and changes nothing: it is not taken for a folder with
nothing left to read.

With a time box no paper is begun once the box is spent, and no scanned
page is read by OCR either, so one long scan cannot hold a request: the
paper is kept with those pages unread (lexbunker_page_rows()). A file
that cannot be opened is gone through like the rest and counted apart.

- `int $case_id`: The case.
- `float $box`: Seconds to read for; 0 reads everything.
- `callable|null $ocr`: What reads a scanned page, given the PDF's path and the page's number; tesseract on this computer (lexbunker_ocr_page()) when left out.
- Returns `array{case: int, name: string, added: int, changed: int, kept: int, unread: int, total: int, left: int, read: list<int>, failed: list<int>, listed: bool}|WP_Error`: `read` is the papers gone through this time, `failed` those of them whose files could not be opened, which `added`, `changed` and `unread` leave out, and `listed` whether the court's list was read.

### lexbunker_import_paper_begun()

```php
function lexbunker_import_paper_begun( string $path, int $case_id, int $paper_id, string $mark, bool $same = false, float $until = 0.0, ?callable $ocr = null ): int
```

Reads one PDF as lexbunker_import_paper() does, noting on the case that
the file is begun and, once it is read, that it is done. A request that a
file ends, by taking longer or more memory than the host allows, leaves
the note behind. One ending is not held against the file, since a site
stopped while it read leaves the same note; a file that has ended
LEXBUNKER_READ_TRIES requests is not opened again: it is recorded as not
opened (lexbunker_unopened_paper()), so the rest are read, and like any
such file it is tried once more when the folder is next listed.

- `string $path`: The PDF's path.
- `int $case_id`: The case the paper is in.
- `int $paper_id`: The paper the file already has; 0 for a file with none.
- `string $mark`: The file's size and the moment it last changed, as they are now.
- `bool $same`: Whether the file still holds what the paper was read from.
- `float $until`: The moment after which no more of its scanned pages are read by OCR; 0 for no such moment.
- `callable|null $ocr`: What reads a scanned page; lexbunker_ocr_page() when left out.
- Returns `int`: The paper.

### lexbunker_files_to_read()

```php
function lexbunker_files_to_read( int $case_id, array $files ): array
```

The PDFs of a case's folder that have not been read as they now are, in
the order they are read: first the files whose names state no document
number, since the court's own list is one of those and titles and dates
the rest, then the others in the folder's order. A file that could not be
opened as it now is (`_lexbunker_failed`) is not among them until the
folder is listed again: asked for at every request, it would hold up the
rest.

- `int $case_id`: The case.
- `string[] $files`: The folder's PDFs.
- Returns `list<array{path: string, paper: int, mark: string, added: bool}>`: `paper` is 0 for a file with no paper yet; `added` tells a file never read from one that changed; `mail` is a PDF kept with a message, which is not in the folder; `same` is a file that still holds what was read, read again because the reader is newer.

### lexbunker_queue_old_readers()

```php
function lexbunker_queue_old_readers( int $case_id ): int
```

Puts the papers of a case that an older reader read in line to be read
again, so that a person opening the case, or a command run on a schedule
(lexbunker_reread_cases()), needs no one to list the folder first. Only a
paper whose file is still there is queued; one that could not be opened,
one already waiting, and a message itself (kept as the site wrote it, not
read) are left as they are.

- `int $case_id`: The case.
- Returns `int`: How many papers are now waiting for the newer reader.

### lexbunker_reread_cases()

```php
function lexbunker_reread_cases( float $box = 0.0 ): array
```

Reads again every paper on the site that an older reader read, case by
case, for as long as the time box lasts. Run again, it takes up what is
left: a paper read is not read twice, so a scheduled job can call it with
a box and finish a large site over several runs.

- `float $box`: Seconds to read for; 0 reads everything.
- Returns `array{read: int, left: int, failed: int}`: Papers gone through, papers still waiting, and files that could not be opened.

### lexbunker_mark_gone()

```php
function lexbunker_mark_gone( int $case_id, array $files, array $passed = array() ): array
```

Marks the papers of a case whose files have left its folder, and unmarks
those whose files are back. A marked paper is kept as it is, its pages and
any correction of them with it, so a file that returns is the paper it
was; until then the tools and search leave it out (lexbunker_papers() in
record.php). Only a file known to have left is marked
(lexbunker_file_left()), and only a paper of the folder: mail added to the
case is kept by the site, not in the folder, and is passed over.

A case limited to an index number may also pass a file it was looked at
and found not to be the case's, though it is there: a list that came to
hold another case's, in the place the case's own was. Its paper leaves
the case as one whose file has gone, and comes back with the file. Of a
file the walk did not see, as one in a folder that cannot be opened, or
past the bound, nothing is known, and nothing is marked.

- `int $case_id`: The case.
- `string[] $files`: The folder's PDFs as they now are.
- `string[] $passed`: The PDFs the walk saw and did not take for the case; none for a case of the whole folder.
- Returns `list<int>`: The papers whose files are back.

### lexbunker_file_left()

```php
function lexbunker_file_left( string $path ): bool
```

Whether a file is known to have left the folder it was in: the nearest
folder above it that is still there can be opened, and the file is not
under it. A folder that cannot be opened says nothing of the files in it,
so a file under one is not known to have left.

- `string $path`: The file's path, as it was when the file was read.
- Returns `bool`

### lexbunker_same_file()

```php
function lexbunker_same_file( int $paper_id, string $path, bool $same_mark ): bool
```

Whether a file is, byte for byte, the one a paper was read from. The mark
(size and time) changes when a file is only touched, so a file whose mark
moved is asked by what it holds. A paper read before the record kept that
is told by its mark alone, and what its file holds is kept from then on.

- `int $paper_id`: The paper.
- `string $path`: Its PDF's path.
- `bool $same_mark`: Whether the file's size and time are as they were when it was read.
- Returns `bool`

### lexbunker_file_hash()

```php
function lexbunker_file_hash( string $path ): string
```

What a file holds, as one short string that changes when any byte does;
'' for a file that cannot be read.

- `string $path`: The file's path.
- Returns `string`

### lexbunker_file_title()

```php
function lexbunker_file_title( string $path, string $defendant = '' ): string
```

What a paper is called before the court's list names it: the type in its download's name, or else its file's name.

- `string $path`: The PDF's path.
- `string $defendant`: The defendant as the folder's names spell it (lexbunker_case_defendant()); '' when not known.
- Returns `string`

### lexbunker_case_defendant()

```php
function lexbunker_case_defendant( int $case_id, ?array $files = null ): string
```

The defendant as a case's NYSCEF names spell it, which says where the
party ends and the type begins in each name. Given the folder's PDFs it is
read from them and kept with the case; without them it is what was kept.

- `int $case_id`: The case.
- `string[]|null $files`: The folder's PDFs as they now are, when the caller has them.
- Returns `string`

### lexbunker_retitle_from_names()

```php
function lexbunker_retitle_from_names( int $case_id, string $was, string $now ): void
```

Gives a case and its papers the names their downloads give them now that
the folder says where the defendant ends: a folder that has grown past
LEXBUNKER_SHARED_NAMES_MIN names, or a case read before the folder was
asked. No PDF is opened. Only a title that is still what the name gave
before is changed, so one the court's list gave stands, and so does a
case's name once anything else has named it.

- `int $case_id`: The case.
- `string $was`: The defendant the names were read with before; '' when none was known.
- `string $now`: The defendant the folder's names share now.

### lexbunker_folder_pdfs()

```php
function lexbunker_folder_pdfs( string $folder ): array
```

Every PDF under a folder, by path, however deep. A folder inside it that
may not be opened is passed over, and what can be read is still listed.

- `string $folder`: The folder's path.
- Returns `list<string>`

### lexbunker_walk_pdfs()

```php
function lexbunker_walk_pdfs( string $folder, int $depth = -1, int $entries = 0 ): array
```

The PDFs under a folder, by path, as far down and as many as is asked. A
folder inside it that may not be opened is passed over, and what can be
read is still listed.

- `string $folder`: The folder's path.
- `int $depth`: How many folders down to look: 0 is the folder alone, 1 adds the folders directly inside it; -1 is no limit.
- `int $entries`: The most files and folders to look at in all; 0 is no limit. A walk that reaches it stops there.
- Returns `array{files: list<string>, cut: bool}`: `cut` says the walk stopped at the limit of `$entries`, so there may be PDFs it did not reach.

### lexbunker_case_for_folder()

```php
function lexbunker_case_for_folder( string $folder, array $files, string $only = '' )
```

The case a folder belongs to, made when the folder is new. Named by the
caption in a NYSCEF download's name, or else by the folder.

A folder is one case, known by the path the case keeps, letter for
letter, and the index number it is limited to (`only`). A path no case
keeps is not always a new folder: it can be another way to a folder a
case already has (lexbunker_same_folder()), and is then refused, since
read as a second case, or into the first under its other path, it would
give every paper twice. So is a folder that has a case of its whole and is
asked for by index number, or the other way about: the one case would read
what the other does. Two cases limited to different numbers read nothing
in common, so one folder may keep several.

- `string $folder`: The folder's full path.
- `string[] $files`: The PDFs the case is made of.
- `string $only`: The index number the case is limited to; '' for a case of the whole folder. A case limited to a number is a NYSCEF case of that number, named by it when no download's name gives a caption.
- Returns `int|WP_Error`: Term id; an error for a folder that is already a case under another path, or already read by a case that would read the same PDFs.

### lexbunker_case_folders()

```php
function lexbunker_case_folders(): array
```

The folder every case on the site keeps, by the case's term id, the
oldest case first.

- Returns `array<int, string>`

### lexbunker_same_folder()

```php
function lexbunker_same_folder( string $one, string $other ): bool
```

Whether two paths lead to one folder on disk. A folder can have more than
one path: a disk that ignores the case of letters opens it however its
name is typed, and a disk can be mounted in two places. The disk's own
number for the folder settles it where the host gives one. Where it does
not, as under WordPress Playground, two paths that differ only in the
case of their letters are one folder when the disk lists them under one
spelling.

- `string $one`: A folder's path.
- `string $other`: Another path, or the same.
- Returns `bool`

### lexbunker_spelled_path()

```php
function lexbunker_spelled_path( string $path ): string
```

A folder's path as the disk spells it: each part of it as the folder
above lists it. A disk that ignores the case of letters opens a name
however it is typed and lists it one way; a part that is listed as typed,
or not listed at all, stays as typed.

- `string $path`: A folder's full path.
- Returns `string`

### lexbunker_import_paper()

```php
function lexbunker_import_paper( string $path, int $case_id, int $paper_id, string $mark, bool $same = false, float $until = 0.0, ?callable $ocr = null ): int
```

Reads one PDF into the record, new or again. A file no reader can open
gives no pages, and is recorded as not opened instead
(lexbunker_unopened_paper()): nothing the paper already has is touched.
A NYSCEF Document List is kept as the case's list, except in a case
limited to an index number when its heading names another: that is read
as any paper is.

- `string $path`: The PDF's path.
- `int $case_id`: The case the paper is in.
- `int $paper_id`: The paper the file already has; 0 for a file with none.
- `string $mark`: The file's size and the moment it last changed (`size:mtime`), as they are now.
- `bool $same`: Whether the file still holds what the paper was read from, so the words its scanned pages were given stand.
- `float $until`: The moment after which no more of its scanned pages are read by OCR, as microtime() counts; 0 for no such moment.
- `callable|null $ocr`: What reads a scanned page, given the PDF's path and the page's number; lexbunker_ocr_page() when left out.
- Returns `int`: The paper.

### lexbunker_page_rows()

```php
function lexbunker_page_rows( string $path, array $pages, array $had, bool $same, float $until, ?callable $ocr ): array
```

What each page of a file is kept as: its words, how they were read and,
under a correction, what OCR had read. A page with a text layer keeps the
court's own words. A scan does not: a page with no text layer, or one
whose text layer is the court's stamp and next to nothing else
(lexbunker_page_is_scan() in read.php), since the court's system prints its
stamp as text over a scan as over any page. A scan keeps the words it was
given before when the file is the same, and is read by OCR otherwise.

What OCR reads on a stamped scan is kept only when it is more than the
stamp (lexbunker_ocr_over()); when it is not, the page is its text layer
like any other, and is not read again while the file is the same. A
stamped page with no picture on it is print, and is not read at all.

OCR takes seconds a page, so a request with a time box reads scanned
pages only until the box is spent. A page left over is kept unread, with
the stamp it has, and the browser or `wp lexbunker ocr` reads it
afterwards (includes/ocr.php); so is every scan on a host with no reader.
A page a person corrected is the exception to the box: it is read again
whatever time is left, since only that says whether the correction still
stands.

- `string $path`: The PDF's path.
- `string[] $pages`: The words of each page's text layer, first page first; '' for a page that has none.
- `array $had`: What the paper's scanned pages were kept as before, by page number (lexbunker_given_pages()).
- `bool $same`: Whether the file still holds what the paper was read from.
- `float $until`: The moment after which no more scanned pages are read, as microtime() counts; 0 for no such moment.
- `callable|null $ocr`: What reads a scanned page, given the PDF's path and the page's number: its words, or '' when it finds none. Null when nothing here can read one.
- Returns `list<array{0: string, 1: string, 2: string|null, 3: bool}>`: For each page its words, its source, what OCR read under a correction, and whether it is a stamped page OCR could add nothing to.

### lexbunker_scan_row()

```php
function lexbunker_scan_row( string $path, int $page, string $layer, ?array $was, float $until, ?callable $ocr ): array
```

What one scanned page is kept as, read now: see lexbunker_page_rows().

- `string $path`: The PDF's path.
- `int $page`: The page's number, the first being 1.
- `string $layer`: The words of the page's text layer: none, or the court's stamp and next to nothing else.
- `array|null $was`: What the page was kept as before, when OCR or a person gave it words.
- `float $until`: The moment after which the page is not read, as microtime() counts; 0 for no such moment.
- `callable|null $ocr`: What reads a scanned page; null when nothing here can.
- Returns `array{0: string, 1: string, 2: string|null, 3: bool}`

### lexbunker_list_paper()

```php
function lexbunker_list_paper( string $path, int $case_id, string $defendant ): int
```

Makes the paper of a file from the file's name alone, before the file is
opened: titled by its name, with no pages yet and unread as a whole.

- `string $path`: The PDF's path.
- `int $case_id`: The case the paper is in.
- `string $defendant`: The defendant as the folder's names spell it (lexbunker_case_defendant()); '' when not known.
- Returns `int`: The paper.

### lexbunker_unopened_paper()

```php
function lexbunker_unopened_paper( string $path, int $case_id, int $paper_id, string $mark ): int
```

Records that a file could not be opened: no reader got a page from it,
because it is not a PDF, was cut short on its way, or is damaged. The
paper is not marked as read. It keeps whatever it had: a file never read
stays listed by its name, and a paper read before keeps its pages, which
a failure that passes would otherwise have cost. The file is left out of
the reading until the folder is listed again or the file changes, so it
is tried once each time and never holds up the rest.

- `string $path`: The PDF's path.
- `int $case_id`: The case the paper is in.
- `int $paper_id`: The paper the file already has; 0 for a file with none.
- `string $mark`: The file's size and the moment it last changed (`size:mtime`), as they are now.
- Returns `int`: The paper.

### lexbunker_keep_transcript()

```php
function lexbunker_keep_transcript( int $paper_id, array $pages, bool $known = false ): void
```

Keeps on a paper what its pages say it is: on a court reporter's
transcript its kind and the day of the hearing its cover gives
(lexbunker_transcript_hearing_of(): none for several transcripts bound as
one), or where its pages cannot say, the day its file's name gives, kept
with `_lexbunker_heard_by` set to `name` so that it is never shown as the
cover's (lexbunker_transcript_named_hearing()); and on any other paper
none of these. Asked when a paper is read, and again whenever
one of its scanned pages gets words (lexbunker_refresh_paper() in
includes/ocr.php), since a scan says nothing until it is read.

- `int $paper_id`: The paper.
- `string[] $pages`: The words on each of its pages, first page first.
- `bool $known`: Whether its pages were already found to be a transcript's, as they read before they were laid out.

### lexbunker_given_pages()

```php
function lexbunker_given_pages( int $paper_id ): array
```

What a paper's scanned pages were kept as, by page number: for one OCR
read or a person corrected, the words, who gave them (`ocr` or `edited`)
and, under a correction, what OCR had read; for a stamped page OCR could
add nothing to (`_lexbunker_settled`), that it is the court's own `text`.

- `int $paper_id`: The paper.
- Returns `array<int, array{body: string, source: string, original: string|null}>`

### lexbunker_settled_pages()

```php
function lexbunker_settled_pages( int $paper_id ): array
```

The stamped pages of a paper OCR was shown and could add nothing to, by
number: each is kept as its text layer, and is not read again while the
file is the same.

- `int $paper_id`: The paper.
- Returns `list<int>`

### lexbunker_keep_settled()

```php
function lexbunker_keep_settled( int $paper_id, array $pages, bool $rows = false ): void
```

Keeps which stamped pages of a paper OCR could add nothing to.

- `int $paper_id`: The paper.
- `int[] $pages`: The pages' numbers, the first being 1, or with `$rows` their places in the file, the first being 0.
- `bool $rows`: Whether the pages are given by their places in the file, and are all there are; otherwise they are added to those kept.

### lexbunker_paper_marks()

```php
function lexbunker_paper_marks( string $path, string $first_page ): array
```

What the court's system put on a paper, as the record keeps it: its
document number, from the name the court's system gave the download, or
else the stamp on its first page, or else a name that states the number
and nothing else ("Doc 34.pdf"), and the day it was filed, from the stamp
only. Read when the paper is imported, and again when OCR gives a scanned
first page its words. The stamp is what a reader found on the page, the
PDF's own text or OCR's reading: words a person typed there in a
correction (includes/words.php) neither number nor date the paper. Nor
does anything on a PDF that came attached to a mail message
(lexbunker_is_mail_file() in includes/mail.php): a copy someone sent is
not the court's, and numbered as one it would stand in the folder's place.

- `string $path`: The PDF's path.
- `string $first_page`: The words a reader found on its first page; '' when nothing has read it.
- Returns `array{_lexbunker_number: int|string, _lexbunker_filed: string}`

### lexbunker_case_from_stamp()

```php
function lexbunker_case_from_stamp( int $case_id, string $first_page ): void
```

Tells a case what the federal header on one of its papers says of it,
where the names of its files did not: that it is a federal case, and its
case number. A folder of papers saved as "Doc 34.pdf" is a federal case
all the same, and its papers are cited as that court's. What the case
already knows is left as it is. A New York stamp says nothing here: a
paper carries one into a federal case as an exhibit, and a case with no
court is cited as New York's already.

- `int $case_id`: The case.
- `string $first_page`: The words on the first page of one of its papers.

