<?php

namespace Flowabbit\Http;

/**
 * Pluggable HTTP transport. Tests inject a fake; production uses
 * StreamContextHttpClient (stdlib, no ext-curl required).
 */
interface HttpClient
{
    /**
     * @param string      $method          HTTP method
     * @param string      $url             absolute URL
     * @param array       $headers         name => string header map
     * @param string|null $body            raw request body bytes
     * @param float|null  $timeoutSeconds  per-request timeout; null = transport default
     *
     * @return HttpResponse
     *
     * @throws \Flowabbit\Runtime\Errors\FlowabbitNetworkError on connect/read failure
     */
    public function request($method, $url, array $headers, $body, $timeoutSeconds);
}
