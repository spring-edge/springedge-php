<?php

namespace SpringEdge;

/**
 * Error thrown when a SpringEdge API request fails or cannot be verified.
 *
 * getKind():
 * - invalid: stopped locally before any request was sent (bad input or config).
 * - refused: SpringEdge or WhatsApp refused the request; nothing was sent or charged.
 * - retry:   rate-limited (HTTP 429) after retries; nothing was sent.
 * - unknown: no clear answer (network error, timeout, 409, 5xx, unexpected reply);
 *            the message may or may not have been sent, so never resend blindly.
 */
class SpringEdgeException extends \RuntimeException
{
    const KIND_INVALID = 'invalid';
    const KIND_REFUSED = 'refused';
    const KIND_RETRY = 'retry';
    const KIND_UNKNOWN = 'unknown';

    const SMS_REASON_ACCOUNT = 'account';
    const SMS_REASON_PROMO_HOURS = 'promo_hours';
    const SMS_REASON_MESSAGE = 'message';

    /** @var string */
    private $kind;
    /** @var int|null */
    private $errorCode;
    /** @var int|null */
    private $httpStatus;
    /** @var string|null */
    private $details;
    /** @var int|null */
    private $retryAfter;
    /** @var string|null */
    private $smsReason;

    /**
     * @param string $message
     * @param string $kind
     * @param int|null $errorCode
     * @param int|null $httpStatus
     * @param string|null $details
     * @param int|null $retryAfter
     * @param string|null $smsReason
     * @param \Throwable|null $previous
     */
    public function __construct(
        $message,
        $kind,
        $errorCode = null,
        $httpStatus = null,
        $details = null,
        $retryAfter = null,
        $smsReason = null,
        ?\Throwable $previous = null
    ) {
        parent::__construct((string) $message, 0, $previous);
        $this->kind = $kind;
        $this->errorCode = $errorCode;
        $this->httpStatus = $httpStatus;
        $this->details = $details;
        $this->retryAfter = $retryAfter;
        $this->smsReason = $smsReason;
    }

    /**
     * Failure category: invalid, refused, retry, or unknown.
     *
     * @return string
     */
    public function getKind()
    {
        return $this->kind;
    }

    /**
     * WhatsApp or SpringEdge numeric error code, when available.
     *
     * @return int|null
     */
    public function getErrorCode()
    {
        return $this->errorCode;
    }

    /**
     * HTTP status code returned by the API, or null when no reply arrived.
     *
     * @return int|null
     */
    public function getHttpStatus()
    {
        return $this->httpStatus;
    }

    /**
     * Plain-language description of what went wrong, or null.
     *
     * @return string|null
     */
    public function getDetails()
    {
        return $this->details;
    }

    /**
     * Retry delay in seconds from the Retry-After header, or null.
     *
     * @return int|null
     */
    public function getRetryAfter()
    {
        return $this->retryAfter;
    }

    /**
     * SMS refusal classification (account, promo_hours, or message), or null.
     *
     * @return string|null
     */
    public function getSmsReason()
    {
        return $this->smsReason;
    }

    /**
     * True when nothing was sent, so falling back to SMS cannot duplicate the message.
     *
     * @return bool
     */
    public function canFallBackToSms()
    {
        return $this->kind !== self::KIND_UNKNOWN;
    }
}
