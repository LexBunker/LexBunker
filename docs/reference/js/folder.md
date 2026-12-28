_Generated from the code by `node bin/docs.mjs`. To change this page, change the comment in the code and run it again._

# assets/folder.js

Reads a case's folder a few papers at a time.

The site has already listed every PDF in the folder as a paper
(lexbunker_list_folder() in includes/import.php); what is left is to open
each file, which is slow for a large case. So the site is asked to read
for a moment and answer, again and again until nothing is left. Between
the answers the site is free for a search or a PDF, and each answer says
how far the reading has got. What is read is kept as it is read, so a
closed tab loses nothing: the next reading takes up what is left.

## Exports

### readFolder

```js
readFolder( caseId, onBatch )
```

Reads what is left of a case's folder, after any folder already being read.

- `{number} caseId`: The case.
- `{Function} onBatch`: Told `{ case, total, left, listed, court, number, papers }` after each answer, and waited for: how many PDFs the folder holds, how many are still to read, whether the court's own list was just read, the case's court and number as they now stand, and the rows of the papers just read.
- Returns `{Promise}`: Settles when nothing is left to read; rejects with the sentence the site gave when it could not read the folder.

### stopReading

```js
stopReading( caseId )
```

Stops the reading of a case's folder once the request under way has been answered, so nothing more is written for it.

- `{number} caseId`: The case.
- Returns `{Promise}`: Settles when the case's folder is no longer being read.

