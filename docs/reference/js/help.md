_Generated from the code by `node bin/docs.mjs`. To change this page, change the comment in the code and run it again._

# assets/help.js

"Help…": the one place the screen explains itself. A dialog that says
what the screen is, how to do the main things on it, and what each of its
unusual words and abbreviations means (terms.js). It is opened from the
More menu, or from the first screen before a case exists, so it is reached from every screen.

The dialog is named by its heading. Its text is longer than a window, so
it scrolls in a box of its own that takes the keyboard when the dialog
opens: the arrows, Page Down, Space, Home and End move through it, Tab
goes on to Close, and Escape closes it.

## Exports

### versionLine

```js
versionLine()
```

Which LexBunker this is (lexbunker_version_line() in includes/updates.php), in quiet words at the foot of the More menu and of Help, where someone asking for support looks: text to read, not a control.

### help

```js
help
```

The dialog itself, for the explorer to place.

### showHelp

```js
showHelp()
```

Opens the dialog over the explorer at the start of its text, with the keyboard on the text so the keys that scroll move through it. When it closes the browser puts the keyboard back where it was.

