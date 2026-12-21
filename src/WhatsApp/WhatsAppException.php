<?php

namespace SpringEdge\WhatsApp;

use SpringEdge\SpringEdgeException;

/**
 * A request that did not succeed. getKind():
 * - invalid: stopped here before anything was sent (bad input or settings).
 * - refused: SpringEdge or WhatsApp refused it. Nothing was sent or charged.
 * - retry:   too many calls (HTTP 429). Nothing was sent; try later with the same Idempotency-Key.
 * - unknown: no clear answer (timeout, 409, 5xx). It MAY have been sent: check the status, never resend blindly.
 */
class WhatsAppException extends SpringEdgeException
{
    /**
     * @param string $message
     * @param string $kind
     * @param int|null $errorCode
     * @param int|null $httpStatus
     * @param string|null $details
     * @param int|null $retryAfter
     * @param \Throwable|null $previous
     */
    public function __construct($message, $kind, $errorCode = null, $httpStatus = null, $details = null, $retryAfter = null, ?\Throwable $previous = null)
    {
        parent::__construct($message, $kind, $errorCode, $httpStatus, $details, $retryAfter, null, $previous);
    }
}
