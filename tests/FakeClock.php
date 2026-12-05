<?php

namespace Flowabbit\Tests;

use Flowabbit\Runtime\Clock;

/**
 * Deterministic clock for tests. Mirrors the Python SDK's FakeClock.
 */
class FakeClock implements Clock
{
    /** @var float */
    public $now;
    /** @var float[] */
    public $sleeps = array();

    /**
     * @param float $now starting epoch seconds
     */
    public function __construct($now = 1700000000.0)
    {
        $this->now = (float) $now;
    }

    /** @return float */
    public function time()
    {
        return $this->now;
    }

    /** @param float $seconds @return void */
    public function sleep($seconds)
    {
        $this->sleeps[] = (float) $seconds;
        $this->now += (float) $seconds;
    }

    /** @param float $seconds @return void */
    public function advance($seconds)
    {
        $this->now += (float) $seconds;
    }
}
