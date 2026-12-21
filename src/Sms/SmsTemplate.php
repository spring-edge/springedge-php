<?php

namespace SpringEdge\Sms;

/**
 * Approved DLT SMS template returned by SmsClient::listTemplates().
 */
final class SmsTemplate
{
    /** @var string */
    private $text;
    /** @var int */
    private $variables;

    /**
     * @param string $text
     * @param int $variables
     */
    public function __construct($text, $variables)
    {
        $this->text = (string) $text;
        $this->variables = (int) $variables;
    }

    /**
     * Template body containing zero or more {#var#} placeholders.
     *
     * @return string
     */
    public function getText()
    {
        return $this->text;
    }

    /**
     * Number of {#var#} placeholders in the template.
     *
     * @return int
     */
    public function getVariables()
    {
        return $this->variables;
    }

    /**
     * Replaces each {#var#} placeholder in order with the given values.
     *
     * @param mixed ...$values
     * @return string
     */
    public function fill(...$values)
    {
        return SmsText::fillTemplate($this->text, ...$values);
    }

    /**
     * Returns an associative array with keys text and variables.
     *
     * @return array{text:string, variables:int}
     */
    public function toArray()
    {
        return [
            'text' => $this->text,
            'variables' => $this->variables,
        ];
    }
}
