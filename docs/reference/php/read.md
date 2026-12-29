_Generated from the code by `node bin/docs.mjs`. To change this page, change the comment in the code and run it again._

# includes/read.php

Reading a PDF: the words on each page, and what the court put on the file.

Nothing here guesses. A document number comes from the name the court's
system gave the download, from the stamp on the page, or from a name that
states the number and nothing else ("Doc 34.pdf"); a filed date comes from
the stamp only. A file that says none of these is still listed, by its name.

## Constants

### LEXBUNKER_OCR_DPI

```php
const LEXBUNKER_OCR_DPI = 300;
```

Dots per inch a scanned page is rendered at before OCR.

### LEXBUNKER_DOUBLED_SHARE

```php
const LEXBUNKER_DOUBLED_SHARE = 0.5;
```

The share of a page's letters and figures that stand in a stretch
written twice in a row, at or above which its text layer was laid down
twice: a program that drew the page's words twice, a little apart, or an
OCR layer laid over print, gives every word or line twice ("legal legal
bills. bills."). Ordinary text repeats a word now and then and a
double letter often, and stays far below it.

### LEXBUNKER_UNDOUBLED_SHARE

```php
const LEXBUNKER_UNDOUBLED_SHARE = 0.95;
```

The share of a doubled page's letters and figures that must stand in a
pair for the page to be taken once: below it, what is left would still
be twice in places, and the page is read by OCR instead.

### LEXBUNKER_DOUBLED_LEAST

```php
const LEXBUNKER_DOUBLED_LEAST = 40;
```

The fewest letters and figures a page must hold to be found doubled: a page that says less is taken as it is.

### LEXBUNKER_DOUBLED_REACH

```php
const LEXBUNKER_DOUBLED_REACH = 240;
```

The longest stretch looked for twice in a row, in bytes: longer than a page's widest line.

### LEXBUNKER_SCAN_LETTERS

```php
const LEXBUNKER_SCAN_LETTERS = 40;
```

How few letters a page's text layer may hold beside the court's stamp and
still be taken for a scan the court stamped: under a short line of print,
which is an exhibit's cover or a page number and never the page itself.

### LEXBUNKER_SCAN_BLOCK

```php
const LEXBUNKER_SCAN_BLOCK = 300;
```

How many letters a page's text layer may hold, stamps aside, and still be
a short block of print laid over a scan (a header, a page number, a
scanner's line) when a picture covers the page (LEXBUNKER_SCAN_COVER).

### LEXBUNKER_SCAN_COVER

```php
const LEXBUNKER_SCAN_COVER = 0.5;
```

What part of a page its pictures must cover for the page to be a scan: most of it.

### LEXBUNKER_POINTS_PER_INCH

```php
const LEXBUNKER_POINTS_PER_INCH = 72;
```

Points to the inch: a picture's size on the page is its pixels over its resolution, times this.

### LEXBUNKER_OCR_GAIN

```php
const LEXBUNKER_OCR_GAIN = 8;
```

How many letters OCR must find on a stamped page beyond its text layer for
its reading to be kept: a word or two. Fewer is a speck, or the stamp read
a second time.

### LEXBUNKER_OCR_SAME_LINE

```php
const LEXBUNKER_OCR_SAME_LINE = 0.7;
```

How much of a line OCR read must already be in the page's text layer, word for word, for the line to be the layer's own.

### LEXBUNKER_READER

```php
const LEXBUNKER_READER = '9';
```

The version of how a file is read: what its name, its stamp and a court's
list are taken to say, and whether its pages are a transcript's, which
are then read as they are laid out. Raised when a change to that should
reach the papers already read; each is then read again once, and where
its file is still the one that was read, the words OCR or a person gave
its scanned pages are kept as they are.

### LEXBUNKER_PDF_HEADER_REACH

```php
const LEXBUNKER_PDF_HEADER_REACH = 1024;
```

How far into a file its "%PDF-" header may sit: the format allows other bytes before it within this many.

### LEXBUNKER_SHARED_NAMES_MIN

```php
const LEXBUNKER_SHARED_NAMES_MIN = 3;
```

How many of NYSCEF's names a folder needs before what they share can be read as the defendant.

### LEXBUNKER_NYSCEF_NAME

```php
const LEXBUNKER_NYSCEF_NAME = '/^\d+_([A-Z]?\d{6,})_(.+?)_v_(.+)_(\d+)\.pdf$/';
```

A NYSCEF download's name: its document number, the case number, the plaintiff, then the defendant and the type run together, and the number again.

### LEXBUNKER_NUMBER_NAME

```php
const LEXBUNKER_NUMBER_NAME = '/^Doc\.?[ _]+(\d{1,5})(?:-(\d{1,3}))?\.pdf$/i';
```

The name a person gives a paper saved from PACER, which is its document
number and nothing else: "Doc 34.pdf", and "Doc 5-1.pdf" for an
attachment. The number stands apart from the word and is no longer than a
docket's, five digits and three for an attachment: "DOC001.pdf" is a
scanner's count and "Doc 20310310.pdf" a date. The word spelled out is
not read, since "Document 1.pdf" is a name programs give by themselves.

### LEXBUNKER_CASE_NUMBER

```php
const LEXBUNKER_CASE_NUMBER = '/^(?:\d{1,2}[:-])?\d{2}-(?:[a-z]{2,4}-)?\d{3,6}(?:-[a-z0-9]{1,6})*$/i';
```

A federal case number as CM/ECF prints it on a header: "1:31-cv-01234",
"3-31-40125-abc", "31-40125". What a header gives in its place when its
font garbles the text layer is none of these.

## Functions

### lexbunker_pdf_pages()

```php
function lexbunker_pdf_pages( string $path, bool $columns = false ): array
```

The words on each page of a PDF, first page first. A page with no text
layer comes back as an empty string.

It is read by poppler's pdftotext when the host has it (it is faster and
reads more files), by the bundled PHP parser otherwise, so a host with no
shell still reads text.

With `$columns`, poppler keeps each line of the page as one line, its
columns padded apart with spaces, which is how a table is read, and a
transcript, whose lines then keep their numbers. The bundled parser has
one way of reading and separates a line's cells with tabs.

- `string $path`: The PDF's path.
- `bool $columns`: Whether to keep the columns of each line apart, for a page that is a table or is set in numbered lines.
- Returns `list<string>`

### lexbunker_pdf_first_page()

```php
function lexbunker_pdf_first_page( string $path ): string
```

The words on a PDF's first page, as lexbunker_pdf_pages() reads them, for
a question only that page answers (whether a file is a court's list)
without reading the rest. poppler is asked for the one page; the bundled
parser has no such way and reads the whole file, so it is only for a PDF
small enough that this is quick.

- `string $path`: The PDF's path.
- Returns `string`: '' when the file cannot be read or the page has no text layer.

### lexbunker_form_feed_pages()

```php
function lexbunker_form_feed_pages( array $out ): array
```

The pages pdftotext printed, split at the form feed that ends each one.

- `string[] $out`: The lines it printed.
- Returns `list<string>`

### lexbunker_pdftotext_raw()

```php
function lexbunker_pdftotext_raw( string $pdftotext, string $path ): array
```

The words on each page of a PDF in the order the page writes them
(pdftotext's -raw), each line as it was written; empty when it fails.

- `string $pdftotext`: The program's path.
- `string $path`: The PDF's path.
- Returns `list<string>`

### lexbunker_pages_once()

```php
function lexbunker_pages_once( array $pages, ?callable $written = null ): array
```

Each page's words once. A page whose text is doubled
(lexbunker_page_once()) is taken from the text read in the order the page
was written, where each stretch is next to its copy, and kept once; or,
when that cannot be done surely, given as no text, so that OCR reads it
as it reads a page with no text layer.

- `string[] $pages`: The words on each page, as read.
- `callable|null $written`: What gives each page's words in the order the page wrote them; the pages as read when left out.
- Returns `list<string>`

### lexbunker_page_once()

```php
function lexbunker_page_once( string $text ): array
```

A page's text with every stretch written twice in a row kept once, and
the share of its letters and figures that stood in such a pair
(`share`, 0 for a page of fewer than LEXBUNKER_DOUBLED_LEAST).

At each word it finds the longest stretch, up to LEXBUNKER_DOUBLED_REACH,
that the text gives again straight after it, with only space or a line's
end between: "THE COURT: THE COURT:" and "THE COURT:THE COURT:" are both
"THE COURT:", and a figure run into its copy, "11", is "1". Only on a
page that is doubled throughout does every stretch begin at a copy's
start; on any other the share stays low, and its text is not used.

- `string $text`: The words on the page.
- Returns `array{text: string, share: float}`

### lexbunker_ocr_lacks()

```php
function lexbunker_ocr_lacks(): array
```

The programs reading a scanned page on this computer needs and it does not
have: poppler's pdftoppm, which makes a picture of the page, and
tesseract, which reads the picture. Empty when it has both.

- Returns `list<string>`

### lexbunker_ocr_page()

```php
function lexbunker_ocr_page( string $path, int $page ): string
```

One scanned page read by tesseract, or '' when it found no words there. A
host that lacks the programs (lexbunker_ocr_lacks()) reads nothing, and
is not asked.

- `string $path`: The PDF's path.
- `int $page`: The page's number, the first being 1.
- Returns `string`

### lexbunker_letters()

```php
function lexbunker_letters( string $text ): int
```

How many letters a text holds. Digits are not counted: a stamp leaves its
control numbers behind, and a ruled page its line numbers, and neither is
a word of the page.

- `string $text`: The text.
- Returns `int`

### lexbunker_is_thin()

```php
function lexbunker_is_thin( string $layer ): bool
```

Whether a page's text layer is not the page: it is empty, or it is the
stamp the court's system printed on a scan and next to nothing else
(LEXBUNKER_SCAN_LETTERS). A short page that carries no stamp is taken at
its word here; lexbunker_page_is_scan() adds the picture to the question.

- `string $layer`: The words of the page's text layer.
- Returns `bool`

### lexbunker_page_is_scan()

```php
function lexbunker_page_is_scan( string $path, int $page, string $layer ): bool
```

Whether a page is a scan, to be read by OCR whatever its text layer says:
its layer is thin (lexbunker_is_thin()), or a picture covers most of the
page (LEXBUNKER_SCAN_COVER) and the layer is a short block beside the
stamps (LEXBUNKER_SCAN_BLOCK), as when another program has printed a
header or a page number over a scan. A page with a small picture on print
is print. Where this host cannot tell how much of a page a picture covers,
only the thin layer says.

- `string $path`: The PDF's path.
- `int $page`: The page's number, the first being 1.
- `string $layer`: The words of the page's text layer.
- Returns `bool`

### lexbunker_ocr_beyond()

```php
function lexbunker_ocr_beyond( string $layer, string $words ): string
```

What OCR read on a page beyond its text layer: the lines of its reading
whose words are not, for the most part, the layer's own
(LEXBUNKER_OCR_SAME_LINE). OCR reads the court's stamp too, a letter off
here and there, and those lines are the layer's, which has them exactly.

- `string $layer`: The words of the page's text layer.
- `string $words`: The words OCR read on the page.
- Returns `string`

### lexbunker_ocr_over()

```php
function lexbunker_ocr_over( string $layer, string $words ): array
```

What a stamped scan is kept as once OCR has read it: its words, and whether
they are OCR's. When OCR found more than the text layer holds
(LEXBUNKER_OCR_GAIN), the page keeps the layer first, which is the court's
stamp exactly as the court set it, and under it what OCR read beyond it.
Otherwise the page is its text layer and nothing else, as any page with
the court's own text is.

- `string $layer`: The words of the page's text layer; not empty.
- `string $words`: The words OCR read on the page; '' when it found none.
- Returns `array{0: string, 1: bool}`: The page's words, and whether OCR's reading is among them.

### lexbunker_page_has_picture()

```php
function lexbunker_page_has_picture( string $path, int $page ): ?bool
```

Whether a page of a PDF has a picture on it, as every scan does: true or
false as poppler's pdfimages says, null when this host has no pdfimages
or it could not open the file. A stamped page with no picture is print,
however short, and OCR has nothing to find on it.

- `string $path`: The PDF's path.
- `int $page`: The page's number, the first being 1.
- Returns `?bool`

### lexbunker_page_picture_cover()

```php
function lexbunker_page_picture_cover( string $path, int $page ): ?float
```

What part of a page its pictures cover, from 0 to 1: the area each picture
has on the page, from its pixels and resolution as pdfimages lists them,
over the page's area as pdfinfo gives it. Null when this host lacks either
program or they could not read the file or the page.

- `string $path`: The PDF's path.
- `int $page`: The page's number, the first being 1.
- Returns `?float`

### lexbunker_program()

```php
function lexbunker_program( string $name ): string
```

The full path of a program on this host, or '' when it is absent or PHP may not run programs.

- `string $name`: The program's name, such as `pdftotext`.
- Returns `string`

### lexbunker_is_pdf()

```php
function lexbunker_is_pdf( string $path ): bool
```

Whether a file is a PDF by what it holds, not by its name: a download that
failed is often a web page saved under the PDF's name.

- `string $path`: The file's path.
- Returns `bool`

### lexbunker_read_name()

```php
function lexbunker_read_name( string $basename, string $defendant = '' ): ?array
```

What a download's name says, when a court's system named it.

NYSCEF: 5_I2099000123_Jane_Q_Roe_v_John_Q_Public_DECISION_+_ORDER_ON_MOTION_5.pdf
PACER:  3-24-40125 ECF 5.pdf, and 3-24-40125 ECF 5-1.pdf for the first attachment to entry 5

NYSCEF runs the defendant and the type together. Told the folder's
defendant (lexbunker_shared_defendant()), the type is what follows it;
otherwise the type is the capitals the name ends in, which is wrong for a
party NYSCEF itself wrote in capitals.

- `string $basename`: The file's name, without its folder.
- `string $defendant`: The defendant as the folder's names spell it, underscores kept; '' when not known.
- Returns `array{court: string, number: int|string, title: string, type_length: int, case_number: string, caption: string}|null`: `type_length` is how many characters the type has in a NYSCEF name, where a long one is cut short; 0 for a federal name, which holds no type.

### lexbunker_named_number()

```php
function lexbunker_named_number( string $basename ): int|string|null
```

The document number a file's name states when the name is that and nothing
else (LEXBUNKER_NUMBER_NAME); null for any other name, one that says more
("Doc 34 order.pdf") included. Such a name says the number and not whose
it is, so it is asked only after the names the courts' systems give and
the stamp on the page.

- `string $basename`: The file's name, without its folder.
- Returns `int|string|null`

### lexbunker_number()

```php
function lexbunker_number( int|string $entry, int|string $attachment = '' ): int|string
```

A document number as the record keeps it: a whole number, or for an
attachment to a federal docket entry the entry's number and its own, as
the court writes them: "5-1".

- `int|string $entry`: The entry's number.
- `int|string $attachment`: The attachment's number within its entry; '' or 0 for the entry's own document.
- Returns `int|string`

### lexbunker_number_from()

```php
function lexbunker_number_from( mixed $written ): int|string|null
```

A document number as a person asks for it or the record holds it, in the
form the record keeps (lexbunker_number()); null for anything that is not
a document number.

- `mixed $written`: The number: 5, "5" or "5-1".
- Returns `int|string|null`

### lexbunker_number_parts()

```php
function lexbunker_number_parts( int|string $number ): array
```

The entry and the attachment a document number names, the attachment 0
for the entry's own document. Numbers are put in order by these, so 5-1
follows 5, 5-10 follows 5-2, and 6 follows them all.

- `int|string $number`: The number, as lexbunker_number() gives it.
- Returns `array{int, int}`

### lexbunker_shared_defendant()

```php
function lexbunker_shared_defendant( array $basenames ): string
```

The defendant as a folder's NYSCEF names spell it, underscores kept: the
words every name shares after "_v_", since the party is on every file and
the type differs. A word is always left for the type. '' when the folder
has fewer than LEXBUNKER_SHARED_NAMES_MIN such names or they share nothing.

Only for a party NYSCEF wrote in capitals. A party in mixed case already
ends where the capitals of the type begin, which each name says by itself,
so a folder with any such name answers ''.

- `string[] $basenames`: The folder's file names, without their folders.
- Returns `string`

### lexbunker_read_stamp()

```php
function lexbunker_read_stamp( string $text ): array
```

What the stamp on a page says: the court, the document number and the day
it was filed (yyyy-mm-dd), and on a federal header the case number. Keys
are present only for what the stamp states.

A district court's CM/ECF header is one line: "Case 1:31-cv-01234 Document
5 Filed 03/10/31 Page 1 of 3". A bankruptcy court's can set commas between
its parts and run onto a second line, "Case 3-31-40125-abc, Doc 5, Filed
03/10/31, Entered 03/10/31 12:00:00," then "Description: Main Document ,
Page 1 of 3", and where the page's own words reach that far down, one of
their lines reads between the two. Either writes an attachment to entry 5
as "5-1". Some filings' fonts garble the case number in the text layer:
the rest of the header, through its page count, is still the header, and
states no case number.

- `string $text`: The words on the page.
- Returns `array{court?: string, number?: int|string, filed?: string, case_number?: string}`

### lexbunker_iso_date()

```php
function lexbunker_iso_date( string $written ): string
```

A date as a court stamp writes it (mm/dd/yyyy, or mm/dd/yy on a federal header) as yyyy-mm-dd; '' when it is not a real day.

- `string $written`: The date as the stamp writes it.
- Returns `string`

### lexbunker_without_stamps()

```php
function lexbunker_without_stamps( string $text ): string
```

A page's text without what the court's system printed on it: NYSCEF's
filing stamp and document line, or the CM/ECF header, in either of the
shapes lexbunker_read_stamp() reads, and its page count.

- `string $text`: The page's words.
- Returns `string`

### lexbunker_stamp_lines()

```php
function lexbunker_stamp_lines( string $text ): string
```

The lines of a page's words that the court's system printed there
(lexbunker_without_stamps()), as they stand: what a page OCR read keeps of
its text layer when it is read again.

- `string $text`: The page's words.
- Returns `string`

### lexbunker_is_order()

```php
function lexbunker_is_order( string $title ): bool
```

Whether a paper, by its title, is the court's own order: a decision, an
order or a judgment, which is the kind `order` (lexbunker_type_kind() in
includes/kind.php). An order to show cause is a party's motion, and a
proposed order is a party's draft, so neither counts.

- `string $title`: The paper's title.
- Returns `bool`

