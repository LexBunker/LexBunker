_Generated from the code by `node bin/docs.mjs`. To change this page, change the comment in the code and run it again._

# includes/updates.php

Updates from the plugin's GitHub releases, for a site that did not get the
plugin from WordPress.org. Twice a day at most, the Plugins screen asks
GitHub's public API which release is newest and, when it is newer than
this one, offers it like any other update. The one request carries no
site address, no account and no list of what is installed; its answer is
kept for twelve hours, and when it fails the plugin says nothing and tries
again later.

`define( 'LEXBUNKER_NO_UPDATE_CHECK', true );` in wp-config.php, or the
`lexbunker_check_for_updates` filter returning false, turns it off.

## Constants

### LEXBUNKER_UPDATE_ASSET

```php
const LEXBUNKER_UPDATE_ASSET = 'lexbunker.zip';
```

The name of the release asset every release carries, so the newest release's zip is found by name.

### LEXBUNKER_UPDATE_SLUG

```php
const LEXBUNKER_UPDATE_SLUG = 'lexbunker';
```

The plugin's folder name on a site, which is the slug an update is looked for under.

### LEXBUNKER_UPDATE_KEY

```php
const LEXBUNKER_UPDATE_KEY = 'lexbunker_latest_release';
```

The name the answer is kept under.

### LEXBUNKER_UPDATE_KEPT

```php
const LEXBUNKER_UPDATE_KEPT = 12 * HOUR_IN_SECONDS;
```

How long an answer is kept before GitHub is asked again.

### LEXBUNKER_UPDATE_RETRY

```php
const LEXBUNKER_UPDATE_RETRY = HOUR_IN_SECONDS;
```

How long a failed ask is remembered, so a site GitHub cannot be reached from does not try on every screen.

### LEXBUNKER_UPDATE_TIMEOUT

```php
const LEXBUNKER_UPDATE_TIMEOUT = 5;
```

How long the ask may take, in seconds.

### LEXBUNKER_COMMIT_SHORT

```php
const LEXBUNKER_COMMIT_SHORT = 7;
```

How many characters of a commit name it on screen, as `git rev-parse --short` does.

### LEXBUNKER_GIT_FILE_MAX

```php
const LEXBUNKER_GIT_FILE_MAX = 1048576;
```

The most bytes read of one file git keeps: HEAD, a ref and a worktree's .git are one line; packed-refs is a line for each branch and tag.

## Hooks

### lexbunker_check_for_updates

```php
apply_filters( 'lexbunker_check_for_updates', true )
```

Whether the Plugins screen may ask GitHub for the newest release.

- `bool $on`: True unless the site turned the check off.

## Functions

### lexbunker_update_check_enabled()

```php
function lexbunker_update_check_enabled(): bool
```

Whether the update check is on: the repository is named and the site has not turned it off.

- Returns `bool`

### lexbunker_latest_release()

```php
function lexbunker_latest_release(): ?array
```

The newest release, from the kept answer or from GitHub.

- Returns `array{version: string, url: string, package: string, notes: string}|null`: Null when there is none to offer.

### lexbunker_parse_release()

```php
function lexbunker_parse_release( $body ): ?array
```

What a release is, from GitHub's answer: its version, its page, the zip to
install and the notes. A release with no zip of the expected name, or whose
zip is not on GitHub under this repository, is not offered.

- `mixed $body`: GitHub's answer, decoded.
- Returns `array{version: string, url: string, package: string, notes: string}|null`

### lexbunker_offer_update()

```php
function lexbunker_offer_update( $transient )
```

Adds the newest release to what the Plugins screen is told, when it is
newer than this one.

- `mixed $transient`: What WordPress knows of plugin updates.
- Returns `mixed`: The same, with this plugin's entry added.

### lexbunker_describe_update()

```php
function lexbunker_describe_update( $result, $action, $args )
```

Answers "View details" for this plugin with the release's notes.

- `mixed $result`: The answer so far; false when nothing has answered.
- `string $action`: What is asked; only `plugin_information` is answered.
- `mixed $args`: The request; its `slug` says which plugin.
- Returns `mixed`: The plugin's details, or $result untouched for any other plugin.

### lexbunker_version_line()

```php
function lexbunker_version_line(): string
```

The line that says which LexBunker this is, as the foot of the More menu
and of Help show it: the version, and the short commit when the plugin
runs from a git checkout, so someone running it from source can tell
which code is live.

- Returns `string`

### lexbunker_commit()

```php
function lexbunker_commit( string $root ): string
```

The short commit a git checkout of the plugin is at, read from the files
git keeps in the plugin's own .git: no git command is run, and no folder
above the plugin is looked at, so a release kept inside a site's own
repository does not take that repository's commit. A .git is a folder, or
in a worktree a file naming the folder that holds its HEAD; the branch
HEAD names is a file of its own or a line of packed-refs.

- `string $root`: The plugin's folder.
- Returns `string`: Seven hex characters, or empty when there is no .git, as in a release, or anything in it is missing or not as git writes it.

### lexbunker_short_commit()

```php
function lexbunker_short_commit( string $name ): string
```

The first characters of a commit's name, when it is one.

- `string $name`: What a ref or HEAD holds.
- Returns `string`: The short commit, or empty when the name is not 40 or 64 hex characters.

### lexbunker_git_file()

```php
function lexbunker_git_file( string $path ): string
```

One of the small files git keeps, as text.

- `string $path`: The file.
- Returns `string`: What it holds, or empty when it is not a readable file or is larger than one of git's would be.

