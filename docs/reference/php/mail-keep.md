_Generated from the code by `node bin/docs.mjs`. To change this page, change the comment in the code and run it again._

# includes/mail-keep.php

The addresses a case's mail is kept up to date for, and the two choices
that go with them. An address is kept by being written into the case's
`mail_coverage` record (mail-coverage.php), the list Update reads; it need
not have been searched, and keeping it adds no message by itself. The
choices (`mail_keep` term meta) are whether the explorer runs Update on
its own when it opens the case, and whether Update leaves out automated
notices.

## Constants

### LEXBUNKER_MAIL_AUTO_MINUTES

```php
const LEXBUNKER_MAIL_AUTO_MINUTES = 10;
```

Minutes between one automatic update of a case and the next.

### LEXBUNKER_MAIL_AUTO_TURN

```php
const LEXBUNKER_MAIL_AUTO_TURN = 'lexbunker_mail_auto_';
```

The option, ended by a case's id, that holds when its last automatic update was given out, so only one asker gets each turn.

## Functions

### lexbunker_register_mail_keep_routes()

```php
function lexbunker_register_mail_keep_routes(): void
```

Registers the routes behind the dialog's list of kept addresses.

### lexbunker_mail_keep_settings()

```php
function lexbunker_mail_keep_settings( int $case_id ): array
```

The case's two choices. Automatic updating is on unless it was turned off.

- `int $case_id`: The case.
- Returns `array{auto: bool, skip_automated: bool, auto_at: int}`: `auto_at` is when the last automatic update began, as a Unix time; 0 for none.

### lexbunker_mail_keep_save()

```php
function lexbunker_mail_keep_save( int $case_id, array $change ): void
```

Writes the case's choices; those not given stay as they were.

- `int $case_id`: The case.
- `array<string, mixed> $change`: Any of `auto`, `skip_automated` and `auto_at`.

### lexbunker_mail_kept_addresses()

```php
function lexbunker_mail_kept_addresses( int $case_id ): array
```

The addresses kept for a case, with the roles each counts in.

- `int $case_id`: The case.
- Returns `list<array{address: string, roles: list<string>, since: string}>`: `since` is the first day of its mail kept, or '' for all of it.

### lexbunker_mail_keep_address()

```php
function lexbunker_mail_keep_address( int $case_id, string $typed, array $roles, ?string $since = null )
```

Keeps one address, or changes the roles or first day of one already kept.
What was counted for it stays while the roles and the day do; a count
made for other roles or from another day says nothing of these, so with
either it is forgotten, and the address is not counted until Mail is next
looked through for it.

- `int $case_id`: The case.
- `string $typed`: What was typed: one address, or `@example.test`.
- `array $roles`: Which of from, to and cc it counts in; all three when none.
- `string|null $since`: The first day of its mail to keep, yyyy-mm-dd; '' for all of it; null to leave the day as it was.
- Returns `string|WP_Error`: The address as kept, in small letters; or why it is not one address, or the day is not one.

### lexbunker_mail_unkeep_address()

```php
function lexbunker_mail_unkeep_address( int $case_id, string $typed ): void
```

Stops keeping one address. Its record goes, so what was counted for it is
forgotten too, and the messages already added stay in the case.

- `int $case_id`: The case.
- `string $typed`: The address.

### lexbunker_mail_auto_claim()

```php
function lexbunker_mail_auto_claim( int $case_id ): array
```

Whether the explorer should update a case now, and if so, takes the turn:
the time is written before the answer, so a second call inside the
interval, from another tab or a reload, is told not yet. Two calls that
arrive together get one turn between them (lexbunker_mail_auto_turn()),
or both would add the same messages. Nothing is due
when the switch is off, no address is kept, or Apple Mail cannot be read
(which is not worth saying, so nothing is written either).

- `int $case_id`: The case.
- Returns `array{due: bool, addresses: list<string>, skip_automated: bool, wait: int}`: `wait` is the seconds after which asking again can find it due: the page keeps no clock of its own.

### lexbunker_route_mail_keep()

```php
function lexbunker_route_mail_keep( WP_REST_Request $request )
```

Keeps an address for a case.

- `WP_REST_Request $request`: The request, with the `case`, `address`, `roles` and, when it changes, `since`.
- Returns `array{address: string, since: string}|WP_Error`: The address as kept and its first day, '' for none.

### lexbunker_route_mail_unkeep()

```php
function lexbunker_route_mail_unkeep( WP_REST_Request $request ): array
```

Stops keeping an address for a case.

- `WP_REST_Request $request`: The request, with the `case` and `address`.
- Returns `array{address: string}`

### lexbunker_route_mail_settings()

```php
function lexbunker_route_mail_settings( WP_REST_Request $request ): array
```

Sets the case's choices.

- `WP_REST_Request $request`: The request, with the `case` and either choice.
- Returns `array{auto: bool, skip_automated: bool}`

### lexbunker_route_mail_auto()

```php
function lexbunker_route_mail_auto( WP_REST_Request $request ): array
```

Whether to update the case now, as lexbunker_mail_auto_claim() says.

- `WP_REST_Request $request`: The request, with the `case`.
- Returns `array{due: bool, addresses: list<string>, skip_automated: bool}`

### lexbunker_mail_auto_turn()

```php
function lexbunker_mail_auto_turn( int $case_id, int $now ): bool
```

Takes a case's turn to update by itself, for one asker only. The turn is a
row of its own in the options table, whose name the database keeps unique:
the first asker inserts it, and after that an asker takes it only by
changing the time it holds from the one it read, so of two that read the
same time one changes it and the other changes nothing. Reading and then
writing, as lexbunker_mail_keep_save() does, cannot promise that.

- `int $case_id`: The case.
- `int $now`: The time of asking, as a Unix time.
- Returns `bool`: Whether this asker has the turn.

