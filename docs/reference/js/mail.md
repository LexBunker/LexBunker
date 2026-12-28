_Generated from the code by `node bin/docs.mjs`. To change this page, change the comment in the code and run it again._

# assets/mail.js

"Mail": a dialog that finds, in Apple Mail on this Mac, the messages
from, to or copied to one address, and adds to the open case the ones the
person ticks. What is found is shown and forgotten; only a ticked message
is kept (includes/mail.php). Nothing is ticked to begin with.

The messages found are one stop for Tab and are walked with the arrow
keys; Space ticks the one the keyboard is on. A conversation of several
messages has one button that ticks all of it, and a button above the list
ticks every message listed that can be added, or unticks them when all
are ticked. A message already in the case, or not on this Mac, is left as
it is by both. What the dialog writes under the list is also said aloud.

This file also makes the reader's view of a message already in the case
(`message`), which the explorer shows in the PDF's place.

## Exports

### mail

```js
mail
```

The dialog itself, for the explorer to place.

### updateKept

```js
updateKept( current, onAdded, onDone )
```

Adds, without being asked, the mail of the kept addresses, when the site
says it is time (includes/mail-keep.php). It never raises an error: a
mailbox that cannot be read, or any failure, ends it quietly.

- `{Object} current`: The open case.
- `{Function} onAdded`: Called with the papers made, once any were.
- `{Function} onDone`: Called with how many messages were added and how many the case held were given attachments, when either is more than none.
- Returns `{Promise<number|undefined>}`: The seconds the site says to wait before asking again; nothing when it could not be asked.

### showMail

```js
showMail( current, onAdded )
```

Opens the dialog for a case, with the keyboard in the address and the
address and choices the case was last searched with, when the site kept
them. When it closes the browser puts the keyboard back where it was.

- `{Object} current`: The open case, as the explorer holds it.
- `{Function} onAdded`: Called with the papers made, each as the list shows it, once messages are added.

### message

```js
message
```

The reader's view of a message: its subject, its words under the headers a reader sees, and what was attached. It takes the keyboard as the PDF's frame does.

### showMessage

```js
async showMessage( id, canRemove, onPdf, onRemoved, corrected )
```

Shows a message of the open case in the reader.

- `{number} id`: The message's paper.
- `{boolean} canRemove`: Whether the person may take it out of the case.
- `{Function} onPdf`: Called with a paper's id when one of its PDFs is pressed.
- `{Function} onRemoved`: Called with the ids of the papers removed, once the message is taken out.
- `{Function} corrected`: Given the ids of papers, answers how many of their pages a person corrected.

### hideMessage

```js
hideMessage()
```

Puts the message view away.

