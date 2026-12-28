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

A word outside quotes, typed in small letters, is also found in the other
forms a regular English word takes (lexbunker_search_forms()): "adjourned"
finds "adjourn", "adjourns", "adjourning" and "adjournment". A page that
holds the words only in another form ranks after every page that holds
them as typed, and the lines the court stamps on every page are not looked
at for another form.

## Constants

### LEXBUNKER_SEARCH_NEAR

```php
const LEXBUNKER_SEARCH_NEAR = 8;
```

How many words beyond those searched for may lie between them on a page that holds them close together.

### LEXBUNKER_SEARCH_BROKEN

```php
const LEXBUNKER_SEARCH_BROKEN = "%-\n%";
```

What a page holds, to LIKE, when a line of it ends in a hyphen: only such a page can have a word broken in two.

### LEXBUNKER_SEARCH_BATCH

```php
const LEXBUNKER_SEARCH_BATCH = 2000;
```

How many pages a search reads from the database at a time.

### LEXBUNKER_SEARCH_NAMED

```php
const LEXBUNKER_SEARCH_NAMED = 100;
```

How many papers a search names one by one in what it asks the database. A search of more is asked by the case's term, and the pages of its other papers are passed over as they are read: on the SQLite database WordPress runs on in Playground, a list of hundreds of ids took longer to read than the pages did.

### LEXBUNKER_SEARCH_HELD

```php
const LEXBUNKER_SEARCH_HELD = 200;
```

How many found pages a search keeps the words of while it reads. Where more are found it keeps none, and asks again at the end for the words of the pages it answers with.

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

### LEXBUNKER_SEARCH_OTHER_FORM

```php
const LEXBUNKER_SEARCH_OTHER_FORM = 3;
```

What is added to the rank of a page that holds a word only in another form than the one typed, so it comes after every page that holds the words as typed.

### LEXBUNKER_SEARCH_FORMS_LEAST

```php
const LEXBUNKER_SEARCH_FORMS_LEAST = 4;
```

The fewest letters a word must have, and its plain form too, before its other forms are looked for: a shorter one is too often another word.

### LEXBUNKER_SEARCH_OWN_WORDS

```php
const LEXBUNKER_SEARCH_OWN_WORDS = array( 'building', 'during', 'evening', 'hearing', 'holding', 'housing', 'lasting', 'meaning', 'meeting', 'morning', 'proceeding', 'standing', 'understanding', 'undertaking', 'united', 'wedding', 'willing' );
```

Words that end as a form of a verb does and are words of their own, so no
other form is looked for: "hearing" does not find "hear", nor "united"
"unit".

### LEXBUNKER_SEARCH_MENT

```php
const LEXBUNKER_SEARCH_MENT = array( 'abandon', 'abate', 'acknowledge', 'adjourn', 'adjust', 'agree', 'amend', 'appoint', 'apportion', 'argue', 'arraign', 'arrange', 'assess', 'assign', 'attach', 'commence', 'commit', 'confine', 'curtail', 'defer', 'detach', 'disburse', 'employ', 'enact', 'endorse', 'endow', 'enforce', 'engage', 'enlarge', 'enroll', 'entitle', 'establish', 'harass', 'impair', 'impeach', 'imprison', 'improve', 'indict', 'induce', 'infringe', 'invest', 'manage', 'postpone', 'punish', 'reimburse', 'reinstate', 'replace', 'require', 'retire', 'settle', 'treat' );
```

The verbs whose noun in -ment names the same act, so one finds the other:
"adjourned" finds "adjournment". A word is never taken for such a noun by
its ending alone, since "judgment" is not "judge", "statement" not "state"
and "department" not "depart".

### LEXBUNKER_SEARCH_DOUBLED

```php
const LEXBUNKER_SEARCH_DOUBLED = '/(?:mit|fer|cur|pel|trol|quip|gret|lot)$/';
```

How a verb of more than one beat ends when its last letter is doubled before -ed and -ing: "submitted", "referred", "controlled".

## Functions

### lexbunker_search_terms()

```php
function lexbunker_search_terms( string $query ): array
```

What a query asks for: its phrases, each in double quotes, and its loose
words. A quote that is not closed is not a phrase and is left out.

`forms` holds, for each loose word that has any, the other forms of it
that are looked for as well (lexbunker_search_forms()).

- `string $query`: What was typed.
- Returns `array{phrases: list<string>, words: list<string>, forms: array<string, list<string>>}`

### lexbunker_search_family()

```php
function lexbunker_search_family( string $plain ): array
```

The forms a regular English word takes from its plain form: the plural or
-s, -ed, -ing, and -ment for a verb of LEXBUNKER_SEARCH_MENT. The last
letter is doubled where spelling doubles it ("stop", "stopped"), an "e"
dropped ("file", "filing") and a "y" turned ("party", "parties").

- `string $plain`: The plain form, in small letters.
- Returns `list<string>`: The plain form first.

### lexbunker_search_forms()

```php
function lexbunker_search_forms( string $word ): array
```

The other forms of a word that a search looks for as well as the word
itself, each as a whole word: for "adjourned", "adjourn", "adjourns",
"adjourning", "adjournment" and "adjournments".

The rule is kept narrow, because a form that is another word is a wrong
answer. Only a word of LEXBUNKER_SEARCH_FORMS_LEAST letters or more, all
of them small letters of the alphabet, has other forms: a word typed with
a capital is most often a name. Its ending is taken off only where the
plain form left, of that many letters too, makes the word again by
spelling's own rules (lexbunker_search_family()), so "filed" is of "file"
and never of "fil", and "noted" never of "not". -ment is known only for
the verbs of LEXBUNKER_SEARCH_MENT, and the words of
LEXBUNKER_SEARCH_OWN_WORDS have no other form. A form that holds the word
itself is left out, since the word is found inside a longer word already.

It follows spelling alone and knows no dictionary: "found" does not find
"find", and now and then a form it looks for is no word at all, which
finds nothing.

- `string $word`: A word of a query, as typed.
- Returns `list<string>`: In small letters; empty when the word has no other form to look for.

### lexbunker_search_pattern()

```php
function lexbunker_search_pattern( string $words, bool $numbered, array $forms = array() ): string
```

A pattern that finds words as a page may have them: across a break of
line, with ">" before the lines a reply quotes, a word broken by a hyphen
at a line's end, and any apostrophe for any other; and, with `$numbered`,
a transcript's number at the start of a line.

With `$forms`, a word that has other forms is found as any of them too,
each only as a whole word.

- `string $words`: The words, in order, apart by spaces.
- `bool $numbered`: Whether a number may start a line between them.
- `array<string, list<string>> $forms`: The other forms to find of each word that has any (lexbunker_search_forms()).
- Returns `string`

### lexbunker_search_page()

```php
function lexbunker_search_page( string $body, array $terms, bool $numbered ): ?array
```

Where on a page the query is held best, or null when the page does not
hold all of it. Every phrase and every loose word must be on the page.
Without quotes the whole query as a phrase is best; otherwise the
narrowest stretch of the page that holds one of each.

The page is looked at for the words as typed first. Only a page that does
not hold them so is looked at again for their other forms, and its rank is
then LEXBUNKER_SEARCH_OTHER_FORM more.

- `string $body`: The page's words.
- `array $terms`: The query, as lexbunker_search_terms() gives it.
- `bool $numbered`: Whether the page is a transcript's, numbered by line.
- Returns `array{rank: int, span: int, at: int, end: int, marks: list<array{0: int, 1: int}>}|null`: `rank` is LEXBUNKER_SEARCH_PHRASE, _CLOSE or _SCATTERED, with LEXBUNKER_SEARCH_OTHER_FORM added where a word is held only in another form; `span` how many words the stretch holds; `at` and `end` its bytes; `marks` the bytes of each part found in it.

### lexbunker_search_page_as()

```php
function lexbunker_search_page_as( string $body, array $terms, bool $numbered, array $forms ): ?array
```

Where on a page the query is held best, its words as typed or, with
`$forms`, in their other forms too (lexbunker_search_page()).

- `string $body`: The page's words.
- `array $terms`: The query, as lexbunker_search_terms() gives it.
- `bool $numbered`: Whether the page is a transcript's, numbered by line.
- `array<string, list<string>> $forms`: The other forms to find of each loose word that has any; none for the words as typed.
- Returns `array{rank: int, span: int, at: int, end: int, marks: list<array{0: int, 1: int}>}|null`

### lexbunker_search_title()

```php
function lexbunker_search_title( string $title, array $terms ): bool
```

Whether a title holds every phrase and every word of a query.

- `string $title`: The paper's title.
- `array $terms`: The query, as lexbunker_search_terms() gives it.
- Returns `bool`

### lexbunker_search_pages()

```php
function lexbunker_search_pages( array $papers, array $terms, int $limit, int $offset = 0, int $per_paper = 0, int $case_id = 0 ): array
```

The pages of some papers that hold a query, best first: the whole query as
a phrase, then the words close together, then the words anywhere; pages
that hold it alike in the papers' order and the order of their pages. Each
is read from the database a batch at a time and, past the first
LEXBUNKER_SEARCH_HELD found, only where it was found is kept, so a case of
thousands of pages is never all held at once.

With `$per_paper`, a paper's pages after its best `$per_paper` come after
every other paper's, in the same order among themselves: one long paper
does not fill the first pages of the answer, and every page found is still
reached by `$offset`.

- `array<int, array> $papers`: The papers to look in, by id, as lexbunker_papers() gives them.
- `array $terms`: The query, as lexbunker_search_terms() gives it.
- `int $limit`: How many pages to answer with.
- `int $offset`: How many of the pages found to skip.
- `int $per_paper`: How many pages one paper may have before the rest of its pages wait behind the other papers'; 0 for no such number.
- `int $case_id`: The case the papers are of, so more than LEXBUNKER_SEARCH_NAMED of them are asked for by its term; 0 to name each paper.
- Returns `array{pages: list<array{paper_id: int, page: int, body: string}>, total: int, typed: int, papers: array<int, array{matches: int, best_page: int}>}`: `typed` is how many of the pages hold the words as typed and not only in another form; `papers` is every paper that holds the query, by id, the paper with the best page first: how many of its pages hold it, and its best page.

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

