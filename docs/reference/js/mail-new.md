_Generated from the code by `node bin/docs.mjs`. To change this page, change the comment in the code and run it again._

# assets/mail-new.js

Which messages of a case were added by the automatic update and have not
been opened since: the "new" flags and the count on the Mail button.

What is new is kept in this browser (localStorage), for each signed-in
user and each case, because "seen" is a fact about a person reading and
not about the case: the site holds the case for everyone who may read it,
and one person opening a message must not clear it for another. A browser
that is cleared forgets it, and the messages are then simply not new: the
mail itself is never lost. Ids of messages since taken out of the case
are dropped whenever the list is counted against the papers.

## Exports

### noteNew

```js
noteNew( caseId, ids )
```

Notes that these messages arrived by themselves.

- `{number} caseId`: The case.
- `{number[]} ids`: The messages' papers.

### isNew

```js
isNew( caseId, id )
```

Whether a message is still new.

- `{number} caseId`: The case.
- `{number} id`: The message's paper.
- Returns `{boolean}`: Whether it is.

### clearNew

```js
clearNew( caseId, ids ) => write( caseId, ids ? read( caseId ).filter( ( id )
```

Lets go of messages: opened, or all of the case's.

- `{number} caseId`: The case.
- `{number[]=} ids`: The messages to let go; every one of the case when none are given.

### countNew

```js
countNew( caseId, papers )
```

How many messages of the case are new, counting only those the case still holds.

- `{number} caseId`: The case.
- `{Object[]} papers`: The case's papers.
- Returns `{number}`: The count.

