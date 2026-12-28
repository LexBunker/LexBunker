_Generated from the code by `node bin/docs.mjs`. To change this page, change the comment in the code and run it again._

# assets/text-control.js

The words pane's reading control: how large the words are, how wide a
line runs and the colours they are shown in, for a reader who needs more
than the browser's own settings give (WCAG 1.4.8). The choice is kept in
the browser and applies to the pane only; the court's PDF is shown by the
browser's own viewer.

## Exports

### textControl

```js
textControl( pane )
```

Makes the control for a box of words.

- `{HTMLElement} pane`: The pane the words are in; the choices are set on it.
- Returns `{{button: HTMLElement, panel: HTMLElement}}`: The button that opens the control, for the pane's head, and the control, for the pane.

