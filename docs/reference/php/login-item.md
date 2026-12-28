_Generated from the code by `node bin/docs.mjs`. To change this page, change the comment in the code and run it again._

# includes/login-item.php

"Start when this Mac starts", in the explorer's More menu: a login item
that starts this site again with the Mac, for a person who runs it on
their own Mac with PHP's built-in server (`php -S`). Without one, the
site, and the agent's connection to it, are gone after every restart
until the person starts the server again.

The item is a LaunchAgent: a property list in ~/Library/LaunchAgents that
macOS reads when the person logs in. It is built only from what the
running server shows of itself (lexbunker_login_item_found()), never from
what a request says. It starts the server at login and does nothing more:
`KeepAlive` is off, so a script that stops and starts the server never
fights macOS over it.

It is offered only where it can work: on a Mac, on a site marked local,
served by PHP's built-in server, to an administrator signed in to this
site in a browser. An application password, which is what an agent has,
may neither read nor change it.

## Constants

### LEXBUNKER_LOGIN_LABEL

```php
const LEXBUNKER_LOGIN_LABEL = 'org.lexbunker.site.';
```

What a login item's label begins with; the server's port ends it, so each site on the Mac has its own.

### LEXBUNKER_LAUNCHCTL

```php
const LEXBUNKER_LAUNCHCTL = '/bin/launchctl';
```

The program that loads, lists and unloads what macOS starts at login.

### LEXBUNKER_PLUTIL

```php
const LEXBUNKER_PLUTIL = '/usr/bin/plutil';
```

The program that says whether a property list is well formed.

### LEXBUNKER_LAUNCHCTL_UNKNOWN

```php
const LEXBUNKER_LAUNCHCTL_UNKNOWN = 113;
```

What launchctl exits with when it knows no service of the label asked about.

### LEXBUNKER_ENVIRONMENTS

```php
const LEXBUNKER_ENVIRONMENTS = array( 'local', 'development', 'staging', 'production' );
```

The values WordPress takes for WP_ENVIRONMENT_TYPE (wp_get_environment_type()).

### LEXBUNKER_PORT_MOST

```php
const LEXBUNKER_PORT_MOST = 65535;
```

The highest port number there is.

### LEXBUNKER_LOGIN_LOG_MOST

```php
const LEXBUNKER_LOGIN_LOG_MOST = 256 * KB_IN_BYTES;
```

How large the login item's log may grow before it is cut (lexbunker_login_item_trim_log()).

### LEXBUNKER_LOGIN_LOG_KEPT

```php
const LEXBUNKER_LOGIN_LOG_KEPT = 64 * KB_IN_BYTES;
```

How much of the end of the login item's log is kept when it is cut.

### LEXBUNKER_BREW_PHP

```php
const LEXBUNKER_BREW_PHP = array( '/opt/homebrew/bin/php', '/opt/homebrew/opt/php/bin/php', '/opt/homebrew/opt/php@%s/bin/php', '/usr/local/bin/php', '/usr/local/opt/php/bin/php', '/usr/local/opt/php@%s/bin/php' );
```

Where Homebrew links the PHP it installs, outside the Cellar; `%s` is a version, as in `php@8.4`.

## Hooks

### lexbunker_login_item_facts

```php
apply_filters( 'lexbunker_login_item_facts', lexbunker_login_item_found( lexbunker_login_item_seen() ) )
```

Filters the facts a login item is built from. A test gives made-up
facts, with folders of its own in place of ~/Library.

- `array|null $facts`: As lexbunker_login_item_found() gives them; null where none is offered.

### lexbunker_login_item_runner

```php
apply_filters( 'lexbunker_login_item_runner', null )
```

Filters what runs launchctl, plutil and sysctl for the login item. A
test answers in their place, so no check ever reaches this Mac's own.

- `callable|null $runner`: Given the arguments, returns `code` and `out`; null to run them.

### lexbunker_login_item_places

```php
apply_filters( 'lexbunker_login_item_places', array( 'uid' => $seen['uid'], 'agents' => 'Darwin' !== $seen['os'] || '' === $seen['home'] ? '' : rtrim( $seen['home'], '/' ) . '/Library/LaunchAgents', ) )
```

Filters where the command line looks for login items. A test gives a
folder of its own in place of ~/Library/LaunchAgents.

- `array{uid: int, agents: string} $places`: The user and the folder; the folder is '' where this is not a Mac.

## Functions

### lexbunker_login_item_seen()

```php
function lexbunker_login_item_seen(): array
```

What the running server shows of itself, as lexbunker_login_item_found()
reads it. In PHP's built-in server `SERVER_NAME` and `SERVER_PORT` are
the address it was started on, whatever a request's Host header says, and
the first file included is the router script it was started with, when
there is one: a router runs before every request, so the first file is
the router even when a request names a PHP file that exists.

- Returns `array<string, mixed>`

### lexbunker_login_item_stable_php()

```php
function lexbunker_login_item_stable_php( string $php, callable $real ): string
```

The path to start PHP by that lasts through `brew upgrade`. PHP_BINARY is
the real file, which for Homebrew's PHP is in its Cellar under the exact
version (…/Cellar/php/8.5.10/bin/php), and an upgrade deletes it. When it
is there, the path is the first of Homebrew's links that leads to the same
file now; otherwise it is PHP_BINARY as it is. Homebrew's php.ini is in
its etc folder, outside the Cellar, and needs nothing of the kind.

- `string $php`: PHP_BINARY.
- `callable $real`: What gives a path's real path, or false: realpath(), or a test's own.
- Returns `string`

### lexbunker_login_item_found()

```php
function lexbunker_login_item_found( array $seen ): ?array
```

The facts a login item is built from, or null where none is offered: not
a Mac, not a site marked local, not PHP's built-in server, or an address
or user that cannot be told for certain.

The router is the first file included when it is not the script the
request ran (lexbunker_login_item_seen()); without one, `php -S` serves
the folder's index.php itself. The site's WP_ENVIRONMENT_TYPE goes with
it when it was set in the server's environment, so the site started at
login is marked local as this one is.

- `array<string, mixed> $seen`: What the server shows, as lexbunker_login_item_seen() gives it.
- Returns `array{php: string, ini: string, host: string, port: int, root: string, router: string, env: array<string, string>, uid: int, agents: string, logs: string}|null`

### lexbunker_login_item_facts()

```php
function lexbunker_login_item_facts(): ?array
```

The facts of this site's login item, or null where none is offered
(lexbunker_login_item_found()).

- Returns `array|null`

### lexbunker_login_item_offered()

```php
function lexbunker_login_item_offered(): bool
```

Whether the person signed in is offered the login item: an administrator, on a site where one can work.

- Returns `bool`

### lexbunker_login_item_label()

```php
function lexbunker_login_item_label( int $port ): string
```

The login item's label, which names it to macOS.

- `int $port`: The server's port.
- Returns `string`

### lexbunker_login_item_path()

```php
function lexbunker_login_item_path( array $facts ): string
```

Where the login item's file is.

- `array $facts`: As lexbunker_login_item_found() gives them.
- Returns `string`

### lexbunker_login_item_log()

```php
function lexbunker_login_item_log( array $facts ): string
```

Where what the server started at login writes goes.

- `array $facts`: As lexbunker_login_item_found() gives them.
- Returns `string`

### lexbunker_login_item_trim_log()

```php
function lexbunker_login_item_trim_log( string $log ): void
```

Keeps the login item's log short. macOS adds to it whatever the server
prints and never cuts it, so once it is larger than
LEXBUNKER_LOGIN_LOG_MOST it is cut to its last LEXBUNKER_LOGIN_LOG_KEPT
bytes, from the start of a line, and the newest lines, a failed start
among them, stay. It is cut in place, never moved or written anew, since
the server started at login holds it open and adds at its end. A log
under the limit is left as it is.

- `string $log`: The log (lexbunker_login_item_log()).

### lexbunker_login_item_runs()

```php
function lexbunker_login_item_runs( array $facts ): array
```

What the login item runs, one argument at a time: the same PHP with the
same php.ini, on the same address, folder and router.

- `array $facts`: As lexbunker_login_item_found() gives them.
- Returns `list<string>`

### lexbunker_login_item_command()

```php
function lexbunker_login_item_command( array $runs ): string
```

What the login item runs, as one line a person can read, or paste into
Terminal: an argument with a space or a mark the shell reads is quoted.

- `string[] $runs`: The arguments.
- Returns `string`

### lexbunker_login_item_plist()

```php
function lexbunker_login_item_plist( array $facts ): string
```

The login item's file: a property list that `plutil -lint` passes. It is
the same bytes for the same facts, so the file on disk can be compared
with what would be written now.

- `array $facts`: As lexbunker_login_item_found() gives them.
- Returns `string`

### lexbunker_login_item_file_runs()

```php
function lexbunker_login_item_file_runs( string $plist ): array
```

What a login item's file runs, one argument at a time; none when it is
not a property list that says.

- `string $plist`: The file's bytes.
- Returns `list<string>`

### lexbunker_login_item_state()

```php
function lexbunker_login_item_state( array $told ): array
```

Whether the login item is set up, from what is on disk and what launchctl
says. Nothing here runs a program, so a test can give it any answer.

- `off`: there is no file.
- `stale`: there is a file, and it is not what would be written now (PHP
  moved after an upgrade, the router or the php.ini changed).
- `disabled`: the file is right, and macOS has it turned off.
- `on`: the file is right and macOS has it loaded.
- `next`: the file is right, written since this Mac last started, and
  macOS loads it at the next login. The item is written, never loaded,
  while the server it would start is running (lexbunker_login_item_on()).
- `skipped`: the file is right and older than this Mac's last start, and
  macOS did not load it.

- `array{file: string|null, want: string, print: array{code: int, out: string}, disabled: string, label: string, written: int, booted: int} $told`: What there is.
- Returns `array{state: string, running: bool}`

### lexbunker_login_item_booted()

```php
function lexbunker_login_item_booted( string $said ): int
```

When this Mac last started, from `sysctl -n kern.boottime`, which prints
`{ sec = 1767000000, usec = 0 } Sat Jan 2 …`; 0 when it does not say.

- `string $said`: What sysctl printed.
- Returns `int`

### lexbunker_login_item_run()

```php
function lexbunker_login_item_run( array $argv ): array
```

Runs a program, with no shell between: its arguments go to it as they are.

- `string[] $argv`: The program and its arguments.
- Returns `array{code: int, out: string}`: What it exited with, and what it printed.

### lexbunker_login_item_print()

```php
function lexbunker_login_item_print( int $uid, string $label ): array
```

What launchctl says of a login item: whether it is loaded, and running.

- `int $uid`: The user whose login it is.
- `string $label`: The item's label.
- Returns `array{code: int, out: string}`

### lexbunker_login_item_status()

```php
function lexbunker_login_item_status( array $facts ): array
```

Whether this site's login item is set up, and everything the screen says
of it: where its file is, what it runs, where it writes, and, when the
file is out of date, what the file runs now. Its log is kept short first
(lexbunker_login_item_trim_log()), so each time the screen or the command
line reads the status, and each time the item is written.

- `array $facts`: As lexbunker_login_item_found() gives them.
- Returns `array{state: string, running: bool, path: string, command: string, log: string, was: string, moved: bool}`

### lexbunker_login_item_on()

```php
function lexbunker_login_item_on( array $facts )
```

Writes the login item and lets macOS start it at login.

It is written and enabled, never loaded now: loading it would run it at
once, and the server it starts is the one running this request, so a
second would be started on its address. macOS loads it at the next login.

- `array $facts`: As lexbunker_login_item_found() gives them.
- Returns `array|WP_Error`: The status after (lexbunker_login_item_status()), or why it could not be written.

### lexbunker_login_item_remove()

```php
function lexbunker_login_item_remove( string $path, string $label, int $uid )
```

Takes a login item away: macOS unloads it and the file goes.

A login item that is running is the server answering this request, so it
is not unloaded, which would stop it: the file goes, the server keeps
running, and macOS forgets the item at the next login.

- `string $path`: The item's file.
- `string $label`: The item's label.
- `int $uid`: The user whose login it is.
- Returns `true|WP_Error`

### lexbunker_login_item_off()

```php
function lexbunker_login_item_off( array $facts )
```

Turns this site's login item off (lexbunker_login_item_remove()).

- `array $facts`: As lexbunker_login_item_found() gives them.
- Returns `array|WP_Error`: The status after, or why the file stayed.

### lexbunker_login_item_places()

```php
function lexbunker_login_item_places(): array
```

Where the command line looks for login items, and whose login they are
for: the user running it, as the server runs as the person who started it.

- Returns `array{uid: int, agents: string}`

### lexbunker_login_item_files()

```php
function lexbunker_login_item_files( string $agents, string $site ): array
```

The login items in a folder that serve this site: their files' paths.
The command line is not the server, so it finds this site's item by the
folder the item serves (`-t`), not by a port it cannot know. The server
names that folder by its real path, and WordPress may be in a folder
inside it, so an item serves the site when WordPress's real folder is
that folder or inside it.

- `string $agents`: The LaunchAgents folder.
- `string $site`: WordPress's folder (ABSPATH).
- Returns `list<string>`

### lexbunker_can_set_login_item()

```php
function lexbunker_can_set_login_item( $request = null )
```

Who may read or change the login item: an administrator, in person, which
is signed in to this site in a browser on a request the screen signed, on
a site where one can work. An application password is what an agent has,
and an agent never sets what runs on this Mac.

- `WP_REST_Request|null $request`: The request.
- Returns `bool|WP_Error`

### lexbunker_register_login_item_routes()

```php
function lexbunker_register_login_item_routes(): void
```

Registers the route the screen reads and sets the login item by.

### lexbunker_route_login_item_status()

```php
function lexbunker_route_login_item_status(): array
```

Answers with the login item's status (lexbunker_login_item_status()).

- Returns `array`

### lexbunker_route_login_item()

```php
function lexbunker_route_login_item( WP_REST_Request $request )
```

Turns the login item on or off, and answers with its status after.

- `WP_REST_Request $request`: The request, with `on`.
- Returns `array|WP_Error`

