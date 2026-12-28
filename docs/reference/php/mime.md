_Generated from the code by `node bin/docs.mjs`. To change this page, change the comment in the code and run it again._

# includes/mime.php

Reading a mail message as it was sent: its headers, the people it names,
its words and what was attached.

A message is headers, a blank line and a body; the body is text, or parts
in parts (MIME), each with headers of its own that say how its bytes were
packed and in what alphabet. Everything here takes the message's bytes and
gives plain UTF-8 back. Nothing is summarised: the words are the sender's,
the plain-text part when there is one and the HTML part with its tags
taken off when that is all there is.

It is small on purpose and asks nothing of WordPress, so each rule can be
tried on its own (bin/scorecard.php).

## Constants

### LEXBUNKER_MIME_DEPTH

```php
const LEXBUNKER_MIME_DEPTH = 12;
```

How deep parts may sit inside parts before the rest is left unread: a message nested deeper than this is not one a person wrote.

## Functions

### lexbunker_emlx_message()

```php
function lexbunker_emlx_message( string $contents ): string
```

The message inside one of Apple Mail's `.emlx` files: the file begins with
a line that counts the message's bytes, and ends with a property list of
Mail's own flags, which is left behind.

- `string $contents`: The file's bytes.
- Returns `string`: The message, or '' when the file does not begin with a count.

### lexbunker_mime_read()

```php
function lexbunker_mime_read( string $raw ): array
```

A message read: its headers by name, in small letters, each unfolded, the
subject with its encoded words made plain; its words as text; whether those words
came from an HTML part; what was attached, each with its name, its
type and its bytes; and, apart from those, the pictures set among its
words (`inline`), which are how the message looked and not files sent
with it.

- `string $raw`: The message as it was sent.
- Returns `array{headers: array<string, string>, text: string, from_html: bool, attachments: list<array{name: string, type: string, bytes: string}>, inline: list<array{name: string, type: string, bytes: string}>}`

### lexbunker_mime_key()

```php
function lexbunker_mime_key( string $raw, string $known = '' ): string
```

The one name a message goes by in a case, wherever it came from: the
Message-ID a mail program already read from it, else the one in its own
headers, else, for a message that carries none, a name made from its bytes.
Finding mail, adding it and telling whether a case holds it all ask this,
so a message without a Message-ID is known to be held as surely as one with.

- `string $raw`: The message as it was sent.
- `string $known`: The Message-ID a mail program's index gave it, when it gave one.
- Returns `string`

### lexbunker_mime_split()

```php
function lexbunker_mime_split( string $raw ): array
```

A message, or a part of one, as its headers and its body: they are parted
by the first empty line.

- `string $raw`: The message or part.
- Returns `array{0: string, 1: string}`

### lexbunker_mime_headers()

```php
function lexbunker_mime_headers( string $head ): array
```

The headers of a message or part, by name in small letters. A header
folded over several lines is one line again. Of a header given twice the
first is kept, which is the one a reader's mail program shows.

- `string $head`: The header lines.
- Returns `array<string, string>`

### lexbunker_mime_part()

```php
function lexbunker_mime_part( array $headers, string $body, array &$found, int $depth ): void
```

Reads one part into what has been found so far: its words to the plain or
the HTML pile, anything else to the attachments, and the parts of a part
each in turn. Of the alternatives a sender gives for the same words
(`multipart/alternative`), each is read; the plain pile is used when it
holds anything, so the HTML twin is never counted twice.

A picture set inside the words of an HTML message is not an attachment: it
is part of how the message looked.

- `array<string, string> $headers`: The part's headers.
- `string $body`: The part's body, still packed.
- `array $found`: The piles: `plain`, `html`, `attachments` and `inline`.
- `int $depth`: How many parts this one sits inside.

### lexbunker_mime_parts()

```php
function lexbunker_mime_parts( string $body, string $boundary ): array
```

The parts of a multipart body: what lies between the lines that are its
boundary, up to the line that closes it.

- `string $body`: The body.
- `string $boundary`: The boundary its Content-Type names.
- Returns `list<string>`

### lexbunker_mime_value()

```php
function lexbunker_mime_value( string $header ): array
```

A header's value and what it adds after semicolons: "text/plain;
charset=utf-8" is `text/plain` and a `charset`. A name spread over numbered
pieces, or given with its alphabet (RFC 2231), is put back together.

- `string $header`: The header as written.
- Returns `array{0: string, 1: array<string, string>}`: The value in small letters, and its parameters by name in small letters.

### lexbunker_mime_unpack()

```php
function lexbunker_mime_unpack( string $body, string $encoding ): string
```

A body's bytes as they were before they were packed for the post: base64
or quoted-printable undone, anything else as it is.

- `string $body`: The body as sent.
- `string $encoding`: What its Content-Transfer-Encoding says, in small letters.
- Returns `string`

### lexbunker_mime_utf8()

```php
function lexbunker_mime_utf8( string $bytes, string $charset ): string
```

Bytes written in some alphabet, as UTF-8. An alphabet this computer does
not know, or none named, is taken for UTF-8 when the bytes are that and
for Latin-1 otherwise, which is what such mail nearly always is; no byte
is left that is not UTF-8.

- `string $bytes`: The bytes.
- `string $charset`: The alphabet they are said to be in.
- Returns `string`

### lexbunker_mime_words()

```php
function lexbunker_mime_words( string $value ): string
```

A header with its encoded words made plain: "=?UTF-8?B?...?=" and
"=?ISO-8859-1?Q?...?=" (RFC 2047) become the words they stand for. The
space between two encoded words that follow each other is only how a long
word was cut, and goes.

- `string $value`: The header's value as written.
- Returns `string`

### lexbunker_mime_people()

```php
function lexbunker_mime_people( string $header ): array
```

The people a header names, in the order it names them: each with the
address, in small letters, and the name written beside it, when one is.
"Jane Roe &lt;jane@example.com>, john@example.com" is two people. A comma
inside a quoted name does not part two people.

- `string $header`: A From, To or Cc header as written; an encoded name is made plain here.
- Returns `list<array{name: string, address: string}>`

### lexbunker_mime_moment()

```php
function lexbunker_mime_moment( string $header ): ?DateTimeImmutable
```

The moment a Date header gives, or null when it gives none that can be read.

- `string $header`: The header as written: "Mon, 10 Mar 2031 14:32:05 -0400 (EDT)".
- Returns `?DateTimeImmutable`

### lexbunker_html_text()

```php
function lexbunker_html_text( string $html ): string
```

The words of an HTML message: its blocks become lines, its tags go, and
what it writes as entities becomes the characters. Nothing is summarised
or put in another order.

- `string $html`: The HTML.
- Returns `string`

### lexbunker_mime_tidy()

```php
function lexbunker_mime_tidy( string $text ): string
```

A message's words kept tidy: one kind of line ending, no spaces left at
the ends of lines, and never more than one empty line together. The words
and their order stay the sender's.

- `string $text`: The words.
- Returns `string`

