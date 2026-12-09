# prado-email

Email for the [PRADO](https://github.com/pradosoft/prado) PHP framework, namespace `Prado\Email`.

- **Message.** `TEmailMessage` is the one email object: addresses, subject, HTML and text, files, placeholder data, tracked links, headers, and a status.
- **Templates.** `TEmailBody` renders a `.email` template, with an optional class, into the HTML of the email. It is a PRADO `TDocumentPage`, so it renders in a web request, a cron task, and the shell. Master layouts, themes, data-bound controls, and the email controls work as on a web page.
- **Transports.** `TSmtpTransport` (EHLO, STARTTLS, AUTH PLAIN/LOGIN/XOAUTH2, connection reuse), `TMailTransport` (`mail()`), and `TFileTransport` (`.eml` files for development).
- **Send modes.** `Immediate`, `Deferred` (at the end of the request), or `Queued` (delivered by cron). With a store, a transient failure stays queued and retries with backoff.
- **Store.** `TDbEmailStore` logs emails, queues them, records opens, clicks, bounces, unsubscribes, and complaints per recipient, and keeps the suppression list.
- **Tracking service.** `TEmailService` serves the open image, click redirects, one-click unsubscribe (RFC 8058), and the browser view.
- **Bounces.** `TEmailBounceParser` reads RFC 3464 reports; `TImapMailbox` reads a bounce mailbox over a socket, without ext-imap; a cron task runs it.
- **Log route.** `TEmailLogRouteBehavior` and `TEmailModuleLogRoute` send PRADO's log emails through the module.

## Requirements

- PHP 8.2 or later, with `dom` and `intl`. `openssl` for encrypted SMTP and IMAP connections; a PDO driver for the store.
- PRADO 4.4.0. Until PRADO 4.4.0 is released, the package needs these PRADO changes:
  - `TDocumentPage`, `TDocumentPublishStyle`, `TStyleSheetInliner`, `THtmlToText`, and `TControl::publishFilePath()` routing through the page (required).
  - `TDbCronManager::addSystemTask()` (for `TEmailModule.WakeCron`) and the `TEmailLogRoute` dynamic events `dySendLogMessage` and `dyRequireSentFrom` (for the log route). Without them, queued email waits for the scheduled queue task, and the log route uses `mail()`.

## Installation

```bash
composer require pradosoft/prado-email
```

The package declares its class map, message files, and module class in `composer.json` (`extra.prado`), which PRADO reads for every installed package. The module is configured by the package name:

```xml
<modules>
  <module id="pradosoft/prado-email" From="admin@example.com" />
</modules>
```

## Configuration

```xml
<module id="db" class="Prado\Data\TDataSourceConfig">
  <database ConnectionString="sqlite:protected/runtime/app.db" />
</module>
<module id="emailstore" class="Prado\Email\Store\TDbEmailStore" ConnectionID="db" />
<module id="email" class="Prado\Email\TEmailModule" StoreID="emailstore"
        From="admin@example.com" ServiceUrl="https://www.example.com/index.php">
  <transport class="Prado\Email\Transport\TSmtpTransport" Dsn="smtps://user:pass@smtp.example.com" />
  <service id="email" />
  <emails MasterClass="Application.Layouts.EmailLayout">
    <email id="Help/*" Email.From="help@example.com" />
  </emails>
</module>
```

| Element or property | Effect |
|---|---|
| `<transport class="...">` | the one transport; `TMailTransport` by default |
| `StoreID` | the `IEmailStore` module that logs and queues emails |
| `<service id="...">` | the tracking service; `ServiceUrl` builds its URLs outside a web request |
| `<emails>` | property rules by email path, such as `Help/*` |
| `SendMode` | `Immediate`, `Deferred`, or `Queued` |
| `WakeCron`, `CronID` | a queued email wakes the `TDbCronManager` |

## Sending

```php
$email = $app->createEmail('Order.Shipped');   // a TEmailMessage whose Body is Emails/Order/Shipped
$email->setTo($user->Email);
$email->getBody()->setOrder($order);
$status = $email->send();                      // Sent, Queued, Failed, Suppressed, or Cancelled

$module->sendEach($app->createEmail('News.Monthly'), $recipients);   // address => data, one message each
```

`Emails/Order/Shipped.email` is the template, and `Emails/Order/Shipped.php` an optional `TEmailBody` subclass:

```
<%@ MasterClass="Application.Layouts.EmailLayout" Email.Subject="Your order shipped" %>
<com:TContent ID="Main">
  <p>Hello {{NAME}}, order <%= $this->Order->Number %> has shipped.</p>
  <com:TEmailImage ImageFile="logo.png" AlternateText="Shop" />
  <com:TEmailTrackedLink NavigateUrl="https://www.example.com/orders" Text="Your orders" />
</com:TContent>
```

`{{KEY}}` is HTML encoded in the HTML and raw in the text and subject; `{{{KEY}}}` is raw. `TEmailBody.PublishStyle` sets how template files reach the recipient: `Url` (an asset URL under `AbsoluteUrl`), `Attachment` (an inline MIME part, `cid:`), or `Embed` (a data URI).

## Log route

Send the messages of a `TEmailLogRoute` through the module, for one route or every route:

```xml
<behavior name="emailLogs" Class="Prado\Email\Log\TEmailLogRouteBehavior"
    AttachToClass="Prado\Util\Log\TEmailLogRoute" EmailModuleID="email" />
```

or use the route class:

```xml
<route class="Prado\Email\Log\TEmailModuleLogRoute" EmailModuleID="email"
    Emails="admin@example.com" Levels="Error" />
```

## Documentation

- [docs/README.md](docs/README.md): topics and class reference.
- [agents/src/Email/INDEX.md](agents/src/Email/INDEX.md): the flow, extension seams, and conventions.
- [CHANGELOG.md](CHANGELOG.md).

## Development

```bash
composer install
vendor/bin/php-cs-fixer fix --dry-run
vendor/bin/phpstan analyse --memory-limit=1G
XDEBUG_MODE=off composer unittest
XDEBUG_MODE=off composer db-pgsql      # and db-mysql; database prado_email_unitest
```

## License

BSD 3-Clause; see [LICENSE](LICENSE).
