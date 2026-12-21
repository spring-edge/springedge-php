<?php

namespace SpringEdge\Sms;

use SpringEdge\ValidationException;
use SpringEdge\WhatsApp\Util;

/**
 * Parses GET query parameters sent by SpringEdge to an SMS delivery report callback URL.
 */
final class DeliveryReports
{
    /**
     * Parses delivery report query parameters (e.g. $_GET) into a DeliveryReport.
     *
     * @param array $query
     * @return DeliveryReport
     */
    public static function parse(array $query)
    {
        $messageId = self::firstParam($query, 'messageid');
        if ($messageId === null) {
            throw new ValidationException('Delivery report messageid is missing');
        }
        $status = self::firstParam($query, 'status');
        if ($status === null) {
            throw new ValidationException('Delivery report status is missing');
        }
        $recipient = self::firstParam($query, 'recipient');
        $label = self::firstParam($query, 'label');
        return new DeliveryReport($messageId, $status, $recipient, $label);
    }

    /**
     * @param array $params
     * @param string $key
     * @return string|null
     */
    private static function firstParam(array $params, $key)
    {
        if (!array_key_exists($key, $params)) {
            return null;
        }
        $v = $params[$key];
        if (is_array($v)) {
            $v = $v === [] ? null : reset($v);
        }
        $raw = Util::str($v);
        if ($raw === null || Util::charLength($raw) < 0 || Util::isBlank($raw)) {
            return null;
        }
        return trim($raw, " \t\n\r\f\v");
    }
}
