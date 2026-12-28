_Generated from the code by `node bin/docs.mjs`. To change this page, change the comment in the code and run it again._

# includes/mail-index.php

The mail a case holds, as one list the mail tools read: each message with
everyone on it, what was attached and whether the words of each
attachment can be searched.

## Functions

### lexbunker_mail_not_stored_why()

```php
function lexbunker_mail_not_stored_why( string $state, string $name ): string
```

Why an attachment is listed and not kept, in plain words; empty for one
that was kept as a paper. A name ending in .pdf in any case of letter is
kept when its bytes are a PDF: it is the bytes that decide.

- `string $state`: The attachment's state: `kept`, `listed`, `absent` or `failed` (the LEXBUNKER_ATTACHED_ constants in includes/mail.php).
- `string $name`: Its file name.
- Returns `string`

### lexbunker_mail_attachment_rows()

```php
function lexbunker_mail_attachment_rows( array $mail, array $papers ): array
```

What was attached to a message, each file with what the record knows of it.
A PDF the site kept is a paper of its own, so its pages and whether
they have words come from that paper: `text_readable` is true only when
every page has words, whether the PDF's own text, OCR's reading or a
person's correction. A file that is not a PDF, and one Mail had not
downloaded, has no words in the record.

- `array $mail`: The message's envelope, as lexbunker_mail_envelope() gives it.
- `array<int, array> $papers`: The case's papers by id, as lexbunker_paper_row() gives them.
- Returns `list<array{name: string, file: string, paper: int, state: string, stored: bool, not_stored: string, pages: int, text_readable: bool}>`

### lexbunker_mail_case_index()

```php
function lexbunker_mail_case_index( int $case_id ): array
```

Every mail message in a case, oldest first, as the mail tools read them,
with each one's thread and whether it was answered
(lexbunker_mail_threaded()).

- `int $case_id`: The case.
- Returns `list<array{id: int, file: string, key: string, subject: string, sent: string, at: int, date: string, from: array, to: list<array>, cc: list<array>, bcc: list<array>, in_reply_to: string, references: list<string>, automated: bool, attachments: list<array>, thread_id: string, missing_parent: bool, missing_parent_reason: string, missing_parent_ids: list<string>, reply_status: string, replied_by: array|null, replied_at: string|null, reply_unknown_reason: string}>`

