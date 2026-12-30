# Working in this repository

For any agent or assistant working here, and a short guide for people too.
What the plugin does is in `README.md` and `readme.txt`; this file is about
working on it well and safely.

This repository is where LexBunker is made. Every change to the plugin lands
here first, through a pull request; anything built on the plugin takes it
from here.

## Layout

- `lexbunker.php`, `includes/`: the plugin. Procedural PHP 8.4, every
  function `lexbunker_…`, one concern per file, WordPress 7.2 or later and
  the Presence API plugin 0.20.0 or later (`Requires Plugins`), whose release
  composer.json pins as a dev package for the checks.
- `assets/`: plain ES modules and CSS, no build step. `explorer.js` and
  `explorer.css` are the one screen; `mail.js`, `reads.js`, `connect.js` and
  the rest are its parts.
- `bin/`: the checks. `scorecard.mjs` runs everything but the tests of the
  screen, in a throwaway WordPress; `a11y-check.mjs`, `reflow-check.mjs` and
  `contrast.mjs` judge a screen; `try.mjs` starts a throwaway site;
  `docs.mjs` writes `docs/`; `pii-scan.mjs` is the privacy scan.
- `tests/screen/`: the tests of the screen that run alone or side by side,
  with Playwright Test: each has a case of its own in a throwaway WordPress.
  Every check of the screen is here but the two accessibility scripts, which
  the scorecard runs; the tests also take the pictures the scorecard's card
  shows.
- `docs/`: written from the comments in the code by `node bin/docs.mjs`,
  except `docs/accessibility.md`, which is the standard and is written by hand.

## Accessibility is the spine

Read `docs/accessibility.md` before touching any screen, control, dialog or
message. The aim is WCAG 2.2 AAA: 7:1 text contrast, 44px targets, reflow at
320px, full keyboard use, real names on every control, no motion. A change
that makes any of these worse is wrong however good it looks, and an
accessibility assertion is never loosened to make a check pass.

## Before a pull request

```sh
composer install && npm ci   # npm ci also turns on the pre-commit hook
composer phpcs
node bin/scorecard.mjs       # several minutes; needs Node 24.18 or later
npm run lint                 # no name used in bin/ or tests/ that is not defined
npm run screen               # about a quarter of an hour; the Chrome on this machine, nothing downloaded
```

`npm run screen -- --grep busy` runs the tests whose names say "busy". A test
that fails leaves a trace in `.screen/`, opened with `npx playwright
show-trace`; `SCREEN_WORKERS=2` runs two at once, each on a WordPress of its
own.

While working, `node bin/scorecard.mjs --only=host` (or `release`,
`wordpress`, `screen`, or several with commas) runs a part of it; the whole
scorecard is still run before a pull request.

The pre-commit hook runs the privacy scan, its tests and the coding standard
on the PHP being committed. After changing a comment the docs are written
from, run `node bin/docs.mjs` and commit what it writes; the scorecard's
`docs-current` check, CI's "Docs match the code" job and the release
workflow all fail otherwise.

## Rules

- **Nothing real.** No person, case, index or document number, court,
  address or amount from a real matter, anywhere: code, comments, tests,
  fixtures, docs, pictures or commit messages. Fixtures are invented (Roe v.
  Roe, `example` domains, the 555 exchange). Everything pushed here is public
  at once.
- **Say "agent".** Text a reader sees never names an AI vendor, product or
  model. WordPress, GitHub and Apple Mail may be named.
- **Words are true.** Every sentence on screen must be true of the code as it
  stands. A number or date comes from the court's stamp or the file's name,
  or it is not shown.
- **No outside requests** beyond the GitHub release check. No accounts,
  analytics or pricing in the plugin.
- **Code** matches the code around it: the WordPress coding standard for PHP,
  plain present-tense comments that explain the code as it is (history goes
  in the commit body).
- **Commits**: one concern each, a conventional subject with a scope
  (`fix(mail): …`, `feat(search): …`, `docs: …`) written as a plain sentence
  about what is now true.

## Releases

`README.md` says how: the version agrees in four places, the changelog gets
its entry, and a `v<version>` tag on `main` makes the release.
