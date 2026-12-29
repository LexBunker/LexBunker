_Generated from the code by `node bin/docs.mjs`. To change this page, change the comment in the code and run it again._

# includes/downloads.php

A case made from part of a folder: the PDFs in it that carry one index number.

Someone who downloads a case's papers from NYSCEF by hand keeps them with
everything else they download. Such a folder is not a case, and reading all
of it would put every unrelated PDF in it into the record, where an agent
could read it. So a case can be limited to an index number (the case's
`only`, includes/record.php): its files are the PDFs in the folder whose
NYSCEF names carry the number, and the court's Document List for it, which
is told by its first page, since the list's name need not carry the number.
The PDFs are read where they are, and never copied, moved or changed.

What is looked at is bounded, so a Downloads folder is not walked from top
to bottom: the folder itself and the folders directly inside it, never
deeper (LEXBUNKER_ONLY_DEPTH), and no more than LEXBUNKER_ONLY_ENTRIES
files and folders in all. Only a file's name is looked at, but for the
Document List: when the folder is listed, the first page of at most
LEXBUNKER_LIST_LOOKS of its other PDFs, none larger than
LEXBUNKER_LIST_BYTES, is read to see whether it is the list. Reading the
folder opens none of them. What the person is told says all of this: the
question that asks which case (lexbunker_which_case()) and the line
after it.

A folder that holds the papers of one case, or of one beside a handful of
other PDFs, is still one case of everything in it, as it always was; only a
folder that holds several cases, or one among many other PDFs, is asked
about (lexbunker_folder_asks()). The other PDFs are counted as far down as
the whole folder is read, which is every folder inside it
(lexbunker_folder_survey_whole()). A folder that already has a case limited
to an index number is asked about, and not offered as a case of everything
in it as well.

## Constants

### LEXBUNKER_ONLY_DEPTH

```php
const LEXBUNKER_ONLY_DEPTH = 1;
```

How many folders down a case limited to an index number looks: the folder itself and the folders directly inside it, and no deeper.

### LEXBUNKER_ONLY_ENTRIES

```php
const LEXBUNKER_ONLY_ENTRIES = 10000;
```

The most files and folders looked at in all, in a folder that is asked about or read for a case limited to an index number. A walk that reaches it stops there, and says so.

### LEXBUNKER_OTHERS_MAX

```php
const LEXBUNKER_OTHERS_MAX = 5;
```

How many PDFs with no NYSCEF name may lie beside the downloads of one case before the folder is asked about: the court's Document List and a few papers of a person's own, not a whole Downloads folder.

### LEXBUNKER_LIST_BYTES

```php
const LEXBUNKER_LIST_BYTES = 4194304;
```

The largest a PDF may be, in bytes (4 MiB), and still be opened to see whether it is the Document List: a list is the text of a few pages, and a larger file is a filing or a scan.

### LEXBUNKER_LIST_LOOKS

```php
const LEXBUNKER_LIST_LOOKS = 30;
```

The most PDFs opened to find a case's Document List each time its folder is listed.

### LEXBUNKER_INDEX_NUMBER

```php
const LEXBUNKER_INDEX_NUMBER = '/^[A-Z]?\d{6,}$/';
```

An index number as a NYSCEF download's name carries it (LEXBUNKER_NYSCEF_NAME): a capital letter, perhaps, and six figures or more.

## Functions

### lexbunker_index_key()

```php
function lexbunker_index_key( string $number ): string
```

An index number reduced to what tells it from another: its letters and
figures in capitals, so that "i2099000123" and "I2099-000123" are one.

- `string $number`: The number as it is written.
- Returns `string`

### lexbunker_folder_scope()

```php
function lexbunker_folder_scope( string $folder, string $number = '', bool $whole = false )
```

The index number a case made of a folder is limited to, or that it is
limited to none, or the question that asks which.

With a number it is that number, as the downloads' names write it. Told
the whole folder, or given a folder that is already a case of every PDF
in it, whether by this path or another way to it, there is no number:
such a folder is read again as it always was and never asked about. Any
other folder is looked at (lexbunker_folder_survey()), and asked about
only when it holds several cases or one among many other PDFs, counted as
deep as the whole folder would be read. A folder that already has a case
limited to a number is asked about whenever it holds one, since it cannot
be a case of every PDF as well, and the question does not offer that.

- `string $folder`: The folder's full path.
- `string $number`: The index number chosen; '' when none was.
- `bool $whole`: Whether the whole folder was chosen as the case.
- Returns `string|WP_Error`: The index number, '' for the whole folder, or the question (lexbunker_which_case()).

### lexbunker_whole_case_on()

```php
function lexbunker_whole_case_on( string $folder ): bool
```

Whether a case of every PDF under a folder is already on the site, kept
under this path or another way to the same folder.

- `string $folder`: The folder's full path.
- Returns `bool`

### lexbunker_limited_case_on()

```php
function lexbunker_limited_case_on( string $folder ): bool
```

Whether a case limited to an index number is already on the site for a
folder, kept under this path or another way to the same folder.

- `string $folder`: The folder's full path.
- Returns `bool`

### lexbunker_case_kept_on()

```php
function lexbunker_case_kept_on( string $folder, bool $limited ): bool
```

Whether a case of a kind keeps a folder: one limited to an index number, or
one of every PDF in it.

- `string $folder`: The folder's full path.
- `bool $limited`: Whether to look for a case limited to an index number; false for a case of the whole folder.
- Returns `bool`

### lexbunker_case_at()

```php
function lexbunker_case_at( string $folder, string $only ): int
```

The case a folder already has for a number, by the path it keeps.

- `string $folder`: The folder's full path.
- `string $only`: The index number; '' for the case of the whole folder.
- Returns `int`: The case's term id, or 0 when the folder has none.

### lexbunker_folder_survey()

```php
function lexbunker_folder_survey( string $folder, int $depth = LEXBUNKER_ONLY_DEPTH, int $entries = LEXBUNKER_ONLY_ENTRIES ): array
```

What a folder holds, told by the PDFs' names alone: each index number
with the caption its downloads carry and how many papers, and how many
PDFs have no NYSCEF name. Only what is within the bound is looked at
(LEXBUNKER_ONLY_DEPTH, LEXBUNKER_ONLY_ENTRIES), and no PDF is opened.

Each number's caption is read from its own names: the part of a name that
the case's papers share tells where the defendant ends
(lexbunker_shared_defendant()), which differs from one case to the next.

- `string $folder`: The folder's full path.
- `int $depth`: How many folders down to look.
- `int $entries`: The most files and folders to look at.
- Returns `array{files: int, numbers: list<array{number: string, caption: string, papers: int}>, others: int, cut: bool}`: `files` is every PDF looked at, `numbers` the cases among them, the one with most papers first, `others` the PDFs that carry no NYSCEF name, and `cut` whether the bound stopped the walk before it had seen the whole folder.

### lexbunker_folder_survey_whole()

```php
function lexbunker_folder_survey_whole( string $folder, array $survey, int $entries = LEXBUNKER_ONLY_ENTRIES ): array
```

The survey of a folder that holds one case within the bound, weighed by
every PDF that reading all of it would read. Reading the whole folder goes
into every folder inside it, however deep, so a folder whose top is tidy
can still hold hundreds of other PDFs. The case is as the bound found it,
with the papers choosing it would read; the other PDFs are all the rest,
at any depth, and the walk says whether it was cut short.

- `string $folder`: The folder's full path.
- `array $survey`: What lexbunker_folder_survey() found within the bound: one case.
- `int $entries`: The most files and folders to look at.
- Returns `array`: The survey, with `files`, `others` and `cut` for the whole folder.

### lexbunker_folder_asks()

```php
function lexbunker_folder_asks( array $survey ): bool
```

Whether a folder is too many things to be one case, so that a person must
say which: it holds the papers of more than one case, or of one among more
than LEXBUNKER_OTHERS_MAX other PDFs, or is more than the bound looks at
and holds a case's papers. A folder with no NYSCEF names is not asked
about: nothing in it says which case.

- `array $survey`: What lexbunker_folder_survey() found.
- Returns `bool`

### lexbunker_which_case()

```php
function lexbunker_which_case( string $folder, array $survey, bool $whole = true ): WP_Error
```

The question a folder answers with when it must be said which case to
read. The answer's data gives what a screen needs to ask it: the cases,
each with its index number, caption and papers, and how many other PDFs
there are.

- `string $folder`: The folder's full path.
- `array $survey`: What lexbunker_folder_survey() found.
- `bool $whole`: Whether the whole folder is offered as a case too; not while a case limited to an index number keeps the folder.
- Returns `WP_Error`

### lexbunker_only_files()

```php
function lexbunker_only_files( string $folder, string $only, array $lists = array(), bool $look = false, int $depth = LEXBUNKER_ONLY_DEPTH, int $entries = LEXBUNKER_ONLY_ENTRIES ): array
```

The PDFs of a folder that belong to a case limited to an index number:
those whose NYSCEF names carry it, and the Document Lists for it.

A list's name need not carry the number, so a PDF whose name says nothing
of any court is opened to see: its first page must be NYSCEF's Document
List, whose "Index #" is this number. That is done only when asked to
`$look`, which is when the folder is listed, never while it is read, and
only for a PDF no larger than LEXBUNKER_LIST_BYTES, at most
LEXBUNKER_LIST_LOOKS of them, those whose names suggest a list or carry
the number first and then the newest. A list found is remembered
(`$lists`) and kept while its file is as it was, as the folder is read
as well as when it is listed: a file that has changed is the case's again
only when the folder is next listed and its first page says so. A PDF
whose name is a court's for another case is never a list for this one.

- `string $folder`: The folder's full path.
- `string $only`: The index number.
- `array<string,string> $lists`: The lists found before, by path, each with its file's size and moment (`size:mtime`).
- `bool $look`: Whether to open PDFs to find lists not found yet, and those whose files have changed.
- `int $depth`: How many folders down to look.
- `int $entries`: The most files and folders to look at.
- Returns `array{files: list<string>, lists: array<string,string>, passed: int, cut: bool, seen: list<string>}`: `files` are the case's PDFs, `lists` the Document Lists among them as they are now, `passed` how many PDFs the walk saw that are not the case's, `seen` every PDF it saw, and `cut` whether the bound stopped the walk before it had seen the whole folder.

### lexbunker_list_candidates()

```php
function lexbunker_list_candidates( array $paths, string $key ): array
```

The PDFs to open to find a Document List, in the order to open them: only
those no larger than LEXBUNKER_LIST_BYTES, those whose names suggest a list
or carry the number first, then the newest, and no more than
LEXBUNKER_LIST_LOOKS.

- `string[] $paths`: The PDFs whose names say nothing of any court.
- `string $key`: The index number's key (lexbunker_index_key()).
- Returns `list<string>`

### lexbunker_is_list_for()

```php
function lexbunker_is_list_for( string $path, string $key ): bool
```

Whether a PDF is NYSCEF's Document List for an index number, by its first
page: the list's heading (lexbunker_is_nyscef_list(), which knows it in
the shapes a first page is read in), and the index number in it
(lexbunker_list_index_keys()) being this one.

- `string $path`: The PDF's path.
- `string $key`: The index number's key (lexbunker_index_key()).
- Returns `bool`

### lexbunker_list_index_keys()

```php
function lexbunker_list_index_keys( string $first ): array
```

The keys an index number is known by that a Document List's heading gives
(lexbunker_nyscef_list_index()): the number as printed, and without what
follows a slash, such as a year, since a download's name does not always
carry it. None when the first page gives no number.

- `string $first`: The words on the list's first page.
- Returns `string[]`

### lexbunker_file_mark()

```php
function lexbunker_file_mark( string $path ): string
```

A file's size and the moment it last changed, as the record marks a file.

- `string $path`: The file's path.
- Returns `string`: `size:mtime`.

### lexbunker_case_files()

```php
function lexbunker_case_files( int $case_id ): array
```

The PDFs a case is made of, as its folder holds them now: every PDF under
the folder for a case of the whole folder, and for a case limited to an
index number those of lexbunker_only_files(), which opens none to find
a list. A folder that is not there gives none.

- `int $case_id`: The case.
- Returns `array{files: list<string>, lists: array<string,string>, passed: int, cut: bool, seen: list<string>}`

### lexbunker_case_lists()

```php
function lexbunker_case_lists( int $case_id ): array
```

The Document Lists a case limited to an index number has found, by path,
each with its file's size and moment.

- `int $case_id`: The case; 0 for none.
- Returns `array<string,string>`

### lexbunker_keep_scope()

```php
function lexbunker_keep_scope( int $case_id, array $found ): void
```

Keeps on a case limited to an index number what its files were found to
be: the lists among them, and how many PDFs were passed over.

- `int $case_id`: The case.
- `array $found`: What lexbunker_only_files() or lexbunker_case_files() gave.

### lexbunker_no_papers()

```php
function lexbunker_no_papers( string $only ): WP_Error
```

The error for a folder that gives up no PDF for a case: for a case of the
whole folder that it holds none, and for one limited to an index number
that it holds no download carrying the number.

- `string $only`: The index number the case is limited to; '' for a case of the whole folder.
- Returns `WP_Error`

