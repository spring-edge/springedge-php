<?php

namespace SpringEdge\Sms;

/**
 * Delivery status of a single SMS message returned by getStatus() or getGroupStatus().
 */
final class SmsStatus
{
    /** @var string|null */
    private $messageId;
    /** @var string|null */
    private $recipient;
    /** @var string|null */
    private $status;
    /** @var string|null */
    private $updatedAt;

    /**
     * @param string|null $messageId
     * @param string|null $recipient
     * @param string|null $status
     * @param string|null $updatedAt
     */
    public function __construct($messageId, $recipient, $status, $updatedAt)
    {
        $this->messageId = $messageId;
        $this->recipient = $recipient;
        $this->status = $status;
        $this->updatedAt = $updatedAt;
    }

    /**
     * SpringEdge message ID.
     *
     * @return string|null
     */
    public function getMessageId()
    {
        return $this->messageId;
    }

    /**
     * Recipient phone number, or null if omitted.
     *
     * @return string|null
     */
    public function getRecipient()
    {
        return $this->recipient;
    }

    /**
     * Delivery status code (for example DELIVRD or AWAITED-DLR), or null.
     *
     * @return string|null
     */
    public function getStatus()
    {
        return $this->status;
    }

    /**
     * Timestamp when the status was last updated, or null.
     *
     * @return string|null
     */
    public function getUpdatedAt()
    {
        return $this->updatedAt;
    }

    /**
     * True when the status is a known terminal state.
     *
     * @return bool
     */
    public function isFinal()
    {
        return SmsStatuses::isFinal($this->status);
    }

    /**
     * True when the message was delivered.
     *
     * @return bool
     */
    public function isDelivered()
    {
        return SmsStatuses::isDelivered($this->status);
    }

    /**
     * Plain-English description of the status code, or null.
     *
     * @return string|null
     */
    public function describe()
    {
        return SmsStatuses::describe($this->status);
    }

    /**
     * Returns an associative array with keys messageId, recipient, status, and updatedAt.
     *
     * @return array{messageId:?string, recipient:?string, status:?string, updatedAt:?string}
     */
    public function toArray()
    {
        return [
            'messageId' => $this->messageId,
            'recipient' => $this->recipient,
            'status' => $this->status,
            'updatedAt' => $this->updatedAt,
        ];
    }
}
