_Generated from the code by `node bin/docs.mjs`. To change this page, change the comment in the code and run it again._

# includes/exhibits.php

The exhibit lists of the Trial set: what each party's trial exhibit list
names, line by line, with the page it is on, and which paper of the case a
line may be.

A list's words are read only for lines that begin as an exhibit does
("Exhibit A - ...", "Defendant's Exhibit 2: ...", "Ex. C. ..."), or, in a
list that has none of those, "A. ..." and "1. ..." as a list is numbered.
A line that mentions an exhibit and begins no other way is counted and
cited as not read; it is never fitted to the nearest pattern. A scan is
read as the OCR gave it, with the page, so a letter or a date may be
misread. A wrapped description is read to the end of its line only.

A line is tied to a paper in only three ways, in this order: a person said
which (`person`, kept, and outranking the rest); the line names a document
number (`named`); the line gives a day and says "order", and exactly one
order of the case was filed that day (`suggested`, not a tie until a
person confirms it). Otherwise it is tied to none, a normal answer: many
trial exhibits are handed up in court and never filed. A listed exhibit is
not a received one; nothing here reads what the court did with it.

## Constants

### LEXBUNKER_EXHIBIT_TIES_KEY

```php
const LEXBUNKER_EXHIBIT_TIES_KEY = '_lexbunker_exhibit_ties';
```

The meta key, on an exhibit list, of the ties a person made: exhibit label => document number.

### LEXBUNKER_EXHIBIT_LIMIT

```php
const LEXBUNKER_EXHIBIT_LIMIT = 200;
```

Lines of an exhibit list the tool lists at most for each list.

### LEXBUNKER_EXHIBIT_UNREAD_LIMIT

```php
const LEXBUNKER_EXHIBIT_UNREAD_LIMIT = 20;
```

Lines of an exhibit list that could not be read the tool lists at most for each list.

### LEXBUNKER_EXHIBIT_UNREAD_CHARS

```php
const LEXBUNKER_EXHIBIT_UNREAD_CHARS = 80;
```

Characters of a line that could not be read the tool gives.

## Functions

### lexbunker_exhibit_lines()

```php
function lexbunker_exhibit_lines( array $pages ): array
```

The exhibits an exhibit list's pages name.

- `array $pages`: The words of each page, first page first.
- Returns `array{read: list<array{label: string, description: string, page: int}>, unread: list<array{page: int, text: string}>}`

### lexbunker_exhibit_id()

```php
function lexbunker_exhibit_id( array $line ): string
```

What a person's tie of an exhibit is kept under: the line's page, label and a digest of its words, so a tie
is of that line and not of every line with its label, and a list read again with other words on that line
does not carry the tie to them.

- `array $line`: The line: `label`, `description` and `page`.
- Returns `string`

### lexbunker_exhibit_day()

```php
function lexbunker_exhibit_day( string $text ): string
```

The one day a description gives, as yyyy-mm-dd, or '' when it gives none or more than one.

- `string $text`: The description.
- Returns `string`

### lexbunker_exhibit_tie()

```php
function lexbunker_exhibit_tie( array $said, array $line, array $numbers ): array
```

Which paper an exhibit line is tied to, if any.

- `array<string, int|string> $said`: What a person tied, by lexbunker_exhibit_id().
- `array $line`: The line: `label` and `description`.
- `array<string, array> $numbers`: The case's numbered papers, as lexbunker_trial_entries() gives them, by number.
- Returns `array{status: string, number: int|string|null}`

### lexbunker_exhibit_lists()

```php
function lexbunker_exhibit_lists( array $case, array $entries ): array
```

The exhibit lists of a case's Trial set: each party's newest told from the older ones, each with its lines.

- `array $case`: The case, as lexbunker_case_row() gives it.
- `array $entries`: Its papers, as lexbunker_trial_entries() gives them.
- Returns `list<array>`

### lexbunker_set_exhibit_tie()

```php
function lexbunker_set_exhibit_tie( int $paper_id, string $exhibit, int|string $number )
```

Keeps which paper a person says an exhibit line is, or clears it.

- `int $paper_id`: The exhibit list.
- `string $exhibit`: The line's `tie_id`, as lexbunker_exhibit_lists() gives it. A tie whose line has since changed can still be cleared by it.
- `int|string $number`: The paper's document number, or 0 to clear the tie.
- Returns `array<string, int|string>|WP_Error`: The ties kept for the list.

### lexbunker_can_tie_exhibit()

```php
function lexbunker_can_tie_exhibit( $request = null )
```

Who may tie an exhibit to a paper: a person, as for setting a paper's kind (lexbunker_in_person()).

- `WP_REST_Request|null $request`: The request.
- Returns `bool|WP_Error`

### lexbunker_route_tie_exhibit()

```php
function lexbunker_route_tie_exhibit( WP_REST_Request $request )
```

Keeps which paper a person says an exhibit is (lexbunker_set_exhibit_tie()).

- `WP_REST_Request $request`: The request, with the list's `id`, the exhibit's `exhibit` and the paper's `number`.
- Returns `array{ties: array}|WP_Error`

### lexbunker_register_exhibit_routes()

```php
function lexbunker_register_exhibit_routes(): void
```

Registers the route the screen ties an exhibit to a paper by.

