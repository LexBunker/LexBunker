_Generated from the code by `node bin/docs.mjs`. To change this page, change the comment in the code and run it again._

# assets/trial.js

The Trial set on the screen (includes/trial.php): the choice that keeps
the list to it, the words that say where the open paper stands in it, and
the one button beside the paper's kind that adds the paper or takes it
out. Whether a paper is in comes from the site, with each paper's row: its
`trial`, null for a paper that has no place in the set, and
`trial_source`, `kind` or `person`.

## Exports

### TRIAL_SET

```js
TRIAL_SET
```

The list's choice for the Trial set. Not a kind's name: none begins with a colon.

### TRIAL_SET_NAME

```js
TRIAL_SET_NAME
```

The Trial set's name, as the list's choice and its count say it.

### inTrial

```js
inTrial( paper )
```

Whether a paper is in the Trial set.

### trialSaid

```js
trialSaid( paper )
```

Where a paper stands in the Trial set, in words, or nothing for a paper that is not in it and was not taken out.

### trialGiven

```js
trialGiven( paper )
```

A short mark for the row of a paper a person added, or nothing: a paper in by its kind already says its kind.

### trialSetter

```js
trialSetter( set )
```

The button beside the open paper's kind: "Add to Trial set" for a paper
that is not in, "Take out of Trial set" for one that is. One press says
so; while the site answers the button is idle.

- `{Function} set`: Called with the paper's id and `in` or `out`. It answers when the paper has been shown as it then is.
- Returns `{Object}`: `node`, and `show( paper )`, which fills it for a paper, or with none, or one with no place in the set, puts it out of the page.

