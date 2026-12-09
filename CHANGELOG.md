# Changelog

The package follows [Semantic Versioning](https://semver.org/) on its own 1.x release line, independent of the PRADO version.

## [Unreleased]

### Added
- The PRADO email subsystem as a package, namespace `Prado\Email`. The baseline is the head of pradosoft/prado#1524 (issue #760), `8d421cbd9`.
- `Prado\Email\Log\TEmailLogRouteBehavior` and `TEmailModuleLogRoute` send the messages of a `TEmailLogRoute` through a `TEmailModule`. They replace `TEmailLogRoute.EmailModuleID` of #1524.
- `composer.json` `extra.prado`: the module class (`<module id="pradosoft/prado-email" />`), the class map, and the message files. The three visitor messages of `TEmailService` are in `config/visitor-messages.txt` with French, Indonesian, and Chinese translations.

### Changed from #1524
- `TEmail` is renamed `TEmailMessage`. No alias is kept; the class never shipped.
- `TEmailBody` extends PRADO's `TDocumentPage`. `renderEmail()` calls `renderDocument()`. `publishEmailFile()` is removed: the `Attachment` style is in `publishDocumentFile()`, and every control publishes through `publishFilePath()`.
- `TEmailPublishStyle` extends `TDocumentPublishStyle`; the `URL` style is spelled `Url`.
- `TEmailBodyTemplate` keeps only the `Email.` directive split.
- The CSS inliner and the HTML-to-text converter are PRADO's `TStyleSheetInliner` and `THtmlToText`.
- The `emailbody_absoluteurl_required` and `emailbody_control_unsupported` messages are PRADO's `documentpage_*` messages.
