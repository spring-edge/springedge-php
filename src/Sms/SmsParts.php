<?php

namespace SpringEdge\Sms;

/**
 * Character encoding and SMS segment count calculated by SmsText::countParts().
 */
final class SmsParts
{
    /** @var bool */
    private $unicode;
    /** @var int */
    private $characters;
    /** @var int */
    private $parts;

    /**
     * @param bool $unicode
     * @param int $characters
     * @param int $parts
     */
    public function __construct($unicode, $characters, $parts)
    {
        $this->unicode = (bool) $unicode;
        $this->characters = (int) $characters;
        $this->parts = (int) $parts;
    }

    /**
     * True when the message requires Unicode encoding rather than GSM 03.38.
     *
     * @return bool
     */
    public function isUnicode()
    {
        return $this->unicode;
    }

    /**
     * Character count in GSM septets (if GSM) or UTF-16 code units (if Unicode).
     *
     * @return int
     */
    public function getCharacters()
    {
        return $this->characters;
    }

    /**
     * Number of SMS segments required to send the message.
     *
     * @return int
     */
    public function getParts()
    {
        return $this->parts;
    }

    /**
     * Returns an associative array with keys unicode, characters, and parts.
     *
     * @return array{unicode:bool, characters:int, parts:int}
     */
    public function toArray()
    {
        return [
            'unicode' => $this->unicode,
            'characters' => $this->characters,
            'parts' => $this->parts,
        ];
    }
}
