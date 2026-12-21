<?php
// End-to-end over real HTTP against mock-server, with the curl and the stream transport.
require __DIR__ . '/../autoload.php';

use SpringEdge\Sms\DeliveryReports;
use SpringEdge\Sms\SmsClient;
use SpringEdge\SpringEdge;
use SpringEdge\SpringEdgeException;
use SpringEdge\WhatsApp\Client;
use SpringEdge\WhatsApp\Idempotency;
use SpringEdge\WhatsApp\Templates;
use SpringEdge\WhatsApp\Transport\CurlTransport;
use SpringEdge\WhatsApp\Transport\StreamTransport;
use SpringEdge\WhatsApp\Webhook;
use SpringEdge\WhatsApp\WhatsAppException;

$MOCK = rtrim(getenv('MOCK_URL') ?: (getenv('BASE_URL') ?: 'http://127.0.0.1:8787'), '/');
$BASE = $MOCK . '/v1';
$SMS_BASE = $MOCK . '/api';
$n = 0;

function ok($c, $m)
{
    global $n;
    if (!$c) {
        fwrite(STDERR, "FAIL: $m\n");
        exit(1);
    }
    $n++;
}

function rejects(callable $f, callable $check, $m)
{
    global $n;
    try {
        $f();
    } catch (WhatsAppException $e) {
        if (!$check($e)) {
            fwrite(STDERR, "FAIL: $m (kind {$e->getKind()} code {$e->getErrorCode()})\n");
            exit(1);
        }
        $n++;
        return;
    }
    fwrite(STDERR, "FAIL: $m: no error\n");
    exit(1);
}

function rejectsSms(callable $f, callable $check, $m)
{
    global $n;
    try {
        $f();
    } catch (SpringEdgeException $e) {
        if (!$check($e)) {
            fwrite(STDERR, "FAIL: $m (kind {$e->getKind()} reason {$e->getSmsReason()} status {$e->getHttpStatus()})\n");
            exit(1);
        }
        $n++;
        return;
    }
    fwrite(STDERR, "FAIL: $m: no error\n");
    exit(1);
}

function ctl($path, $body = null)
{
    global $BASE;
    $ctx = stream_context_create(['http' => $body === null ? ['method' => 'GET'] : ['method' => 'POST', 'content' => json_encode($body), 'header' => 'content-type: application/json']]);
    return json_decode(file_get_contents($BASE . $path, false, $ctx), true);
}

$transports = ['stream' => new StreamTransport()];
if (function_exists('curl_init')) {
    $transports = ['curl' => new CurlTransport()] + $transports;
}
foreach ($transports as $tname => $transport) {
    ctl('/__mock/reset', []);
    $se = new SpringEdge([
        'apiKey' => 'test-key',
        'sender' => 'SEDEMO',
        'phoneNumberId' => 'PNID-MOCK',
        'wabaId' => 'WABA-MOCK',
        'smsBaseUrl' => $SMS_BASE,
        'whatsappBaseUrl' => $BASE,
        'transport' => $transport,
    ]);
    $wa = $se->whatsapp();

    // WhatsApp end-to-end checks
    $conn = $wa->testConnection();
    ok($conn['ok'] && $conn['phoneNumberFound'] && $conn['verifiedName'] === 'Mock Business', "$tname testConnection");
    $templates = $wa->listTemplates(['status' => 'APPROVED']);
    ok(count($templates) === 5, "$tname listTemplates");
    $tpl = function ($name) use ($templates) {
        foreach ($templates as $t) {
            if ($t['name'] === $name) {
                return $t;
            }
        }
        return null;
    };
    $key = Idempotency::key('it', 'order', 1042, 'shipped');
    $r1 = $wa->sendTemplateWithValues('98765 43210', $tpl('order_update'), ['body' => ['Asha', '#1042']], ['idempotencyKey' => $key, 'reference' => 'order-1042']);
    $r2 = $wa->sendTemplateWithValues('9876543210', $tpl('order_update'), ['body' => ['Asha', '#1042']], ['idempotencyKey' => $key, 'reference' => 'order-1042']);
    ok($r1['messageId'] === $r2['messageId'] && $r1['messageStatus'] === 'accepted', "$tname idempotent");
    ok(ctl('/__mock/stats')['sends'] === 1, "$tname charged once");
    $st = $wa->getStatus($r1['messageId']);
    ok($st['status'] === 'delivered' && $st['reference'] === 'order-1042', "$tname getStatus");
    rejects(function () use ($wa) { $wa->sendText('9000000001', 'hi'); }, function ($e) { return $e->getErrorCode() === 131047 && $e->canFallBackToSms(); }, "$tname window closed");
    ok(strpos($wa->sendText('9876543210', 'hello')['messageId'], 'wamid.') === 0, "$tname sendText");
    rejects(function () use ($wa, $tpl) { $wa->sendTemplate('9999999999', 'order_update', 'en', Templates::build($tpl('order_update'), ['body' => ['A', 'B']])); },
        function ($e) { return $e->getErrorCode() === 131026; }, "$tname not on WhatsApp");
    $pdf = "%PDF-1.4\n% integration test \xe2\x82\xb9\n";
    $mid = $wa->uploadMedia($pdf, 'Invoice 1042.pdf', 'application/pdf');
    $info = $wa->getMedia($mid);
    ok($info['mimeType'] === 'application/pdf' && $info['fileSize'] === strlen($pdf), "$tname upload + getMedia");
    ok($wa->sendTemplateWithValues('9876543210', $tpl('invoice_ready'), ['header' => ['id' => $mid], 'body' => ['Asha']])['messageId'] !== '', "$tname document header");
    ok($wa->downloadMedia($mid) === $pdf, "$tname download uploaded");
    ok($wa->downloadMedia('MEDIA-IN-1') === "\xff\xd8\xff\x00\x01\x02\x03", "$tname download customer file");
    ctl('/__mock/fail-next', ['status' => 429, 'headers' => ['Retry-After' => '1'], 'body' => ['error' => ['code' => 4]]]);
    $t0 = microtime(true);
    ok($wa->sendText('9876543210', 'after rate limit')['messageId'] !== '' && microtime(true) - $t0 >= 0.9, "$tname retry after 429");
    ctl('/__mock/fail-next', ['status' => 503, 'body' => ['error' => ['code' => 131000]]]);
    rejects(function () use ($wa) { $wa->sendText('9876543210', 'x'); }, function ($e) { return $e->getKind() === 'unknown' && !$e->canFallBackToSms(); }, "$tname 503");
    ok($wa->sendTemplateWithValues('9876543210', $tpl('appointment_reminder'), ['body' => ['first_name' => 'Asha', 'date' => '31 Dec']])['messageId'] !== '', "$tname named");
    ok($wa->sendTemplateWithValues('9876543210', $tpl('otp'), ['body' => ['482913']])['messageId'] !== '', "$tname otp");
    ok($wa->markRead('wamid.IN-1') === true, "$tname markRead");
    foreach (['status', 'message'] as $kind) {
        $s = ctl('/__mock/webhook-sample?kind=' . $kind);
        $ev = Webhook::handle($s['body'], $s['signature'], $s['secret']);
        ok(count($ev) === 1 && $ev[0]['kind'] === $kind, "$tname webhook $kind");
    }
    $bad = new Client(['apiKey' => 'sms-only-key', 'phoneNumberId' => 'PNID-MOCK', 'wabaId' => 'WABA-MOCK', 'baseUrl' => $BASE, 'transport' => $transport]);
    rejects(function () use ($bad) { $bad->testConnection(); }, function ($e) { return $e->getErrorCode() === 190 && $e->getKind() === 'refused'; }, "$tname sms-only key");
    $dead = new Client(['apiKey' => 'k', 'phoneNumberId' => 'P', 'baseUrl' => 'http://127.0.0.1:1/v1', 'timeoutMs' => 2000, 'transport' => $transport]);
    rejects(function () use ($dead) { $dead->sendText('9876543210', 'x'); }, function ($e) { return $e->getKind() === 'unknown'; }, "$tname connection refused");

    // SMS end-to-end checks
    ctl('/__mock/reset', []);
    $sms = $se->sms();
    ok($sms->getBalance() == 100, "$tname sms balance 100");
    $senders = $sms->listSenders();
    ok(count($senders) === 2, "$tname sms 2 senders");
    $smsTemplates = $sms->listTemplates();
    ok(count($smsTemplates) === 3, "$tname sms SEDEMO 3 templates");
    $otpTpl = $smsTemplates[0];
    $smsRes = $sms->send(
        ['9876543210', '98765 43210', '9123456789'],
        $otpTpl->fill('482913'),
        ['callbackUrl' => 'http://127.0.0.1:1/dlr', 'label' => 'order-1042']
    );
    ok(count($smsRes->getRecipients()) === 2 && count($smsRes->getMessageIds()) === 2 && $smsRes->getStatus() === 'AWAITED-DLR', "$tname sms send 2 recipients");
    $smsStatus = $sms->getStatus($smsRes->getMessageIds()[0]);
    ok($smsStatus->getStatus() === 'DELIVRD' && $smsStatus->isDelivered() && $smsStatus->isFinal(), "$tname sms DELIVRD");
    $groupRows = $sms->getGroupStatus($smsRes->getGroupId());
    ok(count($groupRows) === 2 && $groupRows[0]->isDelivered() && $groupRows[1]->isDelivered(), "$tname sms group 2 rows");
    ok($sms->getBalance() == 98, "$tname sms balance 98");

    $hindiTpl = $smsTemplates[2];
    $hindiRes = $sms->send('9876543210', $hindiTpl->fill('Asha', '#1042'));
    ok(count($hindiRes->getMessageIds()) === 1, "$tname sms Hindi auto unicode");

    rejectsSms(function () use ($sms) {
        $sms->send('9876543210', 'This text does not match any template');
    }, function ($e) {
        return $e->getKind() === 'refused' && $e->getSmsReason() === 'message' && $e->canFallBackToSms();
    }, "$tname sms invalid template match");

    rejectsSms(function () use ($sms) {
        $sms->listTemplates('NOPE12');
    }, function ($e) {
        return $e->getKind() === 'refused' && $e->getSmsReason() === 'account';
    }, "$tname sms bad sender NOPE12");

    $wrongKey = 'WRONG-SMS-KEY-987';
    $badSms = new SmsClient(['apiKey' => $wrongKey, 'sender' => 'SEDEMO', 'baseUrl' => $SMS_BASE, 'transport' => $transport]);
    rejectsSms(function () use ($badSms) {
        $badSms->getBalance();
    }, function ($e) use ($wrongKey) {
        return $e->getKind() === 'refused'
            && $e->getSmsReason() === 'account'
            && strpos($e->getMessage(), $wrongKey) === false;
    }, "$tname sms wrong key");

    ctl('/__mock/fail-next', ['status' => 429, 'headers' => ['Retry-After' => '1'], 'body' => ['error' => 'Rate limit']]);
    $t0 = microtime(true);
    ok(count($sms->send('9876543210', $otpTpl->fill('654321'))->getMessageIds()) === 1 && microtime(true) - $t0 >= 0.9, "$tname sms retry after 429");

    ctl('/__mock/fail-next', ['status' => 503, 'body' => ['error' => 'Service unavailable']]);
    rejectsSms(function () use ($sms, $otpTpl) {
        $sms->send('9876543210', $otpTpl->fill('654321'));
    }, function ($e) {
        return $e->getKind() === 'unknown' && !$e->canFallBackToSms();
    }, "$tname sms 503");

    $deadSms = new SmsClient(['apiKey' => 'test-key', 'sender' => 'SEDEMO', 'baseUrl' => 'http://127.0.0.1:1/api', 'timeoutMs' => 2000, 'transport' => $transport]);
    rejectsSms(function () use ($deadSms, $otpTpl) {
        $deadSms->send('9876543210', $otpTpl->fill('654321'));
    }, function ($e) {
        return $e->getKind() === 'unknown' && !$e->canFallBackToSms();
    }, "$tname sms unreachable port");

    $stats = ctl('/__mock/stats');
    $callbacks = $stats['smsCallbacks'] ?? [];
    ok(count($callbacks) === 2, "$tname sms callback URLs recorded");
    $lastUrl = $callbacks[count($callbacks) - 1];
    $query = [];
    parse_str((string) parse_url($lastUrl, PHP_URL_QUERY), $query);
    $report = DeliveryReports::parse($query);
    ok(
        $report->getMessageId() === $smsRes->getMessageIds()[1]
        && $report->getRecipient() === '919123456789'
        && $report->getLabel() === 'order-1042'
        && $report->isDelivered()
        && $report->isFinal(),
        "$tname sms delivery report"
    );
}
echo 'PHP ' . PHP_VERSION . ' integration (' . implode(', ', array_keys($transports)) . "): $n checks passed\n";
