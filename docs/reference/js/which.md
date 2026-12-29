_Generated from the code by `node bin/docs.mjs`. To change this page, change the comment in the code and run it again._

# assets/which.js

"Which case is this?": the step of the folder chooser that asks which case
to add when the folder holds the papers of more than one, as a Downloads
folder does, or of one among many other PDFs. The import route answers
such a folder with `choose` and makes no case (POST /import); each index
number it found is a choice, with its caption and the papers that carry
it, and the whole folder as one case is the last.

The choices are a list walked as the chooser's folders are: one stop for
Tab, then the arrow keys, Home, End and a letter; Enter or Space chooses.
The whole folder is a choice only where it can be made the case: not while a
case limited to an index number already keeps the folder (`whole` is false).
The chooser places the list, and the explorer sets its heading and the line
under it from whichAbout(), so the dialog's description is the question.

## Exports

### WHICH_TITLE

```js
WHICH_TITLE
```

The heading over the question.

### whichAbout

```js
whichAbout( choose )
```

What the question says over the choices: what the folder holds, and what
choosing does.

- `{Object} choose`: What the import route answered: `folder`, `cases` (each with `number`, `caption` and `papers`), `others`, `cut`, `entries` and `whole`.
- Returns `{string}`: The sentences.

### whichCase

```js
whichCase( pick )
```

The list of choices, for the chooser to place.

- `{Function} pick`: Called with what was chosen: `{ number }` for a case, `{ whole: true }` for the whole folder.
- Returns `{{ node: HTMLElement, show: Function, hide: Function, focus: Function, busy: Function }}`: The node; the way to fill it from what the route answered; to empty and hide it; to put the keyboard on its first choice; and to hold its choices still while one is being added.

