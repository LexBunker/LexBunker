=== LexBunker ===
Contributors: josephfusco
Tags: legal, court, pdf, search, mcp
Requires at least: 7.2
Tested up to: 7.2
Requires PHP: 8.4
Stable tag: 0.7.2
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

A court case's papers in one place: browse the files, search every page, scans included, and let an agent read them over MCP.

== Description ==

LexBunker reads the PDFs you downloaded from NYSCEF or PACER, in the folder they are already in, and keeps a record of them in WordPress. Scanned pages have no text of their own, so it reads them with OCR for you, with nothing else to install, and you can search and cite them like the rest. The files are never copied or sent anywhere. It can also add to a case the mail you choose, from Apple Mail on a Mac or from a mailbox exported from any mail program.

It does three things with that record.

* A file explorer. It lists each case's papers in the court's order, with the document number, the filed date from the stamp, and the PDF beside the list. One search box looks through every page, scanned pages included, and opens the paper at the page it found. Where the court's document type says what a paper is (an order, a notice of entry, a statement of net worth, a trial exhibit list and so on), the list can be kept to papers of that kind, and you can say what a paper is yourself. The list can also be kept to the Trial set, and you can add a paper to it or take one out.
* Ten MCP tools. An agent can ask where the case stands, search it, read any page word for word, list what was filed and what was heard between two days, list the court's orders with the notices of entry the court's Document List ties to them, list the Trial set (the court's orders, each filer's latest statement of net worth, the trial's own papers and any paper you added), get a citation written the way the court writes it, and read the case's mail: the messages, a whole thread, and how much of each address has been added. The tools only read.
* What your agent has read. While an agent is reading the case, the mark at the top of the screen lights and a line beside it says what was read; press the line for the list. The list keeps what was asked and the page it led to, never the words of the answer, and it stays on your site.

To add mail, choose Mail in the bar, give an email address (or several, or a whole domain as @example.com) and say which of From, To and Cc count; days and a word narrow it. LexBunker looks through Apple Mail on a Mac, or through a mailbox exported from any mail program (a .mbox file, a .eml file, or a folder of them) when you give its path, and lists what it finds; only the messages you tick are added to the case. Update adds the mail already available for the addresses you have searched in that case, and can leave out automated notices. A message added is copied into the site: its words, and each PDF sent with it as a paper of its own. It is then listed, searched and cited with the papers, as "Email from Jane Roe to John Public, March 10, 2031, re: Schedule".

For an exhibit, `wp lexbunker correspondence` writes out the messages in a case, the oldest first: each as a PDF with the message itself beside it, every file that was attached, one PDF of them all when asked, and a list of every file with its SHA-256. They go to `Correspondence` in the case's folder, under the address asked for, which is the one place LexBunker writes in that folder; what it writes there is not read back as the court's papers.

Nothing on screen is a guess. A document number comes from the name the court's system gave the file, from the stamp on the page, or from a name that is the number and nothing else (Doc 34.pdf), and a filed date comes from the stamp only. A file that carries none of these is still listed, by its name.

The plugin never calls a model. Its only outside request is the check for a newer release, described under Privacy.

== Installation ==

1. On your site's Plugins screen, choose "Add New Plugin", search for Presence API, and install and activate it. LexBunker requires it, and WordPress will not activate LexBunker without it.
2. Download lexbunker.zip from the latest release on the plugin's GitHub page, then upload it from your site's Plugins screen with "Add New Plugin" and "Upload Plugin".
3. Activate the plugin.
4. Open your site's front page and sign in. LexBunker is the front page; nobody sees it without signing in.
5. Choose "Choose a folder…" and open the folder that holds the case's PDFs. On your own computer that is the folder you downloaded them to. If it holds the papers of more than one case, as your Downloads folder may, LexBunker asks which case it is and reads only that case's PDFs and NYSCEF's Document List for it; every other PDF stays where it is.

To read a folder from the command line: `wp lexbunker import /path/to/folder`, and for a folder of several cases `wp lexbunker import /path/to/folder --number=<index number>`.

If you install the plugin from source rather than from a release, run `npm install && npm run vendor` once in the plugin's folder to put its OCR engine in place. Without it everything else works, and scanned pages are listed as not read.

To connect an agent:

1. In LexBunker, open the "⋯" menu, choose "Connect an agent…" and press "Make the settings for your agent". WordPress makes an application password for you, and the settings are shown only this once.
2. Press "Copy" and paste them into your agent app's MCP settings file (the `mcpServers` section). If the file already has `mcpServers`, add the `lexbunker-…` entry to it.
3. Restart the agent.

The settings have the agent's app run `npx @automattic/mcp-wordpress-remote`, a small program that passes the agent's questions to your site, so the computer needs Node.js. WordPress makes application passwords only on a site that uses https or is marked as local: for a site of your own at an address like `http://localhost`, add `define( 'WP_ENVIRONMENT_TYPE', 'local' );` to wp-config.php. Making the settings again replaces the password. That password opens the MCP tools and nothing else: the site refuses it on every other REST route and on XML-RPC, so an agent holding it cannot change the site. A password you make yourself under one of the names the dialog gives, such as "Agent (LexBunker)", is limited the same way; any other application password is left as WordPress has it. Any other MCP client can ask `/wp-json/lexbunker/mcp` on your site with an application password.

If you run the site on your Mac with PHP's built-in server (`php -S`), it stops when the Mac restarts, and so does your agent's connection to it. "Start when this Mac starts" in the "⋯" menu says whether the site starts again when you log in, and can write or remove the login item in ~/Library/LaunchAgents that starts the same server. Only an administrator of a site marked local is offered it, and an agent cannot set it. `wp lexbunker login-item` says what it runs, and `wp lexbunker login-item off` removes it.

== Frequently Asked Questions ==

= Does it copy or upload my files? =

No. The record keeps each file's path and the words on its pages. The PDFs stay in your folder. The one thing LexBunker copies is mail you add to a case: the message and the PDFs sent with it go into a folder of the site's own, under uploads, so they stay in the case if Mail later loses them.

= How does it read my mail, and who else can? =

It reads Apple Mail's own files on the Mac the site runs on. It does not sign in to your mail account, it asks nothing of the network, and it never changes anything in Mail. macOS allows this only when the program that runs WordPress has Full Disk Access (System Settings, Privacy & Security); LexBunker says so when it has not.

Looking through the mailbox is for you alone, signed in to the site in your browser as an administrator. An agent cannot do it: the application password it signs in with is refused, and none of the tools reaches the mailbox. Nothing is kept of a message you did not tick.

A message you add is part of the case. An agent you have connected can then read it like any paper. What a hosted agent reads goes to the company that runs it, under the terms of your own account with that company; what an agent running its model on your own computer reads stays there. Add a message from your own lawyer only if you mean an agent to see it.

A message whose attachments Mail has not downloaded is added without them and says how many it lacks. Open it in Mail, remove it from the case and add it again to have them. Only PDFs are kept; other attachments are listed by name.

= A paper of my case is not in the list. =

LexBunker never connects to NYSCEF or to any court. When NYSCEF's Document List is in the folder and names papers that are not, the foot of the list says how many, such as "3 papers not here yet", and pressing it lists them. Sign in to NYSCEF yourself, download each paper into the folder or a folder directly inside it, keep the name NYSCEF gives the file, and choose "Read this folder again".

= What about scanned pages? =

LexBunker reads them with OCR without your asking. When the server has `tesseract` and poppler installed, the import reads a page that has no text, and a scan the court stamped, whose only text is the stamp: the stamp is kept as the court set it and the page's words go under it. On any other server your browser reads it while the case is open: one quiet line says how far it has got, each page is kept as soon as it is read, and closing the tab only pauses it until your next visit. The OCR engine and its English language data are part of the plugin, so a page's picture never leaves your computer and nothing is downloaded from another site. It reads English only.

= What if OCR got a word wrong? =

Open the paper and choose "Check the words" under the page. The page's words appear beside it in a plain box; fix them and they are saved as you type. Search and the MCP tools then use your words, and the tools say the page was corrected. "Put back what OCR read" undoes it. A page that came with the court's own text is not editable.

= Is it accessible? =

It is built to WCAG 2.2 level AAA, with high contrast as the default look; docs/accessibility.md lists each criterion and where it stands.

= Why does it need the Presence API? =

LexBunker keeps in it whether an agent is reading right now, so the screen lights its mark while one is. Each answer an agent gets writes a row that lasts 20 seconds and holds nothing of a case. If the Presence API is missing, older than 0.20.0 or set to record nothing, the front page says what to do, and the agent's tools answer only that until it is ready.

= Does it check for updates? =

Yes, when installed from a GitHub release: the Plugins screen asks GitHub about every twelve hours which release is newest and offers it like any update. See Privacy for exactly what is sent. To turn it off, add `define( 'LEXBUNKER_NO_UPDATE_CHECK', true );` to wp-config.php.

== Privacy ==

Your papers, their words and your mail stay on your computer and your site. LexBunker sends none of it anywhere, has no account, no analytics and no advertising.

The one request the plugin makes is the update check. About every twelve hours the Plugins screen asks GitHub's public API (api.github.com) for the newest release of LexBunker. The request carries no site address, no user, no list of what is installed and no identifier; GitHub sees, as for any request, the server's IP address and the plugin's name as the user agent. If GitHub cannot be reached the plugin says nothing and tries again later.

Connecting an agent is your choice and happens on your computer. The settings you copy from "Connect an agent" point the agent's own app at your site. What a hosted agent reads of a case then goes to the company that runs it, under your own account with that company, which LexBunker does not control; what an agent running its model on your own computer reads stays there. The password in those settings opens only the MCP tools, which only read, and deactivating or deleting LexBunker removes it. Nothing is connected until you do it, and Clear on "What your agent has read" removes the list.

The OCR engine and its language data come inside the plugin; no page is sent for reading.

== Upgrade Notice ==

= 0.7.2 =
Wording only: the readme is reworded in plainer sentences, and its first install step says to upload the zip you download.

= 0.7.1 =
Wording only: the plugin's description and readme say that scanned pages are read with OCR for you.

= 0.7.0 =
A Downloads folder of several cases asks which case to add, the list's foot says how many papers NYSCEF's Document List names that the folder lacks, and the Trial set lists each trial exhibit list.

= 0.6.1 =
Security fixes: deactivating or deleting LexBunker removes the agent's password, only a person at the screen may change a page's words, and a mailed PDF can no longer pass for the court's list.

= 0.6.0 =
The agent's password now opens only its tools, a tenth tool lists the Trial set, the screen's text and colours can be changed, and a case can be removed.

= 0.5.2 =
Search and the list of papers are faster, a later mailbox export fills in missing attachments, and the login item's log no longer grows without end.

= 0.5.1 =
The case's name has more room once an agent has read, an attachment that cannot be added is said once, and an update that only adds attachments says so.

= 0.5.0 =
A screen left open picks up new mail and marks it new, attachments Mail downloads later are added, a kept address can start from a day, a Mac can start the site at login, and the screen and its dialogs are finished.

= 0.4.0 =
Each paper of a New York case says what kind it is, the list can be kept to one kind, and search is quicker. Pages already read are prepared for the quicker search a few at a time on the site's next loads, and are searched as before until then.

= 0.3.0 =
A ninth tool lists the court's orders with the notices of entry the court's Document List ties to them.

= 0.2.5 =
A paper the folder lacks is no longer called unknown when a copy of it came attached to the case's mail.

= 0.2.4 =
Fixes for work cut short: a message half added is finished when added again, a correction survives a reading that stops, and one bad PDF no longer holds up its folder.

= 0.2.3 =
The plugin's links and its security address are at lexbunker.org.

= 0.2.2 =
Fixes a case getting the same message twice when it was opened and chosen at once. Stop keeping asks first.

= 0.2.1 =
A case can refuse mail that names chosen addresses, mail can be counted by address, and a message without a Message-ID is known to be in the case once added.

= 0.2.0 =
Mail attachments are kept, the Kept addresses view, search with counts and filters, finding mail by a person's name, Help, and accessibility work.

= 0.1.1 =
Exact-phrase search, transcripts with doubled text read properly, and a screen finished for large cases. Papers are read again once after updating.

= 0.1.0 =
First version.

== Changelog ==

= 0.7.2 =
* The readme is reworded in plainer, whole sentences.
* The readme counts the three things in its list, where it said two, and its first install step says to download the zip and then upload it.

= 0.7.1 =
* The plugin's description says every page is searched, scans included, and the readme says near the top that scanned pages are read with OCR for you, with nothing else to install.
* For development: the screen's tests run on four runners in about a third of the time, and two of them no longer fail by chance.

= 0.7.0 =
* New: a folder that holds the papers of more than one case, as Downloads does, asks which case to add, and reads only the PDFs whose NYSCEF names carry its index number, with its Document List; `wp lexbunker import <folder> --number=<index number>` does the same, and `--all` reads every PDF under the folder as one case.
* New: the foot of the list says how many papers NYSCEF's Document List names that the case's folder lacks, and lists them; `wp lexbunker missing` and `GET /missing` say the same.
* New: the Trial set tool and `wp lexbunker trial` list each trial exhibit list with its exhibits, the page of each and the paper each is tied to.
* The Trial set groups statements of net worth by the party each is for when the court's Document List says so.
* A case name or number that two cases share no longer finds the first of them: an agent's tools ask which, by id.
* The first visit has Help and Text and colours, its screen is the page's main landmark, and Help reads true before a case exists.
* The − and + buttons of Text and colours keep the keyboard at the end of their range, so that Escape closes the control and not the words pane.

= 0.6.1 =
* Security: deactivating or deleting LexBunker removes the application password "Connect an agent…" made, since its limit to the agent's tools works only while the plugin is on.
* Security: the routes that change a page's words, put them back or fill them in with OCR refuse an application password.
* A PDF that came with a message is no longer taken for the court's Document List or docket.
* Reading a scanned page with the host's own OCR no longer stops with an error during the screen's import.
* Removing a case is refused while its folder is being read, and now also clears what an agent read of it.

= 0.6.0 =
* Security: the application password "Connect an agent…" makes now reaches the MCP tools and nothing else; every other REST route refuses it, and XML-RPC refuses to sign it in.
* New: a tenth tool, `lexbunker-trial`, and `wp lexbunker trial <case>` list the Trial set, and "Add to Trial set" or "Take out of Trial set" beside a paper's kind changes it.
* New: "Text and colours…" in the More menu sets the screen's colours, text size and line length, kept in the browser.
* New: "Remove this case…" in the More menu takes a case off the site, leaving its PDFs, folder and Apple Mail where they are.
* New: "Turn off live updates" in the More menu holds the screen's self-updating lines still.
* Each pane of the screen opens with a heading, and the list's is on screen.
* A correction set aside by a new reading of its page can be put back.
* Errors say what to do, in plain words.
* "Connect an agent…" asks before ending settings made before.
* The slots beside the mark sweep for two passes, then stay still.

= 0.5.2 =
* Search, the list of papers and the tools that list them are faster, with the same answers.
* An Update from a later mailbox export gives a message the attachment an earlier export lacked.
* An attachment that cannot be written is said once, and tried again only when Mail has something new of its message.
* The login item's log is cut to its newest 64 KB once it grows past 256 KB.

= 0.5.1 =
* The case's name in the bar has more room once an agent has read something.
* An attachment that cannot be added is said once, and tried again only when Mail has something new of its message.
* An automatic update that only adds attachments says so in the status bar.
* New: `wp lexbunker mail <case> --unkeep=<address>` stops keeping an address.

= 0.5.0 =
* New: a screen left open picks up new mail for the kept addresses, counts it on the Mail button and marks each message new until it is opened.
* New: attachments Apple Mail downloads after a message was added are added by the next update.
* New: a kept address can start from a day, in Kept addresses or with `wp lexbunker mail --keep=<address> --since=<day>`; `--kept` lists them.
* New: on a Mac, a site served by `php -S` can start when the Mac starts, from the More menu, which says whether it does.
* The More menu and Help say which version this is.
* The bar, the list's rows, the line under the open paper, the words pane's Text control and every dialog are tidied, at every width.

= 0.4.0 =
* New: every numbered paper of a New York case says what kind it is (an order, a notice of entry, proof of service and so on) from the court's Document List; the list can be kept to one kind, search and the timeline take a `paper_kind` filter, and a person can set a paper's kind at the screen or with `wp lexbunker kind`.
* Search is quicker in a large case and finds a word broken at a line's end in more places; case-status asks the database far less in a case with mail.
* Every control a pointer presses is 44 by 44 pixels or more, and the Mail dialog and narrow windows are tidied.

= 0.3.0 =
* New: the orders tool and `wp lexbunker orders` list each order of the court with the notices of entry the court's Document List puts under its motion, and say what was looked in when there is none.

= 0.2.5 =
* Asking for a paper number the folder lacks now names a copy attached to one of the case's messages, and the file to read it by.

= 0.2.4 =
* A message whose adding ended early is offered again and finished, with no second copy of its PDFs.
* A paper read again keeps a corrected page when the reading stops half way.
* A PDF that ends two requests is set aside as not opened, so the rest of its folder is read.
* The Mail dialog does one thing at a time, and work begun for one case never reaches another.
* Smaller fixes where a late answer met a screen that had moved on.

= 0.2.3 =
* The plugin's page, its author's page and the address for security reports are at lexbunker.org.

= 0.2.2 =
* Opening and choosing a case at once no longer adds its new mail twice.
* Stop keeping asks first, and says the messages already added stay.

= 0.2.1 =
* A case can refuse mail that names chosen addresses or domains, however it comes in. Set it in Kept addresses or with `wp lexbunker mail --never`.
* `wp lexbunker mail --by-address` counts found mail by each address.
* A message Mail's index gives no Message-ID shows as in the case once added.
* CI and the release check that the docs match the code.

= 0.2.0 =
* Attachments that came with mail are kept with their message.
* Kept addresses has a view of its own. `wp lexbunker mail --update` brings a case's mail up to date.
* Search gives counts, pages through results, lists the papers and filters by kind, dates or paper.
* The emails tool finds mail by a person's name and subject.
* Papers read by an older version are read again; Help in the More menu; accessibility work throughout.

= 0.1.1 =
* Search finds quoted words as an exact phrase, ranks by closeness and shows the passage around the match.
* Transcripts with a doubled text layer are read once and cited by page and line.
* A missing document number answers with what the case knows of it; an attachment that was not kept says why.
* The screen is finished for large cases.

= 0.1.0 =
* First version: the file explorer, the import, mail chosen from Apple Mail, and eight MCP tools.
