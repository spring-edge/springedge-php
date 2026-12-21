<?php

namespace SpringEdge\Sms;

/**
 * Known SpringEdge SMS delivery status codes and plain-English descriptions.
 */
final class SmsStatuses
{
    const DELIVRD = 'DELIVRD';
    const AWAITED_DLR = 'AWAITED-DLR';
    const EXPIRED_DLR = 'EXPIRED-DLR';
    const UNDELIV = 'UNDELIV';
    const FAILED = 'FAILED';
    const EXPIRED = 'EXPIRED';
    const REJECTD = 'REJECTD';
    const DNDNUMB = 'DNDNUMB';
    const INVLD_NUM = 'INVLD-NUM';

    private const KNOWN = [
        self::DELIVRD => ['final' => true, 'delivered' => true, 'description' => 'Delivered'],
        self::AWAITED_DLR => ['final' => false, 'delivered' => false, 'description' => 'Sent, waiting for the delivery report'],
        self::EXPIRED_DLR => ['final' => true, 'delivered' => false, 'description' => 'No delivery report received'],
        self::UNDELIV => ['final' => true, 'delivered' => false, 'description' => 'Not delivered (phone off or out of reach)'],
        self::FAILED => ['final' => true, 'delivered' => false, 'description' => 'Failed'],
        self::EXPIRED => ['final' => true, 'delivered' => false, 'description' => 'Expired before delivery'],
        self::REJECTD => ['final' => true, 'delivered' => false, 'description' => 'Rejected by the operator (often a template or sender ID mismatch)'],
        self::DNDNUMB => ['final' => true, 'delivered' => false, 'description' => 'Blocked: the number is on DND'],
        self::INVLD_NUM => ['final' => true, 'delivered' => false, 'description' => 'Invalid number'],
    ];

    /**
     * True when the status is a known terminal state (all known codes except AWAITED-DLR).
     *
     * @param string|null $status
     * @return bool
     */
    public static function isFinal($status)
    {
        $info = self::lookup($status);
        return $info !== null && $info['final'];
    }

    /**
     * True when the status indicates successful delivery (DELIVRD).
     *
     * @param string|null $status
     * @return bool
     */
    public static function isDelivered($status)
    {
        $info = self::lookup($status);
        return $info !== null && $info['delivered'];
    }

    /**
     * Returns a plain-English description for known codes, or the input status as given if unknown or null.
     *
     * @param string|null $status
     * @return string|null
     */
    public static function describe($status)
    {
        if ($status === null) {
            return null;
        }
        $info = self::lookup($status);
        return $info !== null ? $info['description'] : (string) $status;
    }

    /**
     * @param mixed $status
     * @return array{final:bool, delivered:bool, description:string}|null
     */
    private static function lookup($status)
    {
        if (!is_string($status)) {
            return null;
        }
        $key = strtoupper(trim($status, " \t\n\r\f\v"));
        return self::KNOWN[$key] ?? null;
    }
}
