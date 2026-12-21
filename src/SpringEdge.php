<?php

namespace SpringEdge;

use SpringEdge\Sms\SmsClient;
use SpringEdge\WhatsApp\Client as WhatsAppClient;
use SpringEdge\WhatsApp\Transport\CurlTransport;
use SpringEdge\WhatsApp\Transport\StreamTransport;
use SpringEdge\WhatsApp\Transport\TransportInterface;
use SpringEdge\WhatsApp\Util;

/**
 * Combined SpringEdge SDK entry point sharing configuration across SMS and WhatsApp clients.
 */
final class SpringEdge
{
    /** @var SmsClient */
    private $sms;
    /** @var WhatsAppClient */
    private $whatsapp;
    /** @var array */
    private $whatsappBaseConfig;
    /** @var string|null */
    private $defaultWabaId;

    /**
     * @param array $config apiKey (required), sender, phoneNumberId, wabaId, smsBaseUrl, whatsappBaseUrl,
     *                      timeoutMs (or timeout, default 30000), maxRetries (2), transport, sleep, userAgent
     */
    public function __construct(array $config)
    {
        $t = Util::get($config, 'transport');
        if ($t !== null && !($t instanceof TransportInterface)) {
            throw new ValidationException('transport must implement TransportInterface');
        }
        $transport = $t ?? (function_exists('curl_init') ? new CurlTransport() : new StreamTransport());

        $shared = [
            'apiKey' => Util::get($config, 'apiKey'),
            'transport' => $transport,
        ];
        if (array_key_exists('timeoutMs', $config) && $config['timeoutMs'] !== null) {
            $shared['timeoutMs'] = $config['timeoutMs'];
        } elseif (array_key_exists('timeout', $config) && $config['timeout'] !== null) {
            $shared['timeoutMs'] = $config['timeout'];
        }
        if (array_key_exists('maxRetries', $config) && $config['maxRetries'] !== null) {
            $shared['maxRetries'] = $config['maxRetries'];
        }
        if (array_key_exists('sleep', $config) && $config['sleep'] !== null) {
            $shared['sleep'] = $config['sleep'];
        }
        if (array_key_exists('userAgent', $config) && $config['userAgent'] !== null) {
            $shared['userAgent'] = $config['userAgent'];
        }

        $smsConfig = $shared;
        if (array_key_exists('sender', $config)) {
            $smsConfig['sender'] = $config['sender'];
        }
        if (array_key_exists('smsBaseUrl', $config) && $config['smsBaseUrl'] !== null) {
            $smsConfig['baseUrl'] = $config['smsBaseUrl'];
        }

        $waBaseConfig = $shared;
        if (array_key_exists('whatsappBaseUrl', $config) && $config['whatsappBaseUrl'] !== null) {
            $waBaseConfig['baseUrl'] = $config['whatsappBaseUrl'];
        }

        $waConfig = $waBaseConfig;
        if (array_key_exists('phoneNumberId', $config)) {
            $waConfig['phoneNumberId'] = $config['phoneNumberId'];
        }
        if (array_key_exists('wabaId', $config)) {
            $waConfig['wabaId'] = $config['wabaId'];
        }

        $this->sms = new SmsClient($smsConfig);
        $this->whatsapp = new WhatsAppClient($waConfig);
        $this->whatsappBaseConfig = $waBaseConfig;
        $this->defaultWabaId = $this->whatsapp->getWabaId();
    }

    /**
     * Returns the shared SMS client instance.
     *
     * @return SmsClient
     */
    public function sms(): SmsClient
    {
        return $this->sms;
    }

    /**
     * Returns the shared WhatsApp client instance.
     *
     * @return WhatsAppClient
     */
    public function whatsapp(): WhatsAppClient
    {
        return $this->whatsapp;
    }

    /**
     * Creates a WhatsApp client for another phoneNumberId (and optionally wabaId),
     * reusing the shared API key, base URL, transport, retries, and timeouts.
     *
     * @param string $phoneNumberId
     * @param string|null $wabaId
     * @return WhatsAppClient
     */
    public function whatsappFor($phoneNumberId, $wabaId = null): WhatsAppClient
    {
        $cfg = $this->whatsappBaseConfig;
        $cfg['phoneNumberId'] = $phoneNumberId;
        $cfg['wabaId'] = func_num_args() >= 2 ? $wabaId : $this->defaultWabaId;
        return new WhatsAppClient($cfg);
    }
}
