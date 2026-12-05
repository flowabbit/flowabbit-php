<?php

namespace Flowabbit\Resources\Tms;

/**
 * Path and query building shared by the resource classes (TMS and document
 * center).
 *
 * @internal
 */
final class Paths
{
    /**
     * One path parameter, percent-encoded (only RFC 3986 unreserved
     * characters stay as they are). Every path parameter is required.
     *
     * @param string $name
     * @param string $value
     *
     * @return string
     */
    public static function segment($name, $value)
    {
        if (!is_string($value) || $value === '') {
            throw new \InvalidArgumentException($name . ' is required');
        }
        if ($value === '.' || $value === '..') {
            throw new \InvalidArgumentException($name . " must not be '.' or '..'");
        }
        return rawurlencode($value);
    }

    /**
     * ``$path`` plus the query string: keys sorted, null values left out,
     * booleans as ``true`` / ``false``, keys and values percent-encoded.
     *
     * @param string $path
     * @param array  $query
     *
     * @return string
     */
    public static function withQuery($path, array $query)
    {
        ksort($query, SORT_STRING);
        $parts = array();
        foreach ($query as $key => $value) {
            if ($value === null) {
                continue;
            }
            if (is_bool($value)) {
                $text = $value ? 'true' : 'false';
            } else {
                $text = (string) $value;
            }
            $parts[] = rawurlencode((string) $key) . '=' . rawurlencode($text);
        }
        return count($parts) > 0 ? $path . '?' . implode('&', $parts) : $path;
    }
}
