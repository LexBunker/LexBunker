_Generated from the code by `node bin/docs.mjs`. To change this page, change the comment in the code and run it again._

# includes/tools.php

The tools an agent reads a case with, as WordPress abilities, and
the MCP server that offers them at /wp-json/lexbunker/mcp.

Each tool answers one question whole and only reads. Every figure in an
answer comes from the record; a passage comes back as it is on the page.
The record is all a tool reaches: of a person's mail, only the messages
that person added to a case (includes/mail.php), and never the mailbox.

## Constants

### LEXBUNKER_SEARCH_LIMIT

```php
const LEXBUNKER_SEARCH_LIMIT = 20;
```

Passages a search returns at most.

### LEXBUNKER_SEARCH_MAX

```php
const LEXBUNKER_SEARCH_MAX = 100;
```

The most passages a search answers with at once.

### LEXBUNKER_SEARCH_PER_PAPER

```php
const LEXBUNKER_SEARCH_PER_PAPER = 3;
```

How many passages of one paper a search lists before the rest of that paper's wait behind the other papers', when the search does not say.

### LEXBUNKER_SEARCH_PAPERS_LIMIT

```php
const LEXBUNKER_SEARCH_PAPERS_LIMIT = 20;
```

How many of the papers that hold the words a search lists when it does not say.

### LEXBUNKER_SEARCH_PAPERS_MAX

```php
const LEXBUNKER_SEARCH_PAPERS_MAX = 100;
```

The most of the papers that hold the words a search lists at once.

### LEXBUNKER_SEARCH_KINDS

```php
const LEXBUNKER_SEARCH_KINDS = array( 'papers', 'mail', 'attachments' );
```

What a search may be kept to: the PDFs of the case's folder, the mail messages added to the case, and the PDFs that came attached to those messages.

### LEXBUNKER_PASSAGE_REACH

```php
const LEXBUNKER_PASSAGE_REACH = 160;
```

Characters of the page shown either side of a found word.

### LEXBUNKER_TIMELINE_LIMIT

```php
const LEXBUNKER_TIMELINE_LIMIT = 200;
```

Rows a timeline returns at most.

## Functions

### lexbunker_load_mcp_adapter()

```php
function lexbunker_load_mcp_adapter(): void
```

Starts the MCP Adapter this plugin ships with. A site that also runs the
adapter as its own plugin shares the one instance.

### lexbunker_can_read()

```php
function lexbunker_can_read(): bool
```

Who may read a case: someone signed in who can edit posts, or the command line.

- Returns `bool`

### lexbunker_can_write()

```php
function lexbunker_can_write(): bool
```

Who may change the words the record keeps for a page, by keeping what OCR
read in their browser, correcting it or putting it back: someone signed in
who can edit what others wrote, since a paper belongs to the site and not
to whoever is reading it. The command line does not come through here; it
calls the functions the routes call.

- Returns `bool`

### lexbunker_tool_names()

```php
function lexbunker_tool_names(): array
```

The abilities the MCP server offers as tools, by the names WordPress knows
them by. An MCP client sees each with its slash as a dash:
`lexbunker-case-status`.

- Returns `list<string>`

### lexbunker_register_tool_category()

```php
function lexbunker_register_tool_category(): void
```

Registers the category the abilities are filed under.

### lexbunker_tools()

```php
function lexbunker_tools(): array
```

The tools, by ability name: what each is called and is for, what it
takes, and the function that answers it.

- Returns `array<string, array{label: string, description: string, input_schema: array, execute_callback: string}>`

### lexbunker_register_tools()

```php
function lexbunker_register_tools(): void
```

Registers the tools as WordPress abilities. All of them only read,
and answer whoever lexbunker_can_read() lets in.

### lexbunker_register_mcp_server()

```php
function lexbunker_register_mcp_server( $adapter ): void
```

Makes the MCP server that offers the tools, at the REST route
`lexbunker/mcp`, over HTTP.

- `object $adapter`: The MCP Adapter.

### lexbunker_name_server_icon()

```php
function lexbunker_name_server_icon( $result, $server = null, $schema = null )
```

Gives the MCP server its picture: the plugin's own mark
(assets/favicon.svg), written into the answer to `initialize` so a client
that shows a server's icon has one to show and fetches nothing for it.

MCP has let a server name its icons since 2025-11-25. A client that
speaks an older revision is answered as before: its revision has no
place for an icon, so the answer cannot be made with one and is left
alone. Another plugin's server is never touched.

- `mixed $result`: The answer to `initialize`, as the MCP Adapter made it.
- `mixed $server`: The adapter's server.
- `mixed $schema`: The revision of MCP the client speaks.
- Returns `mixed`: The answer, with the icon where the revision allows one.

### lexbunker_tool_case()

```php
function lexbunker_tool_case( $input )
```

The case a tool call is about, or an error that names the choices. The
words of the error are what an agent is told: they tell cases apart by id
and index number and name no folder. When more than one case answers to
what was said, the error's data holds their ids as `cases`.

- `mixed $input`: The tool's input.
- Returns `array{id: int, slug: string, name: string, court: string, number: string, folder: string, only: string, passed: int, papers: int, listed: bool}|WP_Error`

### lexbunker_tool_case_status()

```php
function lexbunker_tool_case_status( $input )
```

Where a case stands, counted from the record.

The answer holds `case` and `case_number`; `papers`, how many carry a
document number, and `other_files`, how many do not, a PDF that came with
a mail message among them; `messages`, how many mail messages a person
has added to the case, which none of the other figures count; `pages` in all;
`first_filed` and `last_filed`, as yyyy-mm-dd; `last_order`, the court's
latest decision, order or judgment, as lexbunker_tool_row() gives a paper,
or null; `missing_numbers`,
the document numbers below the highest that the folder does not hold, an
entry whose attachment alone is there among them;
`unread`, the citation or file name of each paper with a page nothing has
read or whose file could not be opened as it now is; and
`files_not_found`, how many papers' PDFs are no longer where
they were. A paper whose file has left the folder is counted there and
nowhere else in the answer.

With no case named on a site that does not hold exactly one, there is no
case to report on and nothing wrong in the asking, so the answer holds
only `cases`: every case on the site, each with its `name` and how many
`papers` its folder holds, and none when nothing has been added yet.

- `mixed $input`: The tool's input: `case`, when the site holds more than one.
- Returns `array|WP_Error`

### lexbunker_tool_paper()

```php
function lexbunker_tool_paper( array $case, $input )
```

The one paper a tool's input names, by the `number` the court gave it or,
for a paper with none, by its `file`'s name: null when the input names
none, and an error when the case's folder does not hold what it names,
which for a number says what the case still knows of it
(lexbunker_missing_facts()).

- `array $case`: The case, as lexbunker_case_row() gives it.
- `mixed $input`: The tool's input.
- Returns `array|WP_Error|null`: The paper, as lexbunker_paper_row() gives it.

### lexbunker_tool_kind()

```php
function lexbunker_tool_kind( array $paper ): string
```

Which of LEXBUNKER_SEARCH_KINDS a paper is: `mail` for a message,
`attachments` for a PDF that came with one, `papers` for a PDF of the
case's folder.

- `array $paper`: The paper, as lexbunker_paper_row() gives it.
- Returns `string`

### lexbunker_search_scope()

```php
function lexbunker_search_scope( array $case, array $papers, array $input )
```

The papers a search looks in, of all a case holds: those of the kinds
asked for (`kind` is where to look, `paper_kind` what a paper is, as
includes/kind.php reads it), dated within the days asked for, or the one
paper named. A
paper is dated by the day it was filed, a message by the day it was sent,
and a PDF that came with a message by that message's day. A paper with no
day is outside any span of days, and is counted in `undated`.

- `array $case`: The case, as lexbunker_case_row() gives it.
- `array<int, array> $papers`: The case's papers, by id.
- `array $input`: The tool's input: `kind`, `paper_kind`, `from`, `to`, and `number` or `file`.
- Returns `array{papers: array<int, array>, kinds: list<string>, undated: int|null, one: bool}|WP_Error`: `kinds` is the kinds looked in; `undated` is null when no days were asked for; `one` is whether one paper was named.

### lexbunker_tool_search()

```php
function lexbunker_tool_search( $input, bool $trial = false )
```

The papers and pages of a case that hold what was asked for, best first
(includes/search.php): words in double quotes are an exact phrase, and
words outside them are each found anywhere on the page, a page that holds
them as one phrase ranked first, then one that holds them close together,
then one that holds them anywhere.

The search looks in every paper of the case, or only in those its filters
leave (lexbunker_search_scope()): `kind`, `paper_kind`, `from` and `to`, and `number` or
`file` for one paper.

The answer holds `titles`, the papers looked in whose title holds the
words, each as lexbunker_tool_row() gives it; `total`, how many pages hold
them, and `total_papers`, how many papers those pages are in;
`total_as_typed`, when a word of the query has other forms that were
looked for too (lexbunker_search_forms()), how many of the pages hold the
words as typed; `by_kind`,
the same two counts for each kind looked in; `papers`, the papers that
hold them, the paper with the best page first, `papers_limit` of them from
`papers_offset`, each as lexbunker_tool_row() gives it with its `kind`,
`matches`, how many of its pages hold the words, and `best_page`;
`passages`, `limit` of the pages from `offset`, each with its `cite`
pinned to the page, the paper's `title`, `filed`, `motion` and `kind`,
the `page`, the `passage` as written around the place the page holds them
best, `marks`, the words found there as the passage has them, and `paper`,
the paper's id; and `more`, true when more pages hold them than the answer
has reached. `undated` is there when days were asked for: how many papers
of the kinds looked in have no day and so were left out.

No paper has more than `per_paper` passages before every other paper has
had its own (lexbunker_search_pages()); one paper named is searched with
no such number, so its pages come in order of how well they hold the
words.

A passage on a page of a transcript that reads by line also has
`transcript` (lexbunker_tool_lines()), citing the first line of what was
found. A passage of a mail message is cited as the message is, with
`file`, the name the document tool opens it by; one of a PDF that came
with a message has `attached_to`, how that message is cited
(lexbunker_tool_mail()).

- `mixed $input`: The tool's input: `query`; `limit`, `offset` and `per_paper`; `papers_limit` and `papers_offset`; `kind`, `paper_kind`, `from`, `to`, and `number` or `file`; and `case` when the site holds more than one.
- `bool $trial`: Whether to look only in the papers of the Trial set (includes/trial.php), as the screen does with its list kept to it. The tool is not asked this: an ability is called with its input alone.
- Returns `array|WP_Error`

### lexbunker_passage()

```php
function lexbunker_passage( string $body, string $word ): string
```

The words either side of the first place a page uses a word, as written,
with the lines the court stamps on every page left out: they are the same
on each page and say nothing about what was found.

- `string $body`: The page's words.
- `string $word`: The word to show the page around.
- Returns `string`

### lexbunker_tool_document()

```php
function lexbunker_tool_document( $input )
```

One page of one paper, word for word.

The answer holds `cite`, pinned to the page; the paper's `title` and `filed`
date; `page`, the page read, and `pages`, how many the paper has;
`read_by`, whose words they are (`text`, `ocr`, `edited` or `none`); and
`text`, the page's words, empty for a page nothing has read. On a page of
a transcript that reads by line, `transcript` is added
(lexbunker_tool_lines()), citing the whole page by its own number. A mail
message is one page: the headers a reader sees, then its words; `filed`
is the day it was sent.

- `mixed $input`: The tool's input: `number`, or `file` for a paper with none, `page` (the first when left out), and `case` when the site holds more than one.
- Returns `array|WP_Error`

### lexbunker_tool_lines()

```php
function lexbunker_tool_lines( array $paper, string $body, string $word = '', int $first = 0, int $last = 0 ): array
```

How a page of a transcript is cited by page and line, for a tool's
answer: `transcript`, holding `page`, the number the reporter printed on
the page; `lines`, how many numbered lines it has; and `cite`, "Tr.
12:7-15". The lines cited are the ones asked for; or the first line that
uses `$word`; or the whole page.

Nothing is added, and the citation stays the one to the PDF's page, when
the paper is not a transcript, when the page's words do not keep each
line with its number or its own number cannot be told
(lexbunker_transcript_page()), or when a line asked for is not on it. A
line is never guessed.

- `array $paper`: The paper, as lexbunker_paper_row() gives it.
- `string $body`: The words on the page.
- `string $word`: A word to cite the line of, or '' for none.
- `int $first`: The first line to cite, or 0 for none.
- `int $last`: The last line to cite; the first when 0.
- Returns `array{transcript?: array{page: int, lines: int, cite: string}}`

### lexbunker_tool_timeline()

```php
function lexbunker_tool_timeline( $input )
```

What happened in a case between two days, oldest first: its filings, each
a numbered paper on the day it was filed; its hearings, each a
transcript on the day its cover says it was held; and its mail, each
message a person added on the day it was sent. A transcript that was
filed is listed for both days. A day's hearing is one row however many
papers hold a transcript of it (lexbunker_hearings()): the fullest, with
the others it was also found in under `also`. Within a day the rows run by
document number, an attachment after its entry, the papers the court gave
none last, and a day's mail in the order it was sent.

The answer holds `rows`, at most LEXBUNKER_TIMELINE_LIMIT, each a paper as
lexbunker_tool_row() gives it with two things before: `date`, the day the
row is listed on, and `event`, which is `filing`, `hearing` or `mail`; a hearing
has `dated`, `cover` or `name` for where its day was read (a cover that
writes no day leaves the day its file is named for, lexbunker_keep_transcript()),
and one found in more than one paper `also`, how each of the others is cited;
and `more`, true when the span holds more than were returned.

With `paper_kind` the rows are only of papers of those kinds
(includes/kind.php), so there is no mail among them.

- `mixed $input`: The tool's input: `from` and `to`, each a day or left out, `paper_kind`, and `case` when the site holds more than one.
- Returns `array|WP_Error`

### lexbunker_hearings()

```php
function lexbunker_hearings( array $papers ): array
```

A case's hearings: for each day a transcript's cover gives, the papers
that hold a transcript of that day, the fullest first.

A folder often holds one hearing more than once: the reporter's copy and
the one filed with the court, or a few pages of it put in as an exhibit.
They are one hearing, so a day is listed once, by the paper with the most
pages; between two as long, the one the court numbered, then the lower
number, then the file's name.

- `array[] $papers`: The case's papers, each as lexbunker_paper_row() gives it.
- Returns `array<string, array[]>`: The papers of each hearing, by its day (yyyy-mm-dd), days oldest first.

### lexbunker_tool_cite()

```php
function lexbunker_tool_cite( $input )
```

How the court cites each of the papers asked for.

The answer holds `cites`, one for each number in the order asked and then
one for the file named: its `cite`, pinned to the page when one was given,
with the paper's `title` and `filed` date; or, for a paper the folder does
not hold, an empty `cite` and an `error` that says so. A paper with no
number is cited by its file's name, as search and the timeline cite it,
and a mail message, named by its `file`, by who it is from and to, its
day and its subject.
On a page of a transcript that reads by line, `transcript` is added
(lexbunker_tool_lines()), citing the lines asked for or the whole page.

- `mixed $input`: The tool's input: `numbers` or `file`; `page` when the citation is to a page; `line` and `last_line` for a passage of a transcript; and `case` when the site holds more than one.
- Returns `array|WP_Error`

### lexbunker_tool_row()

```php
function lexbunker_tool_row( array $case, array $paper ): array
```

A paper as a tool answer lists it: its `cite` (the file's name for a paper
with no number), `number`, `title`, `filed` date, the `motion` it is under
or null, and how many `pages` it has. A paper that has a kind has
`paper_kind` and `kind_source` (lexbunker_paper_kind()); one a person said
is no kind has `kind_source` alone. A mail message is cited by who it
is from and to, titled by its subject and dated by the day it was sent,
and has `file` besides; a PDF that came with one has `attached_to`
(lexbunker_tool_mail()).

- `array $case`: The case, as lexbunker_case_row() gives it.
- `array $paper`: The paper, as lexbunker_paper_row() gives it.
- Returns `array{cite: string, number: int|string|null, title: string, filed: string, motion: int|null, pages: int, paper_kind?: string, kind_source?: string, file?: string, attached_to?: string}`

### lexbunker_tool_cite_of()

```php
function lexbunker_tool_cite_of( array $case, array $paper, int $page = 0 ): string
```

How a tool cites a paper: by the number the court gave it; or, for a
paper with none, by its file's name, with "at 2" for a page; or, for a
mail message, by who it is from and to, its day and its subject
(lexbunker_mail_cite() in includes/mail.php). A message is one page, so
its citation names none.

- `array $case`: The case, as lexbunker_case_row() gives it.
- `array $paper`: The paper, as lexbunker_paper_row() gives it.
- `int $page`: A page to pin the citation to; 0 for the paper as a whole.
- Returns `string`

### lexbunker_tool_mail()

```php
function lexbunker_tool_mail( array $paper ): array
```

What a tool's answer adds about mail. On a message: `file`, the name the
document and cite tools know it by, since its citation is a sentence and
not a name, and `sent`, the moment it was sent, to the second. On a PDF that came attached to a message: `attached_to`, how
that message is cited. On any other paper, nothing.

- `array $paper`: The paper, as lexbunker_paper_row() gives it.
- Returns `array{file?: string, sent?: string, attached_to?: string}`

