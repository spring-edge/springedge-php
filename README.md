# SpringEdge SMS and WhatsApp API for PHP

[![Tests](https://github.com/spring-edge/springedge-php/actions/workflows/ci.yml/badge.svg)](https://github.com/spring-edge/springedge-php/actions/workflows/ci.yml)
![PHP 7.4+](https://img.shields.io/badge/php-7.4%2B-blue)
![License: MIT](https://img.shields.io/badge/license-MIT-green)

The official PHP library for [SpringEdge](https://www.springedge.com) messaging:

- **SpringEdge SMS for PHP**: DLT SMS to Indian numbers with your sender IDs and approved templates, delivery status, credit balance and delivery-report callbacks.
- **SpringEdge WhatsApp for PHP**: WhatsApp Business templates, text, files, buttons and lists, delivery status, and signed webhooks.

One API key works for both. PHP 7.4 to 8.4, no dependencies (uses curl when available, PHP streams otherwise).

## Contents
- [Install](#install)
- [SpringEdge SMS for PHP](#springedge-sms-for-php)
- [SpringEdge WhatsApp for PHP](#springedge-whatsapp-for-php)
- [WhatsApp first, SMS if it fails](#whatsapp-first-sms-if-it-fails)
- [Errors](#errors)
- [Settings](#settings)
- [Testing your code](#testing-your-code)
- [Support](#support)

## Install

```bash
composer require springedge/springedge-php
```

Until it is on Packagist, add this repository to your `composer.json` (`"repositories": [{"type": "vcs", "url": "https://github.com/spring-edge/springedge-php"}]`) or download the [latest release](https://github.com/spring-edge/springedge-php/releases/latest). Without Composer: `require 'springedge-php/autoload.php';`.

You need a SpringEdge account and an API key (SpringEdge panel → Developers → API Keys). Keep the key out of your code:

```php
use SpringEdge\SpringEdge;

$springEdge = new SpringEdge([
    'apiKey'        => getenv('SPRINGEDGE_API_KEY'),
    'sender'        => 'SEDEMO',                // your default SMS sender ID (header)
    'phoneNumberId' => 'YOUR_PHONE_NUMBER_ID',  // WhatsApp, from the SpringEdge panel
    'wabaId'        => 'YOUR_WABA_ID',          // WhatsApp Business Account ID
]);
```

## SpringEdge SMS for PHP

```php
$sms = $springEdge->sms();

// Send: the text must match one of your DLT-approved templates for that sender ID.
$r = $sms->send('98765 43210', 'Your OTP is 482913. Do not share it.');
print_r($r->getMessageIds());                // ['61-1']

// Several numbers in one request (an array, or text separated by commas)
$sms->send(['9876543210', '+91 91234 56789'], 'Your OTP is 482913. Do not share it.');

// Fill a template from your account instead of typing the text
$otp = $sms->listTemplates()[0];             // getText(): 'Your OTP is {#var#}. Do not share it.', getVariables(): 1
$sms->send('9876543210', $otp->fill('482913'));

// Another sender ID, a delivery-report callback, Unicode (Hindi etc. is detected automatically)
$sms->send('9876543210', $text, [
    'sender'      => 'ABCDEF',
    'callbackUrl' => 'https://example.com/sms/delivery',
    'label'       => 'order-1042',
]);

// Status, balance, sender IDs
$status = $sms->getStatus('61-1');           // getStatus() 'DELIVRD', isDelivered(), getUpdatedAt()
$group = $sms->getGroupStatus('61');
$credits = $sms->getBalance();
$senders = $sms->listSenders();              // getName(), getType() (Transactional / Promotional), getTemplateCount()
```

Numbers can be written the way people type them (`98765 43210`, `+91-98765-43210`, `098765...`); they are sent as `91XXXXXXXXXX`. SMS goes to Indian mobile numbers.

**Delivery reports.** When you pass `callbackUrl` and `label`, SpringEdge calls your URL with a GET request when the report arrives:

```php
// delivery.php
$report = SpringEdge\Sms\DeliveryReports::parse($_GET);   // getMessageId(), getStatus(), getRecipient(), getLabel()
if ($report->isDelivered()) {
    // mark as delivered
}
```

**Helpers** (`SpringEdge\Sms\SmsText`, `SmsStatuses`): `SmsText::countParts($text)` (characters and SMS parts, so you know the credits a message uses), `SmsText::needsUnicode($text)`, `SmsText::fillTemplate($template, ...$values)` (checks each value against the DLT rules: not empty, no line break, at most 30 characters), `SmsStatuses::describe('UNDELIV')`, `SmsStatuses::isFinal($status)`.

Every result has `toArray()` (same keys as the SpringEdge SDKs for other languages) for logging or JSON.

## SpringEdge WhatsApp for PHP

```php
use SpringEdge\WhatsApp\Idempotency;

$wa = $springEdge->whatsapp();

// Templates work any time. Pick one from your account and fill it from plain values:
$template = $wa->listTemplates(['name' => 'order_update', 'status' => 'APPROVED'])[0];  // "Hi {{1}}, order {{2}} has shipped."
$sent = $wa->sendTemplateWithValues('9876543210', $template, ['body' => ['Asha', '#1042']], [
    'idempotencyKey' => Idempotency::key('shop', 1042, 'shipped'),  // a retry is never sent or charged twice
    'reference'      => 'order-1042',                               // comes back in status and webhooks
]);
echo $sent['messageId'];                                            // wamid....

// Within 24 hours of the customer's last message you can also send:
$wa->sendText('9876543210', 'Your order has shipped.');
$wa->sendMedia('9876543210', 'document', ['link' => 'https://example.com/invoice-1042.pdf', 'filename' => 'Invoice 1042.pdf']);
$wa->sendButtons('9876543210', 'Is tomorrow good for delivery?', [['id' => 'yes', 'title' => 'Yes'], ['id' => 'change', 'title' => 'Change the date']]);

// Upload a file (up to 10 MB) and use its id
$mediaId = $wa->uploadMedia($pdfBytes, 'Invoice 1042.pdf', 'application/pdf');

// Status and a connection check that sends nothing
$st = $wa->getStatus($sent['messageId']);                           // accepted, sent, delivered, read, failed
$check = $wa->testConnection();
```

Template values: `body` as a list (`{{1}}`, `{{2}}`) or an array keyed by name for named variables (`{{first_name}}`); `header` as `['text' => ...]`, `['link' => ...]` or `['id' => ...]`; `buttons` for URL and copy-code buttons by their place (from 0). Missing or extra values are reported before sending. For authentication (OTP) templates the code is also used for the copy-code button.

**Webhooks.** Check the signature on the raw body, then read flat events:

```php
use SpringEdge\WhatsApp\Webhook;

$events = Webhook::handle(file_get_contents('php://input'), $_SERVER['HTTP_X_HUB_SIGNATURE_256'] ?? '', $appSecret);
foreach ($events as $e) {
    if ($e['kind'] === 'status' && Webhook::shouldApplyStatus($savedStatus, $e['status'])) {
        // save $e['status']
    } elseif ($e['kind'] === 'message') {
        // $e['from'], $e['text'], $e['button'], $e['media'], ...
    }
}
```

Status updates can arrive twice or out of order: `Webhook::shouldApplyStatus($current, $incoming)` only moves a message forward, and `Webhook::eventKey($event)` gives a key for spotting repeats.

## WhatsApp first, SMS if it fails

Every error says whether the message certainly did not go out, so a fallback can never send twice:

```php
use SpringEdge\SpringEdgeException;

try {
    $wa->sendTemplateWithValues($phone, $template, $values);
} catch (SpringEdgeException $e) {
    if ($e->canFallBackToSms()) {
        $sms->send($phone, $smsText);       // WhatsApp certainly did not send it
    } else {
        // 'unknown': it may have been sent; check $wa->getStatus() later, do not send again
    }
}
```

## Errors

Everything throws `SpringEdge\SpringEdgeException` (WhatsApp errors are its subclass `SpringEdge\WhatsApp\WhatsAppException`). `getKind()` tells you what to do:

| Kind | Meaning | What to do |
|---|---|---|
| `invalid` | Bad input or settings, found before sending (`ValidationException`) | Fix the input |
| `refused` | SpringEdge refused it; nothing was sent or charged | Read `getDetails()`; for SMS, `getSmsReason()` is `account` (key, balance, sender ID: stop sending), `promo_hours` (promotional SMS only 9 AM to 9 PM) or `message` (this message only, e.g. *Invalid Template Match*) |
| `retry` | Too many requests (HTTP 429), even after the automatic retries | Try later; `getRetryAfter()` has the seconds |
| `unknown` | No clear answer (timeout, server error) | It may have been sent: check the status, never resend blindly |

Only HTTP 429 is retried automatically (up to 2 times, waiting as SpringEdge asks, at most 60 seconds). The API key never appears in an error message.

## Settings

`new SpringEdge([...])` (or `new SpringEdge\Sms\SmsClient([...])` / `new SpringEdge\WhatsApp\Client([...])` for one client):

| Setting | Default | |
|---|---|---|
| `apiKey` | required | |
| `sender` | none | Default SMS sender ID |
| `phoneNumberId`, `wabaId` | none | Needed for WhatsApp sending / templates (`$springEdge->whatsappFor($id, $waba)` for another number) |
| `timeoutMs` | 30000 | Per request |
| `maxRetries` | 2 | Retries after HTTP 429 only |
| `transport` | curl, else streams | `SpringEdge\WhatsApp\Transport\CurlTransport`, `StreamTransport`, `WordPressTransport` (WordPress HTTP API), or your own `TransportInterface` |
| `smsBaseUrl`, `whatsappBaseUrl` | SpringEdge | For a proxy or a test server |
| `userAgent` | none | Sent as `User-Agent` |

**WordPress plugins:** use `WordPressTransport`, and if you bundle this library inside a plugin, prefix its namespace (for example with PHP-Scoper) so two plugins never load different copies of the same classes.

## Testing your code

Pass your own `transport` to return canned replies without calling SpringEdge. This repository also has a mock SpringEdge API (`node mock-server/server.mjs 8787`, Node 18+) that behaves like the real one for SMS (`http://127.0.0.1:8787/api`) and WhatsApp (`http://127.0.0.1:8787/v1`, key `test-key`, phone number ID `PNID-MOCK`, WABA ID `WABA-MOCK`).

Run the tests: `php tests/run.php` (shared test cases used by all SpringEdge SDKs), then with the mock running `MOCK_URL=http://127.0.0.1:8787 php tests/integration.php`.

## Support

- SpringEdge: [springedge.com](https://www.springedge.com), contact@springedge.com
- Bugs and requests: [GitHub issues](https://github.com/spring-edge/springedge-php/issues)
- Security: see [SECURITY.md](SECURITY.md)

MIT licensed. See [LICENSE](LICENSE).
