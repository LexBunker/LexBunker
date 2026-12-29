_Generated from the code by `node bin/docs.mjs`. To change this page, change the comment in the code and run it again._

# includes/list.php

The court's own list of a case's papers, whichever court kept it: NYSCEF's
Document List or a federal docket sheet. The import keeps what the list
says on the list's own file; here it is laid over the papers.

## Functions

### lexbunker_court_list()

```php
function lexbunker_court_list( int $case_id, ?array $ids = null ): array
```

The court's list for a case, as the import kept it on the list's own file:
rows by document number, or an empty array when the folder holds no list.
A numbered paper that reads like a list is a filing that quotes one, and
is not the court's; a list whose file has left the folder is no longer
the folder's. A paper that came with a message is never the list.

- `int $case_id`: The case.
- `list<int>|null $ids`: Every paper of the case, when the caller holds them with their meta already fetched: the list's file is then found among them and the site is asked nothing.
- Returns `array<int, array{title: string, filed: string, motion: int, filer: string, status: string, note: string}>`

### lexbunker_case_has_list()

```php
function lexbunker_case_has_list( int $case_id ): bool
```

Whether a case's folder holds the court's own list, read. Without it a
federal paper has no title and a New York paper no motion, and the screen
says what would supply them.

- `int $case_id`: The case.
- Returns `bool`

### lexbunker_apply_court_list()

```php
function lexbunker_apply_court_list( int $case_id, ?array $paper_ids = null ): void
```

Fills in, on the numbered papers of a case, what the court's list says of
each: the type in full as its title (a download's name is cut short), its
motion, its filer, and the day the court's system received it, which dates a paper
whose pages carry no stamp. An attachment is under its entry on the list:
it takes the entry's motion, filer and day, and keeps its own title, since
the entry's is its main document's. Does nothing in a case with no list.
A paper whose file has left the folder is filled in like the rest, so it
is up to date if its file comes back.

- `int $case_id`: The case.
- `list<int>|null $paper_ids`: Only these papers, when given; every paper of the case otherwise.

