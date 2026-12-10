<?php

namespace Flowabbit;

use Flowabbit\Http\HttpClient;
use Flowabbit\Http\HttpResponse;
use Flowabbit\Http\StreamContextHttpClient;
use Flowabbit\Resources\Bms\Bms;
use Flowabbit\Resources\Doc\Doc;
use Flowabbit\Resources\Tms\Tms;
use Flowabbit\Runtime\Clock;
use Flowabbit\Runtime\Errors\FlowabbitNetworkError;
use Flowabbit\Runtime\Errors\ErrorMapper;
use Flowabbit\Runtime\RateLimitInfo;
use Flowabbit\Runtime\RetryPolicy;
use Flowabbit\Runtime\SystemClock;
use Flowabbit\Runtime\TokenManager;

/**
 * Entry class wiring the runtime helpers + resource namespaces.
 *
 * Every Open API operation has a method: ``$client->me()`` plus the
 * ``$client->tms()`` resources (origins, rates, shipments, trackers,
 * manifests, handovers), the ``$client->bms()`` resources (accounts) and the
 * ``$client->doc()`` resources (documents).
 * The OAuth token operation is handled by
 * TokenManager. ``RequestSigner`` is deliberately not surfaced (no public
 * placeholder).
 */
class FlowabbitClient
{
    /**
     * Path prefix of every Open API operation, the token endpoint included.
     * ``baseUrl`` is only the domain the customer uses (there is no default
     * domain); request URLs are ``baseUrl . API_PREFIX . <operation path>``.
     */
    private const API_PREFIX = '/api/v1';

    const SDK_VERSION = '1.1.0';

    /** A download may answer with a redirect to a short-lived signed storage link. */
    private const MAX_REDIRECTS = 5;

    /** @var string */
    private $baseUrl;
    /** @var float */
    private $timeoutSeconds;
    /** @var HttpClient */
    private $http;
    /** @var RetryPolicy */
    private $retry;
    /** @var TokenManager */
    private $tokenManager;
    /** @var string */
    private $userAgent;
    /** @var Clock */
    private $clock;
    /** @var Tms */
    private $tmsResource;

    /** @var Bms */
    private $bmsResource;

    /** @var Doc */
    private $docResource;

    /**
     * @param string                 $clientId
     * @param string                 $clientSecret
     * @param string                 $baseUrl          required; the domain only, such as
     *                                                  https://example.com (no default, no path)
     * @param float                  $timeoutSeconds
     * @param int                    $maxRetries
     * @param string                 $userAgentExtra
     * @param HttpClient|null        $http
     * @param RetryPolicy|null       $retryPolicy
     * @param TokenManager|null      $tokenManager
     * @param Clock|null             $clock
     */
    public function __construct(
        $clientId,
        $clientSecret,
        $baseUrl,
        $timeoutSeconds = 30.0,
        $maxRetries = 3,
        $userAgentExtra = '',
        ?HttpClient $http = null,
        ?RetryPolicy $retryPolicy = null,
        ?TokenManager $tokenManager = null,
        ?Clock $clock = null
    ) {
        if ($clientId === '' || $clientId === null || $clientSecret === '' || $clientSecret === null) {
            throw new \InvalidArgumentException('clientId and clientSecret are required');
        }
        if ($baseUrl === '' || $baseUrl === null) {
            throw new \InvalidArgumentException('baseUrl is required (no default placeholder)');
        }
        $this->baseUrl = self::domainOrigin((string) $baseUrl);
        $this->timeoutSeconds = (float) $timeoutSeconds;
        $this->http = $http !== null ? $http : new StreamContextHttpClient($this->timeoutSeconds);
        $this->retry = $retryPolicy !== null ? $retryPolicy : new RetryPolicy((int) $maxRetries);
        $this->clock = $clock !== null ? $clock : new SystemClock();
        $this->tokenManager = $tokenManager !== null
            ? $tokenManager
            : new TokenManager(
                (string) $clientId,
                (string) $clientSecret,
                $this->buildUrl('/oauth/token'),
                $this->http,
                60.0,
                $this->clock
            );
        $this->userAgent = self::buildUserAgent($userAgentExtra);
        $this->tmsResource = new Tms($this);
        $this->bmsResource = new Bms($this);
        $this->docResource = new Doc($this);
    }

    /**
     * ``$baseUrl`` without trailing ``/``; it must be a domain only
     * (``https://example.com``), because the SDK adds API_PREFIX itself.
     *
     * @param string $baseUrl
     *
     * @return string
     */
    private static function domainOrigin($baseUrl)
    {
        $origin = rtrim($baseUrl, '/');
        $parts = parse_url($origin);
        $scheme = is_array($parts) && isset($parts['scheme']) ? strtolower($parts['scheme']) : '';
        if (!is_array($parts)
            || ($scheme !== 'http' && $scheme !== 'https')
            || !isset($parts['host']) || $parts['host'] === ''
            || (isset($parts['path']) && $parts['path'] !== '')
            || isset($parts['query'])
            || isset($parts['fragment'])
        ) {
            throw new \InvalidArgumentException(
                'baseUrl must be the domain only, such as https://example.com, without a path (the SDK adds '
                . self::API_PREFIX . '); got ' . $baseUrl
            );
        }
        return $origin;
    }

    /**
     * @param string $extra
     *
     * @return string
     */
    private static function buildUserAgent($extra)
    {
        $ua = 'flowabbit-sdk-php/' . self::SDK_VERSION;
        if ($extra !== '' && $extra !== null) {
            return $ua . ' ' . $extra;
        }
        return $ua;
    }

    /** @return Tms */
    public function tms()
    {
        return $this->tmsResource;
    }

    /** @return Bms */
    public function bms()
    {
        return $this->bmsResource;
    }

    /** @return Doc */
    public function doc()
    {
        return $this->docResource;
    }

    /** @return TokenManager */
    public function getTokenManager()
    {
        return $this->tokenManager;
    }

    /** @return RetryPolicy */
    public function getRetryPolicy()
    {
        return $this->retry;
    }

    /**
     * GET /me: the client, App, customer and scopes behind the credentials.
     *
     * @return ApiResponse
     */
    public function me()
    {
        return $this->internalRequest('GET', '/me');
    }

    /**
     * Resource-level request entry point. Public because PSR-4 namespaced
     * resource classes need to invoke it; treat as ``@internal``.
     *
     * @param string      $method
     * @param string      $path
     * @param array|null  $body
     * @param bool        $replaySafe   lets a POST be retried; set it only
     *                                  when a replay cannot duplicate side effects
     * @param array       $extraHeaders
     *
     * @return ApiResponse
     *
     * @internal
     */
    public function internalRequest(
        $method,
        $path,
        $body = null,
        $replaySafe = false,
        array $extraHeaders = array()
    ) {
        return $this->buildResponse(
            $this->send($method, $path, $body, $replaySafe, 'application/json', $extraHeaders, false)
        );
    }

    /**
     * Resource-level file download: GET ``$path`` and return the body as
     * bytes, never parsed as JSON. Errors still come back as Problem Details
     * and map to the typed errors. A redirect (a short-lived signed storage
     * link in ``Location``) is followed here without the ``Authorization``
     * header: the access token is only ever sent to the API domain. After a
     * redirect, the headers are those of the storage response. Treat as
     * ``@internal``.
     *
     * @param string $path
     *
     * @return BinaryResponse
     *
     * @internal
     */
    public function internalDownload($path)
    {
        $resp = $this->send('GET', $path, null, false, '*/*', array(), true);
        return new BinaryResponse(
            $resp->getBody(),
            (string) self::header($resp->getHeaders(), 'Content-Type'),
            self::dispositionFilename(self::header($resp->getHeaders(), 'Content-Disposition')),
            RateLimitInfo::fromHeaders($resp->getHeaders()),
            (string) self::header($resp->getHeaders(), 'X-Request-Id'),
            $resp->getStatus(),
            $resp
        );
    }

    /**
     * @param string     $method
     * @param string     $path
     * @param array|null $body
     * @param bool       $replaySafe
     * @param string     $accept
     * @param array      $extraHeaders
     * @param bool       $followRedirects
     *
     * @return HttpResponse a 2xx response
     */
    private function send($method, $path, $body, $replaySafe, $accept, array $extraHeaders, $followRedirects)
    {
        $methodUpper = strtoupper((string) $method);
        $url = $this->buildUrl((string) $path);
        $bodyBytes = $body !== null ? json_encode($body) : null;

        $attempt = 0;
        $lastException = null;

        while (true) {
            $attempt++;
            $token = $this->tokenManager->fetch();
            $headers = array(
                'Authorization' => $token->getTokenType() . ' ' . $token->getValue(),
                'Accept' => $accept,
                'User-Agent' => $this->userAgent,
            );
            if ($bodyBytes !== null) {
                $headers['Content-Type'] = 'application/json';
            }
            foreach ($extraHeaders as $name => $value) {
                $headers[$name] = $value;
            }

            $resp = null;
            $networkError = false;
            $redirected = false;
            $status = null;
            try {
                $resp = $this->http->request($methodUpper, $url, $headers, $bodyBytes, $this->timeoutSeconds);
                if ($followRedirects && self::isRedirect($resp->getStatus())) {
                    $redirected = true;
                    $resp = $this->followRedirects($resp, $url);
                }
                $status = $resp->getStatus();
            } catch (FlowabbitNetworkError $exc) {
                $lastException = $exc;
                $networkError = true;
            }

            // A 401 from the storage link is not about the access token.
            if ($status === 401 && $attempt === 1 && !$redirected) {
                $this->tokenManager->invalidate();
                continue;
            }

            if ($status !== null && $status >= 200 && $status < 300) {
                return $resp;
            }

            $shouldRetry = $this->retry->shouldRetry(
                $attempt,
                $methodUpper,
                (bool) $replaySafe,
                $status,
                $networkError
            );
            if (!$shouldRetry) {
                if ($networkError) {
                    throw $lastException !== null ? $lastException : new FlowabbitNetworkError('network error (no detail)');
                }
                $this->raiseApiError($resp);
            }

            $delay = $this->retry->nextDelaySeconds($attempt, $resp !== null ? $resp->getHeaders() : array());
            $this->clock->sleep($delay);
        }
    }

    /**
     * @param int $status
     *
     * @return bool
     */
    private static function isRedirect($status)
    {
        return in_array($status, array(301, 302, 303, 307, 308), true);
    }

    /**
     * GETs each ``Location`` in turn without ``Authorization`` (at most
     * MAX_REDIRECTS hops; a further redirect is returned as it is).
     *
     * @param HttpResponse $resp
     * @param string       $from
     *
     * @return HttpResponse
     */
    private function followRedirects(HttpResponse $resp, $from)
    {
        $current = $from;
        for ($i = 0; $i < self::MAX_REDIRECTS; $i++) {
            $location = self::header($resp->getHeaders(), 'Location');
            if (!self::isRedirect($resp->getStatus()) || $location === null || $location === '') {
                return $resp;
            }
            $current = self::resolveUrl($current, $location);
            $resp = $this->http->request(
                'GET',
                $current,
                array('Accept' => '*/*', 'User-Agent' => $this->userAgent),
                null,
                $this->timeoutSeconds
            );
        }
        return $resp;
    }

    /**
     * ``$location`` resolved against ``$base``: an absolute URL as it is, a
     * scheme-relative / absolute-path / relative reference against the base
     * (RFC 3986 §5.2, without dot-segment removal; signed storage links are
     * absolute).
     *
     * @param string $base
     * @param string $location
     *
     * @return string
     */
    private static function resolveUrl($base, $location)
    {
        if (preg_match('#^[A-Za-z][A-Za-z0-9+.-]*:#', $location)) {
            return $location;
        }
        $parts = parse_url($base);
        $scheme = isset($parts['scheme']) ? $parts['scheme'] : 'https';
        if (strpos($location, '//') === 0) {
            return $scheme . ':' . $location;
        }
        $authority = $scheme . '://' . (isset($parts['host']) ? $parts['host'] : '')
            . (isset($parts['port']) ? ':' . $parts['port'] : '');
        if (strpos($location, '/') === 0) {
            return $authority . $location;
        }
        $path = isset($parts['path']) ? $parts['path'] : '/';
        $dir = substr($path, 0, (int) strrpos($path, '/') + 1);
        if (strpos($location, '?') === 0) {
            return $authority . $path . $location;
        }
        return $authority . $dir . $location;
    }

    /**
     * @param string $path
     *
     * @return string
     */
    private function buildUrl($path)
    {
        if (strpos($path, 'http://') === 0 || strpos($path, 'https://') === 0) {
            return $path;
        }
        if (strpos($path, '/') !== 0) {
            $path = '/' . $path;
        }
        return $this->baseUrl . self::API_PREFIX . $path;
    }

    /**
     * @param HttpResponse $resp
     *
     * @return ApiResponse
     */
    private function buildResponse(HttpResponse $resp)
    {
        $data = null;
        if ($resp->getBody() !== '') {
            $decoded = $resp->json();
            if (is_array($decoded)) {
                $data = $decoded;
            }
        }
        return new ApiResponse(
            $data,
            RateLimitInfo::fromHeaders($resp->getHeaders()),
            (string) self::header($resp->getHeaders(), 'X-Request-Id'),
            $resp->getStatus(),
            $resp
        );
    }

    /**
     * @param array  $headers
     * @param string $name
     *
     * @return string|null
     */
    private static function header(array $headers, $name)
    {
        foreach ($headers as $key => $value) {
            if (strtolower((string) $key) === strtolower($name)) {
                return (string) $value;
            }
        }
        return null;
    }

    /**
     * File name from a ``Content-Disposition`` header (RFC 6266): a UTF-8
     * ``filename*`` (RFC 8187) wins over ``filename``; null when neither is given.
     *
     * @param string|null $value
     *
     * @return string|null
     */
    private static function dispositionFilename($value)
    {
        if ($value === null || $value === '') {
            return null;
        }
        $plain = null;
        $extended = null;
        foreach (self::dispositionParams($value) as $param) {
            list($name, $text) = $param;
            if ($name === 'filename*') {
                $parts = explode("'", $text, 3);
                $extended = null;
                if (count($parts) === 3 && strtolower($parts[0]) === 'utf-8'
                    && preg_match('/^(?:[\x21-\x24\x26-\x7e]|%[0-9A-Fa-f]{2})*$/', $parts[2]) === 1
                ) {
                    $decoded = rawurldecode($parts[2]);
                    $extended = preg_match('//u', $decoded) === 1 ? $decoded : null;
                }
            } elseif ($name === 'filename') {
                $plain = $text;
            }
        }
        if ($extended !== null && $extended !== '') {
            return $extended;
        }
        return $plain !== null && $plain !== '' ? $plain : null;
    }

    /**
     * ``name=value`` parameters after the disposition type; names lowercased,
     * quoted values unquoted (backslash escapes honoured).
     *
     * @param string $value
     *
     * @return array list of [name, value]
     */
    private static function dispositionParams($value)
    {
        $i = strpos($value, ';');
        if ($i === false) {
            return array();
        }
        $n = strlen($value);
        $out = array();
        $i++;
        while ($i < $n) {
            while ($i < $n && strpos(" \t;", $value[$i]) !== false) {
                $i++;
            }
            $start = $i;
            while ($i < $n && $value[$i] !== '=' && $value[$i] !== ';') {
                $i++;
            }
            $name = strtolower(trim(substr($value, $start, $i - $start)));
            if ($i >= $n || $value[$i] === ';') {
                continue;
            }
            $i++;
            while ($i < $n && ($value[$i] === ' ' || $value[$i] === "\t")) {
                $i++;
            }
            if ($i < $n && $value[$i] === '"') {
                $i++;
                $text = '';
                while ($i < $n && $value[$i] !== '"') {
                    if ($value[$i] === '\\' && $i + 1 < $n) {
                        $i++;
                    }
                    $text .= $value[$i];
                    $i++;
                }
                while ($i < $n && $value[$i] !== ';') {
                    $i++;
                }
            } else {
                $start = $i;
                while ($i < $n && $value[$i] !== ';') {
                    $i++;
                }
                $text = trim(substr($value, $start, $i - $start));
            }
            if ($name !== '') {
                $out[] = array($name, $text);
            }
        }
        return $out;
    }

    /**
     * @param HttpResponse $resp
     *
     * @return void
     *
     * @throws Runtime\Errors\FlowabbitApiError
     */
    private function raiseApiError(HttpResponse $resp)
    {
        $body = $resp->json();
        if (!is_array($body)) {
            // Not a business response: no code or message is derived from it;
            // the raw response stays attached.
            $body = array();
        }
        throw ErrorMapper::fromResponse($resp->getStatus(), $body, $resp);
    }
}
