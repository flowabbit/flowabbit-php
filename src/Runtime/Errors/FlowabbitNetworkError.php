<?php

namespace Flowabbit\Runtime\Errors;

/**
 * connect / read timeout / DNS / TCP reset — no HTTP response received.
 */
class FlowabbitNetworkError extends FlowabbitError
{
    /**
     * @param string          $message
     * @param \Throwable|null $cause
     */
    public function __construct($message, $cause = null)
    {
        parent::__construct($message, 0, $cause);
    }
}
