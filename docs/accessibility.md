# Accessibility

WCAG 2.2 at Level AAA is what every screen is built to. High contrast is the default look, not a mode.

Status words: Met; Not met (to do); Not applicable; Not verified (built for it, not tested). Contrast is computed by `node bin/contrast.mjs` and run by the scorecard. Resize, reflow and text spacing are run by `node bin/reflow-check.mjs <url>` against a site from `node bin/try.mjs`. Roles, names, keyboard reach and dialogs are run by `node bin/a11y-check.mjs <url>` (axe-core at A to AAA on each state, then a walk by keyboard). Neither has been run with a screen reader, and the rest of this file is by construction or review.

## How we build

- WCAG 2.2 level AAA is designed in from the first draft, never added later.
- High contrast is the default look, never a mode.
- Every new control, dialog, list and message meets the criteria below.
- A change that worsens a criterion's status in this file is a bug.
- Only the Exceptions list at the end may waive a criterion.

### Before you ship a screen

1. Does every focusable thing show the one solid ring, with nothing removing the outline?
2. Is every separate control at least `--lexbunker-target` (44px) each way?
3. Can the whole screen be used with the keyboard alone, with focus never lost?
4. Does `node bin/contrast.mjs` exit clean, with only tokens used for colour?
5. Is every result, count and failure also said through `speak()`?
6. Is the screen inside the skip link and the header, main and region landmarks?
7. Is every dialog labelled by its heading with `aria-labelledby`?
8. Is there one h1 and no skipped heading level?
9. Does it fit 1000px and reflow, with nothing moving under the pointer, and does `node bin/reflow-check.mjs` still pass?
10. Did you update this file where a criterion's status changed?

## Known gaps

- `bin/a11y-check.mjs` is run by hand (`npm run a11y -- <url>`), not by the scorecard, in Chrome, on the made-up cases, at 1000x560 (the Text control also at 320px).
- Colours cannot be chosen in the words pane (1.4.8), and nothing explains legal terms or abbreviations, such as OCR, on first use; there is no help entry (3.1.3, 3.1.4, 3.3.5).
- Nothing was tried with a screen reader.
- The PDF frame's own focus ring and keys are the browser's viewer's.
- Reflow is two em-based media queries (the panes stack below 52em, and the bar goes to rows below 40em) plus three px ones for the dialogs' lists (600px and 800px) and the agent's line (900px); the check runs at 320px and 1280px at 200% text, not at every width between.
- Live announcements cover the Mail dialog, the Mail added line, reading progress, case switching and failures; not every status line.
- A reader's own colours are kept under forced colours (rules at the end of `explorer.css`), but this was not tried in a browser.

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
| 1.3.1 | Info and Relationships | A | Met | The papers are a grid of rows and cells with a row count and index (the list is windowed), the folders a list of items; axe finds nothing on the list, the dialogs or the words pane. |
| 1.3.2 | Meaningful Sequence | A | Not verified | DOM order follows reading order by construction; not tested. |
| 1.3.3 | Sensory Characteristics | A | Not verified | Copy names things by words, not shape or colour; not reviewed in full. |
| 1.3.4 | Orientation | AA | Met | No orientation lock. |
| 1.3.5 | Identify Input Purpose | AA | Not applicable | No fields that collect personal data about the reader. |
| 1.3.6 | Identify Purpose | AAA | Not met (to do) | Landmarks are in; regions and controls carry no further purpose markup. |
| 1.4.1 | Use of Color | A | Not verified | Status is worded; the chosen row and focus use colour plus a ring. Not audited. |
| 1.4.2 | Audio Control | A | Not applicable | No audio. |
| 1.4.3 | Contrast (Minimum) | AA | Met | Superseded by 1.4.6; bin/contrast.mjs. |
| 1.4.4 | Resize Text | AA | Met | Text sizes are rem tokens and row heights follow the text; bin/reflow-check.mjs sets the page's text to 200% at four viewports and finds nothing cut off. It sets the size by stylesheet, not by the browser's own text-size setting. |
| 1.4.5 | Images of Text | AA | Met | Text is text; the only image is the logo mark. |
| 1.4.6 | Contrast (Enhanced) | AAA | Met | Every text token pair is 7:1 or more in both themes (bin/contrast.mjs). Text over the court's PDF is not ours. |
| 1.4.7 | Low or No Background Audio | AAA | Not applicable | No audio. |
| 1.4.8 | Visual Presentation | AAA | Not met (to do) | Running text is 80 characters or fewer, leaded 1.5 or more, never justified, and sizes are rem. The words pane has a Text control for size (to 250%) and line length (72 characters or shorter), kept in the browser. Colours cannot be chosen inside the app, and the court's PDF is shown by the browser's viewer. |
| 1.4.9 | Images of Text (No Exception) | AAA | Met | No images of text. |
| 1.4.10 | Reflow | AA | Met | At 320px wide (1280px at 400%) the page scrolls down only: the bar wraps, then the list, then the paper; checked with the Mail dialog and a paper open (bin/reflow-check.mjs). The PDF viewer is the court's and scrolls both ways. |
| 1.4.11 | Non-text Contrast | AA | Met | Control edges, the edges of panes and dialogs, the accent and the ring are 3:1 or more (bin/contrast.mjs). The hairline between two rows of a list (`--lexbunker-rule`) is lighter and not held to it: it bounds no control, and each row is told from the next by its own words. |
| 1.4.12 | Text Spacing | AA | Met | bin/reflow-check.mjs applies the criterion's line, paragraph, letter and word spacing and finds nothing cut off or overlapping; heights are minimums. A date runs into the gap beside it, not into the next column. |
| 1.4.13 | Content on Hover or Focus | AA | Met | Tips are one popup (assets/tip.js): Escape puts it away, the pointer can move onto it and it stays, and it stays until the pointer or focus leaves or it is put away. Tried in Chrome with a real pointer and keys, on the list and in the Mail dialog (bin/a11y-check.mjs): it waits 300 ms after the pointer leaves, and a click on it goes through to the row beneath. |
| 2.1.1 | Keyboard | A | Met | bin/a11y-check.mjs: Tab reaches every control with the list alone, with a paper open and with the words pane open; the dialogs open from the keyboard; the arrows walk the papers; the Text control and words pane work by keys. Chrome only. The PDF frame's insides are the browser's. |
| 2.1.2 | No Keyboard Trap | A | Met | bin/a11y-check.mjs: Tab comes round to the start in those three states, and each dialog and the words pane close with Escape with focus kept on the page. Chrome only. |
| 2.1.3 | Keyboard (No Exception) | AAA | Not verified | As 2.1.1. |
| 2.1.4 | Character Key Shortcuts | A | Met | / jumps to search outside a field, and More, "Turn off the / key for search" turns it off; the choice is kept in the browser. |
| 2.2.1 | Timing Adjustable | A | Met | The only timed text, the Mail added line, is also spoken and repeats nothing essential. |
| 2.2.2 | Pause, Stop, Hide | A | Not verified | The reading sweep animation stops under reduced motion; no pause control. |
| 2.2.3 | No Timing | AAA | Met | Nothing is timed against the reader. |
| 2.2.4 | Interruptions | AAA | Met | Updates are polite; only failures interrupt. |
| 2.2.5 | Re-authenticating | AAA | Not applicable | No sessions of its own. |
| 2.2.6 | Timeouts | AAA | Not applicable | No timeouts that lose data. |
| 2.3.1 | Three Flashes or Below Threshold | A | Met | Nothing flashes. |
| 2.3.2 | Three Flashes | AAA | Met | Nothing flashes. |
| 2.3.3 | Animation from Interactions | AAA | Met | Motion is off under prefers-reduced-motion. |
| 2.4.1 | Bypass Blocks | A | Met | A 'Skip to the papers' link comes first; landmarks header, main, search. |
| 2.4.2 | Page Titled | A | Met | The page has a title. |
| 2.4.3 | Focus Order | A | Not verified | Source order; after dialogs focus returns to where it was. Not tested end to end. |
| 2.4.4 | Link Purpose (In Context) | A | Not verified | Few links; not audited. |
| 2.4.5 | Multiple Ways | AA | Not applicable | One screen, not a set of pages. |
| 2.4.6 | Headings and Labels | AA | Met | One h1 (the case), h2 on every dialog, labelled controls. |
| 2.4.7 | Focus Visible | AA | Met | One solid ring on every focus (explorer.css). |
| 2.4.8 | Location | AAA | Met | The case, folder path and open paper are always shown. |
| 2.4.9 | Link Purpose (Link Only) | AAA | Not verified | Not audited. |
| 2.4.10 | Section Headings | AAA | Not met (to do) | Panes are labelled regions; the list has no headings. |
| 2.4.11 | Focus Not Obscured (Minimum) | AA | Met | The page does not scroll as a whole and has no sticky bars; the list keeps the focused row in view. |
| 2.4.12 | Focus Not Obscured (Enhanced) | AAA | Met | As 2.4.11. |
| 2.4.13 | Focus Appearance | AAA | Met | 3px solid ring, offset or inset, 3:1 or more, on every focusable element including the document box. |
| 2.5.1 | Pointer Gestures | A | Met | No multipoint or path gestures. |
| 2.5.2 | Pointer Cancellation | A | Not verified | Native buttons; custom rows not tested. |
| 2.5.3 | Label in Name | A | Not verified | Not audited. |
| 2.5.4 | Motion Actuation | A | Not applicable | No motion input. |
| 2.5.5 | Target Size (Enhanced) | AAA | Met | Controls, list rows, a menu's items, the folders, the parts of a path and a button that reads as words are 44px tall (--lexbunker-target). A tick box is pressed by its label, which is that tall. Links among a message's words and the PDF viewer are not. |
| 2.5.6 | Concurrent Input Mechanisms | AAA | Met | Pointer and keys both work. |
| 2.5.7 | Dragging Movements | AA | Not verified | No dragging known; not audited. |
| 2.5.8 | Target Size (Minimum) | AA | Met | As 2.5.5. |
| 3.1.1 | Language of Page | A | Not verified | Set by the host page; not checked. |
| 3.1.2 | Language of Parts | AA | Not applicable | Court text has no language marked; English only. |
| 3.1.3 | Unusual Words | AAA | Not met (to do) | Legal terms are not explained. |
| 3.1.4 | Abbreviations | AAA | Not met (to do) | Not expanded. |
| 3.1.5 | Reading Level | AAA | Not met (to do) | Our copy is plain; legal text from the court is an exception. |
| 3.1.6 | Pronunciation | AAA | Not applicable | No ambiguous pronunciation of ours. |
| 3.2.1 | On Focus | A | Met | Focus changes nothing. |
| 3.2.2 | On Input | A | Not verified | Changing the case in the picker switches case and says so; it is the control's stated purpose. |
| 3.2.3 | Consistent Navigation | AA | Met | One screen. |
| 3.2.4 | Consistent Identification | AA | Met | One screen. |
| 3.2.5 | Change on Request | AAA | Not verified | Nothing opens on its own; not audited. |
| 3.2.6 | Consistent Help | A | Not applicable | No help mechanism on the page. |
| 3.3.1 | Error Identification | A | Met | Errors are written in the dialog and spoken at once. |
| 3.3.2 | Labels or Instructions | A | Met | Fields are labelled. |
| 3.3.3 | Error Suggestion | AA | Not verified | Most errors say what to do; not audited. |
| 3.3.4 | Error Prevention (Legal, Financial, Data) | AA | Not verified | Clearing the list asks first; removing a message does not. |
| 3.3.5 | Help | AAA | Not met (to do) | No context help. |
| 3.3.6 | Error Prevention (All) | AAA | Not met (to do) | Not every action can be undone or confirmed. |
| 3.3.7 | Redundant Entry | A | Met | Nothing is asked twice. |
| 3.3.8 | Accessible Authentication (Minimum) | AA | Not applicable | No sign-in of its own. |
| 3.3.9 | Accessible Authentication (Enhanced) | AAA | Not applicable | No sign-in of its own. |
| 4.1.1 | Parsing | A | Met | Obsolete in 2.2; always met. |
| 4.1.2 | Name, Role, Value | A | Met | axe finds no missing names or roles on the list, a paper, the menu, each dialog and the words pane; the chosen row is aria-selected, the menu button aria-expanded. |
| 4.1.3 | Status Messages | AA | Met | One polite role=status and one role=alert in the page and each dialog (speak.js). |

## Exceptions

- PDFs from the court and other filers are shown as they were filed. Their tagging, contrast and language are not ours to change (1.1.1, 1.4.6, 1.4.8, 3.1.2). The page's own words box and OCR text are ours.
- 3.1.3 to 3.1.5: legal text is the record and is not rewritten. Our own copy stays plain.
- Media criteria (1.2.x, 1.4.2, 1.4.7): there is no audio or video.
