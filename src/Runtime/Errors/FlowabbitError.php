<?php

namespace Flowabbit\Runtime\Errors;

/**
 * Root of all Flowabbit SDK errors.
 *
 * Only 5 HTTP status classes (Validation / Auth / RateLimit / Server /
 * Network) plus OAuth / Webhook signature / Webhook duplicate / Batch
 * entry. Callers switch on error_code.
 */
class FlowabbitError extends \Exception
{
}
