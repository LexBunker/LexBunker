_Generated from the code by `node bin/docs.mjs`. To change this page, change the comment in the code and run it again._

# assets/reads.js

Showing that an agent is reading: the mark in the bar lights its three
slots while an answer has just been given over MCP, a line beside it says
what was read, and pressing that line lists everything the agent has read.

The site writes a line for each answer a tool gives an agent over
MCP (includes/reads.php), and keeps a row in the Presence API for a few
seconds after it (includes/presence.php). This asks for the newest line,
and whether that row is there, every few seconds while the page can be
seen, and for the list when it is opened. The mark is lit while the row
is. Until an agent has read something the bar is as it always was: the
mark alone, and nothing more to press.

The slots' sweep is the one movement the screen has. It is the stylesheet's
(explorer.css); here the mark is only told when it is being read and
when it is not, and the sweep ends at the end of a pass, with every slot
dark, so it never stops half-lit. It makes two passes, under five seconds,
and an agent that reads on past them has its slots lit and still. The
screen says "your agent" and names no maker of one: whichever agent the
person connected is the one reading. Someone who asked their computer for
less movement sees the slots lit and still.

The line changes on its own, so the person can turn that off (setLive(),
from the explorer's menu): the site is then not asked, the mark stays
dark, and the line says only "What your agent has read", the way to the
list, which is filled fresh each time it is opened.

## Exports

### agentMark

```js
agentMark( mark )
```

The mark as the bar holds it, with its slots and its line.

- `{HTMLElement} mark`: The mark itself, as the explorer draws it.
- Returns `{HTMLElement}`: What goes in the bar in the mark's place.

### reads

```js
reads
```

The list, as a dialog for the explorer to place.

### showReads

```js
async showReads()
```

Opens the list over the explorer, filled, with the keyboard on Close. When it closes the browser puts the keyboard back on the line that opened it.

### setLive

```js
setLive( on )
```

Keeps the line and the mark up to date as the agent reads, or stops.

- `{boolean} on`: Whether they are kept up to date.

### watchReads

```js
watchReads( open, current, on = true )
```

Starts watching for what an agent reads.

- `{Function} open`: What opens a line that is one page of one paper, given the line.
- `{Function} current`: What says which case is open, by its id.
- `{boolean} on`: Whether the line and the mark are kept up to date (setLive()).

