_Generated from the code by `node bin/docs.mjs`. To change this page, change the comment in the code and run it again._

# includes/kind.php

What a paper is: its kind, from a short fixed list, and where the kind
came from.

A kind is read only from what the court gave: the document type on the
court's Document List (includes/list.php), or, for a number the list has
no entry for, the type in the name the court's system gave the download.
No paper's words are read to decide one, with the one exception that was
here before kinds were: a court reporter's transcript is told by its
pages (lexbunker_is_transcript()). A type the table does not hold has no
kind, which is an answer and not a gap to fill by guessing. A person can
say what a paper is, and their word is kept and outranks the rest.

The court's kind is worked out each time a paper is listed and is never
kept, so it cannot outlive the list or the name it was read from. Only a
person's choice is kept, under `_lexbunker_kind_set`.

## Constants

### LEXBUNKER_KINDS

```php
const LEXBUNKER_KINDS = array( 'order' => array( 'types' => array( 'ORDER', 'DECISION', 'JUDGMENT' ), 'marks' => array( 'ORDER TO SHOW CAUSE' => '', 'REQUEST' => '', 'PROPOSED' => 'proposed-order', ), ), 'proposed-order' => array( 'types' => array( 'ORDER ( PROPOSED )' ), ), 'order-to-show-cause' => array( 'types' => array( 'ORDER TO SHOW CAUSE' ), 'marks' => array( 'PROPOSED' => 'proposed-order-to-show-cause' ), ), 'proposed-order-to-show-cause' => array( 'types' => array( 'ORDER TO SHOW CAUSE ( PROPOSED )' ), ), 'notice-of-entry' => array( 'types' => array( 'NOTICE OF ENTRY' ), ), 'service' => array( 'types' => array( 'AFFIDAVIT OF SERVICE', 'AFFIRMATION OF SERVICE', 'AFFIRMATION/AFFIDAVIT OF SERVICE' ), ), 'net-worth' => array( 'types' => array( 'STATEMENT OF NET WORTH' ), ), 'trial-exhibit-list' => array( 'types' => array( 'TRIAL - EXHIBIT LIST' ), ), 'trial-witness-list' => array( 'types' => array( 'TRIAL - WITNESS LIST' ), ), 'trial-stipulated-facts' => array( 'types' => array( 'TRIAL - STIPULATED FACTS' ), ), 'trial-minutes' => array( 'types' => array( 'TRIAL/HEARING MINUTES' ), ), 'transcript' => array( 'types' => array( 'TRANSCRIPT OF PROCEEDINGS' ), ), );
```

The kinds, and the NYSCEF document types each is read from. A type is
matched as the first whole words of a paper's type once both are read by
lexbunker_type_plain(), and the longest type that fits decides, so "ORDER
TO SHOW CAUSE" is not an "ORDER". `marks` are words that, found anywhere
in a type that began as this kind, make it another kind, or with '' none.

An affidavit "IN OPPOSITION TO ORDER TO SHOW CAUSE" is none of these: it
does not begin with the order's words.

### LEXBUNKER_KIND_NONE

```php
const LEXBUNKER_KIND_NONE = 'none';
```

What a person's choice is kept as when they say a paper is none of the kinds.

### LEXBUNKER_KIND_COURT

```php
const LEXBUNKER_KIND_COURT = 'court';
```

What is said, in place of a kind, to drop a person's choice and go back to what the court's list or the download's name gives.

### LEXBUNKER_KIND_SOURCES

```php
const LEXBUNKER_KIND_SOURCES = array( 'person', 'list', 'name', 'pages' );
```

Where a kind came from: a person's choice, the court's Document List, the name of the court's download, or the paper's pages (a transcript's alone).

### LEXBUNKER_KIND_SOURCE_SAYS

```php
const LEXBUNKER_KIND_SOURCE_SAYS = array( 'person' => 'set by a person', 'list' => 'from the court\'s Document List', 'name' => 'from the name of the court\'s download', 'pages' => 'told by its pages', );
```

Each source of a kind as it is said after the kind, in a tool's answer or at the command line.

### LEXBUNKER_KIND_SET_KEY

```php
const LEXBUNKER_KIND_SET_KEY = '_lexbunker_kind_set';
```

The meta key a person's choice of kind is kept under.

### LEXBUNKER_NAME_TYPE_CUT

```php
const LEXBUNKER_NAME_TYPE_CUT = 19;
```

How long NYSCEF lets the type in a download's name run before it cuts it, as confirmed on real download names: "TRANSCRIPT_OF_PROCE", "TRIAL___HEARING_MIN", "POST_TRIAL_MEMORAND". A type exactly this long in a name may be the beginning of a longer one.

### LEXBUNKER_NAME_TYPE_MIN

```php
const LEXBUNKER_NAME_TYPE_MIN = 12;
```

The fewest characters a cut-off type in a name must have, read plainly, to be taken for the beginning of a type in the table.

### LEXBUNKER_TYPE_NOT_WORDS

```php
const LEXBUNKER_TYPE_NOT_WORDS = '/[^A-Z0-9]+/';
```

Everything in a type that is not a letter or a digit.

## Functions

### lexbunker_kind_labels()

```php
function lexbunker_kind_labels(): array
```

The kinds' names as a person reads them, in the table's order.

- Returns `array<string, string>`

### lexbunker_type_plain()

```php
function lexbunker_type_plain( string $type ): string
```

A court's type read plainly, so that two spellings of one type are the
same words: in capitals, with every run of spaces and punctuation one
space. "ORDER ( PROPOSED )", "ORDER (PROPOSED)" and the download name's
"ORDER PROPOSED" all read "ORDER PROPOSED".

- `string $type`: The type, as the court's list or the download's name gives it.
- Returns `string`

### lexbunker_type_begins()

```php
function lexbunker_type_begins( string $title, array $types ): bool
```

Whether a court's type begins with one of the given types, as whole words
read plainly (lexbunker_type_plain()): "NOTICE OF ENTRY" begins "NOTICE OF
ENTRY (AMENDED)" and not "NOTICE OF ENTRYWAY".

- `string $title`: The type, as the court's list or the download's name gives it.
- `string[] $types`: The types.
- Returns `bool`

### lexbunker_type_begun()

```php
function lexbunker_type_begun( string $type ): array
```

The kind a court's type begins as, before its marks are looked for, and
the type of the table that says so: the longest type in LEXBUNKER_KINDS
that begins it as whole words.

- `string $type`: The type, as the court's list or the download's name gives it.
- Returns `array{0: string, 1: string}`: The kind and the table's type, read plainly; two empty strings for a type the table does not hold.

### lexbunker_type_kind()

```php
function lexbunker_type_kind( string $type ): string
```

The kind a court's type gives, or '' for a type the table does not hold:
the kind of the longest type in LEXBUNKER_KINDS that begins it, unless
one of that kind's marks is in it. The answer rests on the type and the
fixed table alone, so each type is worked out once a request: a case's
papers come under far fewer types than there are papers.

- `string $type`: The type, as the court's list or the download's name gives it.
- Returns `string`

### lexbunker_type_could_go_on()

```php
function lexbunker_type_could_go_on( string $kind, string $begun ): bool
```

Whether words after a type of the table could make it another kind, or no
kind, as the table itself has it: the type's kind has marks, or a longer
type of another kind begins with it as whole words. "ORDER" could go on
as "ORDER ( PROPOSED )" or "ORDER TO SHOW CAUSE", and "ORDER TO SHOW
CAUSE" as "ORDER TO SHOW CAUSE ( PROPOSED )"; "NOTICE OF ENTRY" could go
on as nothing else.

- `string $kind`: The kind the type begins as.
- `string $begun`: The table's type, as lexbunker_type_begun() gives it.
- Returns `bool`

### lexbunker_name_kind()

```php
function lexbunker_name_kind( string $title, int $length ): string
```

The kind the type in a download's name gives, or '' when the name cannot
say. NYSCEF cuts a long type short in a name, so a name says less than
the list does:

A type the table holds in full is that kind, unless the name's type is
exactly as long as NYSCEF lets one run and what it begins as could go on
as another kind (lexbunker_type_could_go_on()): "ORDER_TO_SHOW_CAUSE" is
the name of the signed order and of the proposed one alike, and
"ORDER___PRELIMINARY" may have lost a "( PROPOSED )", so each is no kind.
A shorter name is whole and is read as the list's type would be.

A type cut off inside a type of the table is that type's kind only when
it is at least LEXBUNKER_NAME_TYPE_MIN characters, has reached the type's
last word, and is the beginning of types of one kind alone.

This is stricter than lexbunker_type_kind(), which lexbunker_is_order(),
the last order in case-status and the orders tool ask of a paper's title:
for a name that fills the cut they can say "order" where this says
nothing.

- `string $title`: The type as the name gives it, underscores read as spaces.
- `int $length`: How many characters the type has in the name itself.
- Returns `string`

### lexbunker_kind_given()

```php
function lexbunker_kind_given( int $case_id, ?array $ids = null ): array
```

What a case gives its papers' kinds, fetched once for all of them: its
`court`, the court's Document List as `listed`, and the `defendant` its
downloads' names are read with. A federal case has no list of NYSCEF
types, so none is fetched for it.

- `int $case_id`: The case.
- `list<int>|null $ids`: Every paper of the case, when the caller holds them with their meta already fetched (lexbunker_court_list()).
- Returns `array{court: string, listed: array, defendant: string}`

### lexbunker_paper_kind()

```php
function lexbunker_paper_kind( int $id, array $paper, array $given ): array
```

A paper's kind and where it came from, the first of these that says:

`person`, what a person set at the screen or the command line, which may
be no kind at all; `list`, the type the court's Document List gives the
paper's number, when the list has an entry for it, even one that names no
kind; `name`, the type in the name of the court's download, only for a
number the list has no entry for (lexbunker_name_kind()); and `pages`, a
transcript told by its pages. The list and the name are read only in a
New York case, and for a whole document number. A mail message, and a PDF
that came with one, has no kind.

Nothing here is kept but the person's choice, so a list replaced or
removed changes the answer the next time it is asked.

lexbunker_is_order(), the last order in case-status and the orders tool
do not ask this: they ask a paper's type (lexbunker_type_kind()), so they
can call a paper an order whose cut-off name gives it no kind here, and a
person's choice does not move them.

- `int $id`: The paper.
- `array $paper`: What lexbunker_paper_row() has of it: `number`, `file`, `kind`, `mail` and `mail_of`.
- `array $given`: What its case gives, as lexbunker_kind_given() does.
- Returns `array{0: string, 1: string}`: The kind, '' for none, and its source, '' when nothing said.

### lexbunker_kinds_asked()

```php
function lexbunker_kinds_asked( $said, string $named = 'paper_kind' )
```

The kinds a filter names, or an error that lists the kinds there are: a
kind nothing has would otherwise be an empty answer that means nothing.

- `mixed $said`: One kind, several with commas between them, or a list of them; '' for no filter.
- `string $named`: What the filter is called where it was given, for the error to name.
- Returns `list<string>|WP_Error`: The kinds, none when no filter was given.

### lexbunker_of_kinds()

```php
function lexbunker_of_kinds( array $papers, array $kinds ): array
```

Those of a case's papers that are of the kinds asked for; all of them
when none was asked for.

- `array[] $papers`: The papers, each as lexbunker_paper_row() gives it.
- `string[] $kinds`: The kinds, as lexbunker_kinds_asked() gives them.
- Returns `array[]`: The papers, keys kept.

### lexbunker_kind_filter_says()

```php
function lexbunker_kind_filter_says(): string
```

What a tool's `paper_kind` filter says of itself, the kinds listed.

- Returns `string`

### lexbunker_set_paper_kind()

```php
function lexbunker_set_paper_kind( int $paper_id, string $kind )
```

Keeps what a person says a paper is, or drops what they said. Their word
is kept under LEXBUNKER_KIND_SET_KEY and nothing else writes that key, so
reading the folder again or a new Document List leaves it as it is.

- `int $paper_id`: The paper.
- `string $kind`: One of LEXBUNKER_KINDS; LEXBUNKER_KIND_NONE for a paper that is none of them; or LEXBUNKER_KIND_COURT to drop the choice.
- Returns `array|WP_Error`: The paper, as lexbunker_paper_row() gives it.

### lexbunker_can_set_kind()

```php
function lexbunker_can_set_kind( $request = null )
```

Who may say what a paper is: someone who may change the record
(lexbunker_can_write()), in person, which is signed in to this site in a
browser on a request the screen signed. An application password is what
an agent has, and an agent's tools only read.

- `WP_REST_Request|null $request`: The request.
- Returns `bool|WP_Error`

### lexbunker_in_person()

```php
function lexbunker_in_person( $request, WP_Error $refusal )
```

Whether a request that writes to a paper's record comes from a person:
someone who may change the record (lexbunker_can_write()), signed in to
this site in a browser, on a request the screen signed. An application
password is what an agent has, and an agent's tools only read.

- `WP_REST_Request|null $request`: The request.
- `WP_Error $refusal`: What to answer a request that may write but did not come from a person.
- Returns `bool|WP_Error`

### lexbunker_register_kind_routes()

```php
function lexbunker_register_kind_routes(): void
```

Registers the route the screen sets a paper's kind by.

### lexbunker_route_set_kind()

```php
function lexbunker_route_set_kind( WP_REST_Request $request )
```

Keeps what a person at the screen says a paper is
(lexbunker_set_paper_kind()), and answers with the paper as it now is.

- `WP_REST_Request $request`: The request, with the paper's `id` and the `kind`.
- Returns `array{paper: array}|WP_Error`

