_Generated from the code by `node bin/docs.mjs`. To change this page, change the comment in the code and run it again._

# includes/mail-tools.php

The mail tools an agent reads a case's messages with: a filtered list,
one conversation, and how much of a mailbox the case holds. They read the
messages a person added to the case and what the Mail screen wrote down
(includes/mail-coverage.php); none reaches Mail itself.

## Constants

### LEXBUNKER_EMAILS_LIMIT

```php
const LEXBUNKER_EMAILS_LIMIT = 25;
```

Messages the list answers with when no limit is given.

### LEXBUNKER_EMAILS_MAX

```php
const LEXBUNKER_EMAILS_MAX = 100;
```

The most messages the list answers with at once.

### LEXBUNKER_EMAIL_ROLES

```php
const LEXBUNKER_EMAIL_ROLES = array( 'from', 'to', 'cc', 'any' );
```

Who on a message an address is looked for.

### LEXBUNKER_EMAIL_KINDS

```php
const LEXBUNKER_EMAIL_KINDS = array( 'mail', 'attachments' );
```

The kinds of record the list holds: every message, or those with a file attached.

### LEXBUNKER_EMAIL_DAY

```php
const LEXBUNKER_EMAIL_DAY = '/^\d{4}-\d{2}-\d{2}$/';
```

A day as the date filters take it.

## Functions

### lexbunker_mail_tools()

```php
function lexbunker_mail_tools( array $case ): array
```

The tools, by ability name, for lexbunker_tools() to offer with the rest.

- `array $case`: The `case` property every tool takes.
- Returns `array<string, array>`

### lexbunker_mail_filter_who()

```php
function lexbunker_mail_filter_who( string $said )
```

The addresses a filter names, in the form lexbunker_mail_is() takes:
`*@example.test` is the domain `@example.test`.

- `string $said`: What was asked.
- Returns `list<string>|WP_Error`

### lexbunker_mail_row_people()

```php
function lexbunker_mail_row_people( array $row, array $roles ): array
```

The people on a message in some roles, each a name and an address.

- `array $row`: The message, as lexbunker_mail_case_index() gives it.
- `string[] $roles`: `from`, `to`, `cc`, and `bcc`.
- Returns `list<array{name: string, address: string}>`

### lexbunker_mail_row_has()

```php
function lexbunker_mail_row_has( array $row, array $who, array $roles ): bool
```

Whether one of the addresses is on a message in one of the roles.

- `array $row`: The message, as lexbunker_mail_case_index() gives it.
- `string[] $who`: The addresses and domains, as lexbunker_mail_who() gives them.
- `string[] $roles`: `from`, `to`, `cc`, and `bcc`.
- Returns `bool`

### lexbunker_mail_row_names()

```php
function lexbunker_mail_row_names( array $row, array $words, array $roles ): bool
```

Whether a message has, in one of the roles, a person whose name and
address together hold every word of a name, in any order and any case of
letter: "Sam Poe" is found in "Samuel R. Poe, Esq." and in
"sam.poe@example.test". The words must all be one person's.

- `array $row`: The message, as lexbunker_mail_case_index() gives it.
- `string[] $words`: The words of the name, in small letters.
- `string[] $roles`: `from`, `to`, `cc`, and `bcc`.
- Returns `bool`

### lexbunker_mail_tool_row()

```php
function lexbunker_mail_tool_row( array $row ): array
```

A message as the tools give it: everyone on it, what was attached,
its conversation and whether it was answered.

- `array $row`: The message, as lexbunker_mail_case_index() gives it.
- Returns `array<string, mixed>`

### lexbunker_mail_text_found()

```php
function lexbunker_mail_text_found( array $rows, string $phrase ): array
```

Of the messages given, those whose subject, body or attachment words hold
a phrase, as one run of words in any case of letter. Each comes with
`matched_in`: `subject`, `body` and `attachment: <name>`. The body is what
follows the headers on the message's page.

- `list<array> $rows`: The messages.
- `string $phrase`: The phrase.
- Returns `list<array>`: The messages that hold it, each with `matched_in`.

### lexbunker_mail_filtered()

```php
function lexbunker_mail_filtered( array $index, $input )
```

The messages of a case that pass the filters the emails tool takes:
`address` and `name`, each in `role`; `since` and `until`; `subject`;
`kind`; and `exclude_automated`.

- `list<array> $index`: The messages.
- `mixed $input`: The tool's input.
- Returns `list<array>|WP_Error`

### lexbunker_tool_emails()

```php
function lexbunker_tool_emails( $input )
```

The mail of a case, filtered: `total` messages pass; `offset` and `limit`
say which are in `rows`; with `text`, `unread_attachments` counts the
attachments of the messages that passed the other filters that have no
words in the record, which the phrase was not looked for in.

- `mixed $input`: The tool's input.
- Returns `array|WP_Error`

### lexbunker_tool_email_thread()

```php
function lexbunker_tool_email_thread( $input )
```

One conversation of a case, oldest first.

- `mixed $input`: The tool's input: `thread_id`, or the `file` of a message in it.
- Returns `array|WP_Error`

### lexbunker_tool_email_coverage()

```php
function lexbunker_tool_email_coverage( $input )
```

How much of Mail the case holds, for each address the Mail screen has
counted or the person has added messages by.

- `mixed $input`: The tool's input: `address`, or none for every one.
- Returns `array|WP_Error`

### lexbunker_mail_read_facts()

```php
function lexbunker_mail_read_facts( int $case_id, array $paper ): array
```

What the document tool adds when the paper is a mail message: who is on
it, what was attached, its conversation and whether it was answered.

- `int $case_id`: The case.
- `array $paper`: The paper, as lexbunker_paper_row() gives it.
- Returns `array<string, mixed>`: Nothing for a paper that is not a message.

