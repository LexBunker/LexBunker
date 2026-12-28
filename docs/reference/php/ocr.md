_Generated from the code by `node bin/docs.mjs`. To change this page, change the comment in the code and run it again._

# includes/ocr.php

Scanned pages read in the reader's browser.

A host with tesseract reads a scanned page during the import
(lexbunker_ocr_page() in read.php), for as long as the request reading
the folder may run (LEXBUNKER_IMPORT_BOX in import.php). A host without
it, or with no time left, leaves the page unread, and the file
explorer reads it instead: assets/ocr.js asks here
which pages of the open case nothing has read, reads each one with the
engine in assets/vendor, and sends the words back to be kept. A host that
has tesseract now and did not when the case was read does the same for
itself: lexbunker_ocr_case(), which `wp lexbunker ocr` runs.

A scan is a page with no text layer, or one whose text layer is the
court's stamp and next to nothing else (lexbunker_page_is_scan() in read.php):
the court's system prints its stamp as text over a scan too. Such a page
waits unread with its stamp for its words, and what OCR reads is put
under the stamp, which stays as the court set it (lexbunker_ocr_over()).

A page with the court's own text is never touched, and neither is one a
person corrected (includes/words.php): only a page no reader got words
from, or one OCR read before, can be filled.

## Constants

### LEXBUNKER_OCR_PAGE_BYTES

```php
const LEXBUNKER_OCR_PAGE_BYTES = 200000;
```

The most words, in bytes, one page may be given. A dense page of print is a few thousand.

### LEXBUNKER_OCR_VENDOR

```php
const LEXBUNKER_OCR_VENDOR = 'assets/vendor/';
```

The engine's files inside the plugin, put there by bin/vendor-assets.mjs.

## Functions

### lexbunker_ocr_vendor_url()

```php
function lexbunker_ocr_vendor_url(): string
```

Where the browser loads the OCR engine from: this plugin's own folder. '' when the engine was not shipped with it.

- Returns `string`

### lexbunker_register_ocr_routes()

```php
function lexbunker_register_ocr_routes(): void
```

Registers the routes the browser's OCR uses: which pages of a case are unread, which pages of one paper need reading, and the words read from one.

### lexbunker_route_unread()

```php
function lexbunker_route_unread( WP_REST_Request $request )
```

The pages of a case nothing has read yet, for the browser to read with
OCR: `pages`, each with its `paper` and `page`.

- `WP_REST_Request $request`: The request, with the `case`.

### lexbunker_route_fill_page()

```php
function lexbunker_route_fill_page( WP_REST_Request $request )
```

Keeps the words the browser's OCR read from one page, and answers with
the paper as the list now shows it. Refused for a page that has the
court's own text or a person's correction.

- `WP_REST_Request $request`: The request, with the paper's `id`, the `page` and the `words`.

### lexbunker_unread_pages()

```php
function lexbunker_unread_pages( int $case_id ): array
```

The pages of a case no reader has got words from, in page order within
each paper. A paper whose file is gone is left out: there is nothing to
read it from.

- `int $case_id`: The case.
- Returns `list<array{paper: int, page: int}>`

### lexbunker_route_paper_unread()

```php
function lexbunker_route_paper_unread( WP_REST_Request $request )
```

The pages of one paper that need reading, for the browser to read on
request: `pages`, their numbers.

- `WP_REST_Request $request`: The request, with the paper's `id`.

### lexbunker_page_waits()

```php
function lexbunker_page_waits( int $paper_id, int $page, string $source, string $body ): bool
```

Whether a page of a paper waits for OCR's words: nothing has read it, or
it is a scan (lexbunker_page_is_scan()) kept as its text layer, a header
over a picture, that OCR has not yet been shown. A page OCR read, a person
corrected, or was shown and found no more on (settled) is not one.

- `int $paper_id`: The paper.
- `int $page`: The page's number, the first being 1.
- `string $source`: How the page is kept (LEXBUNKER_READ_\*).
- `string $body`: The page's words.
- Returns `bool`

### lexbunker_paper_pages_to_read()

```php
function lexbunker_paper_pages_to_read( int $paper_id ): array
```

The numbers of a paper's pages that wait for OCR's words, first page
first (lexbunker_page_waits()). Empty when the paper's file is gone.

- `int $paper_id`: The paper.
- Returns `list<int>`

### lexbunker_fill_page()

```php
function lexbunker_fill_page( int $paper_id, int $page, string $words )
```

Keeps the words OCR read from one page, and brings the paper up to date
with them, so a scan gets the number and filed date its stamp could not
give before. A page with no text layer that came back blank is kept as
read, with no words.

A page that waited with the court's stamp keeps the stamp, with what OCR
read beyond it underneath. When OCR read nothing beyond it, the page is
its text layer and no more: the court's own text, which is not read again
while the file is the same (lexbunker_ocr_over() in read.php).

- `int $paper_id`: The paper.
- `int $page`: The page's number within the paper, the first being 1.
- `string $words`: The words OCR read; '' for a page it found blank.
- Returns `array|WP_Error`: The paper, as lexbunker_paper_row() gives it.

### lexbunker_ocr_case()

```php
function lexbunker_ocr_case( int $case_id, ?callable $on_page = null, ?callable $ocr = null )
```

Reads, on this computer, the pages of a case nothing has read yet, and
keeps the words of each as it is read. It reads only pages no reader got
words from, so the court's own text and a person's correction are never
touched. A page with no text layer that tesseract finds no words on stays
unread. A page that waited with the court's stamp does not: with nothing
found beyond the stamp, or no picture on it to read, it is its text layer.

- `int $case_id`: The case.
- `callable|null $on_page`: Called after each page is tried, with how many pages there are in all.
- `callable|null $ocr`: What reads a scanned page, given the PDF's path and the page's number; tesseract on this computer (lexbunker_ocr_page()) when left out.
- Returns `array{pages: int, read: int}|WP_Error`: How many pages were waiting and how many no longer are; an error when this computer lacks the programs that read a scan and no other reader is given.

### lexbunker_refresh_paper()

```php
function lexbunker_refresh_paper( int $paper_id, int $page ): void
```

Brings a paper up to date after OCR's words reached one of its pages or
were put back there: how its pages were read, whether they are now seen
to be a transcript's, and, when the page is its first, the number and
filed date on the stamp, and what a federal header there tells the
paper's case (lexbunker_case_from_stamp()). A person's correction does
not come through here: it changes the page's words and nothing the paper
has from its stamp (lexbunker_save_words() in words.php).

- `int $paper_id`: The paper.
- `int $page`: The number of the page whose words are OCR's again.

### lexbunker_plain_text()

```php
function lexbunker_plain_text( string $text ): string
```

Text as a page's words are kept: valid UTF-8, lines ending in a newline, no control characters.

- `string $text`: The text as it arrived.
- Returns `string`

