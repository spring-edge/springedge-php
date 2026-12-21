<?php
// Runs the shared cases in tests/spec/whatsapp-vectors.json and tests/spec/sms-vectors.json. Usage: php tests/run.php
require __DIR__ . '/../autoload.php';

use SpringEdge\Phone as SpringEdgePhone;
use SpringEdge\Sms\DeliveryReports;
use SpringEdge\Sms\SmsClient;
use SpringEdge\Sms\SmsStatus;
use SpringEdge\Sms\SmsStatuses;
use SpringEdge\Sms\SmsTemplate;
use SpringEdge\Sms\SmsText;
use SpringEdge\SpringEdge;
use SpringEdge\SpringEdgeException;
use SpringEdge\ValidationException as RootValidationException;
use SpringEdge\WhatsApp\Client;
use SpringEdge\WhatsApp\Idempotency;
use SpringEdge\WhatsApp\Phone;
use SpringEdge\WhatsApp\Templates;
use SpringEdge\WhatsApp\Transport\TransportInterface;
use SpringEdge\WhatsApp\ValidationException as WhatsAppValidationException;
use SpringEdge\WhatsApp\Webhook;
use SpringEdge\WhatsApp\WhatsAppException;

error_reporting(E_ALL);
set_error_handler(function ($no, $str, $file, $line) {
    throw new ErrorException($str, 0, $no, $file, $line);
});

$W = json_decode(file_get_contents(__DIR__ . '/spec/whatsapp-vectors.json'), true);
$S = json_decode(file_get_contents(__DIR__ . '/spec/sms-vectors.json'), true);
$pass = 0;
$fail = 0;

function same($a, $b)
{
    if (is_array($a) && is_array($b)) {
        if (count($a) !== count($b)) {
            return false;
        }
        foreach ($a as $k => $v) {
            if (!array_key_exists($k, $b) || !same($v, $b[$k])) {
                return false;
            }
        }
        return true;
    }
    if ((is_int($a) || is_float($a)) && (is_int($b) || is_float($b))) {
        return $a == $b && is_int($a) === is_int($b);
    }
    return $a === $b;
}

function sameValue($a, $b)
{
    if (is_array($a) && is_array($b)) {
        if (count($a) !== count($b)) {
            return false;
        }
        foreach ($a as $k => $v) {
            if (!array_key_exists($k, $b) || !sameValue($v, $b[$k])) {
                return false;
            }
        }
        return true;
    }
    if ((is_int($a) || is_float($a)) && (is_int($b) || is_float($b))) {
        return (float) $a === (float) $b;
    }
    return $a === $b;
}

function check($cond, $name, $detail = '')
{
    global $pass, $fail;
    if ($cond) {
        $pass++;
    } else {
        $fail++;
        echo "FAIL $name $detail\n";
    }
}

function throwsInvalid(callable $f)
{
    try {
        $f();
        return false;
    } catch (WhatsAppException $e) {
        return $e->getKind() === 'invalid';
    }
}

function throwsSmsInvalid(callable $f)
{
    try {
        $f();
        return false;
    } catch (SpringEdgeException $e) {
        return $e->getKind() === 'invalid';
    }
}

function normalizeSmsResult($res)
{
    if (is_object($res) && method_exists($res, 'toArray')) {
        return $res->toArray();
    }
    if (is_array($res)) {
        return array_map('normalizeSmsResult', $res);
    }
    return $res;
}

class FakeTransport implements TransportInterface
{
    public $sent = [];
    public $queue = [];

    public function request($method, $url, array $headers, $body, $timeoutMs)
    {
        $this->sent[] = compact('method', 'url', 'headers', 'body');
        $next = array_shift($this->queue);
        if ($next === null) {
            throw new RuntimeException('unexpected extra request');
        }
        if (isset($next['throw'])) {
            throw new RuntimeException($next['throw']);
        }
        $h = [];
        foreach ($next['headers'] ?? [] as $k => $v) {
            $h[$k] = $v; // keep case: the client must lower-case them
        }
        if (array_key_exists('json', $next)) {
            $b = json_encode($next['json'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        } elseif (array_key_exists('base64', $next)) {
            $b = base64_decode($next['base64']);
        } else {
            $b = $next['text'] ?? '';
        }
        return ['status' => $next['status'], 'headers' => $h, 'body' => $b];
    }
}

function decodeArg($a)
{
    if (is_array($a) && count($a) === 1 && array_key_exists('base64', $a)) {
        return base64_decode($a['base64']);
    }
    return $a;
}

function parseMultipart($ctype, $body)
{
    $boundary = explode('boundary=', $ctype)[1];
    $parts = [];
    foreach (explode('--' . $boundary, $body) as $chunk) {
        if ($chunk === '' || strpos($chunk, '--') === 0) {
            continue;
        }
        $chunk = substr($chunk, 2, -2);
        list($head, $content) = explode("\r\n\r\n", $chunk, 2);
        preg_match('/name="([^"]*)"/', $head, $n);
        preg_match('/filename="([^"]*)"/', $head, $f);
        preg_match('/Content-Type: (.*)/i', $head, $c);
        $parts[$n[1]] = ['content' => $content, 'filename' => $f[1] ?? null, 'ctype' => isset($c[1]) ? trim($c[1]) : null];
    }
    return $parts;
}

// ------------------------------------------------------------------ WhatsApp

// phone
foreach ($W['phone'] as $c) {
    $label = 'phone ' . json_encode($c['input']);
    if (!empty($c['error'])) {
        check(throwsInvalid(function () use ($c) { Phone::normalize($c['input']); }), $label);
    } else {
        check(Phone::normalize($c['input']) === $c['output'], $label);
    }
}
// idempotency
foreach ($W['idempotencyKey'] as $c) {
    if (!empty($c['error'])) {
        check(throwsInvalid(function () use ($c) { Idempotency::key(...$c['parts']); }), 'idem error');
    } else {
        check(Idempotency::key(...$c['parts']) === $c['output'], 'idem ' . $c['output'], Idempotency::key(...$c['parts']));
    }
}
// templates
foreach ($W['templates'] as $t) {
    check(same(Templates::requirements($t['template']), $t['requirements']), 'requirements ' . $t['id'], json_encode(Templates::requirements($t['template'])));
    foreach ($t['cases'] as $i => $c) {
        $name = 'template ' . $t['id'] . ' #' . $i;
        if (!empty($c['error'])) {
            check(throwsInvalid(function () use ($t, $c) { Templates::build($t['template'], $c['values']); }), $name);
        } else {
            try {
                $got = Templates::build($t['template'], $c['values']);
                check(same($got, $c['components']), $name, json_encode($got));
            } catch (Throwable $e) {
                check(false, $name, $e->getMessage());
            }
        }
    }
}
// requests
foreach ($W['requests'] as $r) {
    $name = 'request ' . $r['id'];
    $tr = new FakeTransport();
    $tr->queue = $r['responses'];
    $sleeps = [];
    $cfg = array_merge($W['config'], $r['config'] ?? [], ['transport' => $tr, 'sleep' => function ($ms) use (&$sleeps) { $sleeps[] = $ms; }]);
    $client = new Client($cfg);
    $result = null;
    $error = null;
    try {
        $result = $client->{$r['call']}(...array_map('decodeArg', $r['args']));
    } catch (Throwable $e) {
        $error = $e;
    }
    if (isset($r['error'])) {
        if (!($error instanceof WhatsAppException)) {
            check(false, $name, 'expected WhatsAppException, got ' . ($error ? get_class($error) . ': ' . $error->getMessage() : 'none'));
        } else {
            $map = ['kind' => 'getKind', 'code' => 'getErrorCode', 'httpStatus' => 'getHttpStatus', 'details' => 'getDetails',
                'retryAfter' => 'getRetryAfter', 'canFallBackToSms' => 'canFallBackToSms'];
            foreach ($r['error'] as $k => $v) {
                check(same($error->{$map[$k]}(), $v), "$name error.$k", json_encode($error->{$map[$k]}()));
            }
        }
    } elseif ($error) {
        check(false, $name, get_class($error) . ': ' . $error->getMessage());
    } elseif (isset($r['resultBase64'])) {
        check(base64_encode($result) === $r['resultBase64'], $name . ' result');
    } else {
        check(same($result, $r['result']), $name . ' result', json_encode($result));
    }
    check(count($tr->sent) === count($r['expect']), $name . ' request count', count($tr->sent) . ' vs ' . count($r['expect']));
    foreach ($r['expect'] as $i => $ex) {
        $req = $tr->sent[$i] ?? null;
        if (!$req) {
            break;
        }
        check($req['method'] === $ex['method'], "$name method");
        check($req['url'] === $ex['url'], "$name url", $req['url']);
        foreach ($ex['headers'] ?? [] as $k => $v) {
            check(($req['headers'][$k] ?? null) === $v, "$name header $k", (string) ($req['headers'][$k] ?? 'missing'));
        }
        foreach ($ex['headersAbsent'] ?? [] as $k) {
            check(!array_key_exists($k, $req['headers']), "$name header $k absent");
        }
        if (array_key_exists('json', $ex)) {
            check(same(json_decode($req['body'], true), $ex['json']), "$name body", $req['body']);
        }
        if ($ex['method'] === 'GET') {
            check($req['body'] === null, "$name GET has no body");
        }
        if (isset($ex['multipart'])) {
            check(strpos($req['headers']['content-type'], $ex['contentTypePrefix']) === 0, "$name multipart type");
            $parts = parseMultipart($req['headers']['content-type'], $req['body']);
            foreach ($ex['multipart']['fields'] as $k => $v) {
                check(($parts[$k]['content'] ?? null) === $v, "$name field $k");
            }
            $f = $parts[$ex['multipart']['file']['name']];
            check($f['filename'] === $ex['multipart']['file']['filename'], "$name filename");
            check($f['ctype'] === $ex['multipart']['file']['contentType'], "$name file type");
            check(base64_encode($f['content']) === $ex['multipart']['file']['base64'], "$name file content");
        }
    }
    check($sleeps === ($r['sleeps'] ?? []), "$name sleeps", json_encode($sleeps));
}
// webhook
foreach ($W['webhookSignature'] as $c) {
    check(Webhook::verifySignature($c['body'], $c['header'], $c['secret']) === $c['valid'], 'signature ' . json_encode($c['header']));
}
foreach ($W['webhookParse'] as $c) {
    $name = 'parse ' . $c['id'];
    if (!empty($c['error'])) {
        check(throwsInvalid(function () use ($c) { Webhook::parse($c['body']); }), $name);
        continue;
    }
    $strip = function ($events) {
        return array_map(function ($e) { unset($e['raw']); return $e; }, $events);
    };
    $got = $strip(Webhook::parse($c['body']));
    check(same($got, $c['events']), $name, json_encode($got));
    $decoded = json_decode($c['body'], true);
    check(same($strip(Webhook::parse($decoded)), $c['events']), $name . ' (array)');
}
$c = $W['webhookSignature'][0];
check(count(Webhook::handle($c['body'], $c['header'], $c['secret'])) === 1, 'handle ok');
check(throwsInvalid(function () use ($c) { Webhook::handle($c['body'], 'sha256=' . str_repeat('0', 64), $c['secret']); }), 'handle bad signature');
foreach ($W['statusOrder'] as $c) {
    check(Webhook::shouldApplyStatus($c['current'], $c['incoming']) === $c['apply'], 'status order ' . json_encode($c));
}
foreach ($W['eventKey'] as $c) {
    check(Webhook::eventKey($c['event']) === $c['key'], 'event key');
}
// extra WhatsApp
check(throwsInvalid(function () { new Client(['apiKey' => '']); }), 'empty key');
check(throwsInvalid(function () { new Client(['apiKey' => 'k', 'baseUrl' => 'ftp://x']); }), 'bad base url');
$big = new FakeTransport();
$cl = new Client(['apiKey' => 'k', 'phoneNumberId' => 'P', 'transport' => $big]);
check(throwsInvalid(function () use ($cl) { $cl->uploadMedia(str_repeat('a', 10485761), 'a.pdf', 'application/pdf'); }), 'upload too big');
check(count($big->sent) === 0, 'upload too big sends nothing');
check(throwsInvalid(function () use ($cl) { $cl->sendText('9876543210', "\xff\xfe"); }), 'invalid utf-8 text');
$boom = new class implements TransportInterface {
    public function request($m, $u, array $h, $b, $t) { throw new RuntimeException('boom'); }
};
try {
    (new Client(['apiKey' => 'SECRET-KEY-123', 'phoneNumberId' => 'P', 'transport' => $boom]))->sendText('9876543210', 'hi');
    check(false, 'key not in errors');
} catch (WhatsAppException $e) {
    check(strpos($e->getMessage(), 'SECRET-KEY-123') === false && $e->getKind() === 'unknown', 'key not in errors');
}

// ------------------------------------------------------------------ SMS

// smsPhone
foreach ($S['smsPhone'] as $c) {
    $label = 'smsPhone ' . json_encode($c['input']);
    if (!empty($c['error'])) {
        check(throwsSmsInvalid(function () use ($c) { SpringEdgePhone::normalizeIndianMobile($c['input']); }), $label);
    } else {
        check(SpringEdgePhone::normalizeIndianMobile($c['input']) === $c['output'], $label);
    }
}
// recipients
foreach ($S['recipients'] as $c) {
    $label = 'recipients ' . json_encode($c['input']);
    if (!empty($c['error'])) {
        check(throwsSmsInvalid(function () use ($c) { SmsText::recipients($c['input']); }), $label);
    } else {
        check(sameValue(SmsText::recipients($c['input']), $c['output']), $label);
    }
}
// needsUnicode
foreach ($S['needsUnicode'] as $c) {
    check(SmsText::needsUnicode($c['text']) === $c['unicode'], 'needsUnicode ' . json_encode($c['text']));
}
// countParts
foreach ($S['countParts'] as $c) {
    $got = SmsText::countParts($c['text'])->toArray();
    check(sameValue($got, $c['result']), 'countParts ' . json_encode($c['text']), json_encode($got));
}
// fillTemplate + SmsTemplate::fill
foreach ($S['fillTemplate'] as $i => $c) {
    $label = 'fillTemplate #' . $i . ' ' . json_encode($c['template']);
    $tplObj = new SmsTemplate($c['template'], substr_count($c['template'], '{#var#}'));
    if (!empty($c['error'])) {
        check(throwsSmsInvalid(function () use ($c) { SmsText::fillTemplate($c['template'], $c['values']); }), $label);
        check(throwsSmsInvalid(function () use ($tplObj, $c) { $tplObj->fill(...$c['values']); }), $label . ' (SmsTemplate::fill)');
    } else {
        check(SmsText::fillTemplate($c['template'], $c['values']) === $c['output'], $label);
        check($tplObj->fill(...$c['values']) === $c['output'], $label . ' (SmsTemplate::fill)');
    }
}
// deliveryReport
foreach ($S['deliveryReport'] as $i => $c) {
    $label = 'deliveryReport #' . $i;
    if (!empty($c['error'])) {
        check(throwsSmsInvalid(function () use ($c) { DeliveryReports::parse($c['params']); }), $label);
    } else {
        $got = DeliveryReports::parse($c['params'])->toArray();
        check(sameValue($got, $c['result']), $label, json_encode($got));
    }
}
// statusInfo
foreach ($S['statusInfo'] as $c) {
    $label = 'statusInfo ' . json_encode($c['status']);
    check(SmsStatuses::isFinal($c['status']) === $c['final'], "$label final");
    check(SmsStatuses::isDelivered($c['status']) === $c['delivered'], "$label delivered");
    check(SmsStatuses::describe($c['status']) === $c['description'], "$label description");
    $stObj = new SmsStatus('1', null, $c['status'], null);
    check($stObj->isFinal() === $c['final'], "$label SmsStatus::isFinal");
    check($stObj->isDelivered() === $c['delivered'], "$label SmsStatus::isDelivered");
    check($stObj->describe() === $c['description'], "$label SmsStatus::describe");
}
// smsReason
foreach ($S['smsReason'] as $c) {
    check(SmsText::errorReason($c['text']) === $c['reason'], 'smsReason ' . json_encode($c['text']));
}
// SMS requests
foreach ($S['requests'] as $r) {
    $name = 'sms request ' . $r['id'];
    $tr = new FakeTransport();
    $tr->queue = $r['responses'];
    $sleeps = [];
    $cfg = array_merge($S['config'], $r['config'] ?? [], ['transport' => $tr, 'sleep' => function ($ms) use (&$sleeps) { $sleeps[] = $ms; }]);
    $client = new SmsClient($cfg);
    $result = null;
    $error = null;
    try {
        $result = $client->{$r['call']}(...$r['args']);
    } catch (Throwable $e) {
        $error = $e;
    }
    if (isset($r['error'])) {
        if (!($error instanceof SpringEdgeException)) {
            check(false, $name, 'expected SpringEdgeException, got ' . ($error ? get_class($error) . ': ' . $error->getMessage() : 'none'));
        } else {
            $map = [
                'kind' => 'getKind',
                'smsReason' => 'getSmsReason',
                'httpStatus' => 'getHttpStatus',
                'code' => 'getErrorCode',
                'retryAfter' => 'getRetryAfter',
                'details' => 'getDetails',
                'canFallBackToSms' => 'canFallBackToSms',
                'message' => 'getMessage',
            ];
            foreach ($r['error'] as $k => $v) {
                check(sameValue($error->{$map[$k]}(), $v), "$name error.$k", json_encode($error->{$map[$k]}()));
            }
        }
    } elseif ($error) {
        check(false, $name, get_class($error) . ': ' . $error->getMessage());
    } else {
        $actual = normalizeSmsResult($result);
        check(sameValue($actual, $r['result']), $name . ' result', json_encode($actual));
    }
    check(count($tr->sent) === count($r['expect']), $name . ' request count', count($tr->sent) . ' vs ' . count($r['expect']));
    foreach ($r['expect'] as $i => $ex) {
        $req = $tr->sent[$i] ?? null;
        if (!$req) {
            break;
        }
        check($req['method'] === $ex['method'], "$name method");
        check($req['url'] === $ex['url'], "$name url", $req['url']);
        foreach ($ex['headers'] ?? [] as $k => $v) {
            check(($req['headers'][$k] ?? null) === $v, "$name header $k", (string) ($req['headers'][$k] ?? 'missing'));
        }
        foreach ($ex['headersAbsent'] ?? [] as $k) {
            check(!array_key_exists($k, $req['headers']), "$name header $k absent");
        }
        if (array_key_exists('form', $ex)) {
            $parsedForm = [];
            parse_str((string) $req['body'], $parsedForm);
            check(sameValue($parsedForm, $ex['form']), "$name form", (string) $req['body']);
        }
    }
    check($sleeps === ($r['sleeps'] ?? []), "$name sleeps", json_encode($sleeps));
}
// extra SMS, exceptions, and SpringEdge entry point
check(throwsSmsInvalid(function () { new SmsClient(['apiKey' => '']); }), 'sms empty key');
check(throwsSmsInvalid(function () { new SmsClient(['apiKey' => 'k', 'baseUrl' => 'ftp://x']); }), 'sms bad base url');
check(throwsSmsInvalid(function () { new SmsClient(['apiKey' => 'k', 'timeoutMs' => 0]); }), 'sms bad timeoutMs');
check(is_subclass_of(WhatsAppException::class, SpringEdgeException::class), 'WhatsAppException extends SpringEdgeException');
check(is_subclass_of(WhatsAppValidationException::class, WhatsAppException::class), 'WhatsApp ValidationException extends WhatsAppException');
check(is_subclass_of(RootValidationException::class, SpringEdgeException::class), 'Root ValidationException extends SpringEdgeException');
try {
    (new SmsClient(['apiKey' => 'SECRET+KEY 123', 'sender' => 'SEDEMO', 'transport' => new class implements TransportInterface {
        public function request($m, $u, array $h, $b, $t) { throw new RuntimeException('failed for SECRET+KEY 123 and SECRET%2BKEY+123'); }
    }]))->send('9876543210', 'Hello');
    check(false, 'sms key not in network error');
} catch (SpringEdgeException $e) {
    check(
        strpos($e->getMessage(), 'SECRET+KEY 123') === false
        && strpos($e->getMessage(), 'SECRET%2BKEY+123') === false
        && strpos((string) $e->getDetails(), 'SECRET+KEY 123') === false
        && $e->getKind() === SpringEdgeException::KIND_UNKNOWN,
        'sms key not in network error'
    );
}
$trApiErr = new FakeTransport();
$trApiErr->queue = [['status' => 200, 'json' => ['error' => 'Bad key SECRET-KEY-999']]];
try {
    (new SmsClient(['apiKey' => 'SECRET-KEY-999', 'sender' => 'SEDEMO', 'transport' => $trApiErr]))->getBalance();
    check(false, 'sms key not in api error');
} catch (SpringEdgeException $e) {
    check(
        strpos($e->getMessage(), 'SECRET-KEY-999') === false
        && strpos((string) $e->getDetails(), 'SECRET-KEY-999') === false
        && $e->getKind() === SpringEdgeException::KIND_REFUSED,
        'sms key not in api error'
    );
}
$seTr = new FakeTransport();
$seTr->queue = [
    ['status' => 200, 'json' => ['credits' => 42]],
    ['status' => 200, 'json' => ['messages' => [['id' => 'wamid.1']]]],
    ['status' => 200, 'json' => ['messages' => [['id' => 'wamid.2']]]],
];
$se = new SpringEdge([
    'apiKey' => 'combo-key',
    'sender' => 'SEDEMO',
    'phoneNumberId' => 'PN1',
    'wabaId' => 'WABA1',
    'smsBaseUrl' => 'https://sms.test/api',
    'whatsappBaseUrl' => 'https://wa.test/v1',
    'timeout' => 5000,
    'maxRetries' => 1,
    'transport' => $seTr,
]);
check($se->sms() === $se->sms(), 'SpringEdge sms() returns same instance');
check($se->whatsapp() === $se->whatsapp(), 'SpringEdge whatsapp() returns same instance');
check($se->sms()->getBalance() === 42, 'SpringEdge sms() works');
check($se->whatsapp()->sendText('9876543210', 'hi')['messageId'] === 'wamid.1', 'SpringEdge whatsapp() works');
$wa2 = $se->whatsappFor('PN2', 'WABA2');
check($wa2 !== $se->whatsapp() && $wa2->getPhoneNumberId() === 'PN2' && $wa2->getWabaId() === 'WABA2', 'SpringEdge whatsappFor() creates scoped client');
check($se->whatsapp()->getPhoneNumberId() === 'PN1' && $se->whatsapp()->getWabaId() === 'WABA1', 'SpringEdge whatsapp() unchanged');
check($wa2->sendText('9876543210', 'hi2')['messageId'] === 'wamid.2', 'SpringEdge whatsappFor() uses shared config');
check($seTr->sent[0]['url'] === 'https://sms.test/api/status/credit', 'SpringEdge smsBaseUrl');
check($seTr->sent[1]['url'] === 'https://wa.test/v1/PN1/messages', 'SpringEdge whatsappBaseUrl');
check($seTr->sent[2]['url'] === 'https://wa.test/v1/PN2/messages', 'SpringEdge whatsappFor url');

echo 'PHP ' . PHP_VERSION . ": $pass passed, $fail failed\n";
exit($fail ? 1 : 0);
