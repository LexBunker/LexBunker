_Generated from the code by `node bin/docs.mjs`. To change this page, change the comment in the code and run it again._

# assets/missing.js

"Not here yet": the papers NYSCEF's Document List names that the case's
folder does not hold. A quiet link in the list's foot says how many (and
is not there when there are none); it opens a dialog that lists each
with its document number, its type, the day NYSCEF received it, and its
motion and status where the list gives them, and says what to do: sign in
to NYSCEF, download each paper as a PDF into the case's folder, and read
the folder again.

LexBunker never contacts NYSCEF, so what is missing is only what the list
the person saved from NYSCEF says is: a case with no Document List in its
folder has no link. The answer comes from GET /missing; the explorer asks
for it when a case is shown and when a reading of its folder ends. The
foot belongs to the case it was filled for: it is emptied when another
case is opened (open()), and an answer that could not be had changes
nothing, so it never says that every paper is here when that is not known.

## Exports

### notYet

```js
notYet
```

The foot's link and the dialog it opens.

