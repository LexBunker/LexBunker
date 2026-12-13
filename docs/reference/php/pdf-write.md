_Generated from the code by `node bin/docs.mjs`. To change this page, change the comment in the code and run it again._

# includes/pdf-write.php

Writing a PDF of plain words: headed sections, each beginning a page, with
a bookmark for each and the page's number at its foot.

It is small on purpose. One font is set into every file (only the letters
the file uses), so the words can be searched and copied and the file reads
the same on any computer. Nothing in a file is the time it was written:
the same words give the same bytes, every time.

The font holds Latin, Greek and Cyrillic letters. A character it does not
hold is drawn as the font's empty box and counted, so whoever asked can be
told the PDF does not show everything its source does.

It asks nothing of WordPress, so it can be tried on its own.

## Constants

### LEXBUNKER_PDF_WIDTH

```php
const LEXBUNKER_PDF_WIDTH = 612;
```

How wide the page is, in points: US Letter.

### LEXBUNKER_PDF_HEIGHT

```php
const LEXBUNKER_PDF_HEIGHT = 792;
```

How tall the page is, in points.

### LEXBUNKER_PDF_MARGIN

```php
const LEXBUNKER_PDF_MARGIN = 72;
```

The margin on every side of the words, in points: an inch.

### LEXBUNKER_PDF_FOOT

```php
const LEXBUNKER_PDF_FOOT = 40;
```

How far above the page's bottom edge the foot line sits, in points: inside the bottom margin.

### LEXBUNKER_PDF_SIZE

```php
const LEXBUNKER_PDF_SIZE = 10.5;
```

The size of the words, in points.

### LEXBUNKER_PDF_LEADING

```php
const LEXBUNKER_PDF_LEADING = 14;
```

The distance from one line to the next, in points.

### LEXBUNKER_PDF_FOOT_SIZE

```php
const LEXBUNKER_PDF_FOOT_SIZE = 8;
```

The size of the foot line, which says which page this is, in points.

### LEXBUNKER_PDF_RULE

```php
const LEXBUNKER_PDF_RULE = 0.5;
```

How thick the rule under a section's heading lines is, in points.

### LEXBUNKER_PDF_FONT_NAME

```php
const LEXBUNKER_PDF_FONT_NAME = 'LXBNKR+LiberationSans';
```

The name the font goes by inside a file: six letters that mark it as a part of the whole font, then the font's own name.

### LEXBUNKER_PDF_FONT_TABLES

```php
const LEXBUNKER_PDF_FONT_TABLES = array( 'cvt ', 'fpgm', 'glyf', 'head', 'hhea', 'hmtx', 'loca', 'maxp', 'prep' );
```

The parts of a TrueType font a PDF needs to draw its letters; the rest is left behind.

### LEXBUNKER_PDF_UNSEEN

```php
const LEXBUNKER_PDF_UNSEEN = '/[\x{00AD}\x{200B}-\x{200F}\x{2028}-\x{202E}\x{2060}-\x{2064}\x{FE00}-\x{FE0F}\x{FEFF}]/u';
```

Characters that take no room and draw nothing: left out, and not counted as missing.

### LEXBUNKER_PDF_TAB

```php
const LEXBUNKER_PDF_TAB = 4;
```

How many spaces a tab is written as.

## Functions

### lexbunker_font_read()

```php
function lexbunker_font_read( string $path ): ?array
```

A TrueType font, read: which glyph draws each character, how wide each
glyph is, and the font's own tables as bytes.

- `string $path`: The font file.
- Returns `array{tables: array<string, string>, glyphs: int, em: int, box: list<int>, ascent: int, descent: int, widths: list<int>, map: array<int, int>, long: bool}|null`: Null when the file is not a TrueType font this reads.

### lexbunker_font_subset()

```php
function lexbunker_font_subset( array $font, array $used ): string
```

A font file that holds only the glyphs asked for, each under the number
it has in the whole font: every other glyph is there and empty. A glyph
made of other glyphs (an accented letter) brings those with it.

- `array $font`: The font, as lexbunker_font_read() gives it.
- `int[] $used`: The glyphs' numbers.
- Returns `string`: The file's bytes.

### lexbunker_pdf_write()

```php
function lexbunker_pdf_write( array $sections, string $font_file ): ?array
```

Writes a PDF.

Each section begins a page: its heading lines, a rule, then its words,
running on to as many pages as they need. A line too long for the page is
turned at a space; the spaces a line begins with are kept, so quoted and
indented lines stay as they were written. Every page says which page it
is of how many.

- `array<int, array{title: string, head: string[], body: string}> $sections`: The sections: `title` is the bookmark's name, `head` the heading lines, `body` the words.
- `string $font_file`: A TrueType font to set the words in.
- Returns `array{bytes: string, pages: int, starts: list<int>, missing: int}|null`: The file; how many pages it has; the page each section begins on, counting from 1; and how many characters the font could not draw. Null when the font cannot be read.

