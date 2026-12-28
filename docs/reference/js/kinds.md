_Generated from the code by `node bin/docs.mjs`. To change this page, change the comment in the code and run it again._

# assets/kinds.js

What a paper is: its kind, from the short fixed list the site reads the
court's document types into (includes/kind.php). Two controls: one over
the list that keeps it to the papers of one kind, or of the Trial set
(assets/trial.js), and one under the open
paper that says what it is and where that came from, and lets a person
say otherwise or go back to what the court gives.

Both are the browser's own select, so the keyboard, a screen reader and a
phone each work them as they work every other.

## Exports

### KINDS

```js
KINDS
```

Each kind's name as a person reads it, in the site's order.

### shownBy

```js
shownBy( chosen ) => ( paper )
```

Whether a paper is among those the list's choice keeps: of a kind, or in the Trial set.

### chosenName

```js
chosenName( chosen )
```

What the list's choice is called: a kind's name, or the Trial set's.

### kindSaid

```js
kindSaid( paper )
```

A paper's kind and where it came from, in words: "Order, from the court’s list".

### kindGiven

```js
kindGiven( paper )
```

The kind a person gave a paper, as a word for its row, or nothing: the title already says what the court called it.

### kindFilter

```js
kindFilter( chosen )
```

The control over the list: every paper, the papers of the Trial set, or
the papers of one kind. It offers the Trial set and the kinds only where
the case has papers of them, each with how many, and is out of the page
for a case that has none.

- `{Function} chosen`: Called when a person chooses.
- Returns `{Object}`: `node`; `fill( papers, kind )`, which offers what those papers have with `kind` chosen; and `value()`, the kind chosen, or '' for every paper.

### kindSetter

```js
kindSetter( set )
```

The control under the open paper: what it is and where that came from,
with every kind it could be said to be and none of them. Choosing is not
saying: a choice is kept only when "Set" is pressed, which is offered
once the choice differs from what the paper is. Escape, or the keyboard
or pointer gone elsewhere, puts the choice back and keeps nothing, so
an arrow key that steps through the choices writes nothing. For a paper
a person has set, a second button goes back to what the court gives.
While a choice is being kept the three controls are idle.

- `{Function} set`: Called with the paper's id and what to keep: a kind, `none` or `court`. It answers when the paper has been shown as it then is.
- Returns `{Object}`: `node`, and `show( paper )`, which fills it for a paper, or with none puts it out of the page.

