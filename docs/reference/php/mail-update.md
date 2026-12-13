_Generated from the code by `node bin/docs.mjs`. To change this page, change the comment in the code and run it again._

# includes/mail-update.php

"Update" in the Mail dialog: the mail already available for the addresses
a case has been searched for, added in one click. Each address is searched
as the dialog searches (all days, the From, To and Cc the address was
counted with), and the messages the case does not hold are added by the
same routine as ticking them. A request does one batch of one address, so
a mailbox of thousands is added over many short requests.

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

The addresses kept for a case, which Update looks through again, and its two choices.

- `WP_REST_Request $request`: The request, with the `case`.
- Returns `array{addresses: list<string>, kept: list<array{address: string, roles: list<string>}>, auto: bool, skip_automated: bool}`

### lexbunker_route_mail_update()

```php
function lexbunker_route_mail_update( WP_REST_Request $request )
```

Adds one batch of the messages a case lacks for one saved address, and
answers with `added`, `kept`, `left_out` and `failed` counts, `held` (the
messages of the address the case already held, told on the first batch
only), `next` (where the following request starts) and `more`. When the
last batch is done the address's record is written again.

- `WP_REST_Request $request`: The request, with the `case`, `address`, `mailbox`, `skip_automated` and `offset`.

