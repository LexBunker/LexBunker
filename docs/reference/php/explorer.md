_Generated from the code by `node bin/docs.mjs`. To change this page, change the comment in the code and run it again._

# includes/explorer.php

The file explorer: the site's front page. It lists a case's papers in the
court's order, searches every page, and shows the PDF beside the list.
The screen is assets/explorer.js, an ES module, over the REST routes below
and those in ocr.php, words.php and mail.php.

It is the front of the site, not a screen inside wp-admin, because a
reader has no reason to see WordPress. Nobody sees it without signing in:
a visitor is sent to the sign-in page, and the routes answer only to
someone who can edit; the ones that change a page's words, only to someone
who can edit what others wrote (lexbunker_can_write() in tools.php).

## Constants

### LEXBUNKER_REST

```php
const LEXBUNKER_REST = 'lexbunker/v1';
```

The plugin's REST routes, which the file explorer is built on, all live under this namespace.
The application password "Connect an agent…" makes is refused on every one of them (includes/connect.php).

### LEXBUNKER_MENU_POS

```php
const LEXBUNKER_MENU_POS = 3;
```

Where the link back to the papers sits in wp-admin's menu: just under the Dashboard.

### LEXBUNKER_FILE_KEPT

```php
const LEXBUNKER_FILE_KEPT = DAY_IN_SECONDS;
```

Seconds a browser may show its own copy of a PDF without asking for it again.

### LEXBUNKER_FILE_CHUNK

```php
const LEXBUNKER_FILE_CHUNK = 262144;
```

Bytes of a PDF sent at a time, so a long file is never held in memory whole.

## Hooks

### lexbunker_is_front

```php
apply_filters( 'lexbunker_is_front', is_front_page() || is_home() )
```

Filters whether LexBunker is the site's front page.

- `bool $is_front`: True on the front page.

### lexbunker_import_box

```php
apply_filters( 'lexbunker_import_box', LEXBUNKER_IMPORT_BOX )
```

Filters how long one request from the file explorer reads a folder's papers before it answers.

- `float $seconds`: Seconds; a paper begun is kept, so at least one is gone through, and scanned pages are read by OCR only while the seconds last.

## Functions

### lexbunker_add_menu_link()

```php
function lexbunker_add_menu_link(): void
```

A way back to the papers from wp-admin: a menu entry that is a link to the front page.

### lexbunker_render_front()

```php
function lexbunker_render_front(): void
```

Serves the explorer as the front page, as a document of its own: no theme,
no admin bar, nothing of WordPress on screen.

### lexbunker_asset_url()

```php
function lexbunker_asset_url( string $file ): string
```

The address of one of the plugin's own assets, marked with the moment the
file last changed, so a browser never shows its old copy of a changed file.

- `string $file`: The file's name inside assets/.
- Returns `string`

### lexbunker_module_map()

```php
function lexbunker_module_map(): array
```

Every script module of the screen, from its plain address to its marked
one. A module names the others by their plain addresses; the browser
looks each up here, so a changed module is fetched anew like any asset.

- Returns `array<string, string>`

### lexbunker_can_import()

```php
function lexbunker_can_import(): bool
```

Who may add a case or have a folder read: an administrator, since it names a folder on the server's own disk.

- Returns `bool`

### lexbunker_can_forget()

```php
function lexbunker_can_forget( $request = null )
```

Who may remove a case from the screen: an administrator, signed in to
this site in a browser. The request must carry the mark the screen signs
its own requests with, so an application password, which an agent signs
in with, may not remove one. The command line (`wp lexbunker forget`)
does not come through here.

- `WP_REST_Request|null $request`: The request.
- Returns `bool|WP_Error`

### lexbunker_register_routes()

```php
function lexbunker_register_routes(): void
```

Registers the routes the file explorer lists, searches, shows a PDF, adds a case and removes one with.

### lexbunker_route_cases()

```php
function lexbunker_route_cases()
```

Every case on the site, by name, each with its court, case number, folder and how many papers it has.

### lexbunker_route_forget()

```php
function lexbunker_route_forget( WP_REST_Request $request )
```

Removes a case from the site's record, as "Remove this case…" asks
(lexbunker_forget_case()): its papers, their words, corrections and the
mail added to it. The PDFs, their folder and Apple Mail are not touched.
Answers with what was removed.

- `WP_REST_Request $request`: The request, with the case's `id`.

### lexbunker_route_import()

```php
function lexbunker_route_import( WP_REST_Request $request )
```

Lists a folder as its case, making the case the first time, and answers
with the case, how many PDFs the folder holds and how many are still to
read. The reading itself is asked for after, a few papers at a time. A
folder that is already a case under another path is refused (409).

A folder that holds the papers of several cases, or of one among many
other PDFs, makes no case: it answers `choose`, the question the screen
asks (the folder, each case's index number, caption and papers, how many
other PDFs there are, whether the folder was more than is looked at, and
whether the whole folder may be chosen as the case, which it may not while
a case limited to an index number keeps the folder), and is asked again
with the `number` chosen, or with `whole`.

- `WP_REST_Request $request`: The request, with the `folder`, and the `number` or `whole` when the case is a part of it.

### lexbunker_route_missing()

```php
function lexbunker_route_missing( WP_REST_Request $request )
```

What a case's Document List names that its folder does not hold yet, for
the line under the list: the papers (lexbunker_missing_listed()), each
with its number, type, the day NYSCEF received it, its motion and its
status, and what the person is to do about them: the folder to download
into. With them the folder, the index number the case is limited to (`only`,
empty for a whole folder), and how many PDFs it passed over.

- `WP_REST_Request $request`: The request, with the `case`.

### lexbunker_route_read()

```php
function lexbunker_route_read( WP_REST_Request $request )
```

Reads a case's folder for as long as one request may, and answers with
how far the reading has got and the papers just gone through as the list
shows them, one whose file could not be opened among them (`failed`).
`listed` says the court's list was among them, so every row may have
changed. `court` and `number` are the case's own as they now stand: the
header on a paper just read may have told the case either.

- `WP_REST_Request $request`: The request, with the `case`.

### lexbunker_route_papers()

```php
function lexbunker_route_papers( WP_REST_Request $request )
```

A case's papers, or with words to find, the titles and pages that use
them. The list holds every paper of the record, one whose file has left
the folder among them, marked `missing`; a search looks only in the papers
the folder holds. Asked for the list by someone who may read the folder, it
also queues the papers an older reader read to be read again
(lexbunker_queue_old_readers()), so they show as waiting.

- `WP_REST_Request $request`: The request, with the `case`; to search it, `q`; and to keep a search to papers of some kinds, `paper_kind`, or to the Trial set, `trial`.

### lexbunker_route_file()

```php
function lexbunker_route_file( WP_REST_Request $request )
```

The PDF a paper stands for, sent as it is on disk: the whole file, or the
one run of bytes a viewer asks for, so a long file starts to show before
all of it has arrived.

- `WP_REST_Request $request`: The request, with the paper's `id` and the headers a viewer asks for a run of bytes with.

### lexbunker_byte_range()

```php
function lexbunker_byte_range( string $header, int $size )
```

The run of bytes a Range header asks for in a file of a given size.

- `string $header`: The Range header as it was sent; '' when there was none.
- `int $size`: The file's size in bytes.
- Returns `array{int, int}|false|null`: The first and last byte; false for a run the file does not hold; null for no header, or one that is not a single run of bytes, which is answered with the whole file.

### lexbunker_send_bytes()

```php
function lexbunker_send_bytes( string $path, int $first, int $last ): void
```

Sends a file's bytes, first to last, a chunk at a time.

- `string $path`: The file's path.
- `int $first`: The first byte to send, counted from 0.
- `int $last`: The last byte to send.

### lexbunker_route_folders()

```php
function lexbunker_route_folders( WP_REST_Request $request )
```

One folder on this computer for the folder chooser: the folders inside it
and how many PDFs each holds, so the case's folder is recognisable before
it is opened. With no folder named, the home folder.

- `WP_REST_Request $request`: The request, with `in`, the folder to look in.

### lexbunker_folder_names()

```php
function lexbunker_folder_names( string $folder ): array
```

What a folder holds, by name, without hidden entries.

- `string $folder`: The folder's path.
- Returns `list<string>`

### lexbunker_count_pdfs()

```php
function lexbunker_count_pdfs( string $folder ): int
```

PDFs directly inside a folder.

- `string $folder`: The folder's path.
- Returns `int`

