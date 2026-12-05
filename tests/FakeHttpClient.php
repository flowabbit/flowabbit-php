<?php

namespace Flowabbit\Tests;

use Flowabbit\Http\HttpClient;
use Flowabbit\Http\HttpResponse;

/**
 * In-memory HTTP fake — mirrors the Python SDK's tests/conftest.py
 * FakeHttpClient. Tests inject this so the SDK runs fully offline.
 */
class FakeHttpClient implements HttpClient
{
    /** @var array list of [method, url, headers, body] */
    public $calls = array();
    /** @var array list of [method, suffix, responder-callable] */
    private $routes = array();

    /**
     * @param string $method
     * @param string $urlSuffix
     * @param int    $status
     * @param mixed  $body
     * @param array  $headers
     */
    public function add($method, $urlSuffix, $status = 200, $body = null, array $headers = array())
    {
        if (is_array($body)) {
            $bodyBytes = json_encode($body);
        } elseif (is_string($body)) {
            $bodyBytes = $body;
        } elseif ($body === null) {
            $bodyBytes = '';
        } else {
            $bodyBytes = (string) $body;
        }
        $resp = new HttpResponse((int) $status, $headers, $bodyBytes);
        $this->routes[] = array(strtoupper($method), $urlSuffix, function () use ($resp) {
            return $resp;
        });
    }

    /**
     * @param string                $method
     * @param string                $urlSuffix
     * @param array<int,HttpResponse> $responses
     */
    public function addSequence($method, $urlSuffix, array $responses)
    {
        $idx = array(0);
        $count = count($responses);
        $this->routes[] = array(
            strtoupper($method),
            $urlSuffix,
            function () use (&$idx, $responses, $count) {
                $i = $idx[0];
                $idx[0] = min($i + 1, $count - 1);
                return $responses[$i];
            },
        );
    }

    /**
     * {@inheritDoc}
     */
    public function request($method, $url, array $headers, $body, $timeoutSeconds)
    {
        $this->calls[] = array(
            'method' => strtoupper((string) $method),
            'url' => (string) $url,
            'headers' => $headers,
            'body' => $body,
        );
        foreach ($this->routes as $route) {
            list($m, $suffix, $responder) = $route;
            if ($m === strtoupper((string) $method) && self::endsWith((string) $url, $suffix)) {
                return call_user_func($responder);
            }
        }
        return new HttpResponse(404, array(), '{"error_code":"route_not_mocked"}');
    }

    /**
     * @param string $haystack
     * @param string $needle
     *
     * @return bool
     */
    private static function endsWith($haystack, $needle)
    {
        $hl = strlen($haystack);
        $nl = strlen($needle);
        if ($nl === 0) {
            return true;
        }
        if ($nl > $hl) {
            return false;
        }
        return substr($haystack, $hl - $nl) === $needle;
    }
}
