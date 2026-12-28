_Generated from the code by `node bin/docs.mjs`. To change this page, change the comment in the code and run it again._

# assets/text-control.js

How the text is shown, for a reader who needs more than the browser's own
settings give (WCAG 1.4.8): how large the text that is read is, how long
its running lines are, and the colours of the whole screen. The choice is
kept in the browser and set on the screen's root, where assets/explorer.css
takes it up in the words, the list's rows and found passages, a message and
Help. The court's PDF is shown by the browser's own viewer, which keeps its
colours.

One choice, offered in two places: the words pane's Text button opens it in
the pane, beside the words it changes, and "Text and colours…" in the More
menu opens it as a dialog from anywhere on the screen.

## Exports

### readOn

```js
readOn( node, changed )
```

Sets the choice on the screen's root, now and on every change.

- `{HTMLElement} node`: The screen's root.
- `{Function} changed`: Called after each change, once it is drawn: the list measures its rows again.

### textControl

```js
textControl( pane )
```

Makes the control for the words pane: a button for the pane's head, and
the choices in a row of the pane under it.

- `{HTMLElement} pane`: The pane; Escape in it puts the choices away first.
- Returns `{{button: HTMLElement, panel: HTMLElement}}`: The button that opens the choices, and the choices.

### textDialog

```js
textDialog
```

"Text and colours…": the same choices as a dialog, named by its heading, for the explorer to place. Escape or Close puts it away, and the browser puts the keyboard back where it was.

### showText

```js
showText()
```

Opens the dialog over the explorer, with the keyboard on its first choice.

