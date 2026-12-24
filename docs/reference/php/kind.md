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

### LEXBUNKER_KIND_SOURCES

```php
const LEXBUNKER_KIND_SOURCES = array( 'person', 'list', 'name', 'pages' );
```

Where a kind came from: a person's choice, the court's Document List, the name of the court's download, or the paper's pages (a transcript's alone).

### LEXBUNKER_KIND_SET_KEY

```php
const LEXBUNKER_KIND_SET_KEY = '_lexbunker_kind_set';
```

The meta key a person's choice of kind is kept under.

### LEXBUNKER_NAME_TYPE_CUT

```php
const LEXBUNKER_NAME_TYPE_CUT = 19;
```

How long NYSCEF lets the type in a download's name run before it cuts it: "TRANSCRIPT_OF_PROCE", "TRIAL___HEARING_MIN". A type this long in a name may be the beginning of a longer one.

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

### lexbunker_type_begins()

```php
function lexbunker_type_begins( string $title, array $types ): bool
```

Whether a court's type begins with one of the given types, as whole words
read plainly (lexbunker_type_plain()): "NOTICE OF ENTRY" begins "NOTICE OF
ENTRY (AMENDED)" and not "NOTICE OF ENTRYWAY".

- `string $title`: The type, as the court's list or the download's name gives it.
- `string[] $types`: The types.

### lexbunker_type_kind()

```php
function lexbunker_type_kind( string $type ): string
```

The kind a court's type gives, or '' for a type the table does not hold:
the kind of the longest type in LEXBUNKER_KINDS that begins it, unless
one of that kind's marks is in it.

- `string $type`: The type, as the court's list or the download's name gives it.

### lexbunker_name_kind()

```php
function lexbunker_name_kind( string $title, int $length ): string
```

The kind the type in a download's name gives, or '' when the name cannot
say. NYSCEF cuts a long type short in a name, so a name says less than
the list does:

A type the table holds in full is that kind, unless the name's type is as
long as NYSCEF lets one run and is also the beginning of a longer type of
another kind: "ORDER_TO_SHOW_CAUSE" may be the signed order or the cut
name of a proposed one, so it is neither.

A type cut off inside a type of the table is that type's kind only when
it is at least LEXBUNKER_NAME_TYPE_MIN characters, has reached the type's
last word, and is the beginning of types of one kind alone.

- `string $title`: The type as the name gives it, underscores read as spaces.
- `int $length`: How many characters the type has in the name itself.

