<?php

namespace Flowabbit\Runtime\Errors;

/**
 * Webhook signature verification failed (bad HMAC, skew, missing header).
 *
 * This exception is **only** raised when the inbound
 * webhook cannot be authenticated — bad signature, timestamp out of skew,
 * missing required header. Duplicate-event detection raises
 * {@see FlowabbitWebhookDuplicateEventError} instead. The two are siblings,
 * NOT parent/child — callers cannot accidentally catch a duplicate event as
 * a signature error.
 */
class FlowabbitWebhookSignatureError extends FlowabbitError
{
}
