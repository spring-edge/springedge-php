# Changelog

## 1.0.0 (2026-12-21)

First release: SpringEdge SMS and WhatsApp in one Composer package (`springedge/springedge-php`).

- **SMS:** `SpringEdge\Sms\SmsClient` / `$springEdge->sms()`: send DLT SMS to one or many Indian numbers (sender ID per message, automatic Unicode, delivery-report callback URL and label), message status, group status, credit balance, sender IDs, templates; helpers `SmsText::fillTemplate` (DLT checks), `countParts`, `needsUnicode`, `DeliveryReports::parse`, `SmsStatuses`.
- **WhatsApp:** `SpringEdge\WhatsApp\Client` / `$springEdge->whatsapp()` (the SpringEdge WhatsApp PHP library): templates filled from plain values and checked before sending, text, media by link or upload, reply buttons, lists, link button, location, contacts, reactions, mark as read; status, templates, numbers, connection check; file upload and download; webhook signature check and parsing; idempotency keys. Transports: curl, PHP streams, WordPress HTTP API.
- One base exception, `SpringEdge\SpringEdgeException`, with `getKind()` (invalid, refused, retry, unknown), `getSmsReason()` for SMS and `canFallBackToSms()` for a safe WhatsApp-to-SMS fallback. Automatic retry after HTTP 429 only.
- PHP 7.4 to 8.4, no dependencies. Tested on PHP 7.4, 8.2, 8.3 and 8.4 with the shared SpringEdge SDK test cases and end-to-end (curl and streams) against a mock SpringEdge API.
