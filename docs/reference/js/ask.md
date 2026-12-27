_Generated from the code by `node bin/docs.mjs`. To change this page, change the comment in the code and run it again._

# assets/ask.js

The question asked before the screen takes away something it cannot bring
back: a message out of a case, a correction off a page. One small dialog
of the page's own, never the browser's: its heading is the question, the
line under it says what goes and what stays, and its two buttons are
"Keep it" and the thing asked about, in its own words. A question that
takes nothing away names its first button for itself ("Not now").

It opens with the keyboard on "Keep it", so Enter pressed twice by a slip
removes nothing, and Escape answers as "Keep it" does. When it closes the
browser puts the keyboard back on what opened it.

## Exports

### question

```js
question
```

The dialog itself, for the explorer to place.

### ask

```js
ask( asked ) => new Promise( ( told )
```

Asks, and waits for the answer.

- `{Object} asked`: What to ask.
- `{string} asked.title`: The question, as the dialog's heading.
- `{string|string[]} asked.about`: What goes and what stays: a paragraph, or several.
- `{string} asked.go`: The words on the button that goes ahead.
- `{string} asked.keep`: The words on the button that does not; "Keep it" when not given.
- Returns `{Promise<boolean>}`: True when the person chose to go ahead; false for "Keep it" or Escape.

