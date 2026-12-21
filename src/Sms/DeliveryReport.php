<?php

namespace SpringEdge\Sms;

/**
 * Parsed callback delivery report received from SpringEdge via DeliveryReports::parse().
 */
final class DeliveryReport
{
    /** @var string */
    private $messageId;
    /** @var string */
    private $status;
    /** @var string|null */
    private $recipient;
    /** @var string|null */
    private $label;

    /**
     * @param string $messageId
     * @param string $status
     * @param string|null $recipient
     * @param string|null $label
     */
    public function __construct($messageId, $status, $recipient, $label)
    {
        $this->messageId = (string) $messageId;
        $this->status = (string) $status;
        $this->recipient = $recipient;
        $this->label = $label;
    }

    /**
     * SpringEdge message ID.
     *
     * @return string
     */
    public function getMessageId()
    {
        return $this->messageId;
    }

    /**
     * Delivery status code (for example DELIVRD or UNDELIV).
     *
     * @return string
     */
    public function getStatus()
    {
        return $this->status;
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
     * Label passed when sending the SMS, or null if omitted.
     *
     * @return string|null
     */
    public function getLabel()
    {
        return $this->label;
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
     * Plain-English description of the status code.
     *
     * @return string|null
     */
    public function describe()
    {
        return SmsStatuses::describe($this->status);
    }

    /**
     * Returns an associative array with keys messageId, status, recipient, and label.
     *
     * @return array{messageId:string, status:string, recipient:?string, label:?string}
     */
    public function toArray()
    {
        return [
            'messageId' => $this->messageId,
            'status' => $this->status,
            'recipient' => $this->recipient,
            'label' => $this->label,
        ];
    }
}
