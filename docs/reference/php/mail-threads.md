_Generated from the code by `node bin/docs.mjs`. To change this page, change the comment in the code and run it again._

# includes/mail-threads.php

Which messages of a case belong to one conversation, which of them name an
earlier message the case does not hold, and which were answered.

A conversation is every message joined to another by what each says it
answers (its In-Reply-To and References), whether or not the message
named is in the case. Nothing is guessed from a subject, except that a
message whose subject says "Re:" and which names nothing is flagged as
answering something the case lacks.

## Constants

### LEXBUNKER_MAIL_PARENT_NAMED

```php
const LEXBUNKER_MAIL_PARENT_NAMED = 'referenced';
```

Why a message has no known parent: it names one the case lacks.

### LEXBUNKER_MAIL_PARENT_SUBJECT

```php
const LEXBUNKER_MAIL_PARENT_SUBJECT = 'reply_subject';
```

Why a message has no known parent: its subject says "Re:" and it names none.

### LEXBUNKER_MAIL_REPLIED

```php
const LEXBUNKER_MAIL_REPLIED = 'replied';
```

A message's reply status: a later message of its conversation, from another address, answers it.

### LEXBUNKER_MAIL_NO_REPLY

```php
const LEXBUNKER_MAIL_NO_REPLY = 'no_reply_on_file';
```

A message's reply status: its conversation is whole and nobody answered.

### LEXBUNKER_MAIL_REPLY_UNKNOWN

```php
const LEXBUNKER_MAIL_REPLY_UNKNOWN = 'unknown';
```

A message's reply status: the record cannot say.

## Functions

### lexbunker_mail_conversations()

```php
function lexbunker_mail_conversations( array $rows ): array
```

The conversations of a set of messages: for each message, the name of its
conversation, which is the short name of the Message-ID of the earliest
message of it the case holds.

- `list<array> $rows`: The messages, oldest first, each with `key`, `in_reply_to` and `references`.
- Returns `array<int, string>`: The name of each message's conversation, by the message's index in `$rows`.

### lexbunker_mail_threaded()

```php
function lexbunker_mail_threaded( array $rows ): array
```

The messages with each one's conversation (`thread_id`), whether it
answers a message the case lacks (`missing_parent`, with `missing_parent_ids`
and `missing_parent_reason`), and whether it was answered: `reply_status`
is `replied` when a later message of the conversation is from another
address and was not sent by a machine (`replied_by`, `replied_at`),
`no_reply_on_file` when the conversation is whole and nobody answered, and
`unknown` (`reply_unknown_reason`) when the record cannot say: the sender
is not known, or the conversation has a message whose parent is missing,
so the answer may be in what the case lacks.

- `list<array> $rows`: The messages, oldest first, as lexbunker_mail_case_index() builds them before this.
- Returns `list<array>`: The same messages with those keys added.

