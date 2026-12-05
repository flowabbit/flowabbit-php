<?php

namespace Flowabbit\Http;

/**
 * Stream fetch for PHP < 8.4, where the response headers are only available
 * through the magic $http_response_header local.
 *
 * Kept in its own class so PHP >= 8.4 never compiles it: PHP 8.5 reports the
 * $http_response_header deprecation at compile time, even for a branch that
 * never runs. StreamContextHttpClient uses http_get_last_response_headers()
 * on PHP >= 8.4.
 *
 * @internal used only by StreamContextHttpClient
 */
final class LegacyStreamFetch
{
    /**
     * @param string   $url
     * @param resource $context
     *
     * @return array [string|false $body, array|null $rawHeaderLines]
     */
    public static function fetch($url, $context)
    {
        $body = @file_get_contents($url, false, $context);
        $rawHeaders = isset($http_response_header) ? $http_response_header : null;
        return array($body, $rawHeaders);
    }
}
