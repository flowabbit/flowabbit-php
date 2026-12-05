<?php

namespace Flowabbit\Runtime;

/**
 * Retry decisions + backoff calculation for replay-safe requests.
 *
 * Semantics (shared by the PHP, Python, Java and Go SDKs):
 *     ``maxRetries`` is the **retry count**, NOT the total attempt count.
 *     Total attempts = ``maxRetries + 1``.
 *
 *     maxRetries     retries     total attempts
 *     0              0           1
 *     1              1           2
 *     3 (default)    3           4
 *     N              N           N + 1
 *
 * Cross-language alignment (Python / Java / Go keep the same boundary).
 * See RetryPolicyTest::testMaxRetriesBoundaryTotalAttempts for the
 * regression test that locks this.
 */
class RetryPolicy
{
    /** @var int */
    private $maxRetries;
    /** @var float */
    private $initialBackoffSeconds;
    /** @var float */
    private $maxBackoffSeconds;
    /** @var bool */
    private $respectRetryAfter;
    /** @var bool */
    private $respectRateLimitReset;
    /** @var bool */
    private $jitter;

    /** @var array idempotent HTTP methods (always retried on retryable status) */
    private static $idempotentMethods = array('GET' => true, 'HEAD' => true, 'DELETE' => true, 'OPTIONS' => true);

    /**
     * @param int   $maxRetries
     * @param float $initialBackoffSeconds
     * @param float $maxBackoffSeconds
     * @param bool  $respectRetryAfter
     * @param bool  $respectRateLimitReset
     * @param bool  $jitter
     */
    public function __construct(
        $maxRetries = 3,
        $initialBackoffSeconds = 0.5,
        $maxBackoffSeconds = 30.0,
        $respectRetryAfter = true,
        $respectRateLimitReset = true,
        $jitter = true
    ) {
        if ($maxRetries < 0) {
            throw new \InvalidArgumentException('maxRetries must be >= 0');
        }
        if ($initialBackoffSeconds <= 0) {
            throw new \InvalidArgumentException('initialBackoffSeconds must be > 0');
        }
        if ($maxBackoffSeconds < $initialBackoffSeconds) {
            throw new \InvalidArgumentException('maxBackoffSeconds must be >= initialBackoffSeconds');
        }
        $this->maxRetries = (int) $maxRetries;
        $this->initialBackoffSeconds = (float) $initialBackoffSeconds;
        $this->maxBackoffSeconds = (float) $maxBackoffSeconds;
        $this->respectRetryAfter = (bool) $respectRetryAfter;
        $this->respectRateLimitReset = (bool) $respectRateLimitReset;
        $this->jitter = (bool) $jitter;
    }

    /** @return int */
    public function getMaxRetries()
    {
        return $this->maxRetries;
    }

    /**
     * Decide whether to retry after a failed attempt.
     *
     * @param int      $attempt           1-based index of the attempt that just failed
     * @param string   $method            HTTP method
     * @param bool     $replaySafe        a replay cannot duplicate side effects, so a
     *                                    non-idempotent method (POST) may be retried;
     *                                    POST /tms/shipments sets it when every entry
     *                                    carries a non-blank reference_no
     * @param int|null $statusCode        HTTP status of the failed response, or null on network error
     * @param bool     $networkError      true if no HTTP response was received
     *
     * @return bool
     */
    public function shouldRetry($attempt, $method, $replaySafe, $statusCode, $networkError)
    {
        if ($attempt > $this->maxRetries) {
            return false;
        }
        $methodUpper = strtoupper((string) $method);
        if (!isset(self::$idempotentMethods[$methodUpper]) && !$replaySafe) {
            return false;
        }
        if ($networkError) {
            return true;
        }
        if ($statusCode === null) {
            return false;
        }
        if ($statusCode === 429) {
            return true;
        }
        if ($statusCode >= 500 && $statusCode < 600) {
            return true;
        }
        return false;
    }

    /**
     * Compute sleep before next attempt.
     *
     * Priority: Retry-After > RateLimit-Reset > exponential backoff + jitter.
     * Capped at maxBackoffSeconds.
     *
     * @param int        $attempt 1-based index of the attempt that just failed
     * @param array|null $headers response headers (case-insensitive lookup)
     * @param float|null $now     epoch seconds (defaults to microtime(true))
     *
     * @return float
     */
    public function nextDelaySeconds($attempt, ?array $headers = null, $now = null)
    {
        if ($headers !== null && $this->respectRetryAfter) {
            $raw = self::ciGet($headers, 'Retry-After');
            $retryAfter = self::parseRetryAfter($raw, $now);
            if ($retryAfter !== null) {
                return self::clamp($retryAfter, $this->maxBackoffSeconds);
            }
        }
        if ($headers !== null && $this->respectRateLimitReset) {
            $reset = self::parseInt(self::ciGet($headers, 'RateLimit-Reset'));
            if ($reset === null) {
                $reset = self::parseInt(self::ciGet($headers, 'X-RateLimit-Reset'));
            }
            if ($reset !== null && $reset > 0) {
                return self::clamp((float) $reset, $this->maxBackoffSeconds);
            }
        }
        $exp = max(0, $attempt - 1);
        $base = $this->initialBackoffSeconds * pow(2, $exp);
        if ($base > $this->maxBackoffSeconds) {
            $base = $this->maxBackoffSeconds;
        }
        if ($this->jitter) {
            $base = $base * (0.5 + (mt_rand() / mt_getrandmax()) * 0.5);
        }
        return self::clamp($base, $this->maxBackoffSeconds);
    }

    /**
     * @param float $value
     * @param float $ceiling
     *
     * @return float
     */
    private static function clamp($value, $ceiling)
    {
        if ($value < 0) {
            return 0.0;
        }
        if ($value > $ceiling) {
            return (float) $ceiling;
        }
        return (float) $value;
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

    /**
     * @param string|null $value
     *
     * @return int|null
     */
    private static function parseInt($value)
    {
        if ($value === null) {
            return null;
        }
        $trimmed = trim((string) $value);
        if ($trimmed === '' || !preg_match('/^-?\d+$/', $trimmed)) {
            return null;
        }
        return (int) $trimmed;
    }

    /**
     * RFC 7231 Retry-After: either seconds (delta) or HTTP-date (absolute).
     *
     * @param string|null $value
     * @param float|null  $now
     *
     * @return float|null
     */
    private static function parseRetryAfter($value, $now = null)
    {
        if ($value === null) {
            return null;
        }
        $trimmed = trim((string) $value);
        if ($trimmed === '') {
            return null;
        }
        if (preg_match('/^\d+$/', $trimmed)) {
            return (float) $trimmed;
        }
        $epoch = strtotime($trimmed);
        if ($epoch === false) {
            return null;
        }
        $ref = $now !== null ? (float) $now : microtime(true);
        $delta = (float) $epoch - $ref;
        return $delta < 0 ? 0.0 : $delta;
    }
}
