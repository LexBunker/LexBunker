_Generated from the code by `node bin/docs.mjs`. To change this page, change the comment in the code and run it again._

# includes/search.php

How the words a person or an agent searches for are found on a page and
ranked, for the search tool and the explorer's search box alike
(lexbunker_tool_search()).

Words in double quotes, straight or curly, are a phrase, found only where
the page has them in that order. The page's text is matched as it was read,
so a phrase still matches across a line break, a run of spaces, a word
hyphenated at the end of a line, a curly apostrophe for a straight one, the
">" that marks the lines a reply quotes, and, on a page of a transcript, the
number at the start of each line. Words outside quotes are each found
anywhere on the page, as part of a longer word too; a page that holds them
all as one phrase ranks first, then one that holds them close together,
then one that holds them anywhere.

## Constants

### LEXBUNKER_SEARCH_NEAR

```php
const LEXBUNKER_SEARCH_NEAR = 8;
```

How many words beyond those searched for may lie between them on a page that holds them close together.

### LEXBUNKER_SEARCH_BATCH

```php
const LEXBUNKER_SEARCH_BATCH = 2000;
```

How many pages a search reads from the database at a time.

### LEXBUNKER_SEARCH_PHRASE

```php
const LEXBUNKER_SEARCH_PHRASE = 0;
```

A page that holds the whole query, without quotes, as one phrase.

### LEXBUNKER_SEARCH_CLOSE

```php
const LEXBUNKER_SEARCH_CLOSE = 1;
```

A page that holds every word close together: within LEXBUNKER_SEARCH_NEAR words of each other.

### LEXBUNKER_SEARCH_SCATTERED

```php
const LEXBUNKER_SEARCH_SCATTERED = 2;
```

A page that holds every word, but far apart.

## Functions

### lexbunker_search_terms()

```php
function lexbunker_search_terms( string $query ): array
```

What a query asks for: its phrases, each in double quotes, and its loose
words. A quote that is not closed is not a phrase and is left out.

- `string $query`: What was typed.
- Returns `array{phrases: list<string>, words: list<string>}`

### lexbunker_search_pattern()

```php
function lexbunker_search_pattern( string $words, bool $numbered ): string
```

A pattern that finds words as a page may have them: across a break of
line, with ">" before the lines a reply quotes, a word broken by a hyphen
at a line's end, and any apostrophe for any other; and, with `$numbered`,
a transcript's number at the start of a line.

- `string $words`: The words, in order, apart by spaces.
- `bool $numbered`: Whether a number may start a line between them.

### lexbunker_search_page()

```php
function lexbunker_search_page( string $body, array $terms, bool $numbered ): ?array
```

Where on a page the query is held best, or null when the page does not
hold all of it. Every phrase and every loose word must be on the page.
Without quotes the whole query as a phrase is best; otherwise the
narrowest stretch of the page that holds one of each.

- `string $body`: The page's words.
- `array $terms`: The query, as lexbunker_search_terms() gives it.
- `bool $numbered`: Whether the page is a transcript's, numbered by line.
- Returns `array{rank: int, span: int, at: int, end: int, marks: list<array{0: int, 1: int}>}|null`: `rank` is LEXBUNKER_SEARCH_PHRASE, _CLOSE or _SCATTERED; `span` how many words the stretch holds; `at` and `end` its bytes; `marks` the bytes of each part found in it.

### lexbunker_search_title()

```php
function lexbunker_search_title( string $title, array $terms ): bool
```

Whether a title holds every phrase and every word of a query.

- `string $title`: The paper's title.
- `array $terms`: The query, as lexbunker_search_terms() gives it.

### lexbunker_search_pages()

```php
function lexbunker_search_pages( array $papers, array $terms, int $limit ): array
```

The pages of some papers that hold a query, best first: the whole query as
a phrase, then the words close together, then the words anywhere; pages
that hold it alike in the papers' order and the order of their pages. Each
is read from the database a batch at a time, so a case of thousands of
pages is never all held at once.

- `array<int, array> $papers`: The papers to look in, by id, as lexbunker_papers() gives them.
- `array $terms`: The query, as lexbunker_search_terms() gives it.
- `int $limit`: How many pages to answer with.
- Returns `array{pages: list<array{paper_id: int, page: int, body: string, found: array}>, total: int}`

### lexbunker_search_sorted()

```php
function lexbunker_search_sorted( array $pages ): array
```

Found pages, best first (lexbunker_search_pages()).

- `list<array> $pages`: The pages, each with `paper_id`, `page` and `found`.
- Returns `list<array>`

### lexbunker_search_passage()

```php
function lexbunker_search_passage( string $body, array $terms, bool $numbered ): array
```

The words either side of where a page holds a query best, with the lines
the court stamps on every page left out where the query is found without
them, and the parts found, each as the passage shows it.

- `string $body`: The page's words.
- `array $terms`: The query, as lexbunker_search_terms() gives it.
- `bool $numbered`: Whether the page is a transcript's, numbered by line.
- Returns `array{passage: string, marks: list<string>, line: string}`: `line` is the words found on the first line they are on, to cite that line by.

