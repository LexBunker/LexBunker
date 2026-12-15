# Changelog

## 0.1.1

- Search finds words in double quotes as an exact phrase, ranks pages by how close the words are, and shows each passage around its match.
- A transcript whose text layer is doubled is read once, so it is known as a transcript, dated, and cited by page and line. A transcript whose cover writes no day is dated by its file name, and the timeline says so.
- A document number missing from the folder answers with what the case knows of it, from the court's list and from mail that names it. An attachment that was listed and not kept says why.
- The screen is finished for large cases: lighter rules between rows, a clearer list of what an agent has read, a wider Mail dialog, and a bar that holds one row.
- The Mail dialog and the readme say that only a hosted agent's reading goes to the company that runs it.
- The tools are reached through the MCP server alone, where each answer is listed.

## 0.1.0

First public version.

- A file explorer for a case's papers in the court's order, with one search across every page, scanned pages included.
- Eight MCP tools an agent reads a case with (three of them for mail), and a line on screen of what it read.
- Mail chosen from Apple Mail or an exported mailbox, added to the case.
- OCR for scanned pages, in the browser or with `tesseract` on the server.
- Updates from GitHub releases on the Plugins screen, which can be turned off.
