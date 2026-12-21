<?php

namespace SpringEdge\Sms;

/**
 * Approved DLT sender ID (header) configured on a SpringEdge account.
 */
final class SmsSender
{
    /** @var string|null */
    private $name;
    /** @var string|null */
    private $type;
    /** @var int|null */
    private $templateCount;

    /**
     * @param string|null $name
     * @param string|null $type
     * @param int|null $templateCount
     */
    public function __construct($name, $type, $templateCount)
    {
        $this->name = $name;
        $this->type = $type;
        $this->templateCount = $templateCount;
    }

    /**
     * Sender ID / header name (for example SEDEMO).
     *
     * @return string|null
     */
    public function getName()
    {
        return $this->name;
    }

    /**
     * Route type (for example Transactional or Promotional), or null.
     *
     * @return string|null
     */
    public function getType()
    {
        return $this->type;
    }

    /**
     * Number of templates registered for this sender, or null if omitted.
     *
     * @return int|null
     */
    public function getTemplateCount()
    {
        return $this->templateCount;
    }

    /**
     * Returns an associative array with keys name, type, and templateCount.
     *
     * @return array{name:?string, type:?string, templateCount:?int}
     */
    public function toArray()
    {
        return [
            'name' => $this->name,
            'type' => $this->type,
            'templateCount' => $this->templateCount,
        ];
    }
}
