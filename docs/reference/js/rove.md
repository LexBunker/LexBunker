_Generated from the code by `node bin/docs.mjs`. To change this page, change the comment in the code and run it again._

# assets/rove.js

Which of a set of items a key moves to, for the things on screen that are
walked with the arrow keys: the More menu's items and the folder
chooser's folders. The keys are the ones a menu or a list answers to
everywhere: the arrows, Home and End, and a letter for the next item that
begins with it.

## Exports

### moved

```js
moved( items, from, key, wrap )
```

The item a key moves to.

- `{HTMLElement[]} items`: The items, in order.
- `{Element} from`: The item the keyboard is at, or anything else when it is at none.
- `{string} key`: The key pressed, as a keyboard event names it.
- `{boolean} wrap`: Whether a step past the last item comes round to the first, as in a menu.
- Returns `{?HTMLElement}`: The item, or null when the key moves nowhere.

