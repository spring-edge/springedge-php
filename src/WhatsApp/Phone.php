<?php

namespace SpringEdge\WhatsApp;

final class Phone
{
    /**
     * Turns a phone number as people type it into the form the API expects:
     * Indian numbers as 91XXXXXXXXXX, other countries as +<country><number>.
     * Ten digits without a country code are read as Indian, as the API itself does.
     */
    public static function normalize($input)
    {
        try {
            return \SpringEdge\Phone::normalize($input);
        } catch (\SpringEdge\ValidationException $e) {
            throw new ValidationException($e->getMessage());
        }
    }
}
