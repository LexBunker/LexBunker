_Generated from the code by `node bin/docs.mjs`. To change this page, change the comment in the code and run it again._

# includes/presence.php

Whether an agent is reading right now, kept in the Presence API plugin,
which LexBunker requires (the `Requires Plugins` line of lexbunker.php).

Each answer the MCP server gives writes a row in one room,
LEXBUNKER_PRESENCE_ROOM, for the person the agent signs in as
(lexbunker_agent_here(), from includes/reads.php). The row lasts
LEXBUNKER_AGENT_HERE seconds and holds nothing of a case: no case, paper,
page, tool or words searched for. The screen asks whether such a row is
there each time it asks for the newest line (lexbunker_route_reads()), and
lights the mark while one is.

LexBunker writes the row on the server because the agent's password reaches
only the MCP route (includes/connect.php). It reads only functions the
Presence API calls stable, and finds the version it needs by one of them,
since lexbunker/ loads before presence-api/ and a check made as this file
loads would always fail.

WordPress will not activate LexBunker without the Presence API, but an
update, a deactivation or a setting can leave it missing, older, recording
nothing or waiting for its table. Then the front page says what to do
(lexbunker_render_not_ready()) and the agent's tools answer only that
(lexbunker_agent_refusal()), so an agent never reads where the person could
not see it reading.

## Constants

### LEXBUNKER_PRESENCE_ROOM

```php
const LEXBUNKER_PRESENCE_ROOM = 'lexbunker/explorer';
```

The Presence API room an agent's rows are written in.

### LEXBUNKER_AGENT_CLIENT

```php
const LEXBUNKER_AGENT_CLIENT = 'lexbunker-agent-';
```

What each agent row's client ID starts with; the ID of the person the agent signs in as follows it.

### LEXBUNKER_AGENT_HERE

```php
const LEXBUNKER_AGENT_HERE = 20;
```

Seconds an agent counts as reading after an answer: longer than the screen's slowest ask, so no answer goes unseen.

### LEXBUNKER_PRESENCE_LEAST

```php
const LEXBUNKER_PRESENCE_LEAST = '0.20.0';
```

The oldest Presence API that LexBunker can use, the first with wp_presence_admin_state().

## Functions

### lexbunker_presence_missing()

```php
function lexbunker_presence_missing(): string
```

What keeps the Presence API from serving LexBunker, asked when a request is
answered: '' when it is ready; 'missing' when it is not active; 'old' when it
is older than LEXBUNKER_PRESENCE_LEAST; 'off' when it records nothing; or
'pending' when its table is missing or from an older version of it, until
someone opens the site's admin.

- Returns `string`

### lexbunker_agent_here()

```php
function lexbunker_agent_here( int $user_id ): bool
```

Says that the agent of a person has just answered: writes or renews that
person's row in LEXBUNKER_PRESENCE_ROOM for LEXBUNKER_AGENT_HERE seconds,
with nothing in it.

- `int $user_id`: The person the agent signs in as.
- Returns `bool`: Whether the row was written.

### lexbunker_agent_is_here()

```php
function lexbunker_agent_is_here(): bool
```

Whether any agent answered in the last LEXBUNKER_AGENT_HERE seconds. A row
counts only when its client ID names the person it was written for, as
lexbunker_agent_here() writes them.

- Returns `bool`

### lexbunker_agent_refusal()

```php
function lexbunker_agent_refusal( $args, $tool_name = '', $mcp_tool = null, $server = null )
```

Refuses a call to one of LexBunker's tools while the Presence API is not
ready, before the tool runs, so nothing is read and no line is kept. Hangs
on the MCP Adapter's `mcp_adapter_pre_tool_call`; another plugin's server
is let through.

- `mixed $args`: What the tool was asked, or an error already.
- `string $tool_name`: The tool, as MCP names it. Not used.
- `mixed $mcp_tool`: The adapter's tool. Not used.
- `mixed $server`: The adapter's server.
- Returns `mixed`: What the tool was asked, unchanged, or the refusal.

### lexbunker_presence_reason()

```php
function lexbunker_presence_reason( string $why ): string
```

What is wrong, said to a person, for a reason lexbunker_presence_missing()
gave.

- `string $why`: The reason.
- Returns `string`

### lexbunker_presence_action()

```php
function lexbunker_presence_action( string $why ): array
```

The one way on from the page that says the Presence API is not ready: a
screen of the admin the person may open, as `url` and `label`, or, for
someone who may not, only a `label` that says whom to ask.

- `string $why`: The reason lexbunker_presence_missing() gave.
- Returns `array{url: string, label: string}`

### lexbunker_presence_doctor()

```php
function lexbunker_presence_doctor(): string
```

The doctor's answer for the Presence API: `ready`, or what keeps it from
serving LexBunker.

- Returns `string`

### lexbunker_render_not_ready()

```php
function lexbunker_render_not_ready( string $why ): void
```

Prints, in place of the papers, a page that says the Presence API is not
ready and the one thing to do about it, drawn as the first visit is
(assets/explorer.css). The caller sends the status and ends the request.

- `string $why`: The reason lexbunker_presence_missing() gave.

