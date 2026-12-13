# Contributing

Thank you for looking. A few rules keep the plugin calm for the tired reader it is for.

- Use invented data only. No real names, case numbers, courts, addresses or amounts in code, tests, fixtures, screenshots or commit messages.
- One concern per commit, with a conventional subject (`fix(mail): ...`) and a short body saying why.
- Run `composer phpcs` and `php bin/test-updates.php` before you push, and the checks in `bin/` that touch what you changed.
- Every size, delay and threshold is a named constant. Comments describe the code as it is, not its history.
- Pages are built to WCAG 2.2 AAA; `docs/accessibility.md` says where each criterion stands.

Issues and ideas are welcome. Pull requests from outside the project wait until a contributor agreement is in place, so please open an issue first and describe the change there. Report security problems as `SECURITY.md` says.
