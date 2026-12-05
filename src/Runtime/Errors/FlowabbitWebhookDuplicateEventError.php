<?php

namespace Flowabbit\Runtime\Errors;

/**
 * Webhook event already processed (reported by the dedup hook callable).
 *
 * Duplicate delivery is normal idempotent behaviour, not
 * an auth or signature failure. Callers should typically log + ACK 200 and
 * move on. Does **not** inherit from {@see FlowabbitWebhookSignatureError}.
 */
class FlowabbitWebhookDuplicateEventError extends FlowabbitError
{
    /** @var string */
    private $eventId;
    /** @var string */
    private $eventType;
    /** @var int */
    private $timestamp;

    /**
     * @param string $eventId
     * @param string $eventType
     * @param int    $timestamp
     */
    public function __construct($eventId, $eventType, $timestamp)
    {
        parent::__construct('duplicate webhook event: ' . $eventId . ' (' . $eventType . ')');
        $this->eventId = $eventId;
        $this->eventType = $eventType;
        $this->timestamp = $timestamp;
    }

    /** @return string */
    public function getEventId()
    {
        return $this->eventId;
    }

    /** @return string */
    public function getEventType()
    {
        return $this->eventType;
    }

    /** @return int */
    public function getTimestamp()
    {
        return $this->timestamp;
    }
}
