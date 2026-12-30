# Accessibility

WCAG 2.2 at Level AAA is what every screen is built to. High contrast is the default look, not a mode.

Status words: Met; Not met (to do); Not applicable; Not verified (built for it, not tested). Contrast is computed by `node bin/contrast.mjs` and run by the scorecard. The scorecard runs both scripts below. Resize, reflow and text spacing are run by `node bin/reflow-check.mjs <url>` against a site from `node bin/try.mjs`. Roles, names, keyboard reach and dialogs are run by `node bin/a11y-check.mjs <url>` (axe-core at A to AAA on each state, then a walk by keyboard). Neither has been run with a screen reader, and the rest of this file is by construction or review.

## How we build

- WCAG 2.2 level AAA is designed in from the first draft, never added later.
- High contrast is the default look, never a mode.
- Every new control, dialog, list and message meets the criteria below.
- A change that worsens a criterion's status in this file is a bug.
- Only the Exceptions list at the end may waive a criterion.

### Before you ship a screen

1. Does every focusable thing show the one solid ring, with nothing removing the outline?
2. Is every separate control at least `--lexbunker-target` (44px) each way? `npm run screen -- targets` measures it in the states it visits.
3. Can the whole screen be used with the keyboard alone, with focus never lost?
4. Does `node bin/contrast.mjs` exit clean, with only tokens used for colour?
5. Is every result, count and failure also said through `speak()`?
6. Is the screen inside the skip link and the header, main and region landmarks?
7. Is every dialog labelled by its heading with `aria-labelledby`?
8. Is there one h1 and no skipped heading level?
9. Does it fit 1000px and reflow, with nothing moving under the pointer, and does `node bin/reflow-check.mjs` still pass?
10. Did you update this file where a criterion's status changed?

## Known gaps

- `bin/a11y-check.mjs` and `bin/reflow-check.mjs` are run by the scorecard (the checks `a11y-check` and `reflow-check`) and by hand (`npm run a11y -- <url>`). They run in Chrome, on the made-up cases, at 1000x560 (the Text control also at 320px).
- Help is one dialog for the whole screen, not help beside each field, and a first visit's screen reaches it from a quiet "Help…" under its one button. Where a row's mark, a citation or the Mail dialog shows OCR, ECF, Tr. or Cc, only Help explains it; the tip that explains OCR on "Put back what OCR read" shows for a pointer and the keyboard, not for touch (3.1.3, 3.1.4, 3.3.5).
- No screen reader has been run yet. Chrome's accessibility tree, which is what a screen reader is given, was read state by state on the made-up cases (the list, a paper opened by the keyboard, a search, a search with no match, the More menu and the Mail dialog): every control and row had a name and a role, and each search said its count. "Testing with a screen reader" below is the pass still to be made with VoiceOver.
- The PDF frame's own focus ring and keys are the browser's viewer's.
- Reflow is two em-based media queries (the panes stack below 52em, and the bar goes to rows below 40em) plus three px ones for the dialogs' lists (600px and 800px) and the agent's line (900px); the check runs at 320px and 1280px at 200% text, not at every width between.
- Three lines on screen are not said through the live regions: the line under an open paper (its row's name and the frame's title say the same), "Saving…" in the words pane ("Saved" or the failure is said), and how long ago an agent last read (only that it has started reading is said). A button whose words change with a count, such as "Add 3 messages", is said when the keyboard reaches it, not when it changes.
- Forced colours were tried in Chrome by emulation (the list, a chosen row and found words, with and without a reader's palette chosen), not with a system's own contrast theme.

## Testing with a screen reader

A pass with VoiceOver on a Mac, in Safari and then in Chrome, on a site from `node bin/try.mjs` (made-up cases only). Turn VoiceOver on with Command-F5; VO below means Control-Option. Each step says what should be heard; write down anything said differently, said twice, or not said.

1. **Load the page.** The page's title, then the case's name as a heading. VO-U, Headings, lists the case's name, then Papers, and once a paper is open its citation and title.
2. **Tab once.** "Skip to the papers, link". Press Return: the keyboard moves to the list.
3. **The list.** "Papers, grid". Press the down arrow: "Document 1, …, filed …, 1 page", and the paper opens beside the list without the keyboard leaving the list. Press the down arrow again: the next paper is said and opened.
4. **The rest of the bar, by Tab from the skip link.** "Case, pop-up button" with the case shown; "Search every page of this case, search text field"; "Mail, button"; "More, menu pop-up button". Nothing else, and no stop you cannot see.
5. **Search.** Press / from the list, type a word that is in the made-up case, and wait: how many pages were found is said once, after typing stops. Press the down arrow: the found page is said with its paper, page and passage, and opens.
6. **A search with no match.** Type nonsense: "No page uses those words." Clear the search: how many files the case holds is said.
7. **The More menu.** On More, press Return: the menu opens on its first item, which is said. The arrows move through the items; the version line at the foot is not one of them. Escape returns to More.
8. **A dialog.** Choose "Help…": the dialog is named by its heading, and the keyboard is in its text. VO-Right reads it in order. Escape returns to More. Do the same with "Connect an agent…" and with Mail: in Mail the keyboard starts in Address, which is said with its hint, and VO-Right does not leave the dialog.
9. **Check the words.** Open the made-up scanned paper, then "Check the words": the keyboard is in the words. Type a letter: "Saved" is said once typing stops. Escape returns to "Check the words".
10. **A failure.** In "Add a case…", open a folder that cannot be read: the reason is said at once, interrupting.
11. **A kind.** On an open New York paper, "What this paper is, pop-up button"; choose another kind and "Set": that it was kept is said.
12. **Rotor.** VO-U: Landmarks lists banner, main, Papers and Document; Form Controls lists every control above with its name.

Note the macOS, VoiceOver and browser versions with the results, and put what was found under Known gaps or into the criteria below.

## Criteria

| No. | Name | Level | Status | Why, or where |
|---|---|---|---|---|
| 1.1.1 | Non-text Content | A | Met | Icons are CSS masks; the mark has a label; the PDF is the court's (see Exceptions). Not tested with a screen reader. |
| 1.2.1 | Audio-only and Video-only (Prerecorded) | A | Not applicable | No audio or video. |
| 1.2.2 | Captions (Prerecorded) | A | Not applicable | No media. |
| 1.2.3 | Audio Description or Media Alternative (Prerecorded) | A | Not applicable | No media. |
| 1.2.4 | Captions (Live) | AA | Not applicable | No media. |
| 1.2.5 | Audio Description (Prerecorded) | AA | Not applicable | No media. |
| 1.2.6 | Sign Language (Prerecorded) | AAA | Not applicable | No media. |
| 1.2.7 | Extended Audio Description (Prerecorded) | AAA | Not applicable | No media. |
| 1.2.8 | Media Alternative (Prerecorded) | AAA | Not applicable | No media. |
| 1.2.9 | Audio-only (Live) | AAA | Not applicable | No media. |
| 1.3.1 | Info and Relationships | A | Met | The papers are a grid of rows and cells with a row count and index (the list is windowed), the folders, the choices of the question of which case and the papers not here yet lists of items; axe finds nothing on the list, the dialogs, the question of which case, the list of what is not here yet or the words pane. |
| 1.3.2 | Meaningful Sequence | A | Met | bin/a11y-check.mjs reads the text blocks of 28 states in source order and finds none above and to the left of the one before it, so the source follows the layout. Menus and panels that open over the page follow their button in the source. |
| 1.3.3 | Sensory Characteristics | A | Met | bin/a11y-check.mjs looks in every word, name and tip on screen in 28 states for words that point by place, shape or colour (above, below, left, right, round, red and the like) and finds none. Messages that show only on an error are not in those states. |
| 1.3.4 | Orientation | AA | Met | No orientation lock. |
| 1.3.5 | Identify Input Purpose | AA | Not applicable | No field collects the reader's own data: the Mail dialog's address is the one searched for, whoever's it is, and sign-in is WordPress's own. |
| 1.3.6 | Identify Purpose | AAA | Met | No markup beyond ARIA and HTML landmarks is needed, and no purpose vocabulary of another kind is used. Regions carry landmark roles or named sections: banner (the bar), main (the panes, or the first visit's screen, the one main shown at a time), search (the field), navigation named "You are in…" (the folder path), the sections "Papers" and "Document", the dialogs named by their headings, and the groups "Messages found" and "Help and display". Every control that shows only a symbol has a name saying what it does, which is also what 4.1.2 asks: ⋯ is "More" and says it opens a menu, the size and line-length steppers are "Larger text", "Shorter lines" and their pairs, ‹ and › are "Previous page" and "Next page", and the logo mark is an image named "LexBunker". bin/a11y-check.mjs runs axe on the list, an open paper, the words, the Text control, the More menu, each dialog and the first visit, and checks the first visit has one main and three buttons of 44px or more. No field collects the reader's own data, so there is no `autocomplete` token to give (1.3.5): the Mail address is the one searched for, who may be anyone, and says `autocomplete="off"`. |
| 1.4.1 | Use of Color | A | Met | The chosen row has a bar down its start edge as well as its colour, tried by bin/a11y-check.mjs (computed style of the chosen row against another); focus is the one solid ring; links inside text are underlined (axe link-in-text-block). Status and error lines are words, not colour, by construction; the script does not check each. |
| 1.4.2 | Audio Control | A | Not applicable | No audio. |
| 1.4.3 | Contrast (Minimum) | AA | Met | Superseded by 1.4.6; bin/contrast.mjs. |
| 1.4.4 | Resize Text | AA | Met | Text sizes are rem tokens and row heights follow the text; bin/reflow-check.mjs sets the page's text to 200% at four viewports and finds nothing cut off. It sets the size by stylesheet, not by the browser's own text-size setting. |
| 1.4.5 | Images of Text | AA | Met | Text is text; the only image is the logo mark. |
| 1.4.6 | Contrast (Enhanced) | AAA | Met | Every text token pair is 7:1 or more in both themes and in each of a reader's three palettes (bin/contrast.mjs). Text over the court's PDF is not ours. |
| 1.4.7 | Low or No Background Audio | AAA | Not applicable | No audio. |
| 1.4.8 | Visual Presentation | AAA | Met | "Text and colours…" in the More menu, and the words pane's Text button, set three things for the whole screen, kept in the browser. Colours: Default, Dark on cream, Light on dark or Yellow on black, each a whole palette in which every text pair, the chosen and hover rows and the found-word highlight among them, is 7:1 or more and every edge 3:1 or more by bin/contrast.mjs. Text size, to 250%: the words, a message and Help. Line length, 72 characters of running text down to 36 (a character is counted as 0.47em, the measured width of an average letter of prose in the system font, so a line of capitals holds fewer): the words, the found passages, a message and Help. The list's rows are one-line labels of a fixed height, which the browser's own text size enlarges and reflows. Running text is never justified and is leaded 1.5 or more; Help's paragraphs are three quarters of a line apart, and a message's and the OCR words' lines are kept as they were written. bin/a11y-check.mjs runs axe on the words in each colour and on the list, pages found, Help and a message in each palette, measures Help's paragraph gaps and checks 320px at the largest size; bin/reflow-check.mjs checks the text at 200%. Under forced colours the system's colours are used instead (tried in Chrome by emulation). The court's PDF is shown by the browser's own viewer, which keeps its colours and has its own zoom (see Exceptions). |
| 1.4.9 | Images of Text (No Exception) | AAA | Met | No images of text. |
| 1.4.10 | Reflow | AA | Met | At 320px wide (1280px at 400%) the page scrolls down only: the bar wraps, then the list, then the paper; checked with Help, the Mail dialog, the question of which case, the list of what is not here yet and a paper open (bin/reflow-check.mjs). tests/screen/presence.spec.mjs checks the page shown while the Presence API is not ready at 320px. The PDF viewer is the court's and scrolls both ways. |
| 1.4.11 | Non-text Contrast | AA | Met | Control edges, the edges of panes and dialogs, the accent and the ring are 3:1 or more (bin/contrast.mjs). The hairline between two rows of a list (`--lexbunker-rule`) is lighter and not held to it: it bounds no control, and each row is told from the next by its own words. |
| 1.4.12 | Text Spacing | AA | Met | bin/reflow-check.mjs applies the criterion's line, paragraph, letter and word spacing and finds nothing cut off or overlapping; heights are minimums. A date runs into the gap beside it, not into the next column. |
| 1.4.13 | Content on Hover or Focus | AA | Met | Tips are one popup (assets/tip.js): Escape puts it away, the pointer can move onto it and it stays, and it stays until the pointer or focus leaves or it is put away. Tried in Chrome with a real pointer and keys, on the list and in the Mail dialog (bin/a11y-check.mjs): it waits 300 ms after the pointer leaves, and a click on it goes through to the row beneath. |
| 2.1.1 | Keyboard | A | Met | bin/a11y-check.mjs: Tab reaches every control with the list alone, with a paper open and with the words pane open; the dialogs open from the keyboard; the arrows walk the papers; the Text control and words pane work by keys; the question of which case opens with the keyboard on its first choice and the arrows, Home and End walk the choices (tests/screen/downloads.spec.mjs); the link in the list's foot opens the list of what is not here yet. Chrome only. The PDF frame's insides are the browser's. |
| 2.1.2 | No Keyboard Trap | A | Met | bin/a11y-check.mjs: Tab comes round to the start in those three states, and each dialog, the question of which case, the list of what is not here yet and the words pane close with Escape with focus kept on the page. Chrome only. |
| 2.1.3 | Keyboard (No Exception) | AAA | Met | As 2.1.1, and bin/a11y-check.mjs asks the browser for every element that listens for a pointer press and finds each is a control the keys can focus or lies in a list or menu the arrows walk. The PDF frame's insides are the browser's. |
| 2.1.4 | Character Key Shortcuts | A | Met | / jumps to search outside a field, and More, "Turn off the / key for search" turns it off; the choice is kept in the browser. |
| 2.2.1 | Timing Adjustable | A | Met | The only timed text, the Mail added line, is also spoken and repeats nothing essential. |
| 2.2.2 | Pause, Stop, Hide | A | Met | What moves, or changes on its own: (1) The slots' sweep when an agent starts reading starts by itself beside other content, so it makes two passes of 1.8 s, under five seconds, then holds lit and still while the agent reads on, and for up to about 25 s after its last answer: the 20 s that answer's row in the Presence API lasts, one ask of the screen and the end of a pass; under reduced motion it never moves. tests/screen/reads.spec.mjs measures its passes and waits for it to hold still. (2) The line beside the mark, asked again every 3 to 15 seconds, (3) the count in the line under the list while a folder or scanned pages are read, and (4) the list's rows, which fill in, lose "not read" and can move as those readings go, update on their own: More, "Turn off live updates" stops the asking, holds the line as "What your agent has read", the way to the list, and keeps the mark dark, so no sweep starts; it leaves the count out, so the line under the list changes only as a reading begins and ends; and it holds the rows as they are until the reading ends, when the list takes what was read at once. The choice is kept in the browser; reads.spec.mjs turns it off and finds nothing asked. Reading one paper's pages from under the reader shows its count beside "Stop". (5) The new-mail count on the Mail button and the "Mail: N added" line come from the automatic update of mail, which "Keep these addresses up to date automatically" under Kept addresses turns off; "Mark new mail as read" clears the count, and the line goes after five seconds (2.2.1). Tips come only at a pointer or the keyboard, and the spoken lines are for a screen reader alone. No check holds the count or the rows still with live updates off; that is by construction. |
| 2.2.3 | No Timing | AAA | Met | Nothing is timed against the reader. |
| 2.2.4 | Interruptions | AAA | Met | Updates are polite; only failures interrupt. |
| 2.2.5 | Re-authenticating | AAA | Not applicable | No sessions of its own. |
| 2.2.6 | Timeouts | AAA | Not applicable | No timeouts that lose data. |
| 2.3.1 | Three Flashes or Below Threshold | A | Met | Nothing flashes. |
| 2.3.2 | Three Flashes | AAA | Met | Nothing flashes. |
| 2.3.3 | Animation from Interactions | AAA | Met | Motion is off under prefers-reduced-motion. |
| 2.4.1 | Bypass Blocks | A | Met | A 'Skip to the papers' link comes first; landmarks header, main, search. |
| 2.4.2 | Page Titled | A | Met | The page has a title. |
| 2.4.3 | Focus Order | A | Met | bin/a11y-check.mjs: in 28 states no Tab stop has a tabindex above 0 and the stops in source order never go back up and to the left (a stop scrolled out of a box that scrolls is placed at that box's edge when the stop it is compared with is outside the box), and after the folder chooser, the Connect dialog and the Mail dialog close, focus is on the button that opened them, and after the list of what is not here yet closes, on the link in the list's foot that opened it. The words pane's close is not checked for where focus returns. |
| 2.4.4 | Link Purpose (In Context) | A | Met | bin/a11y-check.mjs: every link seen in 28 states has a name (axe link-name), none is a bare "here" or "more", and links of one name go to one place. |
| 2.4.5 | Multiple Ways | AA | Not applicable | One screen, not a set of pages. |
| 2.4.6 | Headings and Labels | AA | Met | One h1 (the case), h2 on every pane and dialog, labelled controls. |
| 2.4.7 | Focus Visible | AA | Met | One solid ring on every focus (explorer.css). |
| 2.4.8 | Location | AAA | Met | The case, folder path and open paper are always shown. |
| 2.4.9 | Link Purpose (Link Only) | AAA | Met | As 2.4.4, which tests the link's name by itself. |
| 2.4.10 | Section Headings | AAA | Met | Under the case's h1, each pane opens with an h2. The list's is on screen, a quiet line over the list with the kinds beside it: "Papers", or "Pages found" while searching. The words pane's reads "Words on page 2 of 5", and a message open in the reader has its subject. The open paper's h2, its citation and title, is kept off screen: the line under the paper says the same words where the eye looks for them, and a line over the PDF would take room from the page to say them again. bin/a11y-check.mjs checks the headings list with the list, a paper open, pages found and the words pane: one h1, no level skipped, a heading for each. Not tried with a screen reader. |
| 2.4.11 | Focus Not Obscured (Minimum) | AA | Met | The page does not scroll as a whole and has no sticky bars; the list keeps the focused row in view. |
| 2.4.12 | Focus Not Obscured (Enhanced) | AAA | Met | As 2.4.11. |
| 2.4.13 | Focus Appearance | AAA | Met | 3px solid ring, offset or inset, 3:1 or more, on every focusable element including the document box. |
| 2.5.1 | Pointer Gestures | A | Met | No multipoint or path gestures. |
| 2.5.2 | Pointer Cancellation | A | Met | bin/a11y-check.mjs with a real pointer: on a row, the More button, the Mail button and a menu item, a press changes nothing, a press moved off and released elsewhere changes nothing, and a press and release on it acts. |
| 2.5.3 | Label in Name | A | Met | bin/a11y-check.mjs runs axe's label-content-name-mismatch in each of 28 states and finds every control's name holds its visible words. |
| 2.5.4 | Motion Actuation | A | Not applicable | No motion input. |
| 2.5.5 | Target Size (Enhanced) | AAA | Met | Controls, list rows, a menu's items, the folders, the choices of the question of which case, the link that counts the papers not here yet, the parts of a path, a button that reads as words, a message's "Remove from this case" and the names of its PDFs, and the line that says what an agent last read are 44px or more each way (--lexbunker-target). A tick box is pressed by its label, which is that large. `tests/screen/targets.spec.mjs` (`npm run screen -- targets`) measures every control a pointer presses in each state of the screen it visits, at 1288 and 390 wide, and fails on one under 44 by 44; a link among a sentence's words is not measured, a tick box is measured as its label, and the browser's own PDF viewer is not ours to size. It does not visit the Connect dialog once a password is made, or a folder being read. tests/screen/presence.spec.mjs measures the one link on the page shown while the Presence API is not ready. |
| 2.5.6 | Concurrent Input Mechanisms | AAA | Met | Pointer and keys both work. |
| 2.5.7 | Dragging Movements | AA | Met | bin/a11y-check.mjs finds no script in assets/ that listens for a drag or a move of the pointer, and no slider or draggable thing on the page. The PDF viewer's own panning is the browser's. |
| 2.5.8 | Target Size (Minimum) | AA | Met | As 2.5.5. |
| 3.1.1 | Language of Page | A | Met | bin/a11y-check.mjs: the page's lang is set to a valid tag and axe's html-has-lang and html-lang-valid find nothing. The host page sets it; a site that leaves it out fails the check. |
| 3.1.2 | Language of Parts | AA | Not applicable | Court text has no language marked; English only. |
| 3.1.3 | Unusual Words | AAA | Met | "Help…" in the More menu lists each unusual word the screen's own copy uses with what it means here (`assets/terms.js`); the Help test in tests/screen/keys.spec.mjs reaches one by keys. The court's text is not explained (see Exceptions). |
| 3.1.4 | Abbreviations | AAA | Met | The same list in Help spells out each abbreviation the screen's own copy uses: Cc, ECF, MCP, NYSCEF, OCR, PACER, PDF, Tr. In place, NYSCEF and PACER are said in words on a first visit and in the line about the court's list, MCP is spelled out in the Connect dialog, and OCR in a tip on "Put back what OCR read". Elsewhere only Help gives it. |
| 3.1.5 | Reading Level | AAA | Not met (to do) | Our copy is plain; legal text from the court is an exception. |
| 3.1.6 | Pronunciation | AAA | Not applicable | No ambiguous pronunciation of ours. |
| 3.2.1 | On Focus | A | Met | Focus changes nothing. |
| 3.2.2 | On Input | A | Met | bin/a11y-check.mjs: choosing another case in the picker keeps focus on the picker, opens no dialog, does not leave the page and says in the status line that the case changed. Ticking fields in the dialogs is not run. |
| 3.2.3 | Consistent Navigation | AA | Met | One screen. |
| 3.2.4 | Consistent Identification | AA | Met | One screen. |
| 3.2.5 | Change on Request | AAA | Met | bin/a11y-check.mjs: the screen left alone for four seconds opens no dialog or window and does not move the address or the focus. A paper an agent is reading is not in that state. |
| 3.2.6 | Consistent Help | A | Met | Help is in the More menu wherever the screen has its bar, and a first visit, which has no bar, has "Help…" under its one button, opening the same dialog. |
| 3.3.1 | Error Identification | A | Met | Errors are written in the dialog and spoken at once. |
| 3.3.2 | Labels or Instructions | A | Met | Fields are labelled. |
| 3.3.3 | Error Suggestion | AA | Met | Every error sentence the screen and its routes can show was read, and each that has a fix names it: reload the page when a case, paper or page has gone; put a moved PDF or folder back or add it again; choose another folder; check that WordPress may write where it was asked to; take an address off Addresses to leave out. assets/rest.js says the site not answering, an error page from PHP, a sign-in that has run out and WordPress's own refusals in such words, in place of the browser's ("Failed to fetch") or WordPress's. A sentence with nothing to do says why instead, such as a page with the court's own text, which is not corrected. Errors only an MCP tool returns go to the agent, and are written for it. By review; a script can find an error shown, not judge its words. |
| 3.3.4 | Error Prevention (Legal, Financial, Data) | AA | Met | Each action on the screen that deletes a person's work or the site's record, and cannot be reversed there, asks first, in the page's own words and never the browser's, with the keyboard on "Keep it" and Escape keeping it: clearing the list of what an agent read, removing a case from the site (the question counts its papers and the pages corrected, and names the folder and Apple Mail, which stay), removing a message from a case (the question counts the PDFs that go with it and names any page of them a person corrected) and putting back what OCR read over a correction. The tests in tests/screen/reads.spec.mjs, words.spec.mjs and add.spec.mjs and the first test of mail.spec.mjs ask each question, and the last three answer it once with Escape and once by going ahead. Reversible without a question: a correction (it can be put back) and an address no longer kept up to date (it can be typed again). No check reaches the sentence about a corrected page of an attached PDF. |
| 3.3.5 | Help | AAA | Met | "Help…" in the More menu opens a dialog that says what the screen is, how to do each main thing and what its words mean. It is one help for the screen, not help for each field, and is reached from the first visit's screen too. |
| 3.3.6 | Error Prevention (All) | AAA | Met | What deletes and cannot be reversed asks first (3.3.4), and mail added by mistake can be removed. "Connect an agent…" says that making the settings again ends the ones made before, and when some were made here before it asks first, with the keyboard on "Keep them" (tests/screen/connect.spec.mjs). A folder added as a case by mistake comes out again from More, "Remove this case…", after a question; only the site's record goes, never the PDFs, and the route refuses an application password (add.spec.mjs). A remove that asks was chosen over an undo after adding, which would be a time limit of its own and would race the reading that starts at once. A PDF that changed and is read again, where OCR now reads a corrected page differently, keeps the new reading and sets the correction aside: the list row says "correction set aside", and the words pane opens on that page and puts it back (the scorecard's import-set-aside reads one; words.spec.mjs puts one back). A correction is not kept for a page the new file gives the court's own text, or for a page past its last. |
| 3.3.7 | Redundant Entry | A | Met | Nothing is asked twice. |
| 3.3.8 | Accessible Authentication (Minimum) | AA | Not applicable | No sign-in of its own. |
| 3.3.9 | Accessible Authentication (Enhanced) | AAA | Not applicable | No sign-in of its own. |
| 4.1.1 | Parsing | A | Met | Obsolete in 2.2; always met. |
| 4.1.2 | Name, Role, Value | A | Met | axe finds no missing names or roles on the list, a paper, the menu, each dialog and the words pane; the chosen row is aria-selected, the menu button aria-expanded. The control that keeps the list to one kind of paper and the one that says what the open paper is, which keeps a choice only when the "Set" button beside it is pressed, are the browser's own select, named "Papers shown" and "What this paper is", and axe is run with both in the page. The button beside them that adds the open paper to the Trial set or takes it out is a native button whose words say what it will do ("Add to Trial set", "Take out of Trial set"), and axe is run with the list kept to the Trial set as well. |
| 4.1.3 | Status Messages | AA | Met | One polite role=status and one role=alert in the page and each dialog (speak.js). Results, counts and completions are said politely once they have settled, and failures as alerts. A list kept to one kind of paper says the kind and how many of the case's files it shows, and a kind a person sets is said with the paper it was set on (tests/screen/kinds.spec.mjs); a paper added to the Trial set or taken out is said the same way, and the keyboard stays on the button (tests/screen/trial.spec.mjs). The question of which case says what it asks, and of which folder, when it comes up; a case added from part of a folder says how far it was read; and the foot says how many papers NYSCEF's Document List names that the folder lacks each time a reading changes that (tests/screen/downloads.spec.mjs). A reading's progress (the folder, scanned pages, one paper read again) is said at its start and then at most every 10 seconds; the Mail dialog says its progress once for each batch of messages and each address. The tests in tests/screen/keys.spec.mjs and reread.spec.mjs assert what was said. |

## Exceptions

- PDFs from the court and other filers are shown as they were filed. Their tagging, contrast and language are not ours to change (1.1.1, 1.4.6, 1.4.8, 3.1.2). The page's own words box and OCR text are ours.
- The PDF is shown by the browser's own viewer, so its colours, text size and line length are not set by "Text and colours…"; the viewer has its own zoom (1.4.8).
- 3.1.3 to 3.1.5: legal text is the record and is not rewritten. Our own copy stays plain.
- Media criteria (1.2.x, 1.4.2, 1.4.7): there is no audio or video.
