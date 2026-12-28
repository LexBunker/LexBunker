_Generated from the code by `node bin/docs.mjs`. To change this page, change the comment in the code and run it again._

# includes/mail-never.php

The addresses a case never takes mail from.

A person may not want some correspondents' mail in a case at all, for
example privileged or confidential mail. Each case keeps a list of
addresses, and of whole domains written `@example.com`, as the term meta
`never`. A message is refused when any of its own From, To, Cc or Bcc
headers names one of them. The refusal is made where a message becomes a
paper (lexbunker_keep_message()), so every way in obeys it: the Mail
dialog, the REST routes, `wp lexbunker mail`, Update and an exported
mailbox.

The lists of what Mail or an export holds (lexbunker_mail_find() and
lexbunker_mailbox_find()) mark a refused message with `refused` and keep
it in the list, so a person sees why it cannot be added. They know only
the From, To and Cc of a message, so a message refused for its Bcc alone
is marked only when it is added, by the tally's `refused`.

A message the case already holds is never removed because an address was
listed later: lexbunker_mail_held_naming() counts those, and
`wp lexbunker mail --remove` takes one out. The list leaves with the case
(the term and its meta are deleted with it).

## Functions

### lexbunker_register_mail_never_routes()

```php
function lexbunker_register_mail_never_routes(): void
```

Registers the routes behind the dialog's list of addresses a case never takes mail from.

### lexbunker_mail_never()

```php
function lexbunker_mail_never( int $case_id ): array
```

The addresses and domains a case never takes mail from.

- `int $case_id`: The case.
- Returns `list<string>`: In small letters, a domain with its "@" in front; none until some are given.

### lexbunker_change_mail_never()

```php
function lexbunker_change_mail_never( int $case_id, string $add = '', string $remove = '' )
```

Adds addresses to the list a case never takes mail from, and takes others
off it. Nothing already in the case is changed.

- `int $case_id`: The case.
- `string $add`: Addresses and domains to add, as typed; '' for none.
- `string $remove`: Addresses and domains to take off, as typed; '' for none.
- Returns `list<string>|WP_Error`: The list now kept.

### lexbunker_mail_named()

```php
function lexbunker_mail_named( string $raw ): array
```

Every address a message names in its own From, To, Cc and Bcc headers,
each header counted as often as the message repeats it.

- `string $raw`: The message as it was sent.
- Returns `list<string>`: In small letters.

### lexbunker_mail_refused()

```php
function lexbunker_mail_refused( array $addresses, array $refuse ): bool
```

Whether any of the addresses is on a list.

- `string[] $addresses`: The addresses, in small letters.
- `string[] $refuse`: The list, as lexbunker_mail_who() gives it.
- Returns `bool`

### lexbunker_mail_mark_refused()

```php
function lexbunker_mail_mark_refused( array &$messages, array $refuse ): void
```

Marks the messages of a list that name an address on the list a case
never takes mail from, with `refused`.

- `array $messages`: The messages found; changed in place. Each has `people`, everyone it is from, to or copied to.
- `string[] $refuse`: The list.

### lexbunker_mail_held_naming()

```php
function lexbunker_mail_held_naming( int $case_id, array $refuse ): array
```

How many messages the case holds that name an address on a list.

- `int $case_id`: The case.
- `string[] $refuse`: The list, as lexbunker_mail_who() gives it.
- Returns `list<string>`: The file name of each such message, which `wp lexbunker mail --remove` takes.

### lexbunker_route_mail_never()

```php
function lexbunker_route_mail_never( WP_REST_Request $request )
```

The list a case never takes mail from, as a GET; changed first, as a POST.
Answers with `never`, the list now kept, and `held`, how many messages the
case already holds that name any address on it. Those are not removed.

- `WP_REST_Request $request`: The request, with the `case` and, to change it, `add` and `remove`.

