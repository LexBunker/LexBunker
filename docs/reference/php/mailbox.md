_Generated from the code by `node bin/docs.mjs`. To change this page, change the comment in the code and run it again._

# includes/mailbox.php

A mailbox a person exported, read where it is: one `.mbox` file, one
`.eml` file, or a folder that holds either, however deep.

Every mail program can write one of these, so this is the way in for mail
that is not in Apple Mail on this Mac (includes/mail-store.php). It is
looked through the same way and under the same rules: nothing is written
to the export, nothing asks the network for anything, and what a search
finds is handed to whoever asked and forgotten. Only a message a person
chooses is kept (lexbunker_keep_message()).

An export has no index, so each search reads it from its first message to
its last, one message in memory at a time.

## Constants

### LEXBUNKER_MAILBOX_ID_LENGTH

```php
const LEXBUNKER_MAILBOX_ID_LENGTH = 12;
```

How many letters of a message's mark (lexbunker_mailbox_id()) name it in a list: enough that no two messages of a large mailbox share one.

### LEXBUNKER_MBOX_FROM

```php
const LEXBUNKER_MBOX_FROM = '/^From \S+.*\b\d{4}\b/';
```

The line that begins each message of an `.mbox` file: "From ", who sent it, and a date that ends in a year.

### LEXBUNKER_MBOX_QUOTED

```php
const LEXBUNKER_MBOX_QUOTED = '/^>(>*From )/';
```

A line of a message that began with "From " and was marked so it would not be read as the start of the next: one mark is taken off.

## Functions

### lexbunker_mail_who()

```php
function lexbunker_mail_who( string $said )
```

The addresses a person asked for, from what they typed: whole addresses
and whole domains, with commas or spaces between them, in small letters.
"sam@example.com, @example.org" is one address and everyone at one domain.

- `string $said`: What was typed.
- Returns `list<string>|WP_Error`: The addresses, and the domains each with its "@" in front.

### lexbunker_mail_is()

```php
function lexbunker_mail_is( string $address, array $who ): bool
```

Whether an address is one of those asked for: the same address, whatever
the case of its letters, or an address at a domain that was asked for
whole. "roe@example.com" is not "monroe@example.com", and "@example.com"
is not "@mail.example.com".

- `string $address`: The address, in small letters.
- `string[] $who`: What was asked for, as lexbunker_mail_who() gives it.
- Returns `bool`

### lexbunker_mail_by_address()

```php
function lexbunker_mail_by_address( array $messages, array $who, array $held ): array
```

Messages found, counted by each address asked for that is on them: how
many there are, how many the case already holds, how many Mail has not
downloaded to this Mac, and the first and last day among them. A message
on which two of the addresses appear counts once for each; for one address
the count is what a search of that address alone finds. The busiest
address comes first.

- `array $messages`: The messages, as lexbunker_mail_find() or lexbunker_mailbox_find() gives them.
- `string[] $who`: What was asked for, as lexbunker_mail_who() gives it.
- `array $held`: The messages the case holds, as lexbunker_mail_keys() gives them.
- Returns `list<array{address: string, messages: int, in_case: int, absent: int, first: string, last: string}>`

### lexbunker_mailbox_files()

```php
function lexbunker_mailbox_files( string $path )
```

The files of an export that hold mail, in an order that is the same each
time: a `.eml` file is one message; a `.mbox` file, or a file named
`mbox` (which is how Apple Mail exports a mailbox, inside a folder named
for it), is many.

- `string $path`: The export: a file, or a folder.
- Returns `list<string>|WP_Error`: The files' paths; or why there is nothing to read.

### lexbunker_mailbox_each()

```php
function lexbunker_mailbox_each( array $files ): Generator
```

Each message of an export in turn, as it was sent.

In an `.mbox` file a message begins at a line that starts "From " after an
empty line; a line of a message that itself began "From " was marked with
">" when the file was written, and one mark is taken off again.

- `string[] $files`: The export's files, as lexbunker_mailbox_files() gives them.
- Returns `Generator<int, array{raw: string, where: string, stamp: int}>`: For each message: the message, the file it is in with the byte it begins at, and the moment the file says it arrived (0 when the file says none).

### lexbunker_mailbox_envelope()

```php
function lexbunker_mailbox_envelope( string $raw, int $stamp ): ?array
```

What a message says of itself in its headers, without its body being
read: its Message-ID, when it was sent, who it is from, to and copied to,
its subject, and the earlier messages it says it answers.

- `string $raw`: The message as it was sent.
- `int $stamp`: The moment the export says it arrived, used when the message carries no date of its own.
- Returns `array{key: string, sent: int, from: array{name: string, address: string}, to: list<array>, cc: list<array>, subject: string, refs: list<string>}|null`: Null for bytes that are not a message: nothing in them says who it is from or to, or when.

### lexbunker_mailbox_id()

```php
function lexbunker_mailbox_id( string $key ): string
```

The short name a list gives a message of an export, made from its
Message-ID: the same message has the same name each time the export is
read, and in every file of it that holds a copy.

- `string $key`: The Message-ID, without its angle brackets.
- Returns `string`

### lexbunker_mailbox_mark()

```php
function lexbunker_mailbox_mark( array $read ): string
```

What an export carries of a message's attachments, as one short mark: the
name and size of each part. A part the exporting program had not
downloaded is there, named and empty; a later export that carries it
gives the message another mark (lexbunker_mailbox_to_complete()).

- `array $read`: The message, as lexbunker_mime_read() gives it.
- Returns `string`

### lexbunker_mailbox_find()

```php
function lexbunker_mailbox_find( string $path, array $who, array $roles, string $since = '', string $until = '', string $keyword = '', array $mine = array(), array $refuse = array() )
```

The messages in an export from, to or copied to the addresses asked for,
the newest first, for a person to choose among. A message the export
holds twice (received in one mailbox, sent from another) is one message
here. What an answer quotes of an earlier message is part of the answer,
never a message of its own.

Each message comes as lexbunker_mail_find() gives one, with these
differences: its `id` is the short name lexbunker_mailbox_id() makes, its
`box` is the file it was read from, `cc` counts who it is copied to,
`on_disk` is always `whole`, and its `mark` is what the export carries of
what was attached (lexbunker_mailbox_mark()). A message whose export
holds an attachment's part named and empty is added without it, and an
update from a later export that carries it gives it the file
(lexbunker_mailbox_complete()). Of a message the export holds twice, the
first copy is the one read, here and there.

Its `thread` is the short name of the earliest message of its
conversation. A conversation is every message joined to another by what
each says it answers (Message-ID, In-Reply-To and References), whether or
not the others are among the messages found: an answer to an answer is in
the conversation of the first message even when it names only the second.

When the person's own addresses are given, a message from one of them
also says whether it was `answered`: whether the export holds a later
message in the same conversation from one of the addresses asked for. It
is told from the whole export, so an answer is seen whether or not it is
among the messages found. On any other message `answered` is null.

- `string $path`: The export: a file, or a folder.
- `string[] $who`: The addresses and domains, as lexbunker_mail_who() gives them.
- `string[] $roles`: Which of `from`, `to` and `cc` count.
- `string $since`: The first day to look in, yyyy-mm-dd; '' for no first day.
- `string $until`: The last day, yyyy-mm-dd; '' for none.
- `string $keyword`: Words the subject or the message's own words must hold, in any case of letter; '' for any message.
- `string[] $mine`: The person's own addresses, in small letters; none, and no message says whether it was answered.
- `string[] $refuse`: The addresses a case never takes mail from (lexbunker_mail_never()); a message that names one of them in its From, To or Cc is marked `refused`, and is still listed.
- Returns `array{messages: list<array>, more: bool, unread: list<string>}|WP_Error`: `unread` names where in the export something stood that is not a message; the rest is read all the same.

### lexbunker_add_mailbox()

```php
function lexbunker_add_mailbox( int $case_id, string $path, array $ids, bool $skip_automated = false, array $except = array() )
```

Adds messages from an export to a case, by the short names a search of it
gave them. Each is copied as a message from Mail is; one the case already
holds is left as it is. The export is not changed.

- `int $case_id`: The case.
- `string $path`: The export: a file, or a folder.
- `string[] $ids`: The messages, by the short name of each.
- `bool $skip_automated`: Whether to leave out a message a machine sent.
- `array $except`: Addresses and domains to refuse for this call besides the case's own list.
- Returns `array{added: list<int>, kept: int, left_out: int, refused: int, failed: list<array{id: string, why: string}>}|WP_Error`: As lexbunker_add_mail() answers.

### lexbunker_mail_mine()

```php
function lexbunker_mail_mine( int $case_id ): array
```

The person's own addresses in a case, as they gave them
(lexbunker_set_mail_mine()): what tells their messages from everyone
else's.

- `int $case_id`: The case.
- Returns `list<string>`: The addresses, in small letters; none until some are given.

### lexbunker_set_mail_mine()

```php
function lexbunker_set_mail_mine( int $case_id, string $said )
```

Keeps the person's own addresses for a case, in place of any kept before.
Each is one whole address: a domain is not a person.

- `int $case_id`: The case.
- `string $said`: The addresses as typed, with commas or spaces between them.
- Returns `list<string>|WP_Error`: The addresses kept.

