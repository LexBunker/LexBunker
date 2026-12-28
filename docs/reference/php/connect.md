_Generated from the code by `node bin/docs.mjs`. To change this page, change the comment in the code and run it again._

# includes/connect.php

What "Connect an agent…" in the explorer needs to know of this site: where
the MCP server answers, who is signed in, where WordPress makes an
application password for them, and, when it will not make one, why.

The dialog itself is assets/connect.js. It asks WordPress's own REST
routes for the password, so nothing here makes or keeps one.

## Constants

### LEXBUNKER_MCP_ROUTE

```php
const LEXBUNKER_MCP_ROUTE = 'lexbunker/mcp';
```

The REST route the MCP server in includes/tools.php answers at.

### LEXBUNKER_PASSWORDS_ROUTE

```php
const LEXBUNKER_PASSWORDS_ROUTE = 'wp/v2/users/me/application-passwords';
```

WordPress's REST route for the signed-in user's application passwords.

## Functions

### lexbunker_connect()

```php
function lexbunker_connect(): array
```

The facts the dialog starts with. Both addresses come from rest_url(), so
they are right on a site with pretty links and on one without.

- Returns `array{address: string, user: string, server: string, passwords: string, blocked: string}`

### lexbunker_connect_server_name()

```php
function lexbunker_connect_server_name(): string
```

The name this site goes by in an agent's settings: "lexbunker" and the
site's address in letters, digits and dashes, so two sites' entries sit
side by side instead of one replacing the other.

- Returns `string`

### lexbunker_connect_blocked()

```php
function lexbunker_connect_blocked( ?WP_User $user = null ): string
```

What stands in the way of an application password, said to the person
with what to do about it; empty when nothing does.

WordPress makes application passwords only on a site served over https
or one whose environment type is "local", and a site may turn them off
altogether or for one user.

- `WP_User|null $user`: The person signed in. With nobody named, only the site is asked.
- Returns `string`

