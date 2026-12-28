_Generated from the code by `node bin/docs.mjs`. To change this page, change the comment in the code and run it again._

# includes/mail-store.php

Apple Mail's own store on this Mac, read where it is.

Mail keeps an index of every message (`MailData/Envelope Index`, a SQLite
file) and each message in a file of its own (`.emlx`) under the mailbox it
is in. The index is opened read-only and answers who a message is from and
to in a moment, whatever the size of the mailbox; a message's words are
read from its file only once it is chosen.

Nothing here signs in to anything or asks the network for anything, and
nothing here writes: not to Mail's store, and not to the record. What is
found is handed to whoever asked and forgotten (includes/mail.php keeps
only the messages a person ticks).

macOS guards this folder. The program that runs WordPress needs Full Disk
Access before any of it can be read, and lexbunker_mail_store() says so
in plain words when it has not been given.

## Constants

### LEXBUNKER_MAIL_LIMIT

```php
const LEXBUNKER_MAIL_LIMIT = 5000;
```

Messages a search of the store answers with at most, the newest first; a narrower span of days finds the rest.

### LEXBUNKER_MAIL_TO

```php
const LEXBUNKER_MAIL_TO = 0;
```

How the index marks a recipient a message was addressed to.

### LEXBUNKER_MAIL_CC

```php
const LEXBUNKER_MAIL_CC = 1;
```

How the index marks a recipient a message was copied to.

### LEXBUNKER_MAIL_INDEX

```php
const LEXBUNKER_MAIL_INDEX = 'MailData/Envelope Index';
```

The index, inside the store.

### LEXBUNKER_MAIL_BINS

```php
const LEXBUNKER_MAIL_BINS = '/trash|junk|spam|deleted/i';
```

Words in a mailbox's address that say it holds what was thrown away or never wanted: a copy of a message anywhere else is preferred to one there.

## Hooks

### lexbunker_mail_store

```php
apply_filters( 'lexbunker_mail_store', defined( 'LEXBUNKER_MAIL_STORE' ) ? (string) LEXBUNKER_MAIL_STORE : '' )
```

Filters where Apple Mail's store is. A test points it at a made-up store; a person whose mail lives on another disk points it there.

- `string $folder`: The folder that holds `MailData/Envelope Index`; '' to look in the usual place.

### lexbunker_mail_zone

```php
apply_filters( 'lexbunker_mail_zone', $zone )
```

Filters the clock mail is dated by.

- `DateTimeZone $zone`: The timezone a message's day is told in.

## Functions

### lexbunker_mail_store()

```php
function lexbunker_mail_store()
```

The folder Apple Mail keeps its mail in on this computer, the newest
version of it: the one that holds `MailData/Envelope Index`.

- Returns `string|WP_Error`: The folder's path; or, in plain words, why there is none to read: this is not a Mac, Mail has never been set up, or macOS has not let this program in.

### lexbunker_mail_shut()

```php
function lexbunker_mail_shut(): WP_Error
```

What is said when macOS will not let this program read Mail's folder, with what to do about it.

- Returns `WP_Error`

### lexbunker_mail_index()

```php
function lexbunker_mail_index()
```

Mail's index, opened so that it can only be read. Mail may be running and
writing to it; a reader does not get in its way.

- Returns `PDO|WP_Error`

### lexbunker_mail_zone()

```php
function lexbunker_mail_zone(): DateTimeZone
```

The clock mail is dated by: this site's own when a timezone has been set
for it, and otherwise this computer's, which is the one Mail shows a
message's day by.

- Returns `DateTimeZone`

### lexbunker_mail_find()

```php
function lexbunker_mail_find( string $address, array $roles, string $since = '', string $until = '', string $keyword = '', array $refuse = array() )
```

The messages in Mail from, to or copied to the addresses asked for, the
newest first, for a person to choose among. Several addresses may be
asked for at once, and a whole domain as "@example.com"
(lexbunker_mail_who()). An address is matched whole, whatever the case of
its letters: "roe@example.com" does not find "monroe@example.com". A
message Mail keeps in several mailboxes is one message here, and the copy
in the trash is the last one taken.

With a keyword, only the messages whose subject or own words hold it, in
any case of letter, among the newest the index gives: a message Mail has
not downloaded to this Mac has only its subject to be found by.

Each message comes with its `id` (Mail's own number for the copy), `sent`
as yyyy-mm-dd hh:mm on the mail clock, `from` and the first person it is
`to` (each a `name` and `address`), how many `others` it is to besides,
its `subject`, the mailbox it is in (`box`), its `thread`, how many
`attachments` Mail's index counts on it, as which of `from`, `to` and
`cc` the address is on it (`as`), its Message-ID (`key`), whether Mail
has it on this Mac whole (`whole`), without its attachments (`partial`) or
not at all (`absent`), and the address of everyone it is from, to or
copied to (`people`), in small letters.

- `string $address`: The addresses and domains, as typed: with commas or spaces between them.
- `string[] $roles`: Which of `from`, `to` and `cc` count.
- `string $since`: The first day to look in, yyyy-mm-dd; '' for no first day.
- `string $until`: The last day, yyyy-mm-dd; '' for none.
- `string $keyword`: Words the subject or the message's own words must hold; '' for any message.
- `string[] $refuse`: The addresses a case never takes mail from (lexbunker_mail_never()); a message that names one of them in its From, To or Cc is marked `refused`, and is still listed.
- Returns `array{messages: list<array>, more: bool}|WP_Error`

### lexbunker_mail_recipients()

```php
function lexbunker_mail_recipients( PDO $index, array &$messages ): void
```

Fills in, on messages found, the first person each is to, how many
others it is to besides, and everyone it is from, to or copied to, in one
question of the index.

- `PDO $index`: Mail's index.
- `array $messages`: The messages, as lexbunker_mail_find() makes them; changed in place.

### lexbunker_mail_file()

```php
function lexbunker_mail_file( string $store, string $url, int $id ): ?array
```

Where Mail keeps one copy of a message on this Mac. A mailbox is a folder
named for it under its account; inside is one folder Mail names itself,
and under that the messages sit a thousand to a folder, by their number:
message 388042 is `Data/8/8/3/Messages/388042.emlx`. A message whose
attachments Mail has not downloaded is `388042.partial.emlx`, and the
attachments it has downloaded since are beside it, under `Attachments`.

- `string $store`: The store's folder.
- `string $url`: The mailbox's address in the index: `imap://ACCOUNT/INBOX`.
- `int $id`: The message's number in the index.
- Returns `array{path: string, partial: bool, attachments: string}|null`: The file, whether it lacks its attachments, and the folder its downloaded attachments would be in; null when Mail does not have the message on this Mac.

### lexbunker_mail_message()

```php
function lexbunker_mail_message( int $id )
```

One message, read from Mail to be kept: the message as it was sent, the
moment the index says it was sent, its Message-ID, the names of what the
index says is attached, and the attachments Mail keeps beside a message
it has without them, each by name with its file's path.

- `int $id`: The message's number in Mail's index, as lexbunker_mail_find() gives it.
- Returns `array{id: int, raw: string, sent: int, key: string, partial: bool, names: list<string>, beside: array<string, string>}|WP_Error`

### lexbunker_mail_beside()

```php
function lexbunker_mail_beside( string $folder ): array
```

The attachments Mail keeps beside a message, each by name with its
file's path: the folder lexbunker_mail_file() names, walked to its files.

- `string $folder`: The folder.
- Returns `array<string, string>`

### lexbunker_mail_seen()

```php
function lexbunker_mail_seen( array $got ): string
```

What Mail had of a message when it was read: whether the message was
whole, and the name and size of each attachment beside it, as one short
mark. A message kept without some of its attachments keeps the mark
(`_lexbunker_mail_seen`), and an update reads it again only once Mail's
mark for it is another.

A message from an exported mailbox carries its own `mark` instead
(lexbunker_mailbox_mark()), so an update from the export reads it again
only once the export carries more of it.

- `array $got`: The message, as lexbunker_mail_message() gives it; `partial` and `beside` are enough.
- Returns `string`: The export's `mark` for a message from an exported mailbox; '' for one that came from neither.

### lexbunker_mail_seen_now()

```php
function lexbunker_mail_seen_now( array $ids ): array
```

Mail's mark for each of some messages as it stands, read from where each
is kept on this Mac and never from the message itself (lexbunker_mail_seen()).

- `int[] $ids`: The messages, by Mail's own number for each.
- Returns `array<int, string>`: The mark of each Mail has on this Mac, by its number.

