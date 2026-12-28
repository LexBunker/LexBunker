_Generated from the code by `node bin/docs.mjs`. To change this page, change the comment in the code and run it again._

# includes/mail.php

Mail in a case: the messages a person chose, kept as papers.

A person names an address and which of From, To and Cc count; the site
looks through Apple Mail on this Mac (includes/mail-store.php) and shows
what it finds, and only the messages that person ticks are added. A
message added is copied: the message as it was sent, its words as a page
that search and the tools read, and each PDF attached to it as a paper of
its own. It then stands in the case whatever happens to it in Mail.

Three rules hold this together.

Nothing is kept of a message that was not ticked: what a search of the
store finds is answered and forgotten.

Looking through the store is for the person at the screen. The routes
that find and add answer only to an administrator signed in through the
browser (lexbunker_can_mail()); an application password, which is what an
agent holds, is refused, and no tool reaches the store. An agent
reads a message once it is in the case, as it reads any paper.

What is kept is kept apart from the case's folder (lexbunker_mail_folder()):
the folder is the court's papers as they were downloaded, and a file put
there would be read as one of them. A paper kept here is left alone when
the folder is read again.

## Constants

### LEXBUNKER_MAIL_KEY

```php
const LEXBUNKER_MAIL_KEY = 'lexbunker_mail_folder_key';
```

The option that holds the hard-to-guess part of the name of the folder kept mail is in.

### LEXBUNKER_MAIL_BATCH

```php
const LEXBUNKER_MAIL_BATCH = 25;
```

Messages one request may add: each is read, written and its PDFs opened, which takes a moment.

### LEXBUNKER_ATTACHED_KEPT

```php
const LEXBUNKER_ATTACHED_KEPT = 'kept';
```

A file attached to a message that was kept as a paper of its own, being a PDF: one of the states a message's paper keeps for each attachment (`state` in `_lexbunker_attachments`). Not to be taken for `on_disk`, which says how much of a message Mail itself holds.

### LEXBUNKER_ATTACHED_LISTED

```php
const LEXBUNKER_ATTACHED_LISTED = 'listed';
```

An attached file that is only named, being something other than a PDF.

### LEXBUNKER_ATTACHED_ABSENT

```php
const LEXBUNKER_ATTACHED_ABSENT = 'absent';
```

An attached file that was not there to keep, Mail not having downloaded it; kept when the message is added again once Mail has it (lexbunker_mail_repair()).

### LEXBUNKER_ATTACHED_FAILED

```php
const LEXBUNKER_ATTACHED_FAILED = 'failed';
```

An attached PDF the site could not write its copy of; kept when the message is added again and it can (lexbunker_mail_repair()).

### LEXBUNKER_MAIL_NO_SUBJECT

```php
const LEXBUNKER_MAIL_NO_SUBJECT = '(no subject)';
```

What a message with no subject is called.

### LEXBUNKER_MAIL_BEGUN

```php
const LEXBUNKER_MAIL_BEGUN = 5 * MINUTE_IN_SECONDS;
```

Seconds a message begun and not finished is left to the request that began it, before another may finish it: longer than a host lets a request run.

## Hooks

### lexbunker_mail_folder

```php
apply_filters( 'lexbunker_mail_folder', wp_upload_dir( null, false )['basedir'] . '/lexbunker-mail-' . $key )
```

Filters where chosen mail is kept. A site whose uploads a web server sends without asking WordPress can put it outside the web's reach.

- `string $folder`: The folder's full path.

## Functions

### lexbunker_can_mail()

```php
function lexbunker_can_mail( $request = null )
```

Who may look through Mail and choose from it: an administrator, signed in
to this site in a browser, and nobody else.

The site reads the mail of whoever runs it, all of it, so this is held
tighter than reading a case. An application password is refused outright,
whoever's it is: that is what the settings made for an agent hold
(includes/connect.php), and an agent is to see the messages put in a
case, never the mailbox. The request must also carry the mark the screen
signs its own requests with, which no other way of signing in can make.
The command line does not come through here; it is the person at the
computer, and calls the functions the routes call.

- `WP_REST_Request|null $request`: The request.
- Returns `bool|WP_Error`

### lexbunker_mail_folder()

```php
function lexbunker_mail_folder( bool $make = false ): string
```

The folder the site keeps chosen mail in: each message as it was sent,
and the PDFs attached to it. It is under uploads, with a name that cannot
be guessed and a rule that tells a web server to send nothing from it;
what is in it is shown only through the routes, to someone signed in.

- `bool $make`: Whether to make the folder when it is not there yet.
- Returns `string`: The folder's path, without a slash at its end; '' when none has been made and none was asked for.

### lexbunker_is_mail_file()

```php
function lexbunker_is_mail_file( string $path ): bool
```

Whether a file is one the site keeps for a message: the message itself
or a PDF that was attached to it. Such a file is not the court's copy of
anything, so nothing on it numbers or dates a paper (lexbunker_paper_marks()
in import.php) or tells the case its court.

- `string $path`: The file's path.
- Returns `bool`

### lexbunker_mail_envelope()

```php
function lexbunker_mail_envelope( int $paper_id ): array
```

What a message kept in a case says of itself, from what was kept with it.

- `int $paper_id`: The message's paper.
- Returns `array{from: array{name: string, address: string}, to: list<array{name: string, address: string}>, cc: list<array{name: string, address: string}>, sent: string, attachments: list<array{name: string, paper: int, state: string}>, absent: int}`: `sent` is the moment it was sent, as yyyy-mm-ddThh:mm:ss with its distance from UTC, on the mail clock; an attachment's `state` is `kept` (a PDF, read as a paper of its own, `paper`), `listed` (some other file, named and not kept), `absent` (Mail had not downloaded it) or `failed` (a PDF the site could not write its copy of); `absent` counts the absent ones.

### lexbunker_mail_cite()

```php
function lexbunker_mail_cite( array $mail, string $subject ): string
```

How a message is cited: "Email from Jane Roe to John Public, March 10,
2031, re: Schedule". A person is named as the message names them, or by
their address when it gives no name; of several it is to, the first, "and
others". A subject that begins "Re:" or "Fwd:" is cited without it, so the
citation does not say "re: Re:".

- `array $mail`: The message, as lexbunker_mail_envelope() gives it.
- `string $subject`: Its subject.
- Returns `string`

### lexbunker_mail_person()

```php
function lexbunker_mail_person( array $one ): string
```

A person as a header writes them: "Jane Roe &lt;jane@example.com>", or the
address alone. A name with a comma in it is put in quotes, as mail does,
so a line of several people still reads as that many.

- `array{name: string, address: string} $one`: The person.
- Returns `string`

### lexbunker_mail_paper()

```php
function lexbunker_mail_paper( int $case_id, string $key ): int
```

The message in a case that carries a Message-ID, or 0.

- `int $case_id`: The case.
- `string $key`: The Message-ID, without its angle brackets.
- Returns `int`

### lexbunker_mail_keys()

```php
function lexbunker_mail_keys( int $case_id ): array
```

The Message-IDs of the messages a case already holds, for a search of the
store to mark what is in the case.

- `int $case_id`: The case.
- Returns `array<string, int>`: The paper of each, by Message-ID.

### lexbunker_mail_whole()

```php
function lexbunker_mail_whole( array $paper_ids ): array
```

Which of some messages' papers are whole. A message's page of words is
the last thing written when it is added (lexbunker_keep_message()), so a
message that has its page has everything; one without it was begun by a
request that ended before it was done. Such a message is not held: a
search offers it, an update takes it for new, and adding it again
finishes it.

- `int[] $paper_ids`: The papers.
- Returns `list<int>`: Those that have their page, in the order given.

### lexbunker_mail_paper_at()

```php
function lexbunker_mail_paper_at( int $case_id, string $path ): int
```

The paper a case has for a file of the site's own, by the file's path:
the message or the PDF a request that ended early made for it, so that
adding the message again finishes those papers and makes no second ones.

- `int $case_id`: The case.
- `string $path`: The file's path.
- Returns `int`: The paper; 0 when the case has none for it.

### lexbunker_mail_papers_in()

```php
function lexbunker_mail_papers_in( string $folder ): array
```

The papers whose files are in one message's folder of the site's own:
the message and the PDFs that came with it.

- `string $folder`: The folder, as dirname() gives it for the message's file.
- Returns `list<int>`

### lexbunker_mail_pdf_paper()

```php
function lexbunker_mail_pdf_paper( string $copy, int $case_id, int $paper_id, string $name ): int
```

Reads a PDF the site kept with a message as a paper that knows the
message and is titled as its sender named it. A paper the file already
has, from a request that ended early, is the one read: what its pages
were given stands, and no second paper is made.

- `string $copy`: The site's copy of the PDF.
- `int $case_id`: The case.
- `int $paper_id`: The message's paper.
- `string $name`: The attachment's name.
- Returns `int`: The PDF's paper.

### lexbunker_add_mail()

```php
function lexbunker_add_mail( int $case_id, array $ids, bool $skip_automated = false, array $except = array() )
```

Adds messages from Mail to a case, by the numbers a search of the store
gave them. Each is read from Mail and copied; one the case already holds
is left as it is.

- `int $case_id`: The case.
- `int[] $ids`: The messages, by Mail's own number for each.
- `bool $skip_automated`: Whether to leave out a message a machine sent (lexbunker_mail_is_automated()).
- `array $except`: Addresses and domains, as lexbunker_mail_who() gives them, to refuse for this call besides the case's own list (lexbunker_mail_never()).
- Returns `array{added: list<int>, kept: int, left_out: int, refused: int, failed: list<array{id: int, why: string}>}|WP_Error`: `added` is the papers made for the messages, `kept` how many the case already held, `left_out` how many were not added for being automated, `refused` how many were not added for naming an address the case never takes mail from, and `failed` the messages that could not be read, each with why.

### lexbunker_mail_repair()

```php
function lexbunker_mail_repair( int $paper_id, int $case_id, string $key, array $read, array $got ): array
```

Keeps, for a message the case already holds, the attachments it was added
without that Mail has since shown to be there: a PDF for an attachment
listed as not a PDF, or not downloaded, of the same name; and, for one
not downloaded that Mail now has as some other kind of file, its name
without "not downloaded". Messages added before a partial message's
attachments were read from the file beside it are mended this way when
they are added again. A PDF whose copy the site could not write stays
among those the message lacks, and is named in the answer. For a message
that lacks some, what Mail had of it is noted on its paper last
(lexbunker_mail_seen()), so an update does not read it again until that
changes, and one that ended early tries again.

- `int $paper_id`: The message's paper.
- `int $case_id`: The case.
- `string $key`: The message's key.
- `array $read`: The message, as lexbunker_mime_read() gives it.
- `array $got`: The message, as lexbunker_mail_message() gives it.
- Returns `array{given: int, unwritten: list<string>}`: How many PDFs the message was given, and the names of those whose copy could not be written.

### lexbunker_mail_mended()

```php
function lexbunker_mail_mended( int $paper_id, array $stored, array $mended ): void
```

Writes what a message was given by lexbunker_mail_repair(): its list of
attachments, how many it still lacks, and its page without "not
downloaded" beside the names of those it was given.

- `int $paper_id`: The message's paper.
- `array $stored`: Its attachments, as they now stand.
- `string[] $mended`: The names of those it was given.

### lexbunker_mail_files()

```php
function lexbunker_mail_files( array $read, array $got ): array
```

What was attached to a message: what the message itself carries, then what
Mail's index names and the message lacks. Mail keeps a message it has not
fully downloaded as a partial file, with each attachment's part left in
place, named and empty, and the file itself beside the message; a part with
no bytes is taken as the file beside the message, if Mail kept one.

- `array $read`: The message, as lexbunker_mime_read() gives it.
- `array $got`: The message, as lexbunker_mail_message() gives it.
- Returns `list<array{name: string, bytes?: string, file?: string}>`: Each attachment with its `bytes` when the message carries them, else the `file` beside the message ('' when Mail has none).

### lexbunker_mail_file_state()

```php
function lexbunker_mail_file_state( array $file ): string
```

Whether an attachment from lexbunker_mail_files() is to be kept as a paper.

- `array $file`: The attachment.
- Returns `string`: One of the LEXBUNKER_ATTACHED_ states: `kept` for a PDF to keep, `absent` when Mail has no file, else `listed`.

### lexbunker_mail_keep_pdf()

```php
function lexbunker_mail_keep_pdf( array $file, string $kept, string $short, int $at ): string
```

Writes a PDF attachment to the message's folder in the site.

- `array $file`: The attachment.
- `string $kept`: The message's folder.
- `string $short`: The mark of the message.
- `int $at`: The attachment's place among the message's.
- Returns `string`: The copy's path; '' when it could not be written.

### lexbunker_mail_unwritten()

```php
function lexbunker_mail_unwritten( array $names ): WP_Error
```

The error for a message some of whose PDFs the site could not write its
copy of (lexbunker_mail_repair()).

- `string[] $names`: The names of those PDFs.
- Returns `WP_Error`

### lexbunker_keep_message()

```php
function lexbunker_keep_message( int $case_id, array $got, array $except = array() )
```

Keeps one message in a case: the message as it was sent, in the site's
own folder; a paper that stands for it, with who it is from and to, when
it was sent and what was attached; one page of words, the headers a
reader sees and then the message's text; and each PDF attached to it,
read as a paper of its own that knows the message it came with.

An attachment that is not a PDF is named and not kept. One Mail had not
downloaded is named and counted, so the message says what it lacks.

- `int $case_id`: The case.
- `array $got`: The message, as lexbunker_mail_message() gives it.
- `array $except`: Addresses and domains to refuse for this call besides the case's own list (lexbunker_mail_never()).
- Returns `int|WP_Error`: The paper made; 0 when the case already holds the message; the error `lexbunker_mail_no_room` when it holds it and could not write the copy of a PDF Mail has since downloaded; the error `lexbunker_mail_refused` when the message names an address the case never takes mail from, and nothing is kept.

### lexbunker_remove_mail()

```php
function lexbunker_remove_mail( int $paper_id )
```

Takes a message out of a case: its paper, its page, the papers of the
PDFs that came with it, and the copies the site kept. Mail itself is not
touched, so the message can be found and added again.

- `int $paper_id`: The message's paper.
- Returns `array{removed: list<int>}|WP_Error`: The papers removed: the message's and its attachments'.

### lexbunker_forget_mail_files()

```php
function lexbunker_forget_mail_files( int $post_id ): void
```

A deleted paper that stood for a message, or for a PDF that came with
one, takes the site's copy with it, and the folder it was in once that is
empty. A paper of the case's own folder has no such copy: its PDF is the
person's file and is never touched.

- `int $post_id`: The post being deleted.

### lexbunker_mail_asked()

```php
function lexbunker_mail_asked( int $case_id ): array
```

The address and the choice of From, To and Cc a case was last searched
with, for the screen to offer again: `address`, and `roles`, a list of
`from`, `to` and `cc`. Kept when messages are added, since that is when
the address has been of use; empty until then.

- `int $case_id`: The case.
- Returns `array{address: string, roles: list<string>}`

### lexbunker_register_mail_routes()

```php
function lexbunker_register_mail_routes(): void
```

Registers the routes the Mail dialog and the message reader use.

### lexbunker_route_mail_find()

```php
function lexbunker_route_mail_find( WP_REST_Request $request )
```

The messages in Mail from, to or copied to an address, the newest first,
for a person to tick: `messages`, each as lexbunker_mail_find() gives it
with `paper`, its paper when the case already holds it and 0 otherwise,
and `refused`, true when it names an address the case never takes mail
from (it stays in the list, marked, so a person sees why it cannot be
added);
`more`, true when Mail holds more than were shown; and `asked`, what the
case was last searched with. Nothing of what is found is kept.

- `WP_REST_Request $request`: The request, with the `case`, the `address`, `from`, `to`, `cc`, `since` and `until`.

### lexbunker_route_mail_add()

```php
function lexbunker_route_mail_add( WP_REST_Request $request )
```

Adds the messages ticked to a case, and answers with what
lexbunker_add_mail() did and the papers made, each as the list shows it:
the messages and the PDFs that came with them.

- `WP_REST_Request $request`: The request, with the `case`, the `ids`, and the `address` and `roles` they were found by.

### lexbunker_route_mail_message()

```php
function lexbunker_route_mail_message( WP_REST_Request $request )
```

One message of a case, for the reader: its `subject`, who it is `from`,
`to` and `cc`, when it was `sent`, how it is cited (`cite`), its `text`,
the page of words kept for it, and its `attachments`, each with its name,
its paper when it is a PDF the site kept, and its state.

- `WP_REST_Request $request`: The request, with the message's paper `id`.

### lexbunker_route_mail_remove()

```php
function lexbunker_route_mail_remove( WP_REST_Request $request )
```

Takes a message out of its case, and answers with the papers removed.

- `WP_REST_Request $request`: The request, with the message's paper `id`.

