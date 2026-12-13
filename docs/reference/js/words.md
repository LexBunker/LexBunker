_Generated from the code by `node bin/docs.mjs`. To change this page, change the comment in the code and run it again._

# assets/words.js

The words pane: one page's words in a plain box, to correct what OCR
misread. The explorer puts it where the list is, so the page stays beside
it. Nothing is saved by hand: the words are kept when typing pauses, and
at once when the reader leaves the box, turns the page or is done. Only
a paper's scanned pages are shown (includes/words.php).
"Saved" and a save that failed are said aloud too (speak.js).

## Exports

### words

```js
words
```

The pane itself, for the explorer to place.

### wordsOpen

```js
wordsOpen()
```

Whether the words pane is open on a paper.

### openWords

```js
openWords( paper, pages, startPage, on )
```

Opens the pane on a paper.

- `{Object} paper`: The paper's row in the list: `id`, `cite`, `title`, `pages`.
- `{Array} pages`: Its pages that can be corrected: `page`, `source`, `body`.
- `{number} startPage`: The page to begin on, when it is one of them; the first otherwise.
- `{Object} on`: What the explorer is told.
- `{Function} on.onPage`: The page number now in the box.
- `{Function} on.onChange`: The paper's row as the record now has it, after a save or a put-back.
- `{Function} on.onClose`: The pane has closed; told whether the keyboard was in it, and so has nowhere to be now.

### closeWords

```js
closeWords()
```

Closes the pane now. What is in the box is sent to be kept on the way out.

### finishWords

```js
async finishWords()
```

Closes the pane as the reader asks to: once the words are kept. A save that failed leaves it open, saying so.

