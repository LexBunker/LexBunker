_Generated from the code by `node bin/docs.mjs`. To change this page, change the comment in the code and run it again._

# includes/mail-headers.php

What a message's headers say that the envelope does not: who it was
blind-copied to, which messages it answers, and whether a machine sent
it. Kept with the message when it is added; for a message added before
they were kept, read again from the copy the site holds.

## Constants

### LEXBUNKER_MAIL_BULK

```php
const LEXBUNKER_MAIL_BULK = array( 'bulk', 'junk', 'list', 'auto_reply' );
```

Values of Precedence that mark mail a list or a system sent.

### LEXBUNKER_MAIL_BOUNCE_SUBJECT

```php
const LEXBUNKER_MAIL_BOUNCE_SUBJECT = '/^(?:undeliverable|undelivered mail|delivery status notification|mail delivery (?:failed|failure)|returned mail|failure notice|delivery failure)\b/i';
```

The subjects a mail system gives a message it could not deliver.

### LEXBUNKER_MAIL_CALENDAR_SUBJECT

```php
const LEXBUNKER_MAIL_CALENDAR_SUBJECT = '/^(?:accepted|declined|tentative|tentatively accepted)\s*:/i';
```

The subjects of a reply to a calendar invitation.

### LEXBUNKER_MAIL_REPLY_SUBJECT

```php
const LEXBUNKER_MAIL_REPLY_SUBJECT = '/^\s*(?:re|aw|sv)\s*(?:\[\d+\])?\s*:/i';
```

A subject that says it answers an earlier message.

### LEXBUNKER_MAIL_HEAD_LIMIT

```php
const LEXBUNKER_MAIL_HEAD_LIMIT = 262144;
```

The most bytes of headers read from one message file; a header block is never near this.

## Functions

### lexbunker_mail_ids_in()

```php
function lexbunker_mail_ids_in( string $header ): array
```

Message-IDs in a header, without their angle brackets, in the order the
header gives them.

- `string $header`: The In-Reply-To or References header.
- Returns `list<string>`

### lexbunker_mail_is_automated()

```php
function lexbunker_mail_is_automated( array $headers, string $from, string $subject ): bool
```

Whether a machine sent a message: an Auto-Submitted other than "no", an
auto-reply flag, a Precedence of bulk, junk, list or auto_reply, a
delivery failure, or a reply to a calendar invitation.

- `array<string, string> $headers`: The message's headers, as lexbunker_mime_read() gives them.
- `string $from`: The sender's address.
- `string $subject`: The subject.
- Returns `bool`

### lexbunker_mail_raw_is_automated()

```php
function lexbunker_mail_raw_is_automated( string $raw ): bool
```

Whether a machine sent a message, from the message as it was sent.

- `string $raw`: The message.
- Returns `bool`

### lexbunker_mail_header_facts()

```php
function lexbunker_mail_header_facts( array $headers, string $subject ): array
```

What lexbunker_mail_stored_headers() keeps of a message, from its parsed headers.

- `array<string, string> $headers`: The message's headers, as lexbunker_mime_read() gives them.
- `string $subject`: The subject.
- Returns `array{bcc: list<array{name: string, address: string}>, in_reply_to: string, references: list<string>, automated: bool}`

### lexbunker_mail_head_of_file()

```php
function lexbunker_mail_head_of_file( string $path ): string
```

The header lines of a message file, read up to its first blank line and no
further, so a message carrying large attachments is never held whole.

- `string $path`: The site's copy of the message.
- Returns `string`: The header lines, or an empty string when the file cannot be read.

### lexbunker_mail_stored_headers()

```php
function lexbunker_mail_stored_headers( int $paper_id ): array
```

What a message kept in a case says of who it was blind-copied to and
which messages it answers: as kept with it, or, for a message added
before these were kept, read from the copy the site holds. Nothing is
written.

- `int $paper_id`: The message's paper.
- Returns `array{bcc: list<array{name: string, address: string}>, in_reply_to: string, references: list<string>, automated: bool}`

