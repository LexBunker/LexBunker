_Generated from the code by `node bin/docs.mjs`. To change this page, change the comment in the code and run it again._

# assets/menu.js

A button that opens a menu, as the keyboard and a screen reader expect
one (the WAI-ARIA menu button): Enter, Space or the down arrow opens it
with the first item ready, the arrows, Home, End and a letter move among
the items, Escape closes it and goes back to the button, Tab closes it
and moves on, and a click anywhere else closes it. Choosing an item
closes it too, with the keyboard back on the button, so whatever the item
opens can return there.

## Exports

### menuButton

```js
menuButton( button, menu, opened = () => {} )
```

Makes a button and a menu into a menu button. The menu's items are the
elements in it with the role `menuitem`, buttons or links.

- `{HTMLElement} button`: The button.
- `{HTMLElement} menu`: The menu, which starts hidden.
- `{Function} opened`: Told each time the menu opens, for an item that reads what it says afresh.
- Returns `{Object}`: `close()`, which shuts the menu and, when the keyboard was in it, goes back to the button; and `isOpen()`.

