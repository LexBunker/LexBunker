_Generated from the code by `node bin/docs.mjs`. To change this page, change the comment in the code and run it again._

# assets/rest.js

Talking to the site: the REST routes in includes/explorer.php,
includes/ocr.php and includes/words.php, and WordPress's own, asked as
the person signed in.

## Exports

### api

```js
api
```

What the page was given to start with: where the routes are, and the nonce that signs a request.

### withQuery

```js
withQuery( path, query )
```

The address of one of this plugin's routes, with a query. rest_url() may already carry a query string (a site without pretty links), so the query joins with whichever mark is free.

### ask

```js
async ask( url, options = {} )
```

What an address on this site answers, asked as the person signed in, or an error that carries a sentence saying what went wrong and what to do.

### call

```js
call( path, options = {}, query = '' )
```

The answer of one of this plugin's routes.

### paperUrl

```js
paperUrl( id )
```

Where a paper's PDF is served from, signed so a frame or a worker can ask for it.

