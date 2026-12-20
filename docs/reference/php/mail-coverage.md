_Generated from the code by `node bin/docs.mjs`. To change this page, change the comment in the code and run it again._

# includes/mail-coverage.php

How much of a mailbox a case holds, address by address.

Whenever the Mail screen searches for one address or domain with nothing
to narrow the search, it writes down how many messages Mail held and when
the person looked through them. The agent's tools never reach Mail
(lexbunker_can_mail()); they read only this record, so an address Mail
was never asked about is unknown, which is not the same as none.

## Constants

### LEXBUNKER_MAIL_ROLES

```php
const LEXBUNKER_MAIL_ROLES = array( 'from', 'to', 'cc' );
```

The roles an address counts in when none was recorded.

## Functions

### lexbunker_mail_coverage_records()

```php
function lexbunker_mail_coverage_records( int $case_id ): array
```

What the Mail screen has recorded of each address of a case.

- `int $case_id`: The case.
- Returns `array<string, array{matches: int|null, exact: bool, roles: list<string>, counted_at: string, reviewed_at: string}>`: By address or domain (`@example.test`), in small letters.

### lexbunker_mail_single_address()

```php
function lexbunker_mail_single_address( string $address ): string
```

The one address or domain a search was for, when it was for exactly one:
what is counted is a single address, so a search for several says nothing
of any of them.

- `string $address`: What was typed in the Mail screen.
- Returns `string`: The address in small letters, or '' when it was none or several.

### lexbunker_mail_coverage_stored()

```php
function lexbunker_mail_coverage_stored( int $case_id ): array
```

The case's coverage as the database holds it now, for a change to it.
WordPress keeps a term's meta for the rest of a request once read, and an
update spends seconds in Mail between its first read and its write: a
change written from that copy would undo an address kept or let go
meanwhile by another request.

- `int $case_id`: The case.
- Returns `array<string, mixed>`: The records as stored, by address.

### lexbunker_mail_note_search()

```php
function lexbunker_mail_note_search( int $case_id, array $asked, ?array $found ): void
```

Writes down what a search of Mail found. Only a search with no days and
no word, for one address or domain, counts messages: anything narrower
counts only part of what Mail holds.

- `int $case_id`: The case.
- `array $asked`: What was asked: `address`, `roles`, `since`, `until` and `keyword`.
- `array|null $found`: What the search found, with `messages` and `more`; null when the search failed. A message marked `refused` is not counted: the case will never hold it.

### lexbunker_mail_note_review()

```php
function lexbunker_mail_note_review( int $case_id, string $address ): void
```

Writes down that the person added messages found by an address: it was
looked through now. Nothing is counted; an address never counted stays
unknown.

- `int $case_id`: The case.
- `string $address`: What was typed in the Mail screen.

### lexbunker_mail_coverage_row()

```php
function lexbunker_mail_coverage_row( array $index, string $address, ?array $record ): array
```

What the case holds of one address's mail beside what Mail held when it
was counted. `mailbox_matches` is null until counted, and `gap` with it;
zero is a count. `gap` is Mail's count less the case's and is not
clamped: a negative number says the case holds more than was counted.
When Mail held more than a search shows (`mailbox_matches_exact` false)
the count is a floor: a shortfall against it is real, and no more is
known than that.

`complete` is the one claim an agent may lean on to say nothing is
missing: the address was counted in full, the case holds that many, and a
person looked through what was found.

- `list<array> $index`: The case's messages, as lexbunker_mail_case_index() gives them.
- `string $address`: The address or domain.
- `array{matches: int|null, exact: bool, roles: list<string>, counted_at: string, reviewed_at: string}|null $record`: What was recorded of it.
- Returns `array<string, mixed>`

