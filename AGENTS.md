# prado-email Agent Guidelines

`prado-email` is the PRADO email subsystem as a Composer package, namespace `Prado\Email` under the PSR-4 root `Prado\` (`src/`). `CLAUDE.md` holds the commands, the full check, and the architecture; `agents/` holds the working knowledge.

## Build, Lint, and Test Commands

- **Unit tests**: `XDEBUG_MODE=off composer unittest`. Filter with `vendor/bin/phpunit --testsuite unit --filter <function|class>`.
- **Store on servers**: `composer db-pgsql`, `composer db-mysql` (database `prado_email_unitest`, which CI creates; skipped when the server or the database is missing).
- **PHPStan**: `vendor/bin/phpstan analyse --memory-limit=1G`.
- **PHP CS Fixer**: `vendor/bin/php-cs-fixer fix --dry-run` (check), `vendor/bin/php-cs-fixer fix` (apply).
- A **full check** is, in order: `php -l` → php-cs-fixer → PHPStan → `unittest`. All pass before a commit.
- phpunit options may be added or changed, such as `--filter <name>` or `--display-skipped`.

## Code Style

PRADO's style: tabs, Unix line endings, PSR-12, `if` with a block, `_camelCase` properties, `TPascalCase` classes, tight docblocks with one descriptive sentence, `@since 1.0.0` for the package's classes and the next package release for new methods. American English; present tense; no antithesis or em-dash asides. Add a `config/classes.json` entry with every new class and a `config/messages.txt` key with every new exception code.
