<?php

namespace Flowabbit\Runtime;

use Flowabbit\Runtime\Errors\FlowabbitWebhookDuplicateEventError;
use Flowabbit\Runtime\Errors\FlowabbitWebhookSignatureError;

/**
 * Webhook verifier — Standard Webhooks signatures, ±skew check, optional
 * dedup hook.
 *
 * The SDK is **stateless**.
 * event_id 30-day dedup is the customer's responsibility — pass a
 * ``dedupHook(string $eventId): bool`` callable that returns true when
 * the event was already processed (caller should skip / ACK 200).
 *
 * Deliveries follow the Standard Webhooks specification
 * (https://www.standardwebhooks.com); header lookup is case-insensitive:
 *  - webhook-id         : event id, stable across retries (dedup key)
 *  - webhook-timestamp  : unix seconds at delivery time
 *  - webhook-signature  : space-separated ``v1,<base64>`` signatures, each
 *                         HMAC-SHA256 over ``{webhook-id}.{webhook-timestamp}.{raw body}``
 *                         keyed with the base64-decoded secret after ``whsec_``;
 *                         during a secret rotation both secrets sign
 *  - X-Flowabbit-Event : routing convenience, not signed; the verified event
 *                         type is taken from the signed body's ``event_type``
 */
class WebhookVerifier
{
    const HEADER_ID = 'webhook-id';
    const HEADER_TIMESTAMP = 'webhook-timestamp';
    const HEADER_SIGNATURE = 'webhook-signature';
    const HEADER_EVENT_TYPE = 'X-Flowabbit-Event';
    const SECRET_PREFIX = 'whsec_';

    /** @var string */
    private $key;
    /** @var int */
    private $skewSeconds;
    /** @var callable|null */
    private $dedupHook;
    /** @var Clock */
    private $clock;

    /**
     * @param string        $secret       whsec_<base64>, 24-64 decoded bytes
     * @param int           $skewSeconds  max abs(now - delivery_ts) allowed
     * @param callable|null $dedupHook    fn(string $eventId): bool — true = already seen
     * @param Clock|null    $clock
     */
    public function __construct($secret, $skewSeconds = 300, $dedupHook = null, ?Clock $clock = null)
    {
        if ($secret === '' || $secret === null) {
            throw new \InvalidArgumentException('secret is required');
        }
        $secret = (string) $secret;
        if (strpos($secret, self::SECRET_PREFIX) !== 0) {
            throw new \InvalidArgumentException('secret must be whsec_<base64>');
        }
        $key = base64_decode(substr($secret, strlen(self::SECRET_PREFIX)), true);
        if ($key === false) {
            throw new \InvalidArgumentException('secret must be whsec_<base64>');
        }
        if (strlen($key) < 24 || strlen($key) > 64) {
            throw new \InvalidArgumentException('secret must decode to 24-64 bytes');
        }
        if ($skewSeconds < 0) {
            throw new \InvalidArgumentException('skewSeconds must be >= 0');
        }
        if ($dedupHook !== null && !is_callable($dedupHook)) {
            throw new \InvalidArgumentException('dedupHook must be callable or null');
        }
        $this->key = $key;
        $this->skewSeconds = (int) $skewSeconds;
        $this->dedupHook = $dedupHook;
        $this->clock = $clock !== null ? $clock : new SystemClock();
    }

    /**
     * Verify signature + skew, optionally call the dedup hook.
     *
     * @param array  $headers case-insensitive map of webhook headers
     * @param string $rawBody raw request body bytes (exact, unparsed)
     *
     * @return WebhookEvent
     *
     * @throws FlowabbitWebhookSignatureError       missing header, bad signature, timestamp skew,
     *                                               or a signed body without event_type
     * @throws FlowabbitWebhookDuplicateEventError  dedupHook reported event already processed
     */
    public function verify(array $headers, $rawBody)
    {
        $eventId = self::ciGet($headers, self::HEADER_ID);
        $tsStr = self::ciGet($headers, self::HEADER_TIMESTAMP);
        $signature = self::ciGet($headers, self::HEADER_SIGNATURE);
        $required = array(
            self::HEADER_ID => $eventId,
            self::HEADER_TIMESTAMP => $tsStr,
            self::HEADER_SIGNATURE => $signature,
        );
        foreach ($required as $label => $value) {
            if ($value === null || $value === '') {
                throw new FlowabbitWebhookSignatureError('missing header: ' . $label);
            }
        }

        if (!preg_match('/^-?\d+$/', $tsStr)) {
            throw new FlowabbitWebhookSignatureError('invalid timestamp: ' . $tsStr);
        }
        $timestamp = (int) $tsStr;
        $now = (int) $this->clock->time();
        if (abs($now - $timestamp) > $this->skewSeconds) {
            throw new FlowabbitWebhookSignatureError(
                'timestamp skew exceeds ' . $this->skewSeconds . 's (server=' . $now . ' delivery=' . $timestamp . ')'
            );
        }

        $body = $rawBody === null ? '' : (string) $rawBody;
        $expected = 'v1,' . base64_encode(hash_hmac('sha256', $eventId . '.' . $tsStr . '.' . $body, $this->key, true));
        $matched = false;
        foreach (explode(' ', (string) $signature) as $candidate) {
            if (hash_equals($expected, $candidate)) {
                $matched = true;
            }
        }
        if (!$matched) {
            throw new FlowabbitWebhookSignatureError('signature mismatch');
        }

        $payload = null;
        if ($body !== '') {
            $decoded = json_decode($body, true);
            if ($decoded !== null || $body === 'null') {
                $payload = $decoded;
            }
        }
        $eventType = is_array($payload) && isset($payload['event_type']) && is_string($payload['event_type'])
            ? $payload['event_type'] : '';
        if ($eventType === '') {
            throw new FlowabbitWebhookSignatureError('signed body has no event_type');
        }

        if ($this->dedupHook !== null) {
            $duplicate = (bool) call_user_func($this->dedupHook, $eventId);
            if ($duplicate) {
                throw new FlowabbitWebhookDuplicateEventError($eventId, $eventType, $timestamp);
            }
        }

        return new WebhookEvent($eventId, $eventType, $timestamp, $body, $payload);
    }

    /**
     * @param array  $headers
     * @param string $name
     *
     * @return string|null
     */
    private static function ciGet(array $headers, $name)
    {
        $needle = strtolower($name);
        foreach ($headers as $key => $value) {
            if (strtolower((string) $key) === $needle) {
                if (is_array($value)) {
                    return count($value) > 0 ? (string) $value[0] : null;
                }
                return (string) $value;
            }
        }
        return null;
    }
}
