<?php

namespace SpringEdge;

/**
 * Normalizes phone numbers into the formats expected by SpringEdge's WhatsApp and SMS APIs.
 */
final class Phone
{
    /**
     * Turns a phone number as people type it into the form the API expects:
     * Indian numbers as 91XXXXXXXXXX, other countries as +<country><number>.
     * Ten digits without a country code are read as Indian, as the API itself does.
     *
     * @param string|int $input
     * @return string
     */
    public static function normalize($input)
    {
        if (is_int($input) && $input > 0) {
            $input = (string) $input;
        }
        if (!is_string($input)) {
            throw new ValidationException('Phone number is missing');
        }
        $raw = trim($input);
        if ($raw === '') {
            throw new ValidationException('Phone number is missing');
        }
        if (!preg_match('/^\+?[0-9 ().\-]+$/', $raw)) {
            throw new ValidationException('Phone number "' . $raw . '" has characters that are not digits');
        }
        $international = substr($raw, 0, 1) === '+';
        $digits = preg_replace('/\D/', '', $raw);
        if (!$international && substr($digits, 0, 2) === '00') {
            $international = true;
            $digits = substr($digits, 2);
        }
        $len = strlen($digits);
        if ($international) {
            if ($len < 8 || $len > 15 || $digits[0] === '0') {
                throw new ValidationException('Phone number "' . $raw . '" is not a valid international number');
            }
            if ($len === 12 && substr($digits, 0, 2) === '91') {
                return $digits;
            }
            return '+' . $digits;
        }
        if ($len === 10 && $digits[0] !== '0') {
            return '91' . $digits;
        }
        if ($len === 11 && $digits[0] === '0' && $digits[1] !== '0') {
            return '91' . substr($digits, 1);
        }
        if ($len === 12 && substr($digits, 0, 2) === '91') {
            return $digits;
        }
        if ($len === 13 && substr($digits, 0, 3) === '091') {
            return substr($digits, 1);
        }
        if ($len >= 11 && $len <= 15 && $digits[0] !== '0') {
            return '+' . $digits;
        }
        throw new ValidationException('Phone number "' . $raw . '" is not a valid mobile number');
    }

    /**
     * Normalizes an Indian mobile number to 91XXXXXXXXXX and verifies it starts with 6, 7, 8, or 9.
     *
     * @param string|int $input
     * @return string
     */
    public static function normalizeIndianMobile($input)
    {
        $normalized = self::normalize($input);
        if (!preg_match('/^91[6-9][0-9]{9}$/', $normalized)) {
            throw new ValidationException('Phone number "' . trim((string) $input) . '" is not an Indian mobile number');
        }
        return $normalized;
    }
}
