_Generated from the code by `node bin/docs.mjs`. To change this page, change the comment in the code and run it again._

# assets/terms.js

The words and abbreviations the screen's own copy uses that a person who
is not a lawyer or an engineer may not know, each with what it means on
this screen in a sentence or two. Help lists them all (help.js), and a
control that carries one of them takes its meaning from here as its tip,
so a word is explained in the same words wherever it is met.

A word is here only if the screen shows it. The court's own text, a
paper's title among it, is the record and is not explained.

## Exports

### TERMS

```js
TERMS
```

Each word as the screen writes it, then what it means here. In the order of the alphabet.

### means

```js
means( word ) => TERMS.find( ( [ term ] )
```

What a word means, for the tip of a control that carries it.

