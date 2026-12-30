_Generated from the code by `node bin/docs.mjs`. To change this page, change the comment in the code and run it again._

# includes/reads.php

What an agent has read: a line for each answer one of the tools
gave over MCP, kept on this site so the person whose case it is can see
what was asked for and when.

A line says when, which tool, which case and what was asked: the words
searched for, the paper and page read, the span of a timeline, the
citation made. It never holds the answer. Only an answer given through
the MCP server is written down (lexbunker_record_read() hangs on the MCP
Adapter's own hook), so what a person reads on the screen or asks at the
command line leaves no line, and neither does a call that was refused or
found nothing to read.

The lines are in a table of their own, the newest LEXBUNKER_READS_KEPT of
them, and go nowhere. The screen asks for them as the person signed in
(assets/reads.js); an application password is refused, so an agent
can neither read nor clear its own trail.

## Constants

### LEXBUNKER_READS_SCHEMA

```php
const LEXBUNKER_READS_SCHEMA = '1';
```

The shape of the reads table. Raise it when the columns change.

### LEXBUNKER_READS_KEPT

```php
const LEXBUNKER_READS_KEPT = 500;
```

How many lines are kept: the newest, the oldest dropped as new ones come.

### LEXBUNKER_READS_SAID

```php
const LEXBUNKER_READS_SAID = 200;
```

Characters of a search or a citation a line keeps at most.

### LEXBUNKER_READS_SERVER

```php
const LEXBUNKER_READS_SERVER = 'lexbunker';
```

The MCP server whose answers are written down: this plugin's own (lexbunker_register_mcp_server()).

## Functions

### lexbunker_reads_table()

```php
function lexbunker_reads_table(): string
```

The name of the reads table on this site.

- Returns `string`

### lexbunker_reads_maybe_install()

```php
function lexbunker_reads_maybe_install(): void
```

Makes the reads table when this site has none, or has an older shape of it.

### lexbunker_can_see_reads()

```php
function lexbunker_can_see_reads( $request = null )
```

Who may see what an agent has read: someone who may read the cases,
signed in to this site in a browser. An application password is refused,
whoever's it is, since that is what an agent holds
(includes/connect.php), and the request must carry the mark the screen
signs its own requests with.

- `WP_REST_Request|null $request`: The request.
- Returns `bool|WP_Error`

### lexbunker_can_clear_reads()

```php
function lexbunker_can_clear_reads( $request = null )
```

Who may clear what an agent has read: someone who may change the
record (lexbunker_can_write()), in person as lexbunker_can_see_reads()
means it.

- `WP_REST_Request|null $request`: The request.
- Returns `bool|WP_Error`

### lexbunker_register_reads_routes()

```php
function lexbunker_register_reads_routes(): void
```

Registers the two routes the screen asks: the lines, and clearing them.

### lexbunker_route_reads()

```php
function lexbunker_route_reads( WP_REST_Request $request ): array
```

Answers the screen: `last`, the newest line or null; `ago`, the seconds
since it by this site's own clock, or null; `reading`, whether an agent
answered in the last LEXBUNKER_AGENT_HERE seconds, as the Presence API
keeps it (lexbunker_agent_is_here()); `kept`, how many lines there are;
and `rows`, the newest of them, as many as were asked for.

- `WP_REST_Request $request`: The request.
- Returns `array`

### lexbunker_route_clear_reads()

```php
function lexbunker_route_clear_reads(): array
```

Clears the lines, and says how many there were.

- Returns `array`

### lexbunker_reads()

```php
function lexbunker_reads( int $limit = LEXBUNKER_READS_KEPT, int $case_id = 0 ): array
```

The newest lines, newest first.

- `int $limit`: How many at most.
- `int $case_id`: Only the lines about this case, when given.
- Returns `list<array{id: int, at: int, tool: string, case_id: int, case: string, paper: int, page: int, said: string}>`

### lexbunker_reads_count()

```php
function lexbunker_reads_count(): int
```

How many lines are kept.

- Returns `int`

### lexbunker_clear_reads()

```php
function lexbunker_clear_reads( int $case_id = 0 ): int
```

Removes the lines: all of them, or those about one case.

- `int $case_id`: The case whose lines go; 0 for every line.
- Returns `int`: How many were removed.

### lexbunker_keep_read()

```php
function lexbunker_keep_read( array $read, ?int $at = null ): int
```

Writes one line, and drops the lines older than the newest
LEXBUNKER_READS_KEPT. Each line is a row of its own, so two answers
given at the same moment are both written.

- `array{tool: string, case_id: int, case: string, paper: int, page: int, said: string} $read`: The line.
- `int|null $at`: When, as time() counts; now when left out.
- Returns `int`: The line's id, or 0 when it could not be written.

### lexbunker_read_words()

```php
function lexbunker_read_words( string $text ): string
```

A search or a citation cut to what a line keeps, with its spaces evened.

- `string $text`: The words.
- Returns `string`

### lexbunker_read_line()

```php
function lexbunker_read_line( string $tool, array $input, array $answer ): ?array
```

The line for one answer a tool gave: which case, which paper and page
when it was one page of one paper, and `said`, what was done in a few
words that follow "Your agent": "read NYSCEF Doc. No. 12 at 3", "searched
“temporary custody”". Null when the tool is not one of them.

- `string $tool`: The tool, as the plugin names it after "lexbunker/": `document`.
- `array $input`: What the tool was asked.
- `array $answer`: What it answered.
- Returns `array{tool: string, case_id: int, case: string, paper: int, page: int, said: string}|null`

### lexbunker_record_read()

```php
function lexbunker_record_read( $result, $args = array(), $tool_name = '', $mcp_tool = null, $server = null )
```

Writes down an answer the MCP server gave, and passes the answer on as
it was. Hangs on the MCP Adapter's `mcp_adapter_tool_call_result`, which
runs for a tool called over MCP and for nothing else.

Nothing is written for another plugin's server, for a tool that is not
one of them, or for a call that ended in an error: the agent was
told only what was wrong, and read nothing. An answer that is kept also
says, in the Presence API, that the person's agent is reading
(lexbunker_agent_here()).

- `mixed $result`: What the tool answered.
- `mixed $args`: What it was asked.
- `string $tool_name`: The tool, as MCP names it: `lexbunker-document`.
- `mixed $mcp_tool`: The adapter's tool. Not used.
- `mixed $server`: The adapter's server.
- Returns `mixed`: The answer, unchanged.

