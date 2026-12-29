_Generated from the code by `node bin/docs.mjs`. To change this page, change the comment in the code and run it again._

# includes/words.php

Correcting what OCR read.

OCR misreads, and search and the tools then quote the mistake. A reader
fixes a page's words beside the page (assets/words.js) and they are kept
here. The first correction of a page puts what OCR read in the row's
`original`, so it can be put back; the page's source becomes `edited`,
which OCR never fills again (lexbunker_fill_page() in ocr.php).

A correction changes that page's words and nothing else about the paper.
Its number and its filed date stay what a reader found on the court's
stamp, whatever is typed over the first page, now and when the paper is
read again (lexbunker_paper_marks() in import.php).

Only a scanned page can be corrected: one with no text layer, or with the
court's stamp for all the text it has. The court's own text is not a
reading, so there is nothing in it to fix.

A file that changes is read again, and a correction stands over it only
when OCR reads the page as it did before. Otherwise the page takes the
new reading, since the correction was of other words, and the correction
is set aside with the paper (lexbunker_set_aside_corrections()), so the
person can put it back from the words pane (lexbunker_restore_words()).

## Constants

### LEXBUNKER_SET_ASIDE

```php
const LEXBUNKER_SET_ASIDE = '_lexbunker_set_aside';
```

The paper's meta that holds the corrections its file was read again without, by page number.

## Functions

### lexbunker_can_change_words()

```php
function lexbunker_can_change_words( $request = null )
```

Who may change a page's words: someone who may change the record
(lexbunker_can_write()), in person, which is signed in to this site in a
browser on a request the screen signed. An application password may not.

- `WP_REST_Request|null $request`: The request.
- Returns `bool|WP_Error`

### lexbunker_register_words_routes()

```php
function lexbunker_register_words_routes(): void
```

Registers the four routes the words pane uses: a paper's correctable pages, a correction, its putting back, and a correction set aside put back.

### lexbunker_route_words()

```php
function lexbunker_route_words( WP_REST_Request $request )
```

The pages of a paper that can be corrected, each with its words and how
they were read: its scanned pages.

- `WP_REST_Request $request`: The request, with the paper's `id`.

### lexbunker_route_save_words()

```php
function lexbunker_route_save_words( WP_REST_Request $request )
```

Keeps a person's correction of one page, and answers with the page as it
now is and its paper as the list shows it. Refused for a page that has
the court's own text.

- `WP_REST_Request $request`: The request, with the paper's `id`, the `page` and the `words`.

### lexbunker_route_put_back_words()

```php
function lexbunker_route_put_back_words( WP_REST_Request $request )
```

Puts back what OCR read on a corrected page, and answers with the page as
it now is and its paper as the list shows it.

- `WP_REST_Request $request`: The request, with the paper's `id` and the `page`.

### lexbunker_route_restore_words()

```php
function lexbunker_route_restore_words( WP_REST_Request $request )
```

Puts back the correction a page's file was read again without, and
answers with the page as it now is and its paper as the list shows it.

- `WP_REST_Request $request`: The request, with the paper's `id` and the `page`.

### lexbunker_set_aside()

```php
function lexbunker_set_aside( int $paper_id ): array
```

The corrections a paper's file was read again without, by page number:
the words a person typed.

- `int $paper_id`: The paper.
- Returns `array<int, string>`

### lexbunker_set_aside_corrections()

```php
function lexbunker_set_aside_corrections( int $paper_id, array $had, array $rows ): void
```

Sets aside each correction a paper's file was just read again without:
a page a person corrected that is no longer kept as corrected, because
the file changed and OCR now reads the page otherwise, or nothing here
could read it. A correction set aside before stays, until it is put back.
One is kept only for a page that is still a scan: a page the new file
gives the court's own text has nothing to correct, and a page past its
last is not there.

- `int $paper_id`: The paper.
- `array $had`: What its scanned pages were kept as before the reading, by page number (lexbunker_given_pages()).
- `array $rows`: What each page is kept as now, first page first (lexbunker_page_rows()).

### lexbunker_restore_words()

```php
function lexbunker_restore_words( int $paper_id, int $page )
```

Puts back a correction a page's file was read again without: its words
become the page's correction over what OCR now reads, which can itself
be put back (lexbunker_put_back_words()), and it leaves the corrections
set aside.

- `int $paper_id`: The paper.
- `int $page`: The page's number within the paper, the first being 1.
- Returns `array{page: array, paper: array}|WP_Error`

### lexbunker_words()

```php
function lexbunker_words( int $paper_id )
```

The pages of a paper that can be corrected, in page order: its scans,
which no text layer gave their words. Asked for when the reader presses "Check the words".
Each carries as `aside` the correction its file was read again without, or null.

- `int $paper_id`: The paper.
- Returns `array{words: list<array{page: int, source: string, body: string, aside: string|null}>}|WP_Error`

### lexbunker_words_page()

```php
function lexbunker_words_page( array $row ): array
```

A page's row as the words pane is given it.

- `array $row`: The row's page, source and body.
- Returns `array{page: int, source: string, body: string}`

### lexbunker_correctable_page()

```php
function lexbunker_correctable_page( int $paper_id, int $page )
```

The row of a page that can be corrected, or why it cannot be.

- `int $paper_id`: The paper.
- `int $page`: The page's number within the paper, the first being 1.
- Returns `array{page: string, source: string, body: string, original: string|null}|WP_Error`

### lexbunker_save_words()

```php
function lexbunker_save_words( int $paper_id, int $page, string $words )
```

Keeps a person's correction of one page. The first correction sets aside
what OCR read; words typed back to exactly that are a page put back.
Nothing changes but the page's row and the paper's counts of how its
pages were read.

- `int $paper_id`: The paper.
- `int $page`: The page's number within the paper, the first being 1.
- `string $words`: The page's words as the person corrected them.
- Returns `array{page: array, paper: array}|WP_Error`

### lexbunker_put_back_words()

```php
function lexbunker_put_back_words( int $paper_id, int $page )
```

Puts back what OCR read on a corrected page, and forgets the correction.
A page OCR got nothing from, or had not reached, is unread again.

- `int $paper_id`: The paper.
- `int $page`: The page's number within the paper, the first being 1.
- Returns `array{page: array, paper: array}|WP_Error`

### lexbunker_words_answer()

```php
function lexbunker_words_answer( int $paper_id, int $page ): array
```

What a save, a put-back or a restore answers with: the page as it now is,
with any correction of it still set aside, and its paper as the list
shows it.

- `int $paper_id`: The paper.
- `int $page`: The page's number within the paper, the first being 1.
- Returns `array{page: array{page: int, source: string, body: string, aside: string|null}, paper: array}`

