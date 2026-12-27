_Generated from the code by `node bin/docs.mjs`. To change this page, change the comment in the code and run it again._

# assets/login-item.js

"Start when this Mac starts", in the More menu, for an administrator of a
site run on their own Mac with PHP's built-in server
(includes/login-item.php). The item says whether the site starts at
login. Choosing it asks, in the page's own dialog, what will be written,
where, and what it runs, then writes it or takes it away. What it says is
read again each time the menu opens, so a change made with
`wp lexbunker login-item off` shows too.

## Exports

### loginItem

```js
loginItem()
```

The menu item, and what refreshes it; null where it is not offered.

- Returns `{{node: HTMLElement, refresh: Function}|null}`: The item, and what reads its state again.

