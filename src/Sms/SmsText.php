<?php

namespace SpringEdge\Sms;

use SpringEdge\Phone;
use SpringEdge\SpringEdgeException;
use SpringEdge\ValidationException;
use SpringEdge\WhatsApp\Util;

/**
 * Pure local helpers for SMS text inspection, part counting, template filling, recipient cleaning, and error mapping.
 */
final class SmsText
{
    private const GSM_BASIC = '@£$¥èéùìòÇ' . "\n" . 'Øø' . "\r" . 'ÅåΔ_ΦΓΛΩΠΨΣΘΞÆæßÉ !"#¤%&\'()*+,-./0123456789:;<=>?¡ABCDEFGHIJKLMNOPQRSTUVWXYZÄÖÑÜ§¿abcdefghijklmnopqrstuvwxyzäöñüà';
    private const GSM_EXT = "\f" . '^{}\\[~]|€';
    private const PLACEHOLDER = '{#var#}';
    private const MAX_TEMPLATE_VAR_CHARS = 30;
    private const ACCOUNT_ERRORS = [
        'invalid api key',
        'invalid credentials or inactive account',
        'insufficent funds',
        'insufficient funds',
        'insufficient credits',
        'invalid sender id',
    ];

    /**
     * Returns true when the text contains any character outside the GSM 03.38 basic and extension sets.
     *
     * @param string $text
     * @return bool
     */
    public static function needsUnicode($text)
    {
        $chars = self::splitChars($text);
        $map = self::gsmMap();
        foreach ($chars as $ch) {
            if (!isset($map[$ch])) {
                return true;
            }
        }
        return false;
    }

    /**
     * Counts characters (GSM septets or UTF-16 code units) and SMS segments for the given text.
     *
     * @param string $text
     * @return SmsParts
     */
    public static function countParts($text)
    {
        $chars = self::splitChars($text);
        $map = self::gsmMap();
        $septets = 0;
        $unicode = false;
        foreach ($chars as $ch) {
            if (isset($map[$ch])) {
                $septets += $map[$ch];
            } else {
                $unicode = true;
                break;
            }
        }
        if ($unicode) {
            $units = 0;
            foreach ($chars as $ch) {
                $units += strlen($ch) === 4 ? 2 : 1;
            }
            $parts = $units === 0 ? 0 : ($units <= 70 ? 1 : intdiv($units + 66, 67));
            return new SmsParts(true, $units, $parts);
        }
        $parts = $septets === 0 ? 0 : ($septets <= 160 ? 1 : intdiv($septets + 152, 153));
        return new SmsParts(false, $septets, $parts);
    }

    /**
     * Replaces each {#var#} placeholder in order, enforcing the DLT 30-character variable limit.
     * Accepts either a single list array of values or variadic values.
     *
     * @param string $template
     * @param mixed ...$values
     * @return string
     */
    public static function fillTemplate($template, ...$values)
    {
        if (!is_string($template)) {
            throw new ValidationException('Template text is missing');
        }
        if (Util::charLength($template) < 0) {
            throw new ValidationException('Template text is not valid UTF-8');
        }
        if (count($values) === 1 && is_array($values[0])) {
            if (!Util::isList($values[0])) {
                throw new ValidationException('Template values must be a list');
            }
            $list = $values[0];
        } else {
            $list = $values;
        }

        $count = self::countVariables($template);
        $problems = [];
        if (count($list) !== $count) {
            $problems[] = 'expected ' . $count . ' value(s), got ' . count($list);
        }
        $cleaned = [];
        foreach (array_values($list) as $i => $val) {
            $pos = $i + 1;
            $s = Util::str($val);
            if ($s === null) {
                $problems[] = 'value ' . $pos . ' must be text or a number';
                continue;
            }
            $len = Util::charLength($s);
            if ($len < 0) {
                $problems[] = 'value ' . $pos . ' is not valid UTF-8';
            } elseif (Util::isBlank($s)) {
                $problems[] = 'value ' . $pos . ' is empty';
            } elseif (self::hasLineBreak($s)) {
                $problems[] = 'value ' . $pos . ' contains a line break';
            } elseif ($len > self::MAX_TEMPLATE_VAR_CHARS) {
                $problems[] = 'value ' . $pos . ' is longer than ' . self::MAX_TEMPLATE_VAR_CHARS . ' characters';
            } else {
                $cleaned[] = $s;
            }
        }
        if ($problems !== []) {
            throw new ValidationException('Invalid template values: ' . implode('; ', $problems));
        }
        if ($count === 0) {
            return $template;
        }
        $out = '';
        $pos = 0;
        $plen = strlen(self::PLACEHOLDER);
        for ($i = 0; $i < $count; $i++) {
            $next = strpos($template, self::PLACEHOLDER, $pos);
            if ($next > $pos) {
                $out .= substr($template, $pos, $next - $pos);
            }
            $out .= $cleaned[$i];
            $pos = $next + $plen;
        }
        if ($pos < strlen($template)) {
            $out .= substr($template, $pos);
        }
        return $out;
    }

    /**
     * Splits a recipient string (on commas, semicolons, and line breaks) or normalizes a list of
     * Indian mobile numbers, ignoring blank entries and deduplicating while keeping order.
     *
     * @param string|array $to
     * @return string[]
     */
    public static function recipients($to)
    {
        if (is_string($to)) {
            $items = preg_split('/[,;\r\n]+/', $to);
            if (!is_array($items)) {
                throw new ValidationException('Phone number is missing');
            }
        } elseif (is_array($to) && Util::isList($to)) {
            $items = $to;
        } else {
            throw new ValidationException('Phone number is missing');
        }

        $seen = [];
        $out = [];
        foreach ($items as $item) {
            if (is_string($item) && Util::isBlank($item)) {
                continue;
            }
            $normalized = Phone::normalizeIndianMobile($item);
            $key = '#' . $normalized;
            if (!isset($seen[$key])) {
                $seen[$key] = true;
                $out[] = $normalized;
            }
        }
        if ($out === []) {
            throw new ValidationException('At least one recipient phone number is required');
        }
        return $out;
    }

    /**
     * Classifies a SpringEdge SMS API error message into account, promo_hours, or message.
     *
     * @param string|null $apiErrorText
     * @return string|null
     */
    public static function errorReason($apiErrorText)
    {
        if ($apiErrorText === null) {
            return null;
        }
        if (!is_string($apiErrorText)) {
            return SpringEdgeException::SMS_REASON_MESSAGE;
        }
        $norm = preg_replace('/[ \t\n\r\f\v]+/', ' ', $apiErrorText);
        $norm = rtrim(trim($norm, " \t\n\r\f\v"), '.');
        $norm = strtolower($norm);
        foreach (self::ACCOUNT_ERRORS as $prefix) {
            if (self::matchesPrefix($norm, $prefix)) {
                return SpringEdgeException::SMS_REASON_ACCOUNT;
            }
        }
        if (self::matchesPrefix($norm, 'promo time exceeded')) {
            return SpringEdgeException::SMS_REASON_PROMO_HOURS;
        }
        return SpringEdgeException::SMS_REASON_MESSAGE;
    }

    /**
     * Counts {#var#} placeholders in a template string.
     *
     * @param string $template
     * @return int
     */
    public static function countVariables($template)
    {
        return substr_count($template, self::PLACEHOLDER);
    }

    /**
     * @param mixed $text
     * @return string[]
     */
    private static function splitChars($text)
    {
        if (!is_string($text)) {
            throw new ValidationException('Message must be text');
        }
        $matches = [];
        if (@preg_match_all('/./us', $text, $matches) === false) {
            throw new ValidationException('Message is not valid UTF-8');
        }
        return $matches[0];
    }

    /**
     * @return array<string, int>
     */
    private static function gsmMap()
    {
        static $map = null;
        if ($map !== null) {
            return $map;
        }
        $map = [];
        preg_match_all('/./us', self::GSM_BASIC, $basic);
        foreach ($basic[0] as $ch) {
            $map[$ch] = 1;
        }
        preg_match_all('/./us', self::GSM_EXT, $ext);
        foreach ($ext[0] as $ch) {
            $map[$ch] = 2;
        }
        return $map;
    }

    /**
     * @param string $s
     * @return bool
     */
    private static function hasLineBreak($s)
    {
        return preg_match('/[\r\n]|\xC2\x85|\xE2\x80\xA8|\xE2\x80\xA9/', $s) === 1;
    }

    /**
     * @param string $normalized
     * @param string $prefix
     * @return bool
     */
    private static function matchesPrefix($normalized, $prefix)
    {
        if ($normalized === $prefix) {
            return true;
        }
        $plen = strlen($prefix);
        if (strlen($normalized) > $plen && strncmp($normalized, $prefix, $plen) === 0) {
            $next = $normalized[$plen];
            return $next === ' ' || $next === ':';
        }
        return false;
    }
}
