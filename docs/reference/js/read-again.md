_Generated from the code by `node bin/docs.mjs`. To change this page, change the comment in the code and run it again._

# assets/read-again.js

The button under the reader that reads the open paper's pages again: the
ones nothing has read and the scans that carry only a header as text. The
list already says how many pages of a paper nothing has read, so choosing
a paper costs the site nothing but its PDF; the press asks which pages
want reading, which also finds the header-only scans. Its states, each in
words and not in colour alone: "Read 3 pages" when the list knows of
pages to read; a quiet "Read again" when it knows of none; reading
("Stop", with "Reading page 2 of 3" beside it); and, after a press that
found nothing, "All pages have words" (aria-disabled, not disabled, so it
can still be found).

## Exports

### readAgain

```js
readAgain( onPaper )
```

Makes the button and the line it sits in.

- `{Function} onPaper`: Told the paper's row after each page is kept.
- Returns `{{node: HTMLElement, show: Function, stop: Function}}`: The button's place in the line; `show( paperId, unreadPages )` for the open paper, or 0 for none; `stop()` ends a reading.

