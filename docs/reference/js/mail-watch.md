_Generated from the code by `node bin/docs.mjs`. To change this page, change the comment in the code and run it again._

# assets/mail-watch.js

Asks for the automatic update of a case's kept mail again while the
screen stays open and in view. When it is time is the site's to say
(includes/mail-keep.php): each answer says how many seconds to wait, and
this only waits that long, so the page keeps no clock that could disagree.
While the page is hidden nothing is asked; showing it again asks at once,
and the site answers "not yet" when it is not time.

## Exports

### watchMail

```js
watchMail( ask )
```

Starts watching.

- `{Function} ask`: Asks for the update of the open case, and answers with the seconds the site says to wait, or nothing when it could not be asked.
- Returns `{Function}`: Asks now, as when the case changes; it starts the wait over from the answer.

