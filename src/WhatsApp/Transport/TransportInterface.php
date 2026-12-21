<?php

namespace SpringEdge\WhatsApp\Transport;

interface TransportInterface
{
    /**
     * Sends one HTTP request. Throw an exception on network failure or timeout.
     *
     * @param array<string,string> $headers
     * @return array{status:int, headers:array<string,string>, body:string} header names in lower case
     */
    public function request($method, $url, array $headers, $body, $timeoutMs);
}
