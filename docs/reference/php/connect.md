_Generated from the code by `node bin/docs.mjs`. To change this page, change the comment in the code and run it again._

# includes/connect.php

What "Connect an agent…" in the explorer needs to know of this site: where
the MCP server answers, who is signed in, where WordPress makes an
application password for them, and, when it will not make one, why; and
how far that password reaches, which is the MCP server and nothing else.

The dialog itself is assets/connect.js. It asks WordPress's own REST
routes for the password, with this plugin's mark in the password's
`app_id`, so nothing here makes or keeps one. WordPress lets an
application password reach every REST route its user can, and its user is
usually an administrator, so a password with the mark, or under one of the
names the dialog gives, is refused everywhere but the MCP server: when it
signs in (lexbunker_agent_password_errors(), which also covers XML-RPC,
and lexbunker_agent_password_said(), which answers with the refusal) and
again before any route answers (lexbunker_agent_password_dispatch()).
Every other application password is left as WordPress has it.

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

### LEXBUNKER_AGENT_APP_ID

```php
const LEXBUNKER_AGENT_APP_ID = '3e4c1a8d-7996-4252-8b7e-78f189d7ac0b';
```

The mark on the application password "Connect an agent…" makes: a UUID of
this plugin's own, kept by WordPress in the password's `app_id`, which
WordPress sets only when the password is made and lets no one change.

### LEXBUNKER_AGENT_PASSWORD_NAMES

```php
const LEXBUNKER_AGENT_PASSWORD_NAMES = array( 'Agent (LexBunker)', 'Assistant (LexBunker)', 'Claude (LexBunker)' );
```

The name that password goes by, under Users, Profile, Application
Passwords, then the names earlier releases gave it. A password made before
the mark existed has a name and no mark, so it is known by its name.

## Functions

### lexbunker_end_agent_passwords()

```php
function lexbunker_end_agent_passwords(): int
```

Ends every application password the plugin knows as the agent's, for every
user that has one. The limit that keeps the password to the MCP tools lives
in this plugin's hooks, so once the plugin is off the password would be an
ordinary one with its user's full powers.

- Returns `int`: How many were removed.

### lexbunker_connect()

```php
function lexbunker_connect(): array
```

The facts the dialog starts with. Both addresses come from rest_url(), so
they are right on a site with pretty links and on one without.

- Returns `array{address: string, user: string, server: string, passwords: string, app: string, names: string[], blocked: string}`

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

### lexbunker_is_agent_password()

```php
function lexbunker_is_agent_password( array $item ): bool
```

Whether an application password is the one "Connect an agent…" makes:
it carries the plugin's mark, or goes by one of the names the dialog
gives, as one made before the mark does.

- `array $item`: The password's details, as WordPress keeps them.
- Returns `bool`

### lexbunker_agent_may_ask()

```php
function lexbunker_agent_may_ask( string $route ): bool
```

Whether the agent's password may ask a REST route: the MCP server's
alone. WordPress matches a route without its case and without a slash at
the end, so this does too; any other spelling is refused.

- `string $route`: The route asked for, as `/lexbunker/mcp`.
- Returns `bool`

### lexbunker_agent_password_refusal()

```php
function lexbunker_agent_password_refusal(): WP_Error
```

What the agent's password is told where it may not go.

- Returns `WP_Error`

### lexbunker_agent_password_errors()

```php
function lexbunker_agent_password_errors( WP_Error $error, $user, array $item ): void
```

Refuses the agent's password as it signs in, unless the request is a REST
request for the MCP server. WordPress takes application passwords on REST
and XML-RPC requests, and on any other a plugin names an API request, so
this refuses it on XML-RPC and on those too. A refused password signs no
one in, and a REST request is answered with the refusal and a 403.

- `WP_Error $error`: The reasons the password is refused, which this adds to.
- `WP_User $user`: Who the password belongs to.
- `array $item`: The password's details.

### lexbunker_agent_password_said()

```php
function lexbunker_agent_password_said( $result )
```

Answers a REST request with the refusal when the agent's password was
refused as it signed in, instead of going on as if no one had signed in.

WordPress tries an application password only once something asks who is
signed in, and on a REST request that can come after it has looked for the
password's errors (rest_application_password_check_errors(), at priority
90), so this asks first and then looks. Any other password's errors are
left to WordPress.

- `mixed $result`: What the request is answered with so far: empty to go on.
- Returns `mixed`

### lexbunker_agent_password_dispatch()

```php
function lexbunker_agent_password_dispatch( $result, $server, $request )
```

Refuses a REST request signed in with the agent's password before any
route but the MCP server's answers it. This is the second of two locks:
it holds for the route the request was matched to, for each request in a
batch, and for a request another plugin answers early, since it runs last.

- `mixed $result`: What answers the request so far: null to go on to the route.
- `WP_REST_Server $server`: The REST server.
- `WP_REST_Request $request`: The request.
- Returns `mixed`

