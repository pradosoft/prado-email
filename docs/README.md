# prado-email documentation

The package README covers installation, configuration, sending, and the log route. The class docblocks are the reference; this page maps the topics to them.

| Topic | Classes |
|---|---|
| The message, addresses, files, alternative formats | `TEmailMessage`, `TEmailAddress`, `TEmailFile`, `TEmailAlternative` |
| The module: create, send, events, configuration | `TEmailModule`, `TEmailConfiguration`, `TEmailSendMode`, `TEmailStatus`, `TEmailEventParameter` |
| Templates and controls | `UI/TEmailBody`, `UI/TEmailBodyTemplate`, `UI/TEmailPublishStyle`, `UI/WebControls/*` |
| MIME | `Mime/TEmailMimeBuilder` |
| Delivery | `Transport/TSmtpTransport`, `Transport/TMailTransport`, `Transport/TFileTransport`, `Net/TEmailSocketConnection` |
| Queue, log, suppression | `Store/TDbEmailStore`, `Cron/TEmailQueueTask`, `Cron/TEmailCleanupTask` |
| Tracking | `TEmailService`, `TEmailTrackingEventParameter` |
| Bounces and spam complaints | `Bounce/TEmailBounceParser`, `Mailbox/TImapMailbox`, `Cron/TEmailBounceTask` |
| Shell | `Shell/TShellEmailAction` (`email/send`, `log`, `show`, `flush`, `bounce`, `test`) |
| Log route | `Log/TEmailLogRouteBehavior`, `Log/TEmailModuleLogRoute` |

[agents/src/Email/INDEX.md](../agents/src/Email/INDEX.md) describes the send flow, the extension seams for plugins, and the conventions (placeholders, precedence of properties, suppression, cron wake).

## API documentation

```bash
composer require --dev phpdocumentor/shim
vendor/bin/phpdoc -d src -t build/docs
```
