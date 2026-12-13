_Generated from the code by `node bin/docs.mjs`. To change this page, change the comment in the code and run it again._

# assets/window.js

A list that keeps in the page only the rows near what is in view, so a
case of five thousand papers costs the browser about what fifty do.

Every row has the same height, which is what lets a row's place be worked
out instead of measured. The scrolling box holds one element as tall as
all the rows together, which gives the scrollbar its true length, and
inside it the few rows in the page, moved down to where they belong. As
the box scrolls, the rows are made again a few at a time.

One row can be kept in the page wherever the view is: the chosen one,
which the list names to a screen reader and so must always be there. The
elements that only hold and place the rows are marked as presentation,
so a screen reader finds the rows directly inside the list.

## Exports

### windowed

```js
windowed( box )
```

Makes a scrolling element into a windowed list: it keeps in the page only
the rows in view and a few either side, however many rows there are.

- `{HTMLElement} box`: The element that scrolls.
- Returns `{Object}`: `show`, `redraw`, `keep`, `reveal` and `at`, below.

