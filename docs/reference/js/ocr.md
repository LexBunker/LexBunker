_Generated from the code by `node bin/docs.mjs`. To change this page, change the comment in the code and run it again._

# assets/ocr.js

Reads the scanned pages of a case, so nobody has to ask for OCR.

When a case is opened the site is asked which of its pages no reader got
words from: scans, among them the ones the court stamped, whose only text
is the stamp. Each is drawn (ocr-page.js), read (ocr-words.js) and sent
back to be kept, one page at a time; the site puts what was read under the
stamp, or keeps the stamp alone when nothing more was found. A page is kept the moment it is read, so
closing the tab loses at most the page in hand; the next visit asks again
and gets only what is still unread. A page that has words is never asked
for, and the site would refuse it.

## Exports

### readScans

```js
readScans( caseId, onProgress, onPaper )
```

Starts reading a case's unread pages, after any reading already under way
has stopped.

- `{number} caseId`: The case.
- `{Function} onProgress`: Told `{ paper, at, of }` as each page starts, and `null` when there is nothing left.
- `{Function} onPaper`: Told the paper's row, as the record now has it, after each page is kept, whichever case is open by then.

### pagesToRead

```js
async pagesToRead( paperId )
```

Which pages of one paper need reading: those nothing has read and the
scans that carry only a header or a stamp as text.

- `{number} paperId`: The paper.
- Returns `{Promise<number[]>}`: The pages' numbers, first page first.

### readPaperPages

```js
readPaperPages( paperId, pages, stopped, onProgress, onPaper )
```

Reads the given pages of one paper on request, after any reading already
under way has stopped, and resolves when it has finished or been stopped.

- `{number} paperId`: The paper.
- `{number[]} pages`: The pages' numbers.
- `{Function} stopped`: Returns true once the reading should stop at the next page.
- `{Function} onProgress`: Told `{ paper, at, of }` as each page starts.
- `{Function} onPaper`: Told the paper's row after each page is kept.

