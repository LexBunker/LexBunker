_Generated from the code by `node bin/docs.mjs`. To change this page, change the comment in the code and run it again._

# lexbunker.php

The whole plugin does two things. It keeps a record of the PDFs in a case
folder (includes/record.php, read.php, kind.php, nyscef.php, pacer.php, list.php,
transcript.php, import.php, ocr.php, words.php) and of the mail a person
adds to the case from Apple Mail (includes/mail.php, mail-store.php,
mime.php), and it shows that record
two ways: to a person as a file explorer (includes/explorer.php) and to
an agent as MCP tools (includes/tools.php, mail-tools.php, orders.php, trial.php), which
includes/connect.php helps an agent reach and includes/reads.php keeps a
line of, so a person sees what the agent has read, and includes/presence.php
keeps in the Presence API plugin whether it is reading right now. The
command line asks the same questions the tools answer (includes/class-lexbunker-cli.php,
`wp lexbunker`), and includes/doctor.php says what the host can do. A
feature that serves none of these does not belong here.

## Constants

### LEXBUNKER_VERSION

```php
const LEXBUNKER_VERSION = '0.7.2';
```

The plugin's version, which the MCP server also gives as its own.

### LEXBUNKER_FILE

```php
const LEXBUNKER_FILE = __FILE__;
```

The plugin's main file, from which its folder and the addresses of its assets are found.

