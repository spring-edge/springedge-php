<?php

namespace SpringEdge\WhatsApp\Transport;

/** Uses WordPress's HTTP API (wp_remote_request), as WordPress.org plugin reviewers require. */
class WordPressTransport implements TransportInterface
{
    public function request($method, $url, array $headers, $body, $timeoutMs)
    {
        $args = [
            'method' => $method,
            'headers' => $headers,
            'timeout' => max(1, (int) ceil($timeoutMs / 1000)),
            'redirection' => 0,
        ];
        if ($body !== null) {
            $args['body'] = $body;
        }
        $res = wp_remote_request($url, $args);
        if (is_wp_error($res)) {
            throw new \RuntimeException($res->get_error_message());
        }
        $h = wp_remote_retrieve_headers($res);
        if (is_object($h) && method_exists($h, 'getAll')) {
            $h = $h->getAll();
        }
        $out = [];
        foreach (is_array($h) ? $h : [] as $k => $v) {
            $out[strtolower((string) $k)] = is_array($v) ? (string) end($v) : (string) $v;
        }
        return [
            'status' => (int) wp_remote_retrieve_response_code($res),
            'headers' => $out,
            'body' => (string) wp_remote_retrieve_body($res),
        ];
    }
}
