<?php

namespace Flowabbit\Runtime;

/**
 * Parsed rate-limit metadata. Any field may be null if the corresponding
 * header was absent: the server sends RFC 9333 RateLimit-* headers only
 * when it has a quota decision for the request, so any subset may be
 * present.
 *
 * Legacy X-RateLimit-* headers are accepted as per-field fallbacks.
 */
class RateLimitInfo
{
    /** @var int|null */
    private $limit;
    /** @var int|null */
    private $remaining;
    /** @var int|null */
    private $reset;
    /** @var string|null */
    private $policy;

    /**
     * @param int|null    $limit
     * @param int|null    $remaining
     * @param int|null    $reset
     * @param string|null $policy
     */
    public function __construct($limit = null, $remaining = null, $reset = null, $policy = null)
    {
        $this->limit = $limit;
        $this->remaining = $remaining;
        $this->reset = $reset;
        $this->policy = $policy;
    }

    /**
     * Parse RateLimit-* (RFC 9333) with X-RateLimit-* fallback per field.
     *
     * @param array $headers case-insensitive header map (string => string)
     *
     * @return self
     */
    public static function fromHeaders(array $headers)
    {
        $limit = self::toInt(self::ciGet($headers, 'RateLimit-Limit'));
        if ($limit === null) {
            $limit = self::toInt(self::ciGet($headers, 'X-RateLimit-Limit'));
        }

        $remaining = self::toInt(self::ciGet($headers, 'RateLimit-Remaining'));
        if ($remaining === null) {
            $remaining = self::toInt(self::ciGet($headers, 'X-RateLimit-Remaining'));
        }

        $reset = self::toInt(self::ciGet($headers, 'RateLimit-Reset'));
        if ($reset === null) {
            $reset = self::toInt(self::ciGet($headers, 'X-RateLimit-Reset'));
        }

        $policy = self::ciGet($headers, 'RateLimit-Policy');
        if ($policy === null || $policy === '') {
            $policy = self::ciGet($headers, 'X-RateLimit-Policy');
        }

        return new self($limit, $remaining, $reset, $policy);
    }

    /** @return int|null */
    public function getLimit()
    {
        return $this->limit;
    }

    /** @return int|null */
    public function getRemaining()
    {
        return $this->remaining;
    }

    /** @return int|null */
    public function getReset()
    {
        return $this->reset;
    }

    /** @return string|null */
    public function getPolicy()
    {
        return $this->policy;
    }

    /** @return bool true if at least one RateLimit-* field was parsed */
    public function isPresent()
    {
        return $this->limit !== null
            || $this->remaining !== null
            || $this->reset !== null
            || $this->policy !== null;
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
    private static function toInt($value)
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
}
