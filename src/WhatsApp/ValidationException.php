<?php

namespace SpringEdge\WhatsApp;

class ValidationException extends WhatsAppException
{
    public function __construct($message)
    {
        parent::__construct($message, 'invalid', null, null, $message, null);
    }
}
