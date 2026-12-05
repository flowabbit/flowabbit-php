<?php

namespace Flowabbit\Runtime;

/**
 * Production Clock — wraps microtime(true) and usleep().
 */
class SystemClock implements Clock
{
    /** @return float */
    public function time()
    {
        return microtime(true);
    }

    /**
     * @param float $seconds
     *
     * @return void
     */
    public function sleep($seconds)
    {
        if ($seconds <= 0) {
            return;
        }
        usleep((int) ($seconds * 1000000));
    }
}
