<?php

namespace SpringEdge\Sms;

use SpringEdge\SpringEdgeException;
use SpringEdge\ValidationException;
use SpringEdge\WhatsApp\Transport\CurlTransport;
use SpringEdge\WhatsApp\Transport\StreamTransport;
use SpringEdge\WhatsApp\Transport\TransportInterface;
use SpringEdge\WhatsApp\Util;

/**
 * SpringEdge SMS API client for sending Indian DLT SMS and querying credits, senders, templates, and delivery status.
 */
class SmsClient
{
    const DEFAULT_BASE_URL = 'https://web.springedge.com/api';
    const MAX_GSM_CHARS = 2800;
    const MAX_UNICODE_CHARS = 1400;

    /** @var string */
    private $apiKey;
    /** @var string|null */
    private $sender;
    /** @var string */
    private $baseUrl;
    /** @var int */
    private $timeoutMs;
    /** @var int */
    private $maxRetries;
    /** @var TransportInterface */
    private $transport;
    /** @var callable */
    private $sleep;
    /** @var string|null */
    private $userAgent;

    /**
     * @param array $config apiKey (required), sender, baseUrl, timeoutMs (30000),
     *                      maxRetries (2, after HTTP 429 only), transport (TransportInterface), sleep (callable(int $ms)), userAgent
     */
    public function __construct(array $config)
    {
        $key = Util::get($config, 'apiKey');
        if (!is_string($key) || Util::charLength($key) < 0 || Util::isBlank($key)) {
            throw new ValidationException('API key is missing');
        }
        $this->apiKey = trim($key, " \t\n\r\f\v");

        $sender = Util::str(Util::get($config, 'sender'));
        $this->sender = ($sender !== null && Util::charLength($sender) >= 0 && !Util::isBlank($sender))
            ? trim($sender, " \t\n\r\f\v")
            : null;

        $base = Util::get($config, 'baseUrl');
        $rawUrl = $base !== null ? rtrim((string) $base, '/') : self::DEFAULT_BASE_URL;
        if (!preg_match('#^https?://\S+$#D', $rawUrl)) {
            throw new ValidationException('Base URL must start with http:// or https://');
        }
        $this->baseUrl = $rawUrl;

        $timeout = Util::get($config, 'timeoutMs');
        if ($timeout !== null) {
            $tVal = Util::toInt($timeout);
            if ($tVal === null || $tVal <= 0) {
                throw new ValidationException('timeoutMs must be positive');
            }
            $this->timeoutMs = $tVal;
        } else {
            $this->timeoutMs = 30000;
        }

        $this->maxRetries = max(0, (int) (Util::get($config, 'maxRetries') ?? 2));

        $t = Util::get($config, 'transport');
        if ($t !== null && !($t instanceof TransportInterface)) {
            throw new ValidationException('transport must implement TransportInterface');
        }
        $this->transport = $t ?? (function_exists('curl_init') ? new CurlTransport() : new StreamTransport());

        $s = Util::get($config, 'sleep');
        $this->sleep = is_callable($s) ? $s : function ($ms) {
            usleep((int) $ms * 1000);
        };

        $ua = Util::get($config, 'userAgent');
        $this->userAgent = (is_string($ua) && Util::charLength($ua) >= 0 && !Util::isBlank($ua))
            ? trim($ua, " \t\n\r\f\v")
            : null;
    }

    /**
     * Default sender ID configured on this client, or null.
     *
     * @return string|null
     */
    public function getSender()
    {
        return $this->sender;
    }

    /**
     * Sends an SMS to one or more Indian mobile numbers.
     *
     * @param string|string[] $to Single number, delimited list (comma, semicolon, newline), or array of numbers
     * @param string $message Message text
     * @param array $options sender, unicode (bool|null), callbackUrl, label
     * @return SmsSendResult
     */
    public function send($to, $message, array $options = [])
    {
        $recipients = SmsText::recipients($to);

        $optSender = Util::get($options, 'sender');
        $rawSender = $optSender !== null ? Util::str($optSender) : $this->sender;
        if (!is_string($rawSender) || Util::charLength($rawSender) < 0 || Util::isBlank($rawSender)) {
            throw new ValidationException('Sender ID is missing');
        }
        $sender = trim($rawSender, " \t\n\r\f\v");

        if (!is_string($message)) {
            throw new ValidationException('Message must be text');
        }
        $msgLen = Util::charLength($message);
        if ($msgLen < 0) {
            throw new ValidationException('Message is not valid UTF-8');
        }
        if (Util::isBlank($message)) {
            throw new ValidationException('Message is empty');
        }

        $needsUnicode = SmsText::needsUnicode($message);
        $unicodeOpt = Util::get($options, 'unicode');
        if ($unicodeOpt !== null && !is_bool($unicodeOpt)) {
            throw new ValidationException('unicode option must be a boolean');
        }
        if ($unicodeOpt === false && $needsUnicode) {
            throw new ValidationException('Message contains non-GSM characters and requires Unicode');
        }
        $useUnicode = $unicodeOpt !== null ? $unicodeOpt : $needsUnicode;
        $maxLen = $useUnicode ? self::MAX_UNICODE_CHARS : self::MAX_GSM_CHARS;
        if ($msgLen > $maxLen) {
            throw new ValidationException('Message is longer than ' . $maxLen . ' characters');
        }

        $callbackUrl = Util::get($options, 'callbackUrl');
        $label = Util::get($options, 'label');
        if ($callbackUrl !== null && (!is_string($callbackUrl) || !preg_match('#^https?://\S+$#iD', $callbackUrl))) {
            throw new ValidationException('Callback URL must start with http:// or https://');
        }
        if ($label !== null && (!is_string($label) || !preg_match('/^[A-Za-z0-9_-]{1,100}$/D', $label))) {
            throw new ValidationException('Label must be 1 to 100 letters, digits, underscores, or hyphens');
        }
        if ($callbackUrl !== null && $label === null) {
            throw new ValidationException('A label is required when callbackUrl is given');
        }

        $fields = [
            'sender' => $sender,
            'to' => implode(',', $recipients),
            'message' => $message,
        ];
        if ($useUnicode) {
            $fields['unicode'] = '1';
        }
        if ($callbackUrl !== null) {
            $fields['callbackurl'] = $callbackUrl;
        }
        if ($label !== null) {
            $fields['label'] = $label;
        }

        $res = $this->post('web/send', $fields, true);
        $json = $this->parseCheckedReply($res, true);
        if (!is_object($json)) {
            throw $this->unexpectedReply(true, $res);
        }
        $m = get_object_vars($json);
        $groupId = self::nonBlankStr(Util::get($m, 'groupID'));
        $messageIds = self::parseMessageIds(Util::get($m, 'MessageIDs'));
        if ($groupId === null && $messageIds === []) {
            throw $this->unexpectedReply(true, $res);
        }
        $status = self::nonBlankStr(Util::get($m, 'status'));
        return new SmsSendResult($groupId, $messageIds, $status, $recipients);
    }

    /**
     * Checks delivery status for a single SMS message ID.
     *
     * @param string $messageId
     * @return SmsStatus
     */
    public function getStatus($messageId)
    {
        if (!is_string($messageId) || Util::charLength($messageId) < 0 || Util::isBlank($messageId)) {
            throw new ValidationException('Message ID is missing');
        }
        $cleanId = trim($messageId, " \t\n\r\f\v");
        $res = $this->post('status/message', ['messageid' => $cleanId], false);
        $json = $this->parseCheckedReply($res, false);
        if (!is_object($json)) {
            throw $this->unexpectedReply(false, $res);
        }
        return self::parseStatusRow(get_object_vars($json), $cleanId);
    }

    /**
     * Checks delivery status for all messages in a batch group ID.
     *
     * @param string|int $groupId
     * @return SmsStatus[]
     */
    public function getGroupStatus($groupId)
    {
        if (is_int($groupId)) {
            $cleanId = (string) $groupId;
        } elseif (is_string($groupId) && Util::charLength($groupId) >= 0 && !Util::isBlank($groupId)) {
            $cleanId = trim($groupId, " \t\n\r\f\v");
        } else {
            throw new ValidationException('Group ID is missing');
        }

        $res = $this->post('status/group', ['messagegid' => $cleanId], false);
        $json = $this->parseCheckedReply($res, false);
        if (is_array($json)) {
            $out = [];
            foreach ($json as $item) {
                if (!is_object($item)) {
                    throw $this->unexpectedReply(false, $res);
                }
                $out[] = self::parseStatusRow(get_object_vars($item), null);
            }
            return $out;
        }
        if (is_object($json)) {
            $m = get_object_vars($json);
            if (self::nonBlankStr(Util::get($m, 'id')) !== null) {
                return [self::parseStatusRow($m, null)];
            }
        }
        throw $this->unexpectedReply(false, $res);
    }

    /**
     * Returns the remaining SMS credit balance on the SpringEdge account.
     *
     * @return int|float
     */
    public function getBalance()
    {
        $res = $this->post('status/credit', [], false);
        $json = $this->parseCheckedReply($res, false);
        if (!is_object($json)) {
            throw $this->unexpectedReply(false, $res);
        }
        $raw = Util::get(get_object_vars($json), 'credits');
        if (is_int($raw) || (is_float($raw) && is_finite($raw))) {
            return $raw;
        }
        if (is_string($raw)) {
            $t = trim($raw, " \t\n\r\f\v");
            if (preg_match('/^-?\d+(?:\.\d+)?$/D', $t)) {
                if (strpos($t, '.') === false && (string) (int) $t === $t) {
                    return (int) $t;
                }
                $d = (float) $t;
                if (is_finite($d)) {
                    return $d;
                }
            }
        }
        throw $this->unexpectedReply(false, $res);
    }

    /**
     * Lists approved sender IDs (headers) on the SpringEdge account.
     *
     * @return SmsSender[]
     */
    public function listSenders()
    {
        $res = $this->post('web/get_headers', [], false);
        $json = $this->parseCheckedReply($res, false);
        if (!is_object($json)) {
            throw $this->unexpectedReply(false, $res);
        }
        $rawHeaders = Util::get(get_object_vars($json), 'headers');
        if (!is_array($rawHeaders)) {
            throw $this->unexpectedReply(false, $res);
        }
        $out = [];
        foreach ($rawHeaders as $item) {
            if (!is_object($item)) {
                throw $this->unexpectedReply(false, $res);
            }
            $row = get_object_vars($item);
            $name = Util::str(Util::get($row, 'header_name'));
            $type = Util::str(Util::get($row, 'type'));
            $templateCount = Util::toInt(Util::get($row, 'templates'));
            $out[] = new SmsSender($name, $type, $templateCount);
        }
        return $out;
    }

    /**
     * Lists approved DLT templates for the given sender ID, or the default sender if omitted.
     *
     * @param string|null $sender
     * @return SmsTemplate[]
     */
    public function listTemplates($sender = null)
    {
        $rawSender = $sender !== null ? Util::str($sender) : $this->sender;
        if (!is_string($rawSender) || Util::charLength($rawSender) < 0 || Util::isBlank($rawSender)) {
            throw new ValidationException('Sender ID is missing');
        }
        $res = $this->post('web/get_templates', ['sender' => trim($rawSender, " \t\n\r\f\v")], false);
        $json = $this->parseCheckedReply($res, false);
        if (!is_object($json)) {
            throw $this->unexpectedReply(false, $res);
        }
        $rawTemplates = Util::get(get_object_vars($json), 'templates');
        if (!is_array($rawTemplates)) {
            throw $this->unexpectedReply(false, $res);
        }
        $out = [];
        foreach ($rawTemplates as $item) {
            if (!is_object($item)) {
                throw $this->unexpectedReply(false, $res);
            }
            $text = Util::str(Util::get(get_object_vars($item), 'template_text'));
            if ($text === null) {
                throw $this->unexpectedReply(false, $res);
            }
            $out[] = new SmsTemplate($text, SmsText::countVariables($text));
        }
        return $out;
    }

    /**
     * @param string $endpoint
     * @param array<string, string> $fields
     * @param bool $isSend
     * @return array{status:int, headers:array<string, string>, body:string}
     */
    private function post($endpoint, array $fields, $isSend)
    {
        $form = ['apikey' => $this->apiKey] + $fields + ['format' => 'json'];
        $body = http_build_query($form, '', '&');

        $headers = [
            'content-type' => 'application/x-www-form-urlencoded; charset=utf-8',
            'accept' => 'application/json',
        ];
        if ($this->userAgent !== null) {
            $headers['user-agent'] = $this->userAgent;
        }

        $url = $this->baseUrl . '/' . $endpoint;
        for ($attempt = 0;; $attempt++) {
            try {
                $res = $this->transport->request('POST', $url, $headers, $body, $this->timeoutMs);
            } catch (\Throwable $e) {
                $reason = $this->redact($e->getMessage());
                if ($reason === null || Util::isBlank($reason)) {
                    $reason = 'network error';
                }
                $msg = $isSend
                    ? 'No answer from SpringEdge (' . $reason . '): the SMS may or may not have been sent'
                    : 'No answer from SpringEdge (' . $reason . ')';
                throw new SpringEdgeException($msg, SpringEdgeException::KIND_UNKNOWN, null, null, $reason, null, null, $e);
            }

            $status = (int) $res['status'];
            $rh = [];
            foreach (Util::arr(Util::get($res, 'headers')) as $k => $v) {
                $rh[strtolower((string) $k)] = (string) $v;
            }
            if ($status === 429 && $attempt < $this->maxRetries) {
                $wait = min(60, max(1, self::retryAfter($rh) ?? 1));
                call_user_func($this->sleep, $wait * 1000);
                continue;
            }
            return ['status' => $status, 'headers' => $rh, 'body' => (string) $res['body']];
        }
    }

    /**
     * @param array{status:int, headers:array<string, string>, body:string} $res
     * @param bool $isSend
     * @return mixed
     */
    private function parseCheckedReply(array $res, $isSend)
    {
        $status = $res['status'];
        $bodyText = $res['body'];

        if ($status === 429) {
            throw new SpringEdgeException(
                'Too many requests (HTTP 429): try again later',
                SpringEdgeException::KIND_RETRY,
                null,
                $status,
                $this->clipDetails($bodyText),
                self::retryAfter($res['headers']),
                null
            );
        }
        if ($status >= 500) {
            $msg = $isSend
                ? 'SpringEdge server error (HTTP ' . $status . '): the SMS may or may not have been sent'
                : 'SpringEdge server error (HTTP ' . $status . ')';
            throw new SpringEdgeException(
                $msg,
                SpringEdgeException::KIND_UNKNOWN,
                null,
                $status,
                $this->clipDetails($bodyText),
                null,
                null
            );
        }

        $json = json_decode($bodyText);
        $invalidJson = json_last_error() !== JSON_ERROR_NONE;
        $is2xx = $status >= 200 && $status < 300;

        $rawError = null;
        if (!$invalidJson && is_object($json)) {
            $errVal = Util::get(get_object_vars($json), 'error');
            if (is_string($errVal) && !Util::isBlank($errVal)) {
                $rawError = $errVal;
            }
        } elseif (!$invalidJson && is_string($json) && !Util::isBlank($json)) {
            $rawError = $json;
        } elseif ($invalidJson && !$is2xx && !Util::isBlank($bodyText)) {
            $rawError = $bodyText;
        }

        if ($rawError !== null) {
            $cleaned = $this->cleanErrorText($rawError);
            $reason = SmsText::errorReason($cleaned);
            throw new SpringEdgeException(
                $cleaned,
                SpringEdgeException::KIND_REFUSED,
                null,
                $status,
                $cleaned,
                null,
                $reason
            );
        }

        if (!$is2xx) {
            $msg = 'HTTP ' . $status;
            throw new SpringEdgeException(
                $msg,
                SpringEdgeException::KIND_REFUSED,
                null,
                $status,
                $msg,
                null,
                null
            );
        }

        if ($invalidJson) {
            throw $this->unexpectedReply($isSend, $res);
        }
        return $json;
    }

    /**
     * @param bool $isSend
     * @param array{status:int, headers:array<string, string>, body:string} $res
     * @return SpringEdgeException
     */
    private function unexpectedReply($isSend, array $res)
    {
        $msg = $isSend
            ? 'Unexpected reply from SpringEdge: the SMS may or may not have been sent'
            : 'Unexpected reply from SpringEdge';
        return new SpringEdgeException(
            $msg,
            SpringEdgeException::KIND_UNKNOWN,
            null,
            $res['status'],
            $this->clipDetails($res['body']),
            null,
            null
        );
    }

    /**
     * @param array $row
     * @param string|null $fallbackMessageId
     * @return SmsStatus
     */
    private static function parseStatusRow(array $row, $fallbackMessageId)
    {
        $id = self::nonBlankStr(Util::get($row, 'id')) ?? $fallbackMessageId;
        $recipient = self::nonBlankStr(Util::get($row, 'Recipient'));
        $status = self::nonBlankStr(Util::get($row, 'status'));
        $updatedAt = self::nonBlankStr(Util::get($row, 'UpdatedTime'));
        return new SmsStatus($id, $recipient, $status, $updatedAt);
    }

    /**
     * @param mixed $raw
     * @return string[]
     */
    private static function parseMessageIds($raw)
    {
        $out = [];
        if (is_string($raw)) {
            foreach (explode(',', $raw) as $part) {
                $t = trim($part, " \t\n\r\f\v");
                if ($t !== '') {
                    $out[] = $t;
                }
            }
        } elseif (is_array($raw)) {
            foreach ($raw as $item) {
                $s = self::nonBlankStr($item);
                if ($s !== null) {
                    $out[] = $s;
                }
            }
        }
        return $out;
    }

    /**
     * @param mixed $v
     * @return string|null
     */
    private static function nonBlankStr($v)
    {
        $s = Util::str($v);
        if ($s === null || Util::isBlank($s)) {
            return null;
        }
        return trim($s, " \t\n\r\f\v");
    }

    /**
     * @param array<string, string> $headers
     * @return int|null
     */
    private static function retryAfter(array $headers)
    {
        $v = Util::get($headers, 'retry-after');
        return (is_string($v) && preg_match('/^\d+$/D', trim($v))) ? (int) trim($v) : null;
    }

    /**
     * @param string $raw
     * @return string
     */
    private function cleanErrorText($raw)
    {
        $s = $this->redact($raw);
        $s = preg_replace('/[ \t\n\r\f\v]+/', ' ', $s);
        $s = trim($s, " \t\n\r\f\v");
        return self::clip($s, 500);
    }

    /**
     * @param string|null $raw
     * @return string|null
     */
    private function clipDetails($raw)
    {
        if ($raw === null || $raw === '') {
            return null;
        }
        $redacted = $this->redact($raw);
        $trimmed = trim($redacted, " \t\n\r\f\v");
        if ($trimmed === '') {
            return null;
        }
        return self::clip($trimmed, 500);
    }

    /**
     * @param string $s
     * @param int $maxChars
     * @return string
     */
    private static function clip($s, $maxChars)
    {
        $len = Util::charLength($s);
        if ($len >= 0) {
            if ($len <= $maxChars) {
                return $s;
            }
            if (preg_match('/^.{0,' . (int) $maxChars . '}/us', $s, $m) === 1) {
                return $m[0];
            }
        }
        return strlen($s) <= $maxChars ? $s : substr($s, 0, $maxChars);
    }

    /**
     * @param string|null $text
     * @return string|null
     */
    private function redact($text)
    {
        if ($text === null) {
            return null;
        }
        $result = str_replace($this->apiKey, '***', (string) $text);
        $encoded = urlencode($this->apiKey);
        if ($encoded !== $this->apiKey) {
            $result = str_replace($encoded, '***', $result);
        }
        $rawEncoded = rawurlencode($this->apiKey);
        if ($rawEncoded !== $this->apiKey && $rawEncoded !== $encoded) {
            $result = str_replace($rawEncoded, '***', $result);
        }
        return $result;
    }
}
