_Generated from the code by `node bin/docs.mjs`. To change this page, change the comment in the code and run it again._

# assets/explorer.js

The file explorer screen. One case at a time: its papers in the court's
order on the left, the chosen PDF on the right, one search box over every
page. Mail a person added to the case (mail.js) is listed after the
papers and read as words in the PDF's place. No framework and no build step: this is an ES module the page loads
as it is, and each module beside it has one job.

For a screen reader the page is a main landmark headed by the open case's
name, with the search box, the papers and the document as named parts of
it. Every row says what each of its parts is, the frame is titled with
the paper in it, and what the status lines show is also said aloud
(speak.js). The keyboard is never left on nothing: whatever closes puts
it back on what opened it.

Exports nothing.
