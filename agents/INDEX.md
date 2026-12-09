# prado-email — Working Knowledge

### Directories
**`prado-email`** / [src/Email](./src/Email/INDEX.md)

## Purpose

The PRADO email subsystem as the Composer package `pradosoft/prado-email`, namespace `Prado\Email`, from pradosoft/prado#1524 (issue #760). It requires PRADO 4.4 for `TDocumentPage`, `TStyleSheetInliner`, and `THtmlToText`.

## Layout

| Path | Contents |
|---|---|
| [`src/Email/`](./src/Email/INDEX.md) | the subsystem |
| `config/` | `classes.json`, `messages.txt`, `visitor-messages*.txt` |
| `tests/unit/Email/` | unit tests; `Store/Db/` for MySQL and PostgreSQL |
| `tests/unit/Package*Test.php` | the class map and message files |

## How it integrates

`composer.json` → `extra.prado`, which PRADO's `TApplicationConfiguration` reads from every installed package:

- `bootstrap`: `Prado\Email\TEmailModule`, the class of `<module id="pradosoft/prado-email" />`.
- `class-map`: `config/classes.json`, the short names.
- `error-messages`: `config/messages.txt` and `config/visitor-messages.txt`.

The test bootstrap registers the class map and message files itself, since the package under test is the root package.
