_Generated from the code by `node bin/docs.mjs`. To change this page, change the comment in the code and run it again._

# assets/connect.js

"Connect an agent…": a dialog that makes the settings an agent's
app needs to read this site's cases, in one step. Pressing its button has WordPress
make an application password for the person signed in, and shows the
block to paste into that app's configuration, with a way to copy
it. WordPress keeps only a hash of the password, so the block is shown
this once and forgotten when the dialog closes.

What the block runs is the bridge between the agent, which speaks MCP to a
program on the same computer, and this site's MCP address, which is
asked over HTTP (includes/tools.php). The page is told the address, who
is signed in and whether WordPress will make a password by
includes/connect.php.

Making settings again ends the ones made before, since each password made
here removes the ones before it. The dialog says so beside the button, and
when settings were made here before, it asks first (WCAG 3.3.6).

The dialog is named by its heading, opens with the keyboard on the one
thing to press, and says aloud what it writes beside its buttons.

## Exports

### connect

```js
connect
```

The dialog itself, for the explorer to place.

### showConnect

```js
showConnect()
```

Opens the dialog over the explorer, with the keyboard on its one button, or on Close where there is nothing to make. When it closes the browser puts the keyboard back where it was.

