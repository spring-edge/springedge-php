<?php

namespace SpringEdge\Sms;

/**
 * Result returned by SmsClient::send().
 */
final class SmsSendResult
{
    /** @var string|null */
    private $groupId;
    /** @var string[] */
    private $messageIds;
    /** @var string|null */
    private $status;
    /** @var string[] */
    private $recipients;

    /**
     * @param string|null $groupId
     * @param string[] $messageIds
     * @param string|null $status
     * @param string[] $recipients
     */
    public function __construct($groupId, array $messageIds, $status, array $recipients)
    {
        $this->groupId = $groupId;
        $this->messageIds = array_values($messageIds);
        $this->status = $status;
        $this->recipients = array_values($recipients);
    }

    /**
     * SpringEdge batch group ID, or null if omitted.
     *
     * @return string|null
     */
    public function getGroupId()
    {
        return $this->groupId;
    }

    /**
     * Individual message IDs returned by SpringEdge.
     *
     * @return string[]
     */
    public function getMessageIds()
    {
        return $this->messageIds;
    }

    /**
     * Initial status returned by SpringEdge (often AWAITED-DLR), or null.
     *
     * @return string|null
     */
    public function getStatus()
    {
        return $this->status;
    }

    /**
     * Normalized recipient mobile numbers the SMS was sent to.
     *
     * @return string[]
     */
    public function getRecipients()
    {
        return $this->recipients;
    }

    /**
     * Returns an associative array with keys groupId, messageIds, status, and recipients.
     *
     * @return array{groupId:?string, messageIds:string[], status:?string, recipients:string[]}
     */
    public function toArray()
    {
        return [
            'groupId' => $this->groupId,
            'messageIds' => $this->messageIds,
            'status' => $this->status,
            'recipients' => $this->recipients,
        ];
    }
}
