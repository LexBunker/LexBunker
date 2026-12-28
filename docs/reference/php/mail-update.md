_Generated from the code by `node bin/docs.mjs`. To change this page, change the comment in the code and run it again._

# includes/mail-update.php

"Update" in the Mail dialog: the mail already available for the addresses
a case has been searched for, added in one click. Each address is searched
as the dialog searches (all days, the From, To and Cc the address was
counted with), and the messages the case does not hold are added by the
same routine as ticking them. A message the case holds without some of
its attachments is given those Mail has downloaded since. A request does
one batch of one address, so a mailbox of thousands is added over many
short requests.

An address kept from a first day adds only its mail sent on or after that
day; the messages the case already holds from before it are still given
attachments Mail has downloaded since, since that adds no message.

## Functions

### lexbunker_register_mail_update_routes()

```php
function lexbunker_register_mail_update_routes(): void
```

Registers the routes behind the dialog's Update button.

### lexbunker_route_mail_saved()

```php
function lexbunker_route_mail_saved( WP_REST_Request $request ): array
```

The addresses kept for a case, which Update looks through again, and its
two choices. Asked for `coverage`, each kept address also carries what
lexbunker_mail_coverage_row() says of it: how many of its messages the
case holds, the day of the newest, and what Mail held when it was last
counted. That reads every message of the case, so it is done only when
asked for.

- `WP_REST_Request $request`: The request, with the `case` and `coverage`.
- Returns `array{addresses: list<string>, kept: list<array<string, mixed>>, auto: bool, skip_automated: bool}`

### lexbunker_route_mail_update()

```php
function lexbunker_route_mail_update( WP_REST_Request $request )
```

Adds one batch of the messages a case lacks for one saved address, and
answers with `added`, `completed` (messages the case held that were given
attachments they lacked, from Mail or the export), `kept`, `left_out`, `refused` and
`failed` counts, `held` (the messages of the address the case already
held, told on the first batch only), `next` (where the following request
starts), `more`, and `papers`: the rows of the messages added, then of
those completed, so the first `added` rows are the new messages. When the last batch is done the address's record is written
again.

- `WP_REST_Request $request`: The request, with the `case`, `address`, `mailbox`, `skip_automated` and `offset`.

### lexbunker_mail_update_batch()

```php
function lexbunker_mail_update_batch( int $case_id, string $address, string $mailbox, bool $skip, int $offset )
```

Adds one batch of the messages a case lacks for one saved address; the
route and `wp lexbunker mail --update` both do it here, and the answer is
the route's (see lexbunker_route_mail_update()). The messages to
complete (lexbunker_mail_to_complete(), or for an export
lexbunker_mailbox_to_complete()) come first, and share the batch with
the messages to add. For an address kept from a first day,
only the messages sent on or after it are added or counted as `held`;
the case's older ones are found only to be completed.

- `int $case_id`: The case.
- `string $address`: One of the addresses kept for the case.
- `string $mailbox`: The exported mailbox to look in, or '' for Apple Mail.
- `bool $skip`: Whether to leave out messages a machine sent.
- `int $offset`: How many of the messages to complete and to add were left out or failed in earlier batches.
- Returns `array|WP_Error`

### lexbunker_mail_update_case()

```php
function lexbunker_mail_update_case( int $case_id, string $only = '', string $mailbox = '', ?bool $skip = null )
```

Updates a case from the addresses kept for it, as Update does for each in
turn: batch after batch until the address has nothing more to add. An
address whose batch adds nothing and moves the offset not at all is
stopped (`stalled`), so a message that can be neither added nor passed
over cannot hold the loop.

- `int $case_id`: The case.
- `string $only`: One kept address to update, or '' for all of them.
- `string $mailbox`: The exported mailbox to look in, or '' for Apple Mail.
- `bool|null $skip`: Whether to leave out messages a machine sent; null for the case's saved choice.
- Returns `list<array{address: string, added: int, completed: int, held: int, left_out: int, refused: int, failed: list<array{id: string, why: string}>, stalled: bool}>|WP_Error`

### lexbunker_mail_to_complete()

```php
function lexbunker_mail_to_complete( int $case_id, array $held, array $messages ): array
```

The messages found that the case holds without some of their attachments
and that Mail has more of since they were last read: whole now, or with
other files beside them (lexbunker_mail_seen()). A message whose
attachments Mail never downloads, or that could not be completed, is read
once, and then not again until Mail has something new of it. One that
names an address the case never takes mail from is not completed.

- `int $case_id`: The case.
- `array<string, int> $held`: The messages the case holds, as lexbunker_mail_keys() gives them.
- `array $messages`: The messages found, as lexbunker_mail_find() gives them.
- Returns `list<int>`: The messages to complete, by Mail's own number for each.

### lexbunker_mail_complete()

```php
function lexbunker_mail_complete( int $case_id, array $papers, array $held )
```

Reads again from Mail messages the case holds without some of their
attachments, and gives each those Mail has downloaded since
(lexbunker_mail_repair()). A message that names an address the case
never takes mail from is left as it is, and noted as read. Only a PDF
kept makes a message completed: one given only the name of another kind
of file is counted as read. One that could not be read, that Mail gives
another Message-ID, or with a PDF whose copy the site could not write,
is counted as failed and noted with what Mail has of it now, so the
failure is told once and the message is tried again only when Mail has
something new of it. A message given one PDF and failing to write
another is counted both as completed and as failed.

- `int $case_id`: The case.
- `array<int, int> $papers`: The messages, by Mail's own number for each (lexbunker_mail_to_complete()), each with the case's paper for it.
- `array<string, int> $held`: The messages the case holds, as lexbunker_mail_keys() gives them.
- Returns `array{completed: list<int>, kept: int, failed: list<array{id: int, why: string}>}|WP_Error`: `completed` is the papers of the messages given a PDF, `kept` how many were read and given none, and `failed` the messages that could not be read or completed, each with why.

### lexbunker_mail_completed()

```php
function lexbunker_mail_completed( array &$done, $id, int $paper, array $given ): void
```

Counts one message an update read again (lexbunker_mail_repair()):
completed when it was given a PDF, failed when a PDF's copy could not be
written, and kept when it was given neither.

- `array $done`: The tally, as lexbunker_mail_complete() answers it.
- `int|string $id`: The message, by the number or name its source gives it.
- `int $paper`: The case's paper for it.
- `array $given`: What lexbunker_mail_repair() answered.

### lexbunker_mail_lacking()

```php
function lexbunker_mail_lacking( array $held ): array
```

The messages a case holds that lack an attachment, each with the mark of
its source when it was last read (`_lexbunker_mail_seen`), in one
question.

- `array<string, int> $held`: The messages the case holds, as lexbunker_mail_keys() gives them.
- Returns `array<int, string>`: The mark of each, by its paper; '' for one never marked.

### lexbunker_mailbox_to_complete()

```php
function lexbunker_mailbox_to_complete( array $held, array $messages ): array
```

The messages found in an export that the case holds without some of
their attachments and that the export carries more of than when they
were last read: its mark for the message is another
(lexbunker_mailbox_mark()). A message added from an export that had not
downloaded an attachment is completed this way from a later export that
has; one the export still carries no more of is passed over. One that
names an address the case never takes mail from is not completed.

- `array<string, int> $held`: The messages the case holds, as lexbunker_mail_keys() gives them.
- `array $messages`: The messages found, as lexbunker_mailbox_find() gives them.
- Returns `list<string>`: The messages to complete, by the short name of each.

### lexbunker_mailbox_complete()

```php
function lexbunker_mailbox_complete( int $case_id, string $path, array $papers )
```

Reads again from an export messages the case holds without some of their
attachments (lexbunker_mailbox_to_complete()), and gives each those the
export now carries (lexbunker_mail_repair()), counted as
lexbunker_mail_complete() counts them. Each is noted with the export's
mark for it, so it is read again only once an export carries more of it.
A message no longer in the export is counted as failed.

- `int $case_id`: The case.
- `string $path`: The export: a file, or a folder.
- `array<string, int> $papers`: The messages, by the short name of each, each with the case's paper for it.
- Returns `array{completed: list<int>, kept: int, failed: list<array{id: string, why: string}>}|WP_Error`: As lexbunker_mail_complete() answers.

