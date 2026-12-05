<?php

namespace Flowabbit\Runtime;

/**
 * Pluggable clock — production uses real time(); tests inject a fake.
 *
 * Kept intentionally minimal (just time() + sleep()), matching the
 * Python SDK's clock surface.
 */
interface Clock
{
    /** @return float current epoch time in seconds (float precision) */
    public function time();

    /** @param float $seconds @return void */
    public function sleep($seconds);
}
