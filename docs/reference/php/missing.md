_Generated from the code by `node bin/docs.mjs`. To change this page, change the comment in the code and run it again._

# includes/missing.php

What a case knows of a paper it does not hold.

A document number can be missing from the folder and still be named by the
court's Document List (includes/list.php), by a message in the case's
mail that gives it as "Document Number: N", or by a PDF attached to such a
message that keeps the name the court's system gave the download. All are
reported as what they are, with their source, and never as the paper
itself. A message counts only when it names the number on a line of its
own with that label; its other facts are taken only from lines with their
own labels. An attachment counts only when its name gives the number and
this case's number, and is offered as a copy to read by its file name: it
is not the court's download and is never cited as the paper.

## Constants

### LEXBUNKER_MISSING_HOW

```php
const LEXBUNKER_MISSING_HOW = 'The paper itself is not here: download it from the court and add it to the folder.';
```

What a person is told about how to get a paper the folder lacks.

## Functions

### lexbunker_missing_notices()

```php
function lexbunker_missing_notices( int $case_id ): array
```

The messages of a case that name document numbers, by number: those that
give "Document Number: N" (source `email`) and those with a PDF attached
under a court-given name for this case (source `attachment`, with the
attachment's `name` and the `copy` to pass as `file` to read it).

- `int $case_id`: The case.
- Returns `array<int|string, list<array{source: string, file: string, date: string, subject: string, from: string, title: string, motion: string, relief: string, return_date: string, name?: string, copy?: string}>>`

### lexbunker_missing_facts()

```php
function lexbunker_missing_facts( int $case_id, int|string $number, ?array $notices = null ): array
```

What the case knows of one number it does not hold.

- `int $case_id`: The case.
- `int|string $number`: The document number.
- `array<int|string, array>|null $notices`: lexbunker_missing_notices(), when already read.
- Returns `array{in_folder: bool, number: int|string, list: array|null, notices: list<array>, known: bool, say: string}`

### lexbunker_missing_known()

```php
function lexbunker_missing_known( int $case_id, array $missing ): array
```

Of the numbers missing from the folder, how many the case knows something of.

- `int $case_id`: The case.
- `array<int|string> $missing`: The missing numbers.
- Returns `array{with_list_entry: int, with_email_notice: int, with_attachment: int, known: array<int|string>}`

