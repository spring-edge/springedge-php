<?php

namespace SpringEdge\WhatsApp\Transport;

/** For PHP installs without the curl extension. */
class StreamTransport implements TransportInterface
{
    public function request($method, $url, array $headers, $body, $timeoutMs)
    {
        $lines = [];
        foreach ($headers as $k => $v) {
            $lines[] = $k . ': ' . $v;
        }
        $opts = [
            'method' => $method,
            'header' => implode("\r\n", $lines),
            'ignore_errors' => true,
            'follow_location' => 0,
            'max_redirects' => 0,
            'timeout' => max(1, $timeoutMs / 1000),
            'protocol_version' => 1.1,
        ];
        if ($body !== null) {
            $opts['content'] = $body;
        }
        $ctx = stream_context_create(['http' => $opts]);
        $fp = @fopen($url, 'rb', false, $ctx);
        if ($fp === false) {
            $e = error_get_last();
            throw new \RuntimeException($e ? $e['message'] : 'request failed');
        }
        $meta = stream_get_meta_data($fp);
        $content = stream_get_contents($fp);
        fclose($fp);
        if (!empty($meta['timed_out'])) {
            throw new \RuntimeException('timed out');
        }
        $status = 0;
        $respHeaders = [];
        $raw = isset($meta['wrapper_data']) && is_array($meta['wrapper_data']) ? $meta['wrapper_data'] : [];
        foreach ($raw as $line) {
            if (preg_match('#^HTTP/\S+\s+(\d{3})#', $line, $m)) {
                $status = (int) $m[1];
                $respHeaders = [];
            } elseif (($pos = strpos($line, ':')) !== false) {
                $respHeaders[strtolower(trim(substr($line, 0, $pos)))] = trim(substr($line, $pos + 1));
            }
        }
        if ($status === 0) {
            throw new \RuntimeException('no HTTP status in the reply');
        }
        return ['status' => $status, 'headers' => $respHeaders, 'body' => (string) $content];
    }
}
