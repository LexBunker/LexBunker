_Generated from the code by `node bin/docs.mjs`. To change this page, change the comment in the code and run it again._

# includes/trial.php

The Trial set: the papers of a case that a trial commonly rests on, each
with why it is in and where that came from.

A paper is in by its kind (includes/kind.php): every order and order to
show cause the court's type does not mark proposed, every statement of net
worth, and the papers of the kinds a trial or a hearing gives (exhibit and
witness lists, stipulated facts, minutes and transcripts). A person at the
screen can add any other paper of the case's folder, or take one out, and
their word outranks the kind. Of each filer's statements of net worth the
latest by filing day is told from the older ones, which stay listed as
superseded.

Of a statement of net worth the latest is told per party, the party the
court's Document List says it is for (lexbunker_trial_party()) and only
else its filer. Only an exhibit list's lines are read from a paper's words
(includes/exhibits.php); nothing here says what the court
received, admitted or may consider: the set is papers the case holds, or
that the court's Document List names, sorted by what they are. A federal
case has no Trial set yet.

## Constants

### LEXBUNKER_TRIAL_GROUPS

```php
const LEXBUNKER_TRIAL_GROUPS = array( 'orders' => array( 'order', 'order-to-show-cause' ), 'net_worth' => array( 'net-worth' ), 'trial_papers' => array( 'trial-exhibit-list', 'trial-witness-list', 'trial-stipulated-facts', 'trial-minutes', 'transcript' ), );
```

The kinds that put a paper in the Trial set, by the part of the set each is listed in.

### LEXBUNKER_TRIAL_SET_KEY

```php
const LEXBUNKER_TRIAL_SET_KEY = '_lexbunker_trial_set';
```

The meta key a person's word on a paper's place in the Trial set is kept under: LEXBUNKER_TRIAL_IN or LEXBUNKER_TRIAL_OUT.

### LEXBUNKER_TRIAL_IN

```php
const LEXBUNKER_TRIAL_IN = 'in';
```

What a person says to add a paper to the Trial set.

### LEXBUNKER_TRIAL_OUT

```php
const LEXBUNKER_TRIAL_OUT = 'out';
```

What a person says to take a paper out of the Trial set.

### LEXBUNKER_TRIAL_LIMIT

```php
const LEXBUNKER_TRIAL_LIMIT = LEXBUNKER_ORDERS_LIMIT;
```

Papers each part of the tool's answer lists at most, as many as the orders tool's.

### LEXBUNKER_TRIAL_FEDERAL

```php
const LEXBUNKER_TRIAL_FEDERAL = 'This is a federal case, and LexBunker has no Trial set for a federal case yet. The orders tool lists its orders, and search finds the rest.';
```

What the tool and the command line say a federal case has.

### LEXBUNKER_TRIAL_SAYS

```php
const LEXBUNKER_TRIAL_SAYS = 'These are papers of the kinds a trial commonly rests on, sorted by what each is, and the papers a person added; a person\'s word outranks a paper\'s kind. They are not a finding of what the court received, admitted or may consider, and an exhibit named on a list is not one the court received.';
```

What the Trial set is and is not, said with every answer.

### LEXBUNKER_TRIAL_SIDES

```php
const LEXBUNKER_TRIAL_SIDES = 'Plaintiff|Defendant|Petitioner|Respondent|Third-Party Plaintiff|Third-Party Defendant|Claimant|Appellant|Appellee';
```

The sides a party is told by, as the court's Document List words them, each by the word a filer or a note uses.

## Functions

### lexbunker_trial_of()

```php
function lexbunker_trial_of( string $court, array $paper, string $said ): array
```

Whether a paper is in the Trial set, and why: null for a paper that has
no place in it (a mail message, a PDF that came with one, or any paper of
a federal case); otherwise in or not, with `person` when a person said so
and `kind` when its kind puts it in. A word a person kept that the
paper's kind has since come to agree with, as when a Document List saved
later names a paper they added an order, is the kind's: the word is still
kept, and speaks again if the kind changes back.

- `string $court`: The court of its case.
- `array $paper`: The paper: its `paper_kind`, `mail` and `mail_of`, as lexbunker_paper_row() gives them.
- `string $said`: What a person said, as kept under LEXBUNKER_TRIAL_SET_KEY, or ''.
- Returns `array{0: bool|null, 1: string}`

### lexbunker_trial_kind()

```php
function lexbunker_trial_kind( string $kind ): bool
```

Whether a kind puts a paper in the Trial set.

- `string $kind`: The kind, '' for none.
- Returns `bool`

### lexbunker_set_paper_trial()

```php
function lexbunker_set_paper_trial( int $paper_id, string $said )
```

Keeps what a person says of a paper's place in the Trial set. Only a word
that differs from what the paper's kind gives is kept, so adding back an
order a person took out leaves it in by its kind, and taking out a paper
a person added leaves it out with nothing kept. Nothing else writes
LEXBUNKER_TRIAL_SET_KEY, so reading the folder again or a new Document
List leaves a paper taken out out.

- `int $paper_id`: The paper.
- `string $said`: LEXBUNKER_TRIAL_IN or LEXBUNKER_TRIAL_OUT.
- Returns `array|WP_Error`: The paper, as lexbunker_paper_row() gives it.

### lexbunker_can_set_trial()

```php
function lexbunker_can_set_trial( $request = null )
```

Who may add a paper to the Trial set or take one out: a person, as for
setting a paper's kind (lexbunker_in_person()).

- `WP_REST_Request|null $request`: The request.
- Returns `bool|WP_Error`

### lexbunker_register_trial_routes()

```php
function lexbunker_register_trial_routes(): void
```

Registers the route the screen adds a paper to the Trial set by, or takes one out.

### lexbunker_route_set_trial()

```php
function lexbunker_route_set_trial( WP_REST_Request $request )
```

Keeps what a person at the screen says of a paper's place in the Trial
set (lexbunker_set_paper_trial()), and answers with the paper as it now is.

- `WP_REST_Request $request`: The request, with the paper's `id` and `trial`.
- Returns `array{paper: array}|WP_Error`

### lexbunker_trial_tools()

```php
function lexbunker_trial_tools( array $case ): array
```

The tool, by ability name, for lexbunker_tools() to offer with the rest.

- `array $case`: The `case` property every tool takes.
- Returns `array<string, array>`

### lexbunker_tool_trial()

```php
function lexbunker_tool_trial( $input )
```

The Trial set of a case.

The answer holds `orders`, `net_worth`, `trial_papers`, `added` and
`taken_out` (and `exhibit_lists`, as lexbunker_exhibit_lists() gives them), each at most LEXBUNKER_TRIAL_LIMIT papers, each paper as
lexbunker_order_row() gives it with `why`, a sentence, and `from`, the
source of its kind (`list`, `name`, `pages`, `person`) or `person` for a
paper a person added or took out; a statement of net worth also has its
`status`, and `superseded_by` when it is superseded. `looked_in` has
`source` (`list`, `folder` or `none`), with `runs_to`, `latest` and
`past` for a list, and `say`. `say` is what the set is and is not, and
`more` is true when a part had more papers than it lists. A federal case
is answered with `federal` true, `say`, and the parts null.

- `mixed $input`: The tool's input: `case` when the site holds more than one.
- Returns `array|WP_Error`

### lexbunker_trial_entries()

```php
function lexbunker_trial_entries( array $papers, array $listed ): array
```

Each paper that could be in the Trial set, oldest first: every document
number once, as the orders tool reads them (lexbunker_order_entries()),
then the folder's papers with no number. Each has its `kind` and its
`source`, and `trial`, as lexbunker_trial_of() gives it. A held paper's
kind is its own, a person's choice among it; a number only the court's
list names takes the list's type, and no person can have said anything
of it.

- `array $papers`: The case's papers, as lexbunker_papers() gives them.
- `array $listed`: The court's list, as lexbunker_court_list() gives it.
- Returns `list<array>`: Each as lexbunker_order_entries() gives it, with `kind`, `source` and `trial`.

### lexbunker_trial_party()

```php
function lexbunker_trial_party( array $entry ): array
```

The party a paper is for, as far as the court's Document List says, and
where that was read. In order: a filer written as counsel for a side
("Doe, Alex (Attorney for Plaintiff)"); a filer who appears for
themselves ("Roe, Jane (Pro Se)"), who is then the party; a note under the
type that names exactly one side. Nothing else is read: a paper's words
are not, and a name is not matched to the caption. When none of these
says, the party is the filer, and `from` says so, because the filer is
often the lawyer.

- `array $entry`: The paper, as lexbunker_trial_entries() gives it.
- Returns `array{key: string, label: string, from: string}`: `from` is `counsel`, `pro-se`, `note` or `filer`; `key` groups the party's papers.

### lexbunker_net_worth_status()

```php
function lexbunker_net_worth_status( array $case, array $entries ): array
```

The standing of each statement of net worth, by document number, filer
by filer: the latest by filing day, the ones it supersedes, and those
that cannot be compared. A statement a person took out is still a filing,
so it still supersedes and is superseded: taking out the latest does not
make an older one the latest. One the court's list marks returned for
correction supersedes nothing, nor does one with no day or whose party and filer are both unknown.

- `array $case`: The case, as lexbunker_case_row() gives it.
- `array $entries`: Its papers, as lexbunker_trial_entries() gives them.
- Returns `array<string, array{0: string, 1: string, 2: list<string>}>`: The status, a sentence, and the citations of what supersedes it.

### lexbunker_trial_looked_in()

```php
function lexbunker_trial_looked_in( array $case, array $entries, array $listed ): array
```

What the Trial set rests on: how far the court's Document List runs and
what may lie past it, or that there is no list to rest on.

- `array $case`: The case, as lexbunker_case_row() gives it.
- `array $entries`: Its papers, as lexbunker_trial_entries() gives them.
- `array $listed`: The court's list, as lexbunker_court_list() gives it.
- Returns `array{source: string, say: string, runs_to?: int, latest?: string, past?: int}`

