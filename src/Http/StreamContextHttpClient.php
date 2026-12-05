<?php

namespace Flowabbit\Http;

use Flowabbit\Runtime\Errors\FlowabbitNetworkError;

/**
 * Default HTTP client using PHP core stream context (no ext-curl required).
 *
 * cURL is a PHP extension that is not guaranteed to be installed in older
 * PHP 7.2 environments. The default implementation uses stdlib
 * ``file_get_contents`` + ``stream_context_create`` so that the Flowabbit
 * SDK runs on minimal PHP installations. Any other transport can be plugged
 * in through the HttpClient interface.
 */
class StreamContextHttpClient implements HttpClient
{
    /** @var float */
    private $defaultTimeoutSeconds;

    /**
     * @param float $defaultTimeoutSeconds
     */
    public function __construct($defaultTimeoutSeconds = 30.0)
    {
        $this->defaultTimeoutSeconds = (float) $defaultTimeoutSeconds;
    }

    /**
     * {@inheritDoc}
     */
    public function request($method, $url, array $headers, $body, $timeoutSeconds)
    {
        $timeout = $timeoutSeconds !== null ? (float) $timeoutSeconds : $this->defaultTimeoutSeconds;

        $headerLines = array();
        foreach ($headers as $name => $value) {
            $headerLines[] = $name . ': ' . $value;
        }
        $headerBlock = implode("\r\n", $headerLines);

        $contextOptions = array(
            'http' => array(
                'method' => strtoupper((string) $method),
                'header' => $headerBlock,
                'content' => $body !== null ? (string) $body : '',
                'timeout' => $timeout,
                'ignore_errors' => true,
                // Never follow a redirect: a 3xx is returned as it is. A
                // document download's 302 (signed storage link) is followed
                // by FlowabbitClient itself without the Authorization header.
                'follow_location' => 0,
                'protocol_version' => 1.1,
            ),
        );
        $context = stream_context_create($contextOptions);

        $previousErrorHandler = set_error_handler(
            function () {
                return true;
            }
        );
        try {
            if (function_exists('http_get_last_response_headers')) {
                // PHP >= 8.4: read the response headers through the function;
                // PHP 8.5 deprecates the magic $http_response_header local.
                http_clear_last_response_headers();
                $responseBody = @file_get_contents($url, false, $context);
                $rawHeaders = $responseBody === false ? null : http_get_last_response_headers();
            } else {
                // PHP < 8.4: the magic local is the only source. It lives in a
                // separate class that PHP >= 8.4 never loads, because PHP 8.5
                // reports the deprecation when the code is compiled, even if
                // the branch never runs.
                list($responseBody, $rawHeaders) = LegacyStreamFetch::fetch($url, $context);
            }
        } finally {
            if ($previousErrorHandler === null) {
                restore_error_handler();
            } else {
                restore_error_handler();
            }
        }

        if ($responseBody === false) {
            $err = error_get_last();
            $msg = $err !== null && isset($err['message']) ? $err['message'] : 'network error';
            throw new FlowabbitNetworkError('network error: ' . $msg);
        }

        if (!is_array($rawHeaders)) {
            $rawHeaders = array();
        }
        list($status, $parsedHeaders) = self::parseHeaders($rawHeaders);

        return new HttpResponse($status, $parsedHeaders, $responseBody !== null ? $responseBody : '');
    }

    /**
     * Parse the raw response header lines (status line first) into
     * (status, headers).
     *
     * Multi-value headers are joined with ", " to keep the response value
     * type as ``string`` (matches HttpResponse contract).
     *
     * @param array $rawHeaders
     *
     * @return array [int $status, array $headers]
     */
    private static function parseHeaders(array $rawHeaders)
    {
        $status = 0;
        $headers = array();
        foreach ($rawHeaders as $line) {
            $line = (string) $line;
            if (preg_match('#^HTTP/\d(?:\.\d)?\s+(\d{3})#', $line, $m)) {
                $status = (int) $m[1];
                $headers = array();
                continue;
            }
            $colon = strpos($line, ':');
            if ($colon === false) {
                continue;
            }
            $name = trim(substr($line, 0, $colon));
            $value = trim(substr($line, $colon + 1));
            if ($name === '') {
                continue;
            }
            $key = $name;
            $existing = null;
            foreach ($headers as $k => $v) {
                if (strtolower($k) === strtolower($key)) {
                    $existing = $k;
                    break;
                }
            }
            if ($existing !== null) {
                $headers[$existing] = $headers[$existing] . ', ' . $value;
            } else {
                $headers[$key] = $value;
            }
        }
        return array($status, $headers);
    }
}
