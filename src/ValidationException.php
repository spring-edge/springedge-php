<?php

namespace SpringEdge;

/**
 * Thrown when input or configuration is invalid before any request is sent.
 */
class ValidationException extends SpringEdgeException
{
    /**
     * @param string $message
     */
    public function __construct($message)
    {
        parent::__construct($message, self::KIND_INVALID, null, null, (string) $message, null, null);
    }
}
