_Generated from the code by `node bin/docs.mjs`. To change this page, change the comment in the code and run it again._

# assets/speak.js

Saying aloud, to someone using a screen reader, what the screen shows
happening: how many pages a search found, how far a reading has got, that
something failed. It works as WordPress's own wp.a11y.speak does: two
places that are in the page and not on screen, one a screen reader reads
when it is next free and one it reads at once.

A dialog shuts the rest of the page off from a screen reader while it is
open, so each dialog holds a place of its own, and a message goes to the
open dialog's.

## Exports

### voice

```js
voice()
```

Makes a place messages are said from, for the explorer to put in the page
and in each dialog.

- Returns `{HTMLElement}`: The place: out of sight, and empty until something is said.

### speak

```js
speak( text, urgent = false )
```

Says a message: when the screen reader is next free, or at once.

- `{string} text`: What to say. Nothing is said for an empty one.
- `{boolean} urgent`: True for a failure, which interrupts what is being read.

### speakProgress

```js
speakProgress( text )
```

Says a line of progress, unless one of its kind was said a moment ago: a
reading that counts every page on screen is spoken only every so often.
The kind is the line's words before it starts counting, so "Reading the
folder…" and "Reading the folder, 3 of 11" are one kind, and the first
line of another kind of work is said at once.

- `{string} text`: What the progress line now reads.

