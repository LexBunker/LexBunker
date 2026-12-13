_Generated from the code by `node bin/docs.mjs`. To change this page, change the comment in the code and run it again._

# assets/ocr-words.js

The words in a picture of a page, read by tesseract.js in a worker of its
own, so the screen stays free while it reads. English only. The worker,
the engine and the language data all come from the plugin's own folder.

## Exports

### pageWords

```js
async pageWords( vendor, image )
```

Reads the words on a page's picture, starting the engine the first time.

- `{string} vendor`: Where the plugin serves tesseract.js from.
- `{HTMLCanvasElement} image`: The page, drawn.
- Returns `{Promise<string>}`: The page's words, a line of the page to a line.

### closeEngine

```js
async closeEngine()
```

Stops the worker and frees the engine.

