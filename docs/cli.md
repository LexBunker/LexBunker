_Generated from the code by `node bin/docs.mjs`. To change this page, change the comment in the code and run it again._

# Commands

Reads court papers into WordPress and answers questions about them.

```
wp lexbunker <command>
```

A case is a folder of PDFs downloaded from NYSCEF or PACER. `import` reads
the folder; the other commands answer from what was read. Where a command
takes a case, name it by its name, case number, slug or id; on a site
that holds one case it can be left out.

| Command | What it does |
| --- | --- |
| [`attachments`](#wp-lexbunker-attachments) | Writes every file attached to a case's mail into one folder, with a list of them. |
| [`cases`](#wp-lexbunker-cases) | Lists every case on the site. |
| [`cite`](#wp-lexbunker-cite) | Writes the citation for papers the way the court writes it. |
| [`correspondence`](#wp-lexbunker-correspondence) | Writes a case's mail out for an exhibit: each message as a PDF, the message itself, and what was attached. |
| [`doctor`](#wp-lexbunker-doctor) | Says what this computer and this site can do, one line each. |
| [`document`](#wp-lexbunker-document) | Prints one page of one paper, word for word. |
| [`forget`](#wp-lexbunker-forget) | Removes a case from the record. |
| [`import`](#wp-lexbunker-import) | Reads a folder of PDFs into its case. |
| [`kind`](#wp-lexbunker-kind) | Shows what a paper is, sets it, or goes back to what the court gives. |
| [`login-item`](#wp-lexbunker-login-item) | Says whether this site starts when the Mac starts, or stops it from |
| [`mail`](#wp-lexbunker-mail) | Finds mail in Apple Mail to or from an address, and adds the messages chosen to a case. |
| [`missing`](#wp-lexbunker-missing) | Lists the papers NYSCEF's Document List names that the case's folder lacks. |
| [`ocr`](#wp-lexbunker-ocr) | Reads, on this computer, the scanned pages nothing has read yet. |
| [`orders`](#wp-lexbunker-orders) | Lists the court's orders, oldest first, with the notices of entry tied to each. |
| [`papers`](#wp-lexbunker-papers) | Lists a case's papers in the court's order. |
| [`reads`](#wp-lexbunker-reads) | Lists what an agent has read over MCP, newest first. |
| [`reread`](#wp-lexbunker-reread) | Reads again the papers that an older version of the reader read. |
| [`search`](#wp-lexbunker-search) | Searches a case: titles first, then every page that uses all the words. |
| [`status`](#wp-lexbunker-status) | Says where a case stands. |
| [`timeline`](#wp-lexbunker-timeline) | Lists what was filed and what was heard between two days, oldest first. |
| [`trial`](#wp-lexbunker-trial) | Lists the Trial set: the papers a trial commonly rests on, and why each is in. |

```
# Read a folder, then see where the case stands.
$ wp lexbunker import ~/Cases/Roe
Success: Jane Q Roe v. John Q Public: 11 added, 0 changed, 0 kept, 1 page unread.
$ wp lexbunker status

# Find every page that uses two words.
$ wp lexbunker search temporary custody
```

## wp lexbunker attachments

Writes every file attached to a case's mail into one folder, with a list of them.

Only the messages added to the case are written out. Each file keeps the name its sender gave it, after when its message was sent and a mark that is the message's own, so no two share a name. Beside them `manifest.csv` and `manifest.json` list each file with its message, when it was sent, who sent it, its size and its SHA-256. Run twice, the folder is the same.

```
wp lexbunker attachments [<case>] [--to=<folder>] [--address=<addresses>] [--with-pictures]
```

| Option | What it is | Default | One of |
| --- | --- | --- | --- |
| `[<case>]` | The case, by its number, a few words of its name, or its id. Left out, the one case the site holds. |  |  |
| `[--to=<folder>]` | The folder to write into; made when it is not there. Left out, `Correspondence` in the case's own folder, under the address asked for. What is written there is not read back as the court's papers. |  |  |
| `[--address=<addresses>]` | Only the messages from, to or copied to these addresses, with commas between them; a whole domain as `@example.com`. Left out, every message in the case. |  |  |
| `[--with-pictures]` | Also write the pictures set among a message's words, such as the one in a signature. |  |  |

```
# Everything one firm sent or was sent, for an exhibit.
$ wp lexbunker attachments I2099000123 --to=/Users/you/Desktop/Exhibit --address=@example-firm.com
Success: Jane Q Roe v. John Q Public: 14 files from 9 messages written to /Users/you/Desktop/Exhibit, with manifest.csv and manifest.json.
```

## wp lexbunker cases

Lists every case on the site.

```
wp lexbunker cases [--format=<format>]
```

| Option | What it is | Default | One of |
| --- | --- | --- | --- |
| `[--format=<format>]` | How to print the cases. | `table` | `table`, `json`, `csv`, `yaml`, `count` |

```
$ wp lexbunker cases
+-----------------------------+--------+-------------+--------+---------------------+
| name                        | court  | number      | papers | folder              |
+-----------------------------+--------+-------------+--------+---------------------+
| Jane Q Roe v. John Q Public | nyscef | I2099000123 | 11     | /Users/you/Cases/Roe |
+-----------------------------+--------+-------------+--------+---------------------+
```

## wp lexbunker cite

Writes the citation for papers the way the court writes it.

"NYSCEF Doc. No. 5" in a New York case, "ECF No. 5" in a federal one,
with "at 2" for a page. It is the answer of the cite tool. A number the
folder does not hold is named and the command fails.

```
wp lexbunker cite <number>... [--page=<n>] [--case=<case>] [--format=<format>]
```

| Option | What it is | Default | One of |
| --- | --- | --- | --- |
| `<number>...` | Document numbers to cite: 5, or 5-1 for an attachment to a federal docket entry. |  |  |
| `[--page=<n>]` | A page to pin the citation to. |  |  |
| `[--case=<case>]` | The case: its name, case number, slug or id. Not needed when the site holds one case. |  |  |
| `[--format=<format>]` | How to print the citations. | `table` | `table`, `json`, `csv`, `yaml`, `count` |

```
$ wp lexbunker cite 5 --page=2
+------------------------+----------------------------+------------+
| cite                   | title                      | filed      |
+------------------------+----------------------------+------------+
| NYSCEF Doc. No. 5 at 2 | DECISION + ORDER ON MOTION | 2024-05-20 |
+------------------------+----------------------------+------------+
```

## wp lexbunker correspondence

Writes a case's mail out for an exhibit: each message as a PDF, the message itself, and what was attached.

Only the messages added to the case are written, the oldest first. Each becomes a PDF that shows who it is from and to, when it was sent, its subject, what was attached and its words, with the message as it was sent beside it (`.eml`) and its attachments after it. `manifest.csv` and `manifest.json` list every file with its message, its size and its SHA-256. Run twice, the folder is the same.

```
wp lexbunker correspondence [<case>] [--address=<addresses>] [--combined] [--with-pictures] [--to=<folder>]
```

| Option | What it is | Default | One of |
| --- | --- | --- | --- |
| `[<case>]` | The case, by its number, a few words of its name, or its id. Left out, the one case the site holds. |  |  |
| `[--address=<addresses>]` | Only the messages from, to or copied to these addresses, with commas between them; a whole domain as `@example.com`. Left out, every message in the case. |  |  |
| `[--combined]` | Also write `All messages.pdf`: every message in one PDF, in the order they were sent, with a bookmark for each. |  |  |
| `[--with-pictures]` | Also write the pictures set among a message's words, such as the one in a signature. |  |  |
| `[--to=<folder>]` | The folder to write into; made when it is not there. Left out, `Correspondence` in the case's own folder, under the address asked for. What is written there is not read back as the court's papers. |  |  |

```
# Everything to, from or copied to one lawyer, as one PDF and apart.
$ wp lexbunker correspondence I2099000123 --address=counsel@example.com --combined
Success: Jane Q Roe v. John Q Public: 9 messages written as 33 files to /Users/you/Cases/Roe/Correspondence/counsel@example.com, with manifest.csv and manifest.json.
```

## wp lexbunker doctor

Says what this computer and this site can do, one line each.

The PHP and WordPress versions; whether poppler (pdftotext, pdftoppm)
and tesseract are installed; whether WordPress will make the
application password an agent signs in with; the MCP endpoint's address;
the pages table and its schema version; and how many cases, papers and
unread pages the record holds.

```
wp lexbunker doctor [--format=<format>]
```

| Option | What it is | Default | One of |
| --- | --- | --- | --- |
| `[--format=<format>]` | How to print the answers. | `table` | `table`, `json`, `csv`, `yaml` |

```
$ wp lexbunker doctor --format=csv
check,answer
PHP,8.4.0
WordPress,7.2
```

## wp lexbunker document

Prints one page of one paper, word for word.

The first line says which page it is and whose words they are: `text`
is the court's own, `ocr` is OCR's reading of a scan, `edited` is a
person's correction of that reading, `none` means the page was not
read. It is the answer of the document tool.

```
wp lexbunker document <paper> [--page=<n>] [--case=<case>] [--format=<format>]
```

| Option | What it is | Default | One of |
| --- | --- | --- | --- |
| `<paper>` | The document number the court gave the paper (5, or 5-1 for an attachment to a federal docket entry), or the file's name for a paper that has none. |  |  |
| `[--page=<n>]` | The page to read. | `1` |  |
| `[--case=<case>]` | The case: its name, case number, slug or id. Not needed when the site holds one case. |  |  |
| `[--format=<format>]` | The page to read, or the whole answer as the tool gives it. | `text` | `text`, `json`, `yaml` |

```
$ wp lexbunker document 5 --page=1
NYSCEF Doc. No. 5 at 1. DECISION + ORDER ON MOTION, filed 2024-05-20. Page 1 of 1, read by text.

FILED: EXAMPLE COUNTY CLERK 05/20/2024 10:00 AM
INDEX NO. I2099000123
NYSCEF DOC. NO. 5
RECEIVED NYSCEF: 05/20/2024
ORDERED that the motion for temporary custody is granted to the extent set forth herein.

$ wp lexbunker document "Hearing 2031-03-10.pdf" --page=4
```

## wp lexbunker forget

Removes a case from the record.

Its papers, the words on their pages and the case itself leave
WordPress. The PDFs and the folder are never touched, so `import` of
the same folder brings the case back, without any corrections made to
its scanned pages. Mail added to the case leaves with it, the site's
copies too; Mail itself is never touched.

```
wp lexbunker forget <case> [--yes] [--force]
```

| Option | What it is | Default | One of |
| --- | --- | --- | --- |
| `<case>` | The case: its name, case number, slug or id. |  |  |
| `[--yes]` | Remove it without asking first. |  |  |
| `[--force]` | Remove it although its folder is being read. The reading stops at the next paper. |  |  |

```
$ wp lexbunker forget I2099000123
Remove "Jane Q Roe v. John Q Public" and its 11 papers from the record? The PDFs and the folder /Users/you/Cases/Roe are not touched. [y/n] y
Success: Jane Q Roe v. John Q Public: 11 papers (0 of them mail), 11 pages and 0 lines of what an agent read removed from the record. The PDFs and the folder are untouched.
```

## wp lexbunker import

Reads a folder of PDFs into its case.

The folder is linked, not copied. The first time, the case is made and
named from the files; after that only files that are new or changed
are read, so it is safe to run after every download. A file that cannot
be opened is named in a warning and tried again the next time.

A folder that holds the papers of more than one case, or of one case
among more than a few other PDFs, as the Downloads folder does, is not
read until you say which: name the case's index number with --number,
and only the PDFs in the folder and the folders directly inside it
whose NYSCEF names carry that number are read, with the case's Document
List, which is found by its first page. Every other PDF stays where it
is, unread, and is counted. The same folder may be read again for
another number as a case of its own.

```
wp lexbunker import <folder> [--number=<index-number>] [--all]
```

| Option | What it is | Default | One of |
| --- | --- | --- | --- |
| `<folder>` | The folder the case's PDFs are in. |  |  |
| `[--number=<index-number>]` | Read only the PDFs for this NYSCEF index number, as it is written in the names of the downloads, such as I2099000123. |  |  |
| `[--all]` | Read every PDF under the folder as one case, whatever else is in it, as a folder of one case is read. |  |  |

```
$ wp lexbunker import ~/Cases/Roe
Success: Jane Q Roe v. John Q Public: 11 added, 0 changed, 0 kept, 1 page unread.

# A folder that holds more than one case asks which.
$ wp lexbunker import ~/Downloads
Error: That folder holds the papers of 2 cases: I2099000123 (Jane Q Roe v. John Q Public, 9 papers); I2099000222 (Acme Widgets v. Sam Sample, 4 papers). Say which case to read. ...
$ wp lexbunker import ~/Downloads --number=I2099000123
Not here yet: the Document List names 4 papers that are not in the folder: 4, 6, 7, 8. Download them from NYSCEF into /Users/you/Downloads, then run this command again.
Success: Jane Q Roe v. John Q Public (I2099000123): 5 added, 0 changed, 0 kept, 1 page unread. 231 other PDFs were passed over: only the folder and the folders directly inside it are looked at.
```

## wp lexbunker kind

Shows what a paper is, sets it, or goes back to what the court gives.

A paper's kind is read from the document type the court's Document List
gives it, or, for a number the list has no entry for, from the name of
the court's download. A type that is none of the kinds leaves a paper
with none. What is set here is kept as a person's word, outranks both,
and stands when the folder is read again or the list changes.

```
wp lexbunker kind <paper> [<kind>] [--court] [--case=<case>]
```

| Option | What it is | Default | One of |
| --- | --- | --- | --- |
| `<paper>` | The paper: its document number, or its file's name for a paper with none. |  |  |
| `[<kind>]` | What the paper is: order, proposed-order, order-to-show-cause, proposed-order-to-show-cause, notice-of-entry, service, net-worth, trial-exhibit-list, trial-witness-list, trial-stipulated-facts, trial-minutes or transcript; or none, for a paper that is none of them. Left out, the kind is only shown. |  |  |
| `[--court]` | Drop what was set and go back to what the court's list or the download's name gives. |  |  |
| `[--case=<case>]` | The case: its name, case number, slug or id. Not needed when the site holds one case. |  |  |

```
$ wp lexbunker kind 5
NYSCEF Doc. No. 5 is order, from the court's Document List.

$ wp lexbunker kind 12 trial-exhibit-list
Success: NYSCEF Doc. No. 12 is trial-exhibit-list, set by a person.

$ wp lexbunker kind 12 --court
Success: NYSCEF Doc. No. 12 has no kind.
```

## wp lexbunker login-item

Says whether this site starts when the Mac starts, or stops it from

starting then.

The login item is written from the More menu on the site, and only
there: it runs the same PHP, address and router as the server that is
running now, and only that server knows them. The command line is not
that server, so it cannot write one; it finds the items that serve this
site's folder in ~/Library/LaunchAgents, and can say what each runs or
take it away.

```
wp lexbunker login-item [<action>]
```

| Option | What it is | Default | One of |
| --- | --- | --- | --- |
| `[<action>]` | What to do. | `status` | `status`, `on`, `off` |

```
$ wp lexbunker login-item
/Users/you/Library/LaunchAgents/org.lexbunker.site.8080.plist runs /opt/homebrew/bin/php -S localhost:8080 -t /Users/you/Sites/roe /Users/you/Sites/roe/router.php
macOS has it loaded.

$ wp lexbunker login-item off
Success: Removed /Users/you/Library/LaunchAgents/org.lexbunker.site.8080.plist. This site no longer starts when the Mac starts.
```

## wp lexbunker mail

Finds mail in Apple Mail to or from an address, and adds the messages chosen to a case.

Without `--add` or `--remove` it only looks: the messages on this Mac
from, to or copied to the address are listed, the newest first, and
nothing is kept. `--add` copies the messages named into the case: each
as it was sent, its words as a page that search and the tools read, and
every PDF attached to it as a paper of its own. Mail itself is never
changed, and nothing is asked of the network.

The address is matched whole. With none of `--from`, `--to` and `--cc`
all three count; with any of them, only those. `on_disk` says whether
Mail has the message on this Mac `whole`, without its attachments
(`partial`) or not at all (`absent`); `in_case` is the message's file
name in the case when it is already there.

macOS lets a program read Mail's folder only with Full Disk Access
(System Settings, Privacy & Security): give it to the terminal this
runs in.

```
wp lexbunker mail [<case>] [--address=<address>] [--from] [--to] [--cc] [--since=<day>] [--until=<day>] [--mailbox=<path>] [--keyword=<words>] [--mine=<addresses>] [--never=<addresses>] [--allow=<addresses>] [--never-list] [--except=<addresses>] [--unanswered] [--by-address] [--oldest-first] [--add=<ids>] [--keep=<address>] [--unkeep=<address>] [--kept] [--update] [--skip-automated] [--remove=<file>] [--format=<format>]
```

| Option | What it is | Default | One of |
| --- | --- | --- | --- |
| `[<case>]` | The case: its name, case number, slug or id. Not needed when the site holds one case. |  |  |
| `[--address=<address>]` | The addresses to look for, with commas between them; a whole domain as `@example.com`. Needed to look and to add; not to remove. |  |  |
| `[--from]` | Count the messages from the address. |  |  |
| `[--to]` | Count the messages to the address. |  |  |
| `[--cc]` | Count the messages copied to the address. |  |  |
| `[--since=<day>]` | The first day to look in, yyyy-mm-dd. With `--keep`, the first day of the address's mail to keep: Update adds only messages sent on or after it, and counts only those. `--since=all` keeps all of its mail again; left out, the day already kept stays. With `--update` it is refused unless `--keep` is given too. |  |  |
| `[--until=<day>]` | The last day to look in, yyyy-mm-dd. |  |  |
| `[--mailbox=<path>]` | Look in a mailbox exported from any mail program instead of in Apple Mail: a `.mbox` file, a `.eml` file, or a folder of them. |  |  |
| `[--keyword=<words>]` | Only the messages whose subject or own words hold these words, in any case of letter. |  |  |
| `[--mine=<addresses>]` | Your own addresses in this case, with commas between them. They are kept for the case, and with them a list from --mailbox says of each message of yours whether it was answered. |  |  |
| `[--never=<addresses>]` | Never add mail naming these addresses to this case, with commas between them; a whole domain as `@example.com`. They are kept for the case and added to what was kept. A message is refused when any of its own From, To, Cc or Bcc names one, whichever way it comes in: `--add`, `--update`, the Mail dialog, the automatic update. A message the case already holds is not removed; the messages that name the address are counted and listed so each can be taken out with `--remove`. In a list, a message that names one is marked in `refused` and stays listed. |  |  |
| `[--allow=<addresses>]` | Take these addresses off the case's never-add list. |  |  |
| `[--never-list]` | Print the case's never-add list, and how many messages the case holds that name an address on it. |  |  |
| `[--except=<addresses>]` | For this command only: leave out of the list, and out of an `--add`, every message that names one of these addresses (From, To, Cc or Bcc for an add; From, To or Cc for a list). Nothing is kept. |  |  |
| `[--unanswered]` | With --mailbox: only your own messages that no later message in the same conversation, from an address asked for, answers. |  |  |
| `[--by-address]` | Instead of the messages, one line for each address found: how many messages it is on, how many of them the case holds, how many Mail has not downloaded, and its first and last day. With a domain, every address at it that the mail names. Leave out --add. |  |  |
| `[--oldest-first]` | List the oldest message first, as an exhibit runs, and not the newest. |  |  |
| `[--add=<ids>]` | Add these messages to the case: the ids the list gives, with commas between them. |  |  |
| `[--keep=<address>]` | Keep one address, or `@example.com` for everyone at a domain, up to date for the case, as "Kept addresses" in the Mail dialog does: `--update` and the automatic update then add its mail. `--from`, `--to` and `--cc` say where it counts, all three when none is given (an address already kept keeps its own), and `--since` the first day of its mail to keep. Nothing is added unless `--update` is given too, which then adds this address's mail alone. |  |  |
| `[--unkeep=<address>]` | Stop keeping one address, or `@example.com`, up to date for the case, as "Stop keeping" in the Mail dialog does: `--update` and the automatic update no longer add its mail, and what was counted for it is forgotten. The messages already added stay in the case. |  |  |
| `[--kept]` | List the addresses kept for the case: where each counts, its first day, how many of its messages the case holds from that day on, and what Mail held when it was last counted. |  |  |
| `[--update]` | Go through every address kept for the case and add the messages it lacks, as Update in the Mail dialog does, in batches, then write each address's coverage record again. A message the case holds without some of its attachments is given those Apple Mail has downloaded since, or that the export given with `--mailbox` now carries, and counted as completed. Prints a line for each address. Name the case when the site holds several; `--address` narrows it to one kept address, and `--mailbox` reads an exported mailbox instead of Apple Mail. |  |  |
| `[--skip-automated]` | With `--update`: leave out messages a machine sent. Without it the case's own choice applies; `--no-skip-automated` adds them. |  |  |
| `[--remove=<file>]` | Take a message out of the case, by the file name `papers` and the list give it. Mail is not touched. |  |  |
| `[--format=<format>]` | How to print the messages found. | `table` | `table`, `json`, `csv`, `yaml`, `count` |

```
# What is in Mail from one address, this year.
$ wp lexbunker mail I2099000123 --address=counsel@example.com --from --since=2031-01-01 --format=csv
id,sent,from,to,subject,attachments,on_disk,in_case
4127,"2031-03-10 14:32",counsel@example.com,jane@example.com,"Hearing on the motion",1,whole,

# Add two of them.
$ wp lexbunker mail I2099000123 --address=counsel@example.com --add=4127,4093
Success: Jane Q Roe v. John Q Public: 2 messages added, 0 already in the case, 0 refused for naming an address never added.

# Bring the case up to date from every address kept for it, as a scheduled job could.
$ wp lexbunker mail I2099000123 --update
counsel@example.com: 3 added, 1 completed with missing attachments, 5 already in the case, 1 left out, 0 refused, 0 failed.
clerk@example.com: 0 added, 0 completed with missing attachments, 2 already in the case, 0 left out, 1 refused, 0 failed.
Success: Jane Q Roe v. John Q Public: 3 messages added, 1 completed with missing attachments, 1 left out, 1 refused, 0 failed, from 2 addresses.

# Keep one address from a day on, leaving its older mail out, and add what it has sent since.
$ wp lexbunker mail I2099000123 --keep=counsel@example.com --since=2031-03-01 --update
Success: Jane Q Roe v. John Q Public: counsel@example.com is kept, its mail from 2031-03-01 on.
counsel@example.com: 2 added, 0 completed with missing attachments, 1 already in the case, 0 left out, 0 refused, 0 failed.
Success: Jane Q Roe v. John Q Public: 2 messages added, 0 completed with missing attachments, 0 left out, 0 refused, 0 failed, from 1 address.

# The addresses kept, and how much of each the case holds.
$ wp lexbunker mail I2099000123 --kept
+---------------------+------------+------------+---------+-----------+------------+
| address             | roles      | since      | in_case | mail_held | counted    |
+---------------------+------------+------------+---------+-----------+------------+
| counsel@example.com | from,to,cc | 2031-03-01 | 3       | 3         | 2031-03-20 |
| clerk@example.com   | from       |            | 2       |           |            |
+---------------------+------------+------------+---------+-----------+------------+

# Stop keeping one address; the messages already added stay.
$ wp lexbunker mail I2099000123 --unkeep=clerk@example.com
Success: Jane Q Roe v. John Q Public: clerk@example.com is no longer kept. The messages already added stay in the case.

# Never take mail naming one address or a whole domain; what the case holds already stays.
$ wp lexbunker mail I2099000123 --never=privileged@example.com,@example-firm.com
Success: Jane Q Roe v. John Q Public: never adding mail naming privileged@example.com, @example-firm.com.
Warning: 2 messages already in the case name them and stay. Take one out with --remove=<file>: Email 2031-03-10 1432 3f2a9c1b.eml, Email 2031-03-12 0905 77d0e1aa.eml

# Add some messages but not any that name one address, this once.
$ wp lexbunker mail I2099000123 --address=counsel@example.com --except=cocounsel@example.com --add=4127,4093

# Everything in an exported mailbox to or from one firm that speaks of the hearing.
$ wp lexbunker mail I2099000123 --mailbox=~/Desktop/Export --address=@example-firm.com --keyword=hearing

# Who at one firm the mail names, and how much of each the case holds.
$ wp lexbunker mail I2099000123 --address=@poe-law.example --by-address
+----------------------+----------+---------+--------+------------+------------+
| address              | messages | in_case | absent | first      | last       |
+----------------------+----------+---------+--------+------------+------------+
| sam@poe-law.example  | 6        | 2       | 1      | 2030-11-02 | 2031-03-17 |
| isam@poe-law.example | 1        | 0       | 0      | 2031-03-16 | 2031-03-16 |
+----------------------+----------+---------+--------+------------+------------+

# What you wrote to one address that was never answered.
$ wp lexbunker mail I2099000123 --mailbox=~/Desktop/Export --address=counsel@example.com --mine=jane@example.com --unanswered
```

## wp lexbunker missing

Lists the papers NYSCEF's Document List names that the case's folder lacks.

Each is a document number the list names and the folder holds no paper
for, with its type and the day NYSCEF received it, as the list gives
them. Download each from NYSCEF, signed in as you are there, into the
case's folder, then read the folder again with `import`. Only a NYSCEF
case with its Document List in the folder has such a list; nothing is
guessed from the numbers the folder does hold.

```
wp lexbunker missing [<case>] [--format=<format>]
```

| Option | What it is | Default | One of |
| --- | --- | --- | --- |
| `[<case>]` | The case: its name, case number, slug or id. Not needed when the site holds one case. |  |  |
| `[--format=<format>]` | How to print the papers. | `table` | `table`, `json`, `csv`, `yaml`, `count` |

```
$ wp lexbunker missing I2099000123
+--------+----------------------------+------------+--------+
| number | title                      | received   | motion |
+--------+----------------------------+------------+--------+
| 4      | AFFIRMATION IN OPPOSITION  | 2024-02-20 | 1      |
| 6      | NOTICE OF MOTION           | 2024-06-03 | 2      |
+--------+----------------------------+------------+--------+
```

## wp lexbunker ocr

Reads, on this computer, the scanned pages nothing has read yet.

Needs tesseract and poppler installed here. Without them the pages are
read in the browser while the case is open. Only scanned pages are
read, a scan the court stamped among them, whose only text is the
stamp: a page with the court's own text, and a page a person
corrected, are never touched.

```
wp lexbunker ocr [<case>]
```

| Option | What it is | Default | One of |
| --- | --- | --- | --- |
| `[<case>]` | The case: its name, case number, slug or id. Not needed when the site holds one case. |  |  |

```
$ wp lexbunker ocr
Reading scanned pages  100% [==========================] 0:02 / 0:02
Success: Jane Q Roe v. John Q Public: 1 of 1 scanned pages read.
```

## wp lexbunker orders

Lists the court's orders, oldest first, with the notices of entry tied to each.

A notice of entry is tied to an order only when the court's Document
List puts it under a motion number with exactly one order filed on or
before it. Under each notice are the affidavits and affirmations of
service the list puts under that motion on or after the notice's day;
what each served is not known. Notices that could not be tied are listed
after the orders, and the last line says what an order with none rests
on. It is the answer of the orders tool, and it gives no deadline.

```
wp lexbunker orders [<case>] [--format=<format>]
```

| Option | What it is | Default | One of |
| --- | --- | --- | --- |
| `[<case>]` | The case: its name, case number, slug or id. Not needed when the site holds one case. |  |  |
| `[--format=<format>]` | The orders as lines to read, or the whole answer as the tool gives it. | `card` | `card`, `json`, `yaml` |

```
$ wp lexbunker orders I2099000123
NYSCEF Doc. No. 5, DECISION + ORDER ON MOTION, filed 2099-05-20
  Notice of entry: NYSCEF Doc. No. 7, NOTICE OF ENTRY, filed 2099-05-27 by Public, John Q (tied by motion 1)
    Service under motion 1 after it: NYSCEF Doc. No. 8, AFFIDAVIT OF SERVICE, filed 2099-05-28
NYSCEF Doc. No. 9, ORDER, filed 2099-07-01
  Notice of entry: none tied to it.
The court's Document List runs to NYSCEF Doc. No. 14, the latest received 2099-08-02, and knows nothing filed after it. An order shown with no notice has none that the list ties to it and to no other order; a notice listed as untied may still be for it.
```

## wp lexbunker papers

Lists a case's papers in the court's order.

Numbered papers by document number, then the folder's other files by
name. `read` says how a paper's pages were read: `text` is the court's
own text, `ocr` a scan read by OCR, `edited` a scan a person corrected,
`none` a paper with a page nothing has read. A paper whose file has left
the folder is not listed; `status` counts those as files not found.
`kind` is what the paper is, where the court's type for it is one of a
fixed list, and `kind_source` where that came from: `list` (the court's
Document List), `name` (the name of the court's download), `pages` (a
transcript, told by its pages) or `person` (set with `wp lexbunker kind`
or at the screen). A paper with neither has a type that is none of the
kinds.

```
wp lexbunker papers [<case>] [--kind=<kind>] [--format=<format>]
```

| Option | What it is | Default | One of |
| --- | --- | --- | --- |
| `[<case>]` | The case: its name, case number, slug or id. Not needed when the site holds one case. |  |  |
| `[--kind=<kind>]` | Only papers of this kind, or of these with commas between them: order, proposed-order, order-to-show-cause, proposed-order-to-show-cause, notice-of-entry, service, net-worth, trial-exhibit-list, trial-witness-list, trial-stipulated-facts, trial-minutes, transcript. |  |  |
| `[--format=<format>]` | How to print the papers. | `table` | `table`, `json`, `csv`, `yaml`, `count` |

```
$ wp lexbunker papers "Jane Q Roe v. John Q Public"
+--------+------------+------------------+-------+------+-------+-------------+
| number | filed      | title            | pages | read | kind  | kind_source |
+--------+------------+------------------+-------+------+-------+-------------+
| 1      | 2024-01-06 | SUMMONS          | 1     | text |       |             |
| 2      | 2024-02-01 | NOTICE OF MOTION | 1     | text |       |             |
| 5      | 2024-05-20 | ORDER            | 2     | text | order | name        |
+--------+------------+------------------+-------+------+-------+-------------+
```

## wp lexbunker reads

Lists what an agent has read over MCP, newest first.

Each line is one answer a tool gave: when, which case, and what was
asked for. The answers themselves are not kept. Nothing asked on the
screen or at this command line is listed.

```
wp lexbunker reads [<case>] [--clear] [--format=<format>]
```

| Option | What it is | Default | One of |
| --- | --- | --- | --- |
| `[<case>]` | Only the lines about this case: its name, case number or slug. |  |  |
| `[--clear]` | Remove the lines, all of them or the case's, and list nothing. |  |  |
| `[--format=<format>]` | How to print the lines. | `table` | `table`, `json`, `csv`, `yaml` |

```
$ wp lexbunker reads
+---------------------+-----------------------------+------------------------------+
| when                | case                        | agent                    |
+---------------------+-----------------------------+------------------------------+
| 2031-03-10 14:02:11 | Jane Q Roe v. John Q Public | read NYSCEF Doc. No. 5 at 1  |
| 2031-03-10 14:02:07 | Jane Q Roe v. John Q Public | searched “temporary custody” |
+---------------------+-----------------------------+------------------------------+

$ wp lexbunker reads --clear
Success: 2 lines removed.
```

## wp lexbunker reread

Reads again the papers that an older version of the reader read.

After the plugin is updated, a paper read the old way (court papers and
the PDFs that came with mail) is read again by the new one, keeping its
title, its link to its message and any correction made to a page.
Opening a case on the screen does the same; this does it with no one
there, so it can be run on a schedule. A paper read is not read twice:
with --box, each run does what its time allows and the next takes up
the rest.

```
wp lexbunker reread [--box=<seconds>]
```

| Option | What it is | Default | One of |
| --- | --- | --- | --- |
| `[--box=<seconds>]` | Stop starting new papers after this many seconds, and read no scanned page by OCR after them. Default 0, which reads everything waiting. |  |  |

```
$ wp lexbunker reread --box=50
Success: 31 papers read again, 502 still waiting.
```

## wp lexbunker search

Searches a case: titles first, then every page that uses all the words.

A row whose `page` is empty is a paper whose title uses the words. Every
other row is a page, with the passage as written. It is the answer of
the search tool.

```
wp lexbunker search <words>... [--case=<case>] [--format=<format>]
```

| Option | What it is | Default | One of |
| --- | --- | --- | --- |
| `<words>...` | Words to find. A page must contain all of them. |  |  |
| `[--case=<case>]` | The case: its name, case number, slug or id. Not needed when the site holds one case. |  |  |
| `[--format=<format>]` | How to print what was found. | `table` | `table`, `json`, `csv`, `yaml`, `count` |

```
$ wp lexbunker search temporary custody --format=csv
cite,page,filed,title,passage
"NYSCEF Doc. No. 5 at 1",1,2024-05-20,"DECISION + ORDER ON MOTION","ORDERED that the motion for temporary custody is granted to the extent set forth herein."
```

## wp lexbunker status

Says where a case stands.

How many papers are on file, the first and last filing, the last order,
document numbers missing from the folder, and papers with pages nothing
has read. It is the answer of the case-status tool. With no case named
on a site that holds several, that answer is the cases themselves, and
they are listed to choose from.

```
wp lexbunker status [<case>] [--format=<format>]
```

| Option | What it is | Default | One of |
| --- | --- | --- | --- |
| `[<case>]` | The case: its name, case number, slug or id. Not needed when the site holds one case; left out on a site that holds several, the cases are listed. |  |  |
| `[--format=<format>]` | A short card to read, or the whole answer as the tool gives it. | `card` | `card`, `json`, `yaml` |

```
$ wp lexbunker status I2099000123
Jane Q Roe v. John Q Public (I2099000123)
9 papers, 11 pages, 2 other files. Filed 2024-01-06 to 2024-07-01.
Last order: NYSCEF Doc. No. 9, ORDER, 2024-07-01.
Missing numbers: none. Not read: none. Files not found: 0.

# On a site that holds several cases, which they are.
$ wp lexbunker status
This site holds 2 cases. Say which:
  In re Jane Q. Roe, 8 papers.
  Jane Q Roe v. John Q Public, 11 papers.
```

## wp lexbunker timeline

Lists what was filed and what was heard between two days, oldest first.

A `filing` is a numbered paper on the day it was filed; a `hearing` is
a transcript on the day its cover says the hearing was held, so the
transcript of a hearing is found by asking for its day. Leave both
days out for the whole case. It is the answer of the timeline tool.

```
wp lexbunker timeline [--from=<day>] [--to=<day>] [--case=<case>] [--format=<format>]
```

| Option | What it is | Default | One of |
| --- | --- | --- | --- |
| `[--from=<day>]` | The first day, as yyyy-mm-dd. |  |  |
| `[--to=<day>]` | The last day, as yyyy-mm-dd. |  |  |
| `[--case=<case>]` | The case: its name, case number, slug or id. Not needed when the site holds one case. |  |  |
| `[--format=<format>]` | How to print the rows. | `table` | `table`, `json`, `csv`, `yaml`, `count` |

```
$ wp lexbunker timeline --from=2024-06-01 --to=2024-06-30
+------------+--------+-------------------+----------------------+--------+-------+
| date       | event  | cite              | title                | motion | pages |
+------------+--------+-------------------+----------------------+--------+-------+
| 2024-06-03 | filing | NYSCEF Doc. No. 6 | NOTICE OF MOTION     | 2      | 1     |
| 2024-06-03 | filing | NYSCEF Doc. No. 7 | AFFIDAVIT IN SUPPORT | 2      | 1     |
| 2024-06-03 | filing | NYSCEF Doc. No. 8 | EXHIBIT              | 2      | 1     |
+------------+--------+-------------------+----------------------+--------+-------+

# The transcript of a hearing, by the day it was held, and then its first page.
$ wp lexbunker timeline --from=2031-03-10 --to=2031-03-10
+------------+---------+------------------------+--------------------+--------+-------+
| date       | event   | cite                   | title              | motion | pages |
+------------+---------+------------------------+--------------------+--------+-------+
| 2031-03-10 | hearing | Hearing 2031-03-10.pdf | Hearing 2031-03-10 |        | 42    |
+------------+---------+------------------------+--------------------+--------+-------+
$ wp lexbunker document "Hearing 2031-03-10.pdf"
```

## wp lexbunker trial

Lists the Trial set: the papers a trial commonly rests on, and why each is in.

Every order and every order to show cause not marked proposed, every
statement of net worth, by the party it is for (the filer only when the
court's list does not say), with each party's latest by filing day and
the older ones superseded, each trial exhibit list with the exhibits it
names and the paper each is tied to, if any, and the papers of the kinds a trial or a
hearing gives, then the papers a person added at the screen and those a
person took out, which stay out. What a paper is comes from the court's
Document List, the name of the court's download, a transcript's pages or
a person; no paper's words are read but an exhibit list's lines. The last
lines say how far the court's list runs, and what the set is not. It is the answer of the
trial tool. A federal case has no Trial set yet.

```
wp lexbunker trial [<case>] [--format=<format>]
```

| Option | What it is | Default | One of |
| --- | --- | --- | --- |
| `[<case>]` | The case: its name, case number, slug or id. Not needed when the site holds one case. |  |  |
| `[--format=<format>]` | The set as lines to read, or the whole answer as the tool gives it. | `card` | `card`, `json`, `yaml` |

```
$ wp lexbunker trial I2099000123
Orders and orders to show cause (1):
  NYSCEF Doc. No. 5, DECISION + ORDER ON MOTION, filed 2099-05-20. Its kind is order, from the court's Document List.
Statements of net worth (2):
  NYSCEF Doc. No. 12, STATEMENT OF NET WORTH, filed 2099-03-01 by Roe, Jane: superseded by NYSCEF Doc. No. 31.
  NYSCEF Doc. No. 31, STATEMENT OF NET WORTH, filed 2099-08-01 by Roe, Jane: latest.
Trial papers (1):
  NYSCEF Doc. No. 48, TRIAL/HEARING MINUTES, filed 2099-09-20. Its kind is trial-minutes, from the court's Document List.
Added by a person (none).
Taken out by a person (none).
The court's Document List runs to NYSCEF Doc. No. 48, its newest entry dated 2099-09-20, and knows nothing filed after it. Trial papers may lie past it: …
```

