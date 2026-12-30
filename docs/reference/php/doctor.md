_Generated from the code by `node bin/docs.mjs`. To change this page, change the comment in the code and run it again._

# includes/doctor.php

What this computer and this site can do for the plugin, asked in one
place: which programs read PDFs here, whether an agent can be given a
password, where the MCP server answers, and how much the record holds.
`wp lexbunker doctor` prints it.

## Functions

### lexbunker_doctor()

```php
function lexbunker_doctor(): array
```

Every fact about this host and site that decides what the plugin can do,
in the order they are shown. Each is told by a `key` that does not
change, a `check` that names it to a person, and its `answer`.

The keys: `php` and `wordpress`, the versions running; `pdftotext`,
`pdftoppm` and `tesseract`, where each program is or that it is absent;
`passwords`, whether WordPress will make the application password an
agent signs in with; `presence`, whether the Presence API can show an
agent reading (lexbunker_presence_doctor()); `mcp`, the address of the
MCP endpoint; `table` and `schema`, whether the pages table is there
and the version of the record; `cases`, `papers` and `unread_pages`, how
much the record holds and how many pages nothing has read.

- Returns `list<array{key: string, check: string, answer: string}>`

### lexbunker_doctor_program()

```php
function lexbunker_doctor_program( string $name, string $absent ): string
```

Where a program is on this computer, or the words to say in its place when it is absent.

- `string $name`: The program's name.
- `string $absent`: What to say when this computer does not have it.
- Returns `string`

