# Email/INDEX.md

### Directories
[prado-email](../../INDEX.md) / src / **`Email`**

## Purpose

Email subsystem of the `pradosoft/prado-email` package (1.0), namespace `Prado\Email`, from pradosoft/prado#1524 (issue #760). One message object, a template body that renders anywhere, transports behind an interface, and a store that logs, queues, tracks, and suppresses.

## Flow

```
$app->createEmail('Order.Shipped')        TEmailModule builds a TEmailMessage whose Body is a TEmailBody
$email->send()                            TEmailModule::sendEmail():
   render         Body sets Html/Text (placeholders stay)
   defaults       module From / ReplyTo / ReturnPath fill gaps
   suppression    store removes suppressed recipients -> TEmailStatus::Suppressed when none is left
   copies         module Cc / Bcc are added
   finalize       placeholders replaced, Message-ID assigned
   onSendEmail    a handler may change or cancel the email
   SendMode       Immediate -> transport now | Deferred -> end of request | Queued -> cron
   onEmailSent / onEmailFailed
```

## Extension seams

A plugin, such as a webhooks package, extends the subsystem without changing it.

| Seam | For |
|---|---|
| `<transport class="...">` implementing `IEmailTransport` | delivery through a mail provider's HTTP API |
| `StoreID` naming an `IEmailStore` module | another kind of storage |
| `<service class="...">`, a `TEmailService` subclass | more tracking-service requests |
| `TEmailBounceTask.MailboxClass`, an `IEmailMailbox` | another bounce mailbox protocol |
| `onAdditionalEmailPaths` | a plugin's own `.email` templates |
| `onSendEmail` (stoppable; `cancel()`) | tag, change, or stop an email |
| `onEmailSent`, `onEmailFailed`, `onBounce`, `onComplaint`, `onOpenEmail`, `onClickEmail`, `onUnsubscribe` | outbound notifications, such as sending a webhook |
| `recordBounce(TEmailBounce)`, `recordComplaint()`, `recordOpen()`, `recordClick()`, `recordUnsubscribe()`, `IEmailStore::findTrackingId($messageId)` | inbound reports, such as a provider's webhook telling of a bounce or a spam complaint |

Every module event is also raised globally with the module as sender: `fxEmailSend`, `fxEmailSent`, `fxEmailFailed`, `fxEmailBounce`, `fxEmailComplaint`, `fxEmailOpen`, `fxEmailClick`, `fxEmailUnsubscribe`, `fxEmailAdditionalPaths`. A globally listening component defines a method of that name; it needs no module ID. `fxEmailSend` is skipped when an `onSendEmail` handler cancelled the email, and its handler may cancel too. The convention follows `TCronModule` (`fxCronTaskStart`, ...).

Provider-specific webhooks are not part of the framework. Their handler maps the provider's payload to the `record*` methods; a provider's own message ID is the plugin's to keep, set by its transport and stored in an `fxEmailSent` handler.

## Classes

- **`TEmailMessage`** — The message: `From`, `Sender`, `ReturnPath`, `To`/`Cc`/`Bcc`/`ReplyTo` (`TEmailAddress[]`), `Subject`, `Html`, `Text`, `Body` (`IEmailBody`), `Files` (`attach()`, `attachData()`, `embed()`), `Alternatives` (`addAlternative()`), `Data` (placeholder values), `List`, `Secure`, `TrackingId`, `MessageId`, tracked links, additional headers (`setHeader()`, `setListUnsubscribe()`), `Status`, `Error`. Without a Text, the Text derives from the Html through `Prado\Web\THtmlToText`. `render()` runs the Body once; `finalize()` replaces placeholders once. `__clone` gives a new TrackingId and MessageId.
- **`TEmailAddress`** — Immutable mailbox, validated on construction; `parse()`, `parseList()` (quote and angle aware), `format()`. IDN domains become ASCII; a non-ASCII local part is rejected.
- **`TEmailFile`** — Immutable attachment or inline file (`withContentId()`); `toArray()`/`fromArray()` for storage.
- **`TEmailAlternative`** — Immutable content in another format, such as `text/calendar`: content, MIME type, and Content-Type parameters, validated on construction (no control or non-ASCII characters, no `multipart` or `message` type); `toArray()`/`fromArray()` for storage.
- **`TEmailModule`** — `createEmail()`, `sendEmail()`, `sendEach()`, `sendDeferred()`, `sendQueued()`, `processBounceMessage()`, `processComplaintMessage()`, `recordBounce()`, `recordComplaint()`, `recordOpen/Click/Unsubscribe()`, `getTrackingUrl()`. Loads `<transport>` (one), `<emails>`, and `<service>` children. `StoreID` names the `IEmailStore` module. Offers the cron tasks through `fxGetCronTaskInfos` and the shell action through `dyRegisterShellAction`.
- **`TEmailConfiguration`** — `<emails>` property rules by email path pattern (`Help/*`); a name is a sub-property path of the body (`MasterClass`, `Email.From`).
- **`TEmailService`** — Serves the tracking ID: `open` (GIF), `click=N` (redirects only to a registered http/https link), `unsubscribe` (GET confirms, POST acts, RFC 8058), or shows the email with a sandboxing CSP.
- **`TEmailEventParameter`**, **`TEmailTrackingEventParameter`** — Parameters of the sending events (stoppable; `cancel()`) and of `onOpenEmail`, `onClickEmail`, `onUnsubscribe`, `onBounce`, `onComplaint`.
- **`TEmailStatus`**, **`TEmailSendMode`** — Enumerables.
- **`IEmailBody`**, **`IEmailMailer`** — What `TEmailMessage` needs from a body and from the module.

## Subdirectories

- **`Mime/`** — `TEmailMimeBuilder`: the one writer of RFC 5322 messages. `alternative(text, related(html, inline files), added alternatives)` inside `mixed` with attachments; quoted-printable text, base64 files and non-text alternatives, RFC 2047 headers, folding at 78.
- **`Net/`** — `TEmailSocketConnection`: CRLF line protocol on `Prado\IO\Socket\TSocketStream` with STARTTLS; every failure is a `TNetworkException`. `TEmailEncryption` enumerable.
- **`Transport/`** — `IEmailTransport` (`send()` throws `TEmailTransportException`, `close()`); `TSmtpTransport` (EHLO, STARTTLS, AUTH PLAIN/LOGIN/XOAUTH2, RSET reuse; `TSmtpException` with the reply code), `TMailTransport` (PHP `mail()`, the default), `TFileTransport` (`.eml` files for development).
- **`Store/`** — `IEmailStore`; `TDbEmailStore` (module on `TDbModule`): tables `email_messages`, `email_recipients`, `email_suppressions`; queue claims by one UPDATE; retries with doubling delay up to `MaxAttempts`; stale claims return after `ClaimTimeout`; a claim belongs to the claimed `TEmailMessage` object (`WeakMap` of tokens), `renewClaim()` runs before each queued send, `markFailed()` needs the claim, and `markSent()` does not. `TEmailSuppressionReason` enumerable.
- **`Bounce/`** — `TEmailBounce`, `TEmailBounceParser` (RFC 3464 DSNs and `X-Failed-Recipients`; `parseComplaint()` reads RFC 5965 feedback reports into `TEmailComplaint`).
- **`Mailbox/`** — `IEmailMailbox`; `TImapMailbox`, a socket IMAP reader for the bounce mailbox (no ext-imap).
- **`Cron/`** — `TEmailQueueTask`, `TEmailCleanupTask`, `TEmailBounceTask` (base `TEmailTask` finds the module).
- **`Shell/`** — `TShellEmailAction`: `email/send`, `log`, `show`, `flush`, `bounce` (reads stdin), `test`.
- **`UI/`** — `TEmailBody` extends PRADO's `TDocumentPage` (renders without a request or a page service; `renderEmail()` calls `renderDocument()`, `processDocument()` sets the email's Html and Text, `publishDocumentFile()` adds `Attachment` → `cid:`; `InlineStyles` defaults to true), `TEmailBodyTemplate` (splits the directive into body and `Email.` properties), `TEmailPublishStyle` (extends `TDocumentPublishStyle` with `Attachment`). Every control and template publishes through the page (`TControl::publishFilePath()`), so a master layout or nested template control follows the PublishStyle.
- **`Log/`** — `TEmailLogRouteBehavior` (`EmailModuleID`): on a `Prado\Util\Log\TEmailLogRoute`, `dySendLogMessage()` sends one `TEmailMessage` per address through the module and returns true; `dyRequireSentFrom()` returns false, so the module's From applies. Attach per route or by `AttachToClass`. `TEmailModuleLogRoute` is a route whose `EmailModuleID` attaches the behavior to itself. The route raises both events from PRADO 4.4.0 (pradosoft/prado#1736).
- **`UI/WebControls/`** — `TEmailTrackerImage`, `TEmailViewLink`, `TEmailTrackedLink`, `TEmailButton`, `TEmailUnsubscribeLink`, `TEmailPreheader`, `TEmailImage`, `TEmailAttachment`; shared `TEmailControlTrait`.

## Conventions and gotchas

- **Names:** `TEmailMessage` is the message; `TEmailBody` is the template control; `getBody()` returns the body object; the content strings are `getHtml()` and `getText()`.
- **Precedence of email properties:** `<emails>` rules (at creation) < template `Email.` directive (at creation) < application code before `send()` < body code during render. Module `From`/`ReplyTo`/`ReturnPath` only fill gaps.
- **Placeholders:** `{{KEY}}` is HTML encoded in Html, raw in Text, Subject, and headers, URL encoded in tracked links; `{{{KEY}}}` is raw. A value is not searched again, so user-written text enters an email as a Data value. Alternatives and files are not searched: their formats have their own escaping, so an alternative that differs by recipient needs one email per recipient instead of `sendEach()`.
- **Tracking URLs** hold `{{email:tracking-id}}` until `finalize()`. A template rendered once and sent with `sendEach()` gives each recipient their own URLs, TrackingId, and Message-ID.
- **One email, one status:** an email that was sent cannot be sent again; send a clone.
- **Suppression:** an unsubscribe suppresses (address, `List`) and needs one To address; an email without a `List` is transactional and ignores unsubscribes. A bounce is recorded only when its Message-ID matches a stored email and its recipient is a recipient of that email; there is no fallback to the only recipient, since a forwarding alias and a forger look alike (audit ADV-4). An address is suppressed for every email when it has permanent bounces from `TDbEmailStore.BounceThreshold` different emails (2). The threshold is the smallest break that stops a co-recipient from forging a bounce from the one email it saw; the trade-off is one more email to a dead address. Known limit: a bounce is not authenticated; per-recipient VERP Return-Paths would do that and are left for a later release. `BounceThreshold="1"` restores suppression on the first bounce. A spam complaint read from a message suppresses at once, so `processComplaintMessage()` records it only for an email with one recipient, when the report names that recipient or nobody; `recordComplaint()` is for a source the application trusts.
- **Cron wake:** when an email is left queued (Queued mode, or a transient failure), `signalQueue($time)` adds a self-removing `TEmailQueueTask` named `emailqueue-wake-<time>` through `TDbCronManager::addSystemTask()`, which signals cron's wake transport. `WakeCron="false"` turns it off; `CronID` names the cron module. `addSystemTask()` is not gated by the current user's permissions, so a guest's request wakes cron; the task has no UserName and runs as cron's default user, like the scheduled queue task. One name per second: cron keeps one task for all the requests of that second, and it delivers every due email. Cron removes the task when its run starts, so within one request a later email of the same second gets the task of the next second, which cannot have read the queue yet. When cron cannot add the task the send still succeeds and the email waits for the scheduled queue task. `addSystemTask()` is part of PRADO 4.4.0 (pradosoft/prado#1736).
- **ServiceUrl:** a module with a `<service>` requires `TEmailModule.ServiceUrl`, and `init()` throws without it. Every tracking URL starts with it, in a web request too; it is never taken from the request, whose Host header a visitor controls (audit ADV-1). A TrustedHosts list would keep request-derived URLs and was not chosen. Outside a web request the body also needs `AbsoluteUrl` for the `Url` publish style.
- **Bounce formats:** a DSN, then `X-Failed-Recipients`, then the qmail-send format (QSBMF). A free-form bounce has no format to rely on and is not read. `TEmailBounce::getOriginalRecipient()` is the address the email was sent to; the store tries it after the final recipient. It is an address the bounce names, so ADV-4 holds.
- **Stored alternatives:** in the `data` column under `alternatives`, with base64 content; a row without the key has none, and damaged content marks the row Failed.
- **Stored values:** `TDbEmailStore::fitText()` scrubs invalid UTF-8 to U+FFFD, removes NUL, and cuts to whole characters at the column length (`COLUMN_LENGTHS`), so PostgreSQL and strict MySQL accept every value and MySQL without strict mode cuts nothing mid-character (I-1). Content columns are fitted only for a UTF-8 email. A queued email stores its files' content, so the row grows by the file sizes (I-7); a row that cannot be rebuilt is marked Failed by `claimEmails()` (ADV-6), and a rebuilt email is final (`markFinal()`, I-3).
- **Hostile input limits:** `TEmailBounceParser` reads at most `MAX_PARTS`, `MAX_DEPTH`, and `MAX_RECIPIENTS` and decodes only the first status, feedback-report, and returned-headers parts; `TEmailBounceTask` marks a message seen before parsing it and fetches at most `MaxMessageSize` (ADV-2). `TEmailSocketConnection` keeps its own read buffer, refuses STARTTLS while any plaintext is buffered (ADV-3), and bounds each reply by `ReplyTimeout` (I-6). `TShellEmailAction::escape()` neutralizes terminal controls in printed outsider text (ADV-5).
- **The service's own pages** encode with `htmlspecialchars`; `THttpUtility::htmlEncode` leaves "&" as it is.
- **Tests:** `tests/unit/Email/`; the bootstrap starts a `TTestApplication` from PRADO's harness (`vendor/pradosoft/prado/tests/unit`) and registers `config/`. `Store/Db/` runs the store tests on MySQL and PostgreSQL (`db-mysql`, `db-pgsql` suites, database `prado_email_unitest`). `Net/TEmailTestServer` scripts a server over `TSocketStream::pair()`; `Store/TSqliteEmailStore` is the store on in-memory SQLite with a mock clock; `Transport/TCaptureTransport` keeps what is sent. A test that creates a `TEmailModule` uses `TEmailModuleCleanupTrait`: the module listens to global events and would answer the `fx` events of later tests.
- **Not built:** DKIM signing, SMTPUTF8, per-recipient VERP Return-Paths, provider-specific webhooks (see Extension seams).
- **Suite locally:** run with `XDEBUG_MODE=off`, as for PRADO's suite.
