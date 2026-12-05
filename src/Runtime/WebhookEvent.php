<?php

namespace Flowabbit\Runtime;

/**
 * Verified webhook event value object.
 *
 * payload is typed as ``mixed`` (any decoded JSON) rather than one of the
 * WebhookEvent*Payload schemas, so new event types and fields never break
 * decoding.
 */
class WebhookEvent
{
    /** @var string */
    private $eventId;
    /** @var string */
    private $eventType;
    /** @var int */
    private $timestamp;
    /** @var string */
    private $rawBody;
    /** @var mixed */
    private $payload;

    /**
     * @param string $eventId
     * @param string $eventType
     * @param int    $timestamp
     * @param string $rawBody
     * @param mixed  $payload
     */
    public function __construct($eventId, $eventType, $timestamp, $rawBody, $payload)
    {
        $this->eventId = (string) $eventId;
        $this->eventType = (string) $eventType;
        $this->timestamp = (int) $timestamp;
        $this->rawBody = (string) $rawBody;
        $this->payload = $payload;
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

    /** @return string */
    public function getRawBody()
    {
        return $this->rawBody;
    }

    /** @return mixed */
    public function getPayload()
    {
        return $this->payload;
    }
}
