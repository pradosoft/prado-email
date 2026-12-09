# CLAUDE.md

This file provides guidance to Agents when working with code in this repository.

## What This Is

**prado-email** is the email subsystem of the [PRADO framework](https://github.com/pradosoft/prado) as a Composer package (`pradosoft/prado-email`, type `prado4-extension`). All source lives under `src/` (PSR-4 namespace `Prado\`, classes in `Prado\Email`). Tests mirror it under `tests/unit/`. Next release: **1.0.0**. The package has its own 1.x release line, independent of the PRADO version.

The code comes from pradosoft/prado#1524 (issue #760), which built the subsystem as `framework/Email` and never merged. PRADO 4.4 keeps the generic parts: `TDocumentPage` (templates without a page service), `TStyleSheetInliner`, and `THtmlToText`.

## Commands

```bash
vendor/bin/php-cs-fixer fix --dry-run           # code style check
vendor/bin/php-cs-fixer fix                     # code style fix
vendor/bin/phpstan analyse --memory-limit=1G    # static analysis
XDEBUG_MODE=off composer unittest               # unit tests (SQLite)
XDEBUG_MODE=off composer db-pgsql               # store tests on PostgreSQL
XDEBUG_MODE=off composer db-mysql               # store tests on MySQL
```

### Full Check (required before git commit)

1. `find src -name '*.php' -exec php -l {} \;`
2. `vendor/bin/php-cs-fixer fix --dry-run`
3. `vendor/bin/phpstan analyse --memory-limit=1G`
4. `XDEBUG_MODE=off composer unittest`

> **Never add or change phpunit command options.** To test one class, add `--filter <name>`.

## Dependency on PRADO

`composer.json` requires `pradosoft/prado` `^4.4@dev`. Until PRADO's `TDocumentPage` change merges, a path repository points at a checkout of the PRADO branch `claude/document-page` (`../prado.master-new/.claude/worktrees/inspiring-joliot-97a87e`), installed as `4.4.x-dev`. CI checks out PRADO master into `../prado` and points the path repository there.

Two features need a later PRADO change (PRADO PR B):

| Feature | PRADO API | Without it |
|---|---|---|
| `TEmailModule.WakeCron` | `TDbCronManager::addSystemTask()` | the wake logs a warning; the scheduled queue task delivers; `phpstan.neon.dist` ignores the undefined method |
| `TEmailLogRouteBehavior`, `TEmailModuleLogRoute` on a route's `processLogs()`/`init()` | `TEmailLogRoute` raising `dySendLogMessage`, `dyRequireSentFrom` | the route sends with `mail()` |

The tests of these features skip with a message naming PRADO 4.4.0.

## Architecture

| Directory | Classes |
|---|---|
| `src/Email/` | `TEmailModule` (create, send, events, `<transport>`, `<service>`, `<emails>`), `TEmailMessage`, `TEmailAddress`, `TEmailFile`, `TEmailConfiguration`, `TEmailService`, `TEmailApplicationBehavior`, enums and event parameters |
| `UI/` | `TEmailBody extends TDocumentPage`, `TEmailBodyTemplate`, `TEmailPublishStyle extends TDocumentPublishStyle`; `WebControls/` email controls |
| `Mime/` | `TEmailMimeBuilder` |
| `Net/` | `TEmailSocketConnection`, `TEmailEncryption` |
| `Transport/` | `IEmailTransport`, `TSmtpTransport`, `TMailTransport`, `TFileTransport` |
| `Store/` | `IEmailStore`, `TDbEmailStore` |
| `Bounce/`, `Mailbox/` | `TEmailBounceParser`, `TImapMailbox` |
| `Cron/`, `Shell/` | queue, cleanup, and bounce tasks; `TShellEmailAction` |
| `Log/` | `TEmailLogRouteBehavior`, `TEmailModuleLogRoute` |

`composer.json` `extra.prado` declares `bootstrap` (`TEmailModule`, so `<module id="pradosoft/prado-email" />` works), `error-messages` (`config/messages.txt`, `config/visitor-messages.txt`), and `class-map` (`config/classes.json`). The visitor messages have `-fr`, `-id`, and `-zh` files; `TException::addMessageFile()` replaces a file with its language variant, so the visitor keys are in their own file.

`agents/src/Email/INDEX.md` holds the send flow, extension seams, and conventions.

## Important Rules

- PRADO's `CLAUDE.md` rules apply: tabs, `if` blocks, tight docblocks, Uniform Access Principle, no `mb_*` or `iconv*` calls, documentation style.
- **`config/classes.json`** gets an entry for every new class; `PackageClassMapTest` checks it.
- **`config/messages.txt`** gets every new exception code; `PackageMessagesTest` checks both directions. A code thrown as `THttpException` goes in `config/visitor-messages.txt` and its translations.
- **`@since`**: `1.0.0` for the classes of the first release; the next package release for new methods.
- **Tests** use `Prado\Test\Unit\Email\` (`tests/unit/Email/`) and PRADO's harness (`Prado\Test\Unit\` → `vendor/pradosoft/prado/tests/unit/`). A test that creates a `TEmailModule` uses `TEmailModuleCleanupTrait`.
- **Never** run `rm` on any path without developer approval, except to clean up prior work.
