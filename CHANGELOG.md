# Changelog

The package follows [Semantic Versioning](https://semver.org/) on its own 1.x release line, independent of the PRADO version.

## [Unreleased]

### Added
- The PRADO email subsystem as a package, namespace `Prado\Email`. The baseline is the head of pradosoft/prado#1524 (issue #760), `8d421cbd9`.
- `Prado\Email\Log\TEmailLogRouteBehavior` and `TEmailModuleLogRoute` send the messages of a `TEmailLogRoute` through a `TEmailModule`. They replace `TEmailLogRoute.EmailModuleID` of #1524.
- `composer.json` `extra.prado`: the module class (`<module id="pradosoft/prado-email" />`), the class map, and the message files. The three visitor messages of `TEmailService` are in `config/visitor-messages.txt` with French, Indonesian, and Chinese translations.
- `TEmailMessage::addAlternative()`, `getAlternatives()`, and `setAlternatives()` add the content in other formats, such as `text/calendar; method=REQUEST` for an invitation (RFC 6047), as `TEmailAlternative` objects. `TEmailMimeBuilder` writes them in the `multipart/alternative` after the Text and the Html, and `TDbEmailStore` keeps them for a queued email.
- `TEmailBounceTask` and `email/bounce` record the spam complaints that a feedback loop reports by email (RFC 5965). `TEmailBounceParser::parseComplaint()` reads a report into a `TEmailComplaint`, and `TEmailModule::processComplaintMessage()` suppresses the address. A report can be forged, so it counts only for an email with one recipient and when it names that recipient or nobody (#3).

### Changed from #1524
- `TEmail` is renamed `TEmailMessage`. No alias is kept; the class never shipped.
- `TEmailBody` extends PRADO's `TDocumentPage`. `renderEmail()` calls `renderDocument()`. `publishEmailFile()` is removed: the `Attachment` style is in `publishDocumentFile()`, and every control publishes through `publishFilePath()`.
- `TEmailPublishStyle` extends `TDocumentPublishStyle`; the `URL` style is spelled `Url`.
- `TEmailBodyTemplate` keeps only the `Email.` directive split.
- The CSS inliner and the HTML-to-text converter are PRADO's `TStyleSheetInliner` and `THtmlToText`.
- The `emailbody_absoluteurl_required` and `emailbody_control_unsupported` messages are PRADO's `documentpage_*` messages.

### Breaking (audit of 34db597)
- `TEmailModule.ServiceUrl` is required when the module has a `<service>`: `init()` throws `emailmodule_serviceurl_required` without it, in a web request too, where the URLs were built from the request before (ADV-1).
- `TDbEmailStore` no longer records a bounce on the only recipient of an email when the bounce names another address, and it suppresses an address after permanent bounces from `BounceThreshold` different emails, 2 by default; `BounceThreshold="1"` restores suppression on the first bounce (ADV-4).

### Known limits
- A bounce is matched by its Message-ID and recipient, which a recipient of the email can forge for a co-recipient; `BounceThreshold` limits the effect. Per-recipient VERP Return-Paths, which would authenticate a bounce, are left for a later release.

### Fixed
- A value that ends with a line feed is refused where the line feed would reach a header, the EHLO command, or a table name: `TEmailMessage` `Charset`, `MessageId`, `TrackingId`, and the header names of `setHeader()`, the MIME type and content ID of `TEmailFile`, `TEmailModule.MessageIdDomain`, `TSmtpTransport.LocalDomain`, and `TDbEmailStore.TablePrefix`. In the `Charset` it ended the headers of the email early.
- A bounce from an address that the recipient's server forwarded to is recorded on the recipient, which the DSN names in `Original-Recipient` (`TEmailBounce::getOriginalRecipient()`) (#5).
- `TEmailBounceParser` reads the plain-text bounces of qmail (#6).
- An email is no longer sent twice when a queue run outlasts `TDbEmailStore.ClaimTimeout`: `TEmailModule::sendQueued()` renews the claim of each email before it sends it (`IEmailStore::renewClaim()`) and skips one that another process took over, and `markFailed()` changes nothing once the claim is lost. One delivery that itself takes longer than `ClaimTimeout` can still be repeated.

### Fixed (audit of 34db597)
- ADV-1: tracking URLs are built only from `TEmailModule.ServiceUrl`; the Host header of a request no longer reaches an email.
- ADV-2: `TEmailBounceParser` scans parts by offset with limits on parts (100), nesting (5), and recipients (100), and `TEmailBounceTask` marks a message seen before it parses it, skips a message that fails, and fetches at most `MaxMessageSize` bytes (1 MiB).
- ADV-3: `TEmailSocketConnection::startTls()` refuses a server that sent data before the handshake (`emailconnection_starttls_plaintext`).
- ADV-4: a bounce is recorded only on a recipient it names, and an address is suppressed after permanent bounces from `TDbEmailStore.BounceThreshold` different emails (2); the single-recipient fallback is removed.
- ADV-5: `TShellEmailAction` escapes terminal control characters in the subjects, headers, bodies, and bounces it prints (`TShellEmailAction::escape()`).
- ADV-6: `TEmailMessage::finalize()` turns CR, LF, and NUL in the Subject into spaces, and `TDbEmailStore::claimEmails()` marks a row it cannot rebuild Failed and goes on.
- I-1: `TDbEmailStore` fits every free-text value to its column (invalid UTF-8 to U+FFFD, NUL removed, cut to whole characters) so PostgreSQL and MySQL accept it; `display_name` is a TEXT column.
- I-2: an email with only Bcc recipients is sent.
- I-3: a queued email is rebuilt as final (`TEmailMessage::markFinal()`), so its placeholders are not replaced again.
- I-4: `TEmailService` answers an array query parameter as an unknown request instead of failing.
- I-5: `TEmailMimeBuilder` encodes a Subject or display name with a word over 76 characters or a "=?" sequence as encoded-words, and throws `emailmimebuilder_header_too_long` for a custom header line over 998; `TEmailAddress` rejects an address that is not a dot-atom at a valid domain or that exceeds the RFC 5321 lengths.
- I-6: `TEmailSocketConnection.ReplyTimeout` bounds the whole reply (4 × `Timeout` by default, `emailconnection_reply_timeout`), and `TSmtpTransport` and `TImapMailbox` take it as a property and as the `replytimeout` DSN query.
- I-7: a queued email stores the content of its files, so a file whose path is gone at delivery is still sent; a retried email does the same.
