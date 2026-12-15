_Generated from the code by `node bin/docs.mjs`. To change this page, change the comment in the code and run it again._

# assets/tip.js

The tip a word or a button carries for the pointer and the keyboard, in
place of the browser's title tooltip, which cannot be put away, cannot be
moved onto and goes by itself (WCAG 1.4.13). This one is put away with
Escape, can be moved onto without it going, and stays until the pointer
or the keyboard leaves it or it is put away.

## Exports

### putAwayTip

```js
putAwayTip()
```

Puts away the tip that shows, and the one about to: for whatever opens a dialog over the thing the pointer is on, whose tip would otherwise come up over the dialog.

### tipText

```js
tipText( node, text, cut = false )
```

Gives a thing a tip, or takes it away with empty text.

- `{HTMLElement} node`: The thing the tip belongs to.
- `{string} text`: What the tip says.
- `{boolean} cut`: Whether it shows only while the thing is cut short, as a title is that does not fit its room.

### watchTips

```js
watchTips( root )
```

Makes the tips work inside a screen.

- `{HTMLElement} root`: The screen: the tip is made in it, so it has the screen's tokens.

