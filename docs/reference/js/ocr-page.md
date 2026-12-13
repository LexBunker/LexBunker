_Generated from the code by `node bin/docs.mjs`. To change this page, change the comment in the code and run it again._

# assets/ocr-page.js

A picture of one page of a PDF, drawn by pdf.js at the size OCR reads best.
pdf.js takes the file apart in its own worker; only the drawing is done
here. The last PDF stays open, so a paper's pages are drawn from one copy.

## Exports

### pageImage

```js
async pageImage( vendor, url, number )
```

Draws one page of a PDF as a picture OCR can read, opening the PDF first
when it is not the one already open.

- `{string} vendor`: Where the plugin serves pdf.js from.
- `{string} url`: The PDF.
- `{number} number`: The page, counted from 1.
- Returns `{Promise<HTMLCanvasElement>}`: The page, drawn.

### closePdf

```js
async closePdf()
```

Lets go of the open PDF and the memory it holds.

