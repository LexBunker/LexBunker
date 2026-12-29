# LexBunker

A court case's papers in one place: browse the files, search every page, scans included, and let an agent read them over MCP. Scanned pages are read with OCR for you, with nothing else to install, so they can be searched and cited like the rest. A WordPress plugin; the papers stay in your folder, and the only request it makes is a check with GitHub for a new release. More at [lexbunker.org](https://lexbunker.org).

## Install

Download [lexbunker.zip](https://github.com/LexBunker/LexBunker/releases/latest/download/lexbunker.zip) from the latest release, then on your WordPress site choose Plugins, Add New Plugin, Upload Plugin, and activate it. The Plugins screen offers each later release as an update. It needs WordPress 7.2 and PHP 8.4.

## Build

You need PHP 8.4 or later, Composer, Node 20 or later, and `zip`.

```sh
composer install
npm ci
npm run zip          # build/lexbunker-<version>.zip and build/lexbunker.zip
```

The zip holds only what runs: `lexbunker/` with the plugin's PHP, assets, the OCR engine and Composer's packages without the development ones.

## Test

```sh
composer phpcs                 # WordPress coding standard
php bin/test-updates.php       # the update check, without WordPress
```

`bin/scorecard.mjs` runs the whole plugin in a throwaway WordPress and Chrome; see `bin/` for the other checks.

## Cut a release

1. Change the version in four places so they agree: `Version` in the header of `lexbunker.php`, `LEXBUNKER_VERSION` in the same file, `Stable tag` in `readme.txt`, and `version` in `package.json`. `npm run zip` stops when they differ.
2. Add the version's entry to `CHANGELOG.md` and `readme.txt`.
3. Commit, then tag and push the tag:

   ```sh
   git tag v0.1.1
   git push origin main v0.1.1
   ```

The release workflow builds the zip and attaches `lexbunker-<version>.zip` and `lexbunker.zip` to a GitHub Release with generated notes. It refuses a tag that does not match the plugin's version.

## Privacy

The plugin makes one outside request: the check for a newer release, to GitHub's public API, at most every twelve hours, carrying no site address. `readme.txt` says exactly what; `define( 'LEXBUNKER_NO_UPDATE_CHECK', true );` turns it off.

## License

GPL-2.0-or-later. See `LICENSE`.
