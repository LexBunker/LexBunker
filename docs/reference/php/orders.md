_Generated from the code by `node bin/docs.mjs`. To change this page, change the comment in the code and run it again._

# includes/orders.php

The orders tool: each order of the court, oldest first, with the notices
of entry the court's own list ties to it and the papers of service listed
after each notice.

It reads only what the court gave: a paper's title, document number, day
and motion as the import kept them, and the court's Document List
(includes/list.php). No paper's words are read. A notice is tied to an
order only when the list puts both under one motion number and that
motion has exactly one order filed on or before the notice; anything less
certain is listed untied. It says no deadline and judges no paper: the
days filed are the only days it gives.

## Constants

### LEXBUNKER_ORDERS_LIMIT

```php
const LEXBUNKER_ORDERS_LIMIT = 200;
```

Orders the tool answers with at most; untied notices, the notices of one order and the papers of service after one notice are each cut at as many.

### LEXBUNKER_NOTICE_OF_ENTRY_TYPES

```php
const LEXBUNKER_NOTICE_OF_ENTRY_TYPES = array( 'NOTICE OF ENTRY' );
```

NYSCEF's document type for a notice of entry, matched as the first whole words of a paper's type.

### LEXBUNKER_SERVICE_TYPES

```php
const LEXBUNKER_SERVICE_TYPES = array( 'AFFIDAVIT OF SERVICE', 'AFFIRMATION OF SERVICE', 'AFFIRMATION/AFFIDAVIT OF SERVICE' );
```

NYSCEF's document types for proof of service, matched as the first whole words of a type on the court's list.

### LEXBUNKER_ORDERS_RETURNED

```php
const LEXBUNKER_ORDERS_RETURNED = 'Returned For Correction';
```

The status the court's list gives a filing it sent back, which the tool leaves out as a notice or as service.

### LEXBUNKER_ORDERS_SPACES

```php
const LEXBUNKER_ORDERS_SPACES = '/\s+/';
```

Runs of space in a type, read as one space.

### LEXBUNKER_ORDERS_FROM_LIST

```php
const LEXBUNKER_ORDERS_FROM_LIST = 'the court\'s Document List';
```

Where a paper the folder lacks is known from.

## Functions

### lexbunker_order_tools()

```php
function lexbunker_order_tools( array $case ): array
```

The tool, by ability name, for lexbunker_tools() to offer with the rest.

- `array $case`: The `case` property every tool takes.
- Returns `array<string, array>`

### lexbunker_tool_orders()

```php
function lexbunker_tool_orders( $input )
```

The court's orders with their notices of entry, from what the case holds.

The answer holds `orders`, at most LEXBUNKER_ORDERS_LIMIT, oldest first
(an order with no day last), each with `order`, the paper, and `notices`,
the notices of entry tied to it, each a paper with `tied_by` (`motion`)
and `service_after`, the affidavits and affirmations of service the
court's list puts under the notice's motion number and received on or
after its day, which says nothing of what each one served; `untied`, the
notices of entry that could not be tied to exactly one order, each with
its `motion` when it has one and its `service_after`; `looked_in`, what an
order with no notice rests on: `source` `list` with `runs_to`, the highest
number on the court's list, and `received`, the latest day it gives, or
`folder` with `missing`, how many document numbers below the folder's
highest it lacks, and `highest`, each with `say`, a sentence saying the
same; and `more`, true when there were more orders, untied notices, notices
of one order or papers of service after one notice than were returned,
each list being cut at the same limit. A paper in the folder is as lexbunker_tool_row() gives it,
with `filer` and `in_folder` true; one the list names that the folder
lacks has an empty `cite`, `received` in place of `filed`, `in_folder`
false, `source`, and `say`. In a federal case `notices` and `untied` are
null and `looked_in` has `source` `federal`.

- `mixed $input`: The tool's input: `case` when the site holds more than one.
- Returns `array|WP_Error`

### lexbunker_order_entries()

```php
function lexbunker_order_entries( array $papers, array $listed ): array
```

Each document number of a case, once, oldest first: what the court called
it, the day it was filed and the motion it is under, from the paper in
the folder and the court's list.

Where the list names a number, its type is the title, even an empty one
(a placeholder row names no paper), and its motion is the motion; the
title of the download's name is taken only for a number the list does not
name. The day is the paper's own (its stamp, or the day the list gives),
or for a number the folder lacks the day the list gives. A number the
folder holds twice is one number, the first copy standing for it.

- `array $papers`: The case's papers, as lexbunker_papers() gives them.
- `array $listed`: The court's list, as lexbunker_court_list() gives it.
- Returns `list<array{number: int|string, title: string, day: string, motion: int|null, status: string, filer: string, paper: array|null, list: array|null}>`

### lexbunker_type_begins()

```php
function lexbunker_type_begins( string $title, array $types ): bool
```

Whether a court's type begins with one of the given types, as whole words:
"NOTICE OF ENTRY" begins "NOTICE OF ENTRY (AMENDED)" and not "NOTICE OF
ENTRYWAY".

- `string $title`: The type, as the court's list or the download's name gives it.
- `string[] $types`: The types, in capitals.

### lexbunker_notice_order()

```php
function lexbunker_notice_order( array $notice, array $orders ): int|string|null
```

The document number of the one order a notice of entry is tied to, or
null: the notice must have a day and a motion number, and of the orders
under that motion exactly one was filed on or before the notice. An
order under the motion with no day leaves it unknown which came first, so
the notice is not tied.

- `array $notice`: The notice, as lexbunker_order_entries() gives it.
- `array $orders`: The orders, as lexbunker_order_entries() gives them.
- Returns `int|string|null`

### lexbunker_service_after()

```php
function lexbunker_service_after( array $case, array $notice, array $service ): array
```

The papers of service the court's list puts under a notice's motion
number and received on or after the notice's day, as rows. A notice with
no motion or no day has none.

- `array $case`: The case, as lexbunker_case_row() gives it.
- `array $notice`: The notice, as lexbunker_order_entries() gives it.
- `array $service`: The papers of service, each as lexbunker_order_entries() gives it.
- Returns `list<array>`

### lexbunker_order_row()

```php
function lexbunker_order_row( array $case, array $entry ): array
```

A number as the answer lists it: a paper in the folder as
lexbunker_tool_row() gives it, with its `filer` and `in_folder` true; a
number the folder lacks as what the court's list says of it, never as
the paper itself.

- `array $case`: The case, as lexbunker_case_row() gives it.
- `array $entry`: The number, as lexbunker_order_entries() gives it.

### lexbunker_orders_looked_in()

```php
function lexbunker_orders_looked_in( array $case, array $entries, array $listed ): array
```

What an order with no notice of entry rests on: the court's list and how
far it runs, or the folder alone and the numbers it lacks.

- `array $case`: The case, as lexbunker_case_row() gives it.
- `array $entries`: Its numbers, as lexbunker_order_entries() gives them.
- `array $listed`: The court's list, as lexbunker_court_list() gives it.
- Returns `array{source: string, say: string, runs_to?: int, received?: string, missing?: int, highest?: int}`

