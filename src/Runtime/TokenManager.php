<?php

namespace Flowabbit\Runtime;

use Flowabbit\Http\HttpClient;
use Flowabbit\Runtime\Errors\FlowabbitOAuthError;

/**
 * OAuth2 client_credentials token manager.
 *
 * client_credentials only, no
 * refresh_token, no explicit scope argument (server returns all
 * authorized scopes). In-memory cache; multi-instance clients each
 * fetch independently — distributed cache is the customer's
 * responsibility, not the SDK's.
 */
class TokenManager
{
    /** @var string */
    private $clientId;
    /** @var string */
    private $clientSecret;
    /** @var string */
    private $tokenUrl;
    /** @var HttpClient */
    private $http;
    /** @var float */
    private $cacheLifetimeBufferSeconds;
    /** @var Clock */
    private $clock;
    /** @var AccessToken|null */
    private $cached;

    /**
     * @param string     $clientId
     * @param string     $clientSecret
     * @param string     $tokenUrl
     * @param HttpClient $http
     * @param float      $cacheLifetimeBufferSeconds refresh this many seconds before exp
     * @param Clock|null $clock
     */
    public function __construct(
        $clientId,
        $clientSecret,
        $tokenUrl,
        HttpClient $http,
        $cacheLifetimeBufferSeconds = 60.0,
        ?Clock $clock = null
    ) {
        if ($clientId === '' || $clientId === null || $clientSecret === '' || $clientSecret === null) {
            throw new \InvalidArgumentException('clientId and clientSecret are required');
        }
        if ($tokenUrl === '' || $tokenUrl === null) {
            throw new \InvalidArgumentException('tokenUrl is required');
        }
        $this->clientId = (string) $clientId;
        $this->clientSecret = (string) $clientSecret;
        $this->tokenUrl = (string) $tokenUrl;
        $this->http = $http;
        $this->cacheLifetimeBufferSeconds = (float) $cacheLifetimeBufferSeconds;
        $this->clock = $clock !== null ? $clock : new SystemClock();
        $this->cached = null;
    }

    /**
     * Return a valid access token; fetch from server if cache is stale.
     *
     * @return AccessToken
     */
    public function fetch()
    {
        $now = $this->clock->time();
        if ($this->cached !== null && $this->cached->getExpiresAt() - $this->cacheLifetimeBufferSeconds > $now) {
            return $this->cached;
        }
        $token = $this->doFetch();
        $this->cached = $token;
        return $token;
    }

    /**
     * Drop the cached token. Next fetch() will re-request from the server.
     *
     * @return void
     */
    public function invalidate()
    {
        $this->cached = null;
    }

    /**
     * @return AccessToken
     */
    private function doFetch()
    {
        $body = http_build_query(array(
            'grant_type' => 'client_credentials',
            'client_id' => $this->clientId,
            'client_secret' => $this->clientSecret,
        ));
        $resp = $this->http->request(
            'POST',
            $this->tokenUrl,
            array(
                'Content-Type' => 'application/x-www-form-urlencoded',
                'Accept' => 'application/json',
            ),
            $body,
            null
        );

        $rawBody = $resp->getBody();
        $payload = null;
        if ($rawBody !== '' && $rawBody !== null) {
            $decoded = json_decode($rawBody, true);
            if (is_array($decoded)) {
                $payload = $decoded;
            }
        }
        if ($payload === null) {
            throw new FlowabbitOAuthError(
                'invalid_response',
                'token endpoint returned non-JSON body',
                $resp->getStatus(),
                $resp
            );
        }

        if ($resp->getStatus() >= 400 || !isset($payload['access_token'])) {
            $error = isset($payload['error']) ? (string) $payload['error'] : 'token_request_failed';
            $desc = isset($payload['error_description']) ? (string) $payload['error_description'] : null;
            throw new FlowabbitOAuthError($error, $desc, $resp->getStatus(), $payload);
        }

        $expiresIn = 3600.0;
        if (isset($payload['expires_in']) && is_numeric($payload['expires_in'])) {
            $expiresIn = (float) $payload['expires_in'];
        }
        $tokenType = isset($payload['token_type']) ? (string) $payload['token_type'] : 'Bearer';

        return new AccessToken(
            (string) $payload['access_token'],
            $this->clock->time() + $expiresIn,
            $tokenType
        );
    }
}
